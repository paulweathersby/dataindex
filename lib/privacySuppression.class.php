<?php
/**
 * Records which company details are withheld from the public index.
 *
 * Kinds are address, shareholders, financials and filings.
 * A filings suppression hides the whole filing history.
 */

declare(strict_types=1);

class privacySuppression
{
    public const ADDRESS = 'address';
    public const SHAREHOLDERS = 'shareholders';
    public const FINANCIALS = 'financials';
    public const FILINGS = 'filings';

    /** @var list<string> */
    public const COMPANY_KINDS = [self::ADDRESS, self::SHAREHOLDERS, self::FINANCIALS, self::FILINGS];

    /** @var app */
    private $app;

    public function __construct($app)
    {
        $this->app = $app;
    }

    /**
     * @return array{address:bool,shareholders:bool,financials:bool,filings:bool}
     */
    public function forCompany(string $companyNumber): array
    {
        $companyNumber = $this->normaliseCompanyNumber($companyNumber);
        $result = [
            'address' => false,
            'shareholders' => false,
            'financials' => false,
            'filings' => false,
        ];
        if ($companyNumber === '') {
            return $result;
        }

        try {
            $kinds = $this->app->query(
                'SELECT kind FROM company_suppressions WHERE company_number = :cn',
                [':cn' => $companyNumber]
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($kinds as $kind) {
                if (is_string($kind) && isset($result[$kind]) && is_bool($result[$kind])) {
                    $result[$kind] = true;
                }
            }
        } catch (Throwable $exception) {
            error_log('privacySuppression read: ' . $exception->getMessage());
        }

        return $result;
    }

    /**
     * @param list<string> $companyNumbers
     * @return array<string, bool>
     */
    public function addressHiddenNumbers(array $companyNumbers): array
    {
        $wanted = [];
        foreach ($companyNumbers as $companyNumber) {
            $companyNumber = $this->normaliseCompanyNumber((string) $companyNumber);
            if ($companyNumber !== '') {
                $wanted[$companyNumber] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $hidden = [];
        try {
            foreach (array_chunk(array_keys($wanted), 400) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $stmt = $this->app->db->prepare(
                    'SELECT company_number FROM company_suppressions
                     WHERE kind = ? AND company_number IN (' . $placeholders . ')'
                );
                $stmt->execute(array_merge([self::ADDRESS], $chunk));
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $hidden[(string) $row['company_number']] = true;
                }
            }
        } catch (Throwable $exception) {
            error_log('privacySuppression addresses: ' . $exception->getMessage());
        }

        return $hidden;
    }

    /**
     * @param array<string, bool> $kinds
     */
    public function saveCompanyKinds(string $companyNumber, array $kinds): void
    {
        $companyNumber = $this->normaliseCompanyNumber($companyNumber);
        if ($companyNumber === '') {
            return;
        }

        $existing = [];
        $rows = $this->app->query(
            'SELECT kind FROM company_suppressions WHERE company_number = :cn',
            [':cn' => $companyNumber]
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $kind) {
            if (is_string($kind)) {
                $existing[$kind] = true;
            }
        }

        $insert = $this->app->db->prepare(
            'INSERT INTO company_suppressions (company_number, kind, created_at) VALUES (?, ?, NOW())'
        );
        $delete = $this->app->db->prepare(
            'DELETE FROM company_suppressions WHERE company_number = ? AND kind = ?'
        );
        foreach (self::COMPANY_KINDS as $kind) {
            $wanted = !empty($kinds[$kind]);
            $present = isset($existing[$kind]);
            if ($wanted && !$present) {
                $insert->execute([$companyNumber, $kind]);
            } elseif (!$wanted && $present) {
                $delete->execute([$companyNumber, $kind]);
            }
        }
    }

    /**
     * @return list<array{company_number:string,kind:string,created_at:string,company_name:string}>
     */
    public function recentCompanySuppressions(int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $rows = $this->app->query(
            'SELECT company_number, kind, created_at
             FROM company_suppressions
             ORDER BY created_at DESC, company_number
             LIMIT ' . $limit
        )->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            return [];
        }

        return $this->attachCompanyNames($rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function attachCompanyNames(array $rows): array
    {
        $numbers = [];
        foreach ($rows as $row) {
            $number = (string) ($row['company_number'] ?? '');
            if ($number !== '') {
                $numbers[$number] = true;
            }
        }

        $names = [];
        if ($numbers !== []) {
            $list = array_keys($numbers);
            $placeholders = implode(',', array_fill(0, count($list), '?'));
            $stmt = $this->app->db->prepare(
                'SELECT CompanyNumber, CompanyName FROM companies WHERE CompanyNumber IN (' . $placeholders . ')'
            );
            $stmt->execute($list);
            while ($company = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $names[(string) $company['CompanyNumber']] = (string) ($company['CompanyName'] ?? '');
            }
        }

        foreach ($rows as &$row) {
            $row['company_name'] = $names[(string) ($row['company_number'] ?? '')] ?? '';
        }
        unset($row);

        return $rows;
    }

    /**
     * @return list<array{number:string,name:string}>
     */
    public function searchCompanies(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $number = $this->normaliseCompanyNumber($query);
        if ($number !== '' && preg_match('/^[A-Z0-9]+$/', strtoupper(preg_replace('/\s+/', '', $query) ?? '')) === 1
            && strlen($number) <= 12 && preg_match('/\d/', $number) === 1) {
            $rows = $this->app->query(
                'SELECT CompanyNumber, CompanyName FROM companies WHERE CompanyNumber = :cn LIMIT 1',
                [':cn' => $number]
            )->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === [] && ctype_digit($number) && strlen($number) < 8) {
                $rows = $this->app->query(
                    'SELECT CompanyNumber, CompanyName FROM companies WHERE CompanyNumber = :cn LIMIT 1',
                    [':cn' => str_pad($number, 8, '0', STR_PAD_LEFT)]
                )->fetchAll(PDO::FETCH_ASSOC);
            }
        } else {
            $like = strtoupper($query) . '%';
            $rows = $this->app->query(
                'SELECT CompanyNumber, CompanyName FROM companies
                 WHERE CompanyName LIKE :name
                 ORDER BY CompanyName
                 LIMIT 20',
                [':name' => $like]
            )->fetchAll(PDO::FETCH_ASSOC);
        }

        $found = [];
        foreach ($rows as $row) {
            $found[] = [
                'number' => (string) ($row['CompanyNumber'] ?? ''),
                'name' => (string) ($row['CompanyName'] ?? ''),
            ];
        }

        return $found;
    }

    /**
     * @return array{number:string,name:string}|null
     */
    public function company(string $companyNumber): ?array
    {
        $companyNumber = $this->normaliseCompanyNumber($companyNumber);
        if ($companyNumber === '') {
            return null;
        }
        $row = $this->app->query(
            'SELECT CompanyNumber, CompanyName FROM companies WHERE CompanyNumber = :cn LIMIT 1',
            [':cn' => $companyNumber]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        return [
            'number' => (string) $row['CompanyNumber'],
            'name' => (string) ($row['CompanyName'] ?? ''),
        ];
    }

    public function normaliseCompanyNumber(string $companyNumber): string
    {
        $companyNumber = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $companyNumber) ?? '');
        if ($companyNumber === '' || strlen($companyNumber) > 12) {
            return '';
        }

        return $companyNumber;
    }
}
