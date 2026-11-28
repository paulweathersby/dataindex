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

$comp_query = $app->query(
    "SELECT * FROM companies WHERE RegAddress_Postcode = :pcode",
    [':pcode' => $pcode]
);
$companiesHere = $comp_query->fetchAll(PDO::FETCH_ASSOC);
$hiddenCompanyAddresses = (new privacySuppression($app))->addressHiddenNumbers(
    array_map(static function (array $row): string {
        return (string) ($row['CompanyNumber'] ?? '');
    }, $companiesHere)
);
$companiesHere = array_values(array_filter(
    $companiesHere,
    static function (array $row) use ($hiddenCompanyAddresses): bool {
        return empty($hiddenCompanyAddresses[(string) ($row['CompanyNumber'] ?? '')]);
    }
));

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
