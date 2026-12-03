<?php
/**
 * Local tool for hiding company details on Data Index.
 *
 * Run from the project root:
 *   tools/run-suppressions.sh
 *
 * It listens only on this computer and refuses any other address.
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
putenv('APP_PATH=' . $root);
$_ENV['APP_PATH'] = $root;

$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    echo 'This tool only runs on this computer.';
    exit;
}

session_start();
if (empty($_SESSION['suppression_token']) || !is_string($_SESSION['suppression_token'])) {
    $_SESSION['suppression_token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['suppression_token'];

require $root . '/config/app.cfg.php';

$suppressions = new privacySuppression($app);
$notice = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postedToken = (string) ($_POST['token'] ?? '');
    if (!hash_equals($token, $postedToken)) {
        http_response_code(400);
        $error = 'The form expired. Reload the page and try again.';
    } else {
        $companyNumber = $suppressions->normaliseCompanyNumber((string) ($_POST['company_number'] ?? ''));
        $company = $companyNumber === '' ? null : $suppressions->company($companyNumber);
        if ($company === null) {
            http_response_code(404);
            $error = 'That company is not in the index.';
        } else {
            try {
                $suppressions->saveCompanyKinds($company['number'], [
                    privacySuppression::ADDRESS => isset($_POST['address']),
                    privacySuppression::SHAREHOLDERS => isset($_POST['shareholders']),
                    privacySuppression::FINANCIALS => isset($_POST['financials']),
                    privacySuppression::FILINGS => isset($_POST['filings']),
                ]);
                header('Location: /?company=' . rawurlencode($company['number']) . '&saved=1', true, 303);
                exit;
            } catch (Throwable $exception) {
                error_log('suppression tool: ' . $exception->getMessage());
                http_response_code(500);
                $error = 'The suppression could not be saved. If the tables are missing, run sql/privacy_suppressions.sql.';
            }
        }
    }
}

$query = trim((string) ($_GET['q'] ?? ''));
$selectedNumber = $suppressions->normaliseCompanyNumber((string) ($_GET['company'] ?? ''));
$matches = $query !== '' ? $suppressions->searchCompanies($query) : [];
$company = $selectedNumber !== '' ? $suppressions->company($selectedNumber) : null;
$state = $company !== null ? $suppressions->forCompany($company['number']) : null;
$saved = isset($_GET['saved']);

$h = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Suppression manager</title>
    <style>
        :root { color-scheme: light; }
        body { margin: 0; font: 16px/1.45 "Segoe UI", sans-serif; background: #f4f6f8; color: #172033; }
        header { background: #0b1a2b; color: #fff; padding: 1rem 1.5rem; }
        header p { margin: .25rem 0 0; color: #c5d0dc; }
        main { display: grid; grid-template-columns: minmax(280px, 360px) 1fr; gap: 1.25rem; padding: 1.25rem; }
        section { background: #fff; border: 1px solid #d8dee6; border-radius: 10px; padding: 1rem 1.1rem; }
        h2 { margin: 0 0 .75rem; font-size: 1.1rem; }
        form.search { display: flex; gap: .5rem; }
        input[type="search"], input[type="text"] { flex: 1; padding: .55rem .7rem; border: 1px solid #c5ced8; border-radius: 8px; }
        button, .button { background: #1d4ed8; color: #fff; border: 0; border-radius: 8px; padding: .55rem .9rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
        ul { list-style: none; padding: 0; margin: .75rem 0 0; }
        li { margin: .35rem 0; }
        a { color: #1d4ed8; }
        label.choice { display: block; margin: .45rem 0; }
        .muted { color: #5c6b7a; }
        .notice { background: #e8f6ee; border: 1px solid #b7e0c6; padding: .6rem .8rem; border-radius: 8px; }
        .error { background: #fdecec; border: 1px solid #f3c0c0; padding: .6rem .8rem; border-radius: 8px; }
        @media (max-width: 860px) { main { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<header>
    <strong>Suppression manager</strong>
    <p>Hides an address, shareholders, a financial analysis, or the filing history on the public index. This tool is only available on this computer.</p>
</header>
<main>
    <div>
        <section>
            <h2>Find a company</h2>
            <form class="search" method="get" action="/">
                <input type="search" name="q" value="<?php echo $h($query); ?>" placeholder="Company number or name" autofocus>
                <button type="submit">Search</button>
            </form>
            <?php if ($matches !== []): ?>
                <ul>
                    <?php foreach ($matches as $match): ?>
                        <li>
                            <a href="/?company=<?php echo $h(rawurlencode($match['number'])); ?>">
                                <?php echo $h($match['name']); ?>
                            </a>
                            <span class="muted"><?php echo $h($match['number']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php elseif ($query !== ''): ?>
                <p class="muted">No matching company.</p>
            <?php endif; ?>
        </section>
        <section style="margin-top:1rem;">
            <h2>Current suppressions</h2>
            <?php
            try {
                $companyRows = $suppressions->recentCompanySuppressions();
            } catch (Throwable $exception) {
                $companyRows = [];
                $error = $error !== '' ? $error : 'The suppression table is not available. Run sql/privacy_suppressions.sql on the company database.';
            }
            $kindLabels = [
                'address' => 'Address',
                'shareholders' => 'Shareholders',
                'financials' => 'Financial analysis',
                'filings' => 'Filing history',
            ];
            ?>
            <?php if ($companyRows === []): ?>
                <p class="muted">Nothing is hidden.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($companyRows as $row): ?>
                        <li>
                            <a href="/?company=<?php echo $h(rawurlencode((string) $row['company_number'])); ?>">
                                <?php echo $h($row['company_name'] !== '' ? $row['company_name'] : $row['company_number']); ?>
                            </a>
                            <span class="muted"><?php echo $h($kindLabels[$row['kind']] ?? $row['kind']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
    <section>
        <?php if ($saved): ?><p class="notice">Saved.</p><?php endif; ?>
        <?php if ($error !== ''): ?><p class="error"><?php echo $h($error); ?></p><?php endif; ?>
        <?php if ($company === null): ?>
            <h2>Choose a company</h2>
            <p class="muted">Search by company number, or by the start of the company name.</p>
        <?php else: ?>
            <h2><?php echo $h($company['name']); ?> <span class="muted"><?php echo $h($company['number']); ?></span></h2>
            <form method="post" action="/">
                <input type="hidden" name="token" value="<?php echo $h($token); ?>">
                <input type="hidden" name="company_number" value="<?php echo $h($company['number']); ?>">
                <label class="choice"><input type="checkbox" name="address" <?php echo !empty($state['address']) ? 'checked' : ''; ?>> Hide the registered address</label>
                <label class="choice"><input type="checkbox" name="shareholders" <?php echo !empty($state['shareholders']) ? 'checked' : ''; ?>> Hide shareholders and disable Find shareholders</label>
                <label class="choice"><input type="checkbox" name="financials" <?php echo !empty($state['financials']) ? 'checked' : ''; ?>> Hide financial analysis and disable Run Financial Analysis</label>
                <label class="choice"><input type="checkbox" name="filings" <?php echo !empty($state['filings']) ? 'checked' : ''; ?>> Hide filing history</label>
                <p><button type="submit">Save suppressions</button></p>
            </form>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
