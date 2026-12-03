<?php
declare(strict_types=1);

// URLs encode the space in a postcode as a hyphen (see dataOps::pcode2String),
// so we must preserve hyphens through sanitisation and let string2pcode()
// turn them back into a space before querying the DB.
$pcode_string = strtolower(
    preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($pathArray['postcode'] ?? ''))
);

$dataOps = new dataOps($app);
$pcode   = $dataOps->string2pcode($pcode_string);

$pcode_data = $app->query(
    "SELECT * FROM postcodes WHERE postcode = :pcode LIMIT 1",
    [':pcode' => $pcode]
)->fetch(PDO::FETCH_ASSOC) ?: [];

// A registered-office postcode can have tens of thousands of companies.
// Loading every column of every row exhausts the PHP memory limit, so the
// list is paged and only the columns shown on the page are selected.
$companyPageSize = 100;
$companyPage = (int) ($pathArray['page'] ?? 1);
if ($companyPage < 1) {
    $companyPage = 1;
}
$companyColumns = 'c.CompanyNumber, c.CompanyName, c.RegAddress_CareOf, c.RegAddress_POBox,
                   c.RegAddress_AddressLine1, c.RegAddress_AddressLine2, c.RegAddress_Town,
                   c.RegAddress_County, c.RegAddress_Postcode, c.RegAddressCountry';
$companyHidden = " AND NOT EXISTS (
        SELECT 1 FROM company_suppressions s
        WHERE s.company_number = c.CompanyNumber AND s.kind = 'address'
    )";
$loadCompanies = static function (string $hiddenSql) use ($app, $pcode, $companyColumns, $companyPageSize, &$companyPage): array {
    $total = (int) $app->query(
        'SELECT COUNT(*) FROM companies c WHERE c.RegAddress_Postcode = :pcode' . $hiddenSql,
        [':pcode' => $pcode]
    )->fetchColumn();
    $pages = max(1, (int) ceil($total / $companyPageSize));
    if ($companyPage > $pages) {
        $companyPage = $pages;
    }
    $offset = ($companyPage - 1) * $companyPageSize;
    $rows = $app->query(
        'SELECT ' . $companyColumns . '
         FROM companies c
         WHERE c.RegAddress_Postcode = :pcode' . $hiddenSql . '
         ORDER BY c.CompanyName, c.CompanyNumber
         LIMIT ' . $companyPageSize . ' OFFSET ' . $offset,
        [':pcode' => $pcode]
    )->fetchAll(PDO::FETCH_ASSOC);

    return [$rows, $total, $pages];
};
try {
    [$companiesHere, $companyTotal, $companyPages] = $loadCompanies($companyHidden);
} catch (Throwable $exception) {
    error_log('postalcode companies: ' . $exception->getMessage());
    [$companiesHere, $companyTotal, $companyPages] = $loadCompanies('');
}

$price_query = $app->query(
    'SELECT price, date_of_transfer, property_type, old_new, duration,
            paon, saon, street, locality, town_city, district, county,
            ppd_category_type
     FROM hmlr_price_paid
     WHERE postcode = :pcode
       AND record_status <> :deleted
     ORDER BY date_of_transfer DESC, price DESC',
    [
        ':pcode'   => $pcode,
        ':deleted' => 'D',
    ]
);

$energyOutcode = strtoupper(preg_replace('/[^A-Z0-9]/', '', $pcode) ?? '');
if (strlen($energyOutcode) > 3) {
    $energyOutcode = substr($energyOutcode, 0, -3);
}

$energyFor = function (string $table) use ($app, $energyOutcode, $pcode): array {
    $empty = [
        'status' => 'empty',
        'meters' => null,
        'total' => null,
        'mean' => null,
        'median' => null,
        'area_meters' => null,
        'area_total' => null,
        'area_mean' => null,
        'area_median' => null,
    ];
    if ($energyOutcode === '' || $pcode === '') {
        return $empty;
    }

    try {
        $rows = $app->query(
            'SELECT postcode, num_meters, total_cons_kwh, mean_cons_kwh, median_cons_kwh
             FROM ' . $table . '
             WHERE outcode = :outcode
               AND postcode IN (:postcode, :all)',
            [
                ':outcode' => $energyOutcode,
                ':postcode' => $pcode,
                ':all' => 'All postcodes',
            ]
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $exception) {
        error_log('postalcode energy ' . $table . ': ' . $exception->getMessage());

        return ['status' => 'unavailable'] + $empty;
    }

    $postcodeRow = null;
    $areaRow = null;
    foreach ($rows as $row) {
        if (strcasecmp((string) $row['postcode'], 'All postcodes') === 0) {
            $areaRow = $row;
        } elseif (strcasecmp((string) $row['postcode'], $pcode) === 0) {
            $postcodeRow = $row;
        }
    }
    if ($postcodeRow === null) {
        return $empty;
    }

    $number = static function (array $row, string $column): ?float {
        $value = $row[$column] ?? null;

        return is_numeric($value) ? (float) $value : null;
    };

    return [
        'status' => 'ready',
        'meters' => (int) $postcodeRow['num_meters'],
        'total' => $number($postcodeRow, 'total_cons_kwh'),
        'mean' => $number($postcodeRow, 'mean_cons_kwh'),
        'median' => $number($postcodeRow, 'median_cons_kwh'),
        'area_meters' => $areaRow === null ? null : (int) $areaRow['num_meters'],
        'area_total' => $areaRow === null ? null : $number($areaRow, 'total_cons_kwh'),
        'area_mean' => $areaRow === null ? null : $number($areaRow, 'mean_cons_kwh'),
        'area_median' => $areaRow === null ? null : $number($areaRow, 'median_cons_kwh'),
    ];
};

$energy = [
    'outcode' => $energyOutcode,
    'gas' => $energyFor('postcode_gas_consumption'),
    'electricity' => $energyFor('postcode_electricity_consumption'),
];

$crime = null;
$crimeLatitude = trim((string) ($pcode_data['latitude'] ?? ''));
$crimeLongitude = trim((string) ($pcode_data['longitude'] ?? ''));
if ($pcode !== '' && $crimeLatitude !== '' && $crimeLongitude !== '' && is_numeric($crimeLatitude) && is_numeric($crimeLongitude)) {
    $crime = (new crimeReport($app, new apiRequest($app)))->forPostcode(
        $pcode,
        (float) $crimeLatitude,
        (float) $crimeLongitude,
        (string) ($pcode_data['country'] ?? '')
    );
}

$pageTitle = 'Information about ' . ($pcode_data['postcode'] ?? $pcode) . ' ' . ($pcode_data['ward'] ?? '');
$canonical = SITE_URL . 'postalcode/postcode/' . rawurlencode($pcode_string);
$pageDescription = 'Information about ' . ($pcode_data['postcode'] ?? $pcode)
    . ' ' . ($pcode_data['ward'] ?? '')
    . ' including postcode data, property sales, gas and electricity consumption, street-level crime and registered companies.';
