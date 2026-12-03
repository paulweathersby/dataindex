<?php $pcodeDisplay = $pcode_data['postcode'] ?? ''; ?>
<section class="page-header">
    <div class="container">
        <h1>
            Postcode <?php echo e($pcodeDisplay); ?>
        </h1>
        <p class="breadcrumbs">
            <a href="/">Home</a>
            <span aria-hidden="true">›</span>
            <a href="/postcode-data">Postcode Data</a>
            <span aria-hidden="true">›</span>
            <?php echo e($pcode_data['location'] ?? ''); ?>
        </p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="grid grid-2" style="gap:2rem;">
            <div class="panel">
                <h3 class="mt-0">Ward data</h3>
                <table class="kv-table">
                    <?php
                    $rows = [
                        'Postcode'     => $pcode_data['postcode']     ?? '',
                        'Location'     => $pcode_data['location']     ?? '',
                        'Country'      => $pcode_data['country']      ?? '',
                        'Country Code' => $pcode_data['country_code'] ?? '',
                        'County'       => $pcode_data['county']       ?? '',
                        'Ward'         => $pcode_data['ward']         ?? '',
                        'Ward Code'    => $pcode_data['code']         ?? '',
                        'Latitude'     => $pcode_data['latitude']     ?? '',
                        'Longitude'    => $pcode_data['longitude']    ?? '',
                    ];
                    foreach ($rows as $label => $value):
                    ?>
                        <tr>
                            <td><?php echo e($label); ?></td>
                            <td><?php echo e($value); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <?php if (!empty($pcode_data['latitude']) && !empty($pcode_data['longitude'])):
                $lat = (float) $pcode_data['latitude'];
                $lng = (float) $pcode_data['longitude'];
            ?>
                <div>
                    <iframe class="map-embed"
                            src="https://www.openstreetmap.org/export/embed.html?bbox=<?php echo eAttr($lng - 0.01); ?>%2C<?php echo eAttr($lat - 0.01); ?>%2C<?php echo eAttr($lng + 0.01); ?>%2C<?php echo eAttr($lat + 0.01); ?>&amp;layer=mapnik&amp;marker=<?php echo eAttr($lat); ?>%2C<?php echo eAttr($lng); ?>"
                            title="Map of <?php echo eAttr($pcodeDisplay); ?>"
                            loading="lazy"
                            referrerpolicy="no-referrer"></iframe>
                    <p class="mt-2 text-muted" style="font-size:.85rem;">
                        <a href="https://www.openstreetmap.org/#map=16/<?php echo eAttr($lat); ?>/<?php echo eAttr($lng); ?>"
                           target="_blank" rel="noopener">View larger map</a>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <h3 class="mt-4">Properties sold in <?php echo e($pcodeDisplay); ?></h3>
        <p class="text-muted">Price paid data from HM Land Registry, newest sale first.</p>
        <?php
        $propertyTypes = [
            'D' => 'Detached',
            'S' => 'Semi-detached',
            'T' => 'Terraced',
            'F' => 'Flat',
            'O' => 'Other',
        ];
        $tenures = [
            'F' => 'Freehold',
            'L' => 'Leasehold',
        ];
        $sales = $price_query->fetchAll(PDO::FETCH_ASSOC);
        ?>
        <?php if ($sales === []): ?>
            <p>No sales are recorded for this postcode.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table price-paid">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th class="num">Price</th>
                            <th>Address</th>
                            <th>Property</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sales as $sale):
                            $soldOn = strtotime((string) ($sale['date_of_transfer'] ?? ''));
                            $addressParts = [];
                            foreach (['saon', 'paon', 'street', 'locality', 'town_city', 'district', 'county'] as $part) {
                                $value = trim((string) ($sale[$part] ?? ''));
                                if ($value === '') {
                                    continue;
                                }
                                $previous = $addressParts[count($addressParts) - 1] ?? '';
                                if ($previous !== '' && strcasecmp($previous, $value) === 0) {
                                    continue;
                                }
                                $addressParts[] = $value;
                            }
                            $details = array_filter([
                                $propertyTypes[$sale['property_type'] ?? ''] ?? '',
                                $tenures[$sale['duration'] ?? ''] ?? '',
                                (($sale['old_new'] ?? '') === 'Y') ? 'New build' : '',
                                (($sale['ppd_category_type'] ?? '') === 'B') ? 'Additional price paid' : '',
                            ], static function ($value) { return $value !== ''; });
                        ?>
                            <tr>
                                <td><?php echo e($soldOn ? date('j F Y', $soldOn) : ''); ?></td>
                                <td class="num"><?php echo e('£' . number_format((int) ($sale['price'] ?? 0))); ?></td>
                                <td><?php echo e(implode(', ', $addressParts)); ?></td>
                                <td><?php echo e(implode(', ', $details)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3 class="mt-4">Energy consumption in <?php echo e($pcodeDisplay); ?></h3>
        <p class="text-muted">Metered gas and electricity consumption for 2024. Each figure is compared with all postcodes in the outcode.</p>
        <div class="grid grid-2">
            <?php
            $energyFuels = [
                'gas' => 'Gas',
                'electricity' => 'Electricity',
            ];
            $energyPercent = static function (?float $part, ?float $whole): ?float {
                if ($part === null || $whole === null || $whole == 0.0) {
                    return null;
                }

                return ($part / $whole) * 100;
            };
            $energyShare = static function (?float $share): string {
                if ($share === null) {
                    return '—';
                }
                $decimals = $share >= 10 ? 0 : ($share >= 1 ? 1 : 2);

                return number_format($share, $decimals) . '%';
            };
            $energyKwh = static function (?float $value): string {
                if ($value === null) {
                    return '—';
                }

                return number_format($value, 0);
            };
            ?>
            <?php foreach ($energyFuels as $energyKey => $energyLabel):
                $fuel = $energy[$energyKey];
                $meanShare = $energyPercent($fuel['mean'], $fuel['area_mean']);
                $totalShare = $energyPercent($fuel['total'], $fuel['area_total']);
                $comparison = '';
                if ($meanShare !== null) {
                    $fuelName = strtolower($energyLabel);
                    if ($meanShare >= 102) {
                        $comparison = 'Mean consumption is ' . $energyShare($meanShare)
                            . ' of the ' . $energy['outcode'] . ' average, so this postcode uses more '
                            . $fuelName . ' per meter than the outcode overall.';
                    } elseif ($meanShare <= 98) {
                        $comparison = 'Mean consumption is ' . $energyShare($meanShare)
                            . ' of the ' . $energy['outcode'] . ' average, so this postcode uses less '
                            . $fuelName . ' per meter than the outcode overall.';
                    } else {
                        $comparison = 'Mean consumption is ' . $energyShare($meanShare)
                            . ' of the ' . $energy['outcode'] . ' average, so this postcode uses about the same '
                            . $fuelName . ' per meter as the outcode overall.';
                    }
                }
            ?>
                <div>
                    <h4 class="mt-2"><?php echo e($energyLabel); ?></h4>
                    <?php if ($fuel['status'] === 'unavailable'): ?>
                        <p><?php echo e($energyLabel); ?> consumption data is not available right now.</p>
                    <?php elseif ($fuel['status'] !== 'ready'): ?>
                        <p>No <?php echo e(strtolower($energyLabel)); ?> consumption is recorded for this postcode.</p>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th class="num">This postcode</th>
                                        <th class="num">Outcode <?php echo e($energy['outcode']); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row">Meters</th>
                                        <td class="num"><?php echo e(number_format((int) $fuel['meters'])); ?></td>
                                        <td class="num"><?php echo e($fuel['area_meters'] === null ? '—' : number_format((int) $fuel['area_meters'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Total (kWh)</th>
                                        <td class="num"><?php echo e($energyKwh($fuel['total'])); ?></td>
                                        <td class="num"><?php echo e($energyKwh($fuel['area_total'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Mean (kWh)</th>
                                        <td class="num"><?php echo e($energyKwh($fuel['mean'])); ?></td>
                                        <td class="num"><?php echo e($energyKwh($fuel['area_mean'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th scope="row">Median (kWh)</th>
                                        <td class="num"><?php echo e($energyKwh($fuel['median'])); ?></td>
                                        <td class="num"><?php echo e($energyKwh($fuel['area_median'])); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($comparison !== ''): ?>
                            <p><?php echo e($comparison); ?></p>
                        <?php endif; ?>
                        <?php if ($totalShare !== null): ?>
                            <p class="text-muted">Total consumption is <?php echo e($energyShare($totalShare)); ?> of <?php echo e($energy['outcode']); ?>.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (is_array($crime)): ?>
            <h3 class="mt-4">Crime near <?php echo e($pcodeDisplay); ?></h3>
            <?php if ($crime['status'] === 'unavailable'): ?>
                <p>Street-level crime data is not available for this postcode right now.</p>
            <?php elseif ($crime['status'] === 'empty'): ?>
                <p class="text-muted">Street-level crime from <a href="https://data.police.uk/" target="_blank" rel="noopener">data.police.uk</a>, within <?php echo e($crime['radius']); ?> of this postcode. Locations are approximate.</p>
                <?php if (!empty($crime['scotland'])): ?>
                    <p class="text-muted">In Scotland, data.police.uk only includes British Transport Police, so these figures are not the full local picture.</p>
                <?php endif; ?>
                <p>No street-level crimes were reported for <?php echo e($crime['month'] !== '' ? $crime['month'] : 'the latest month'); ?>.</p>
            <?php else: ?>
                <p class="text-muted">
                    Street-level crime from <a href="https://data.police.uk/" target="_blank" rel="noopener">data.police.uk</a>
                    for <?php echo e($crime['month'] !== '' ? $crime['month'] : 'the latest month'); ?>,
                    within <?php echo e($crime['radius']); ?> of this postcode. Locations are approximate.
                </p>
                <?php if (!empty($crime['scotland'])): ?>
                    <p class="text-muted">In Scotland, data.police.uk only includes British Transport Police, so these figures are not the full local picture.</p>
                <?php endif; ?>
                <p><?php echo e(number_format($crime['total'])); ?> crimes were recorded.</p>
                <div class="grid grid-2">
                    <div>
                        <h4 class="mt-2">By type</h4>
                        <div class="table-scroll">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th class="num">Crimes</th>
                                        <th class="num">Share</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($crime['categories'] as $row): ?>
                                        <tr>
                                            <td><?php echo e($row['label']); ?></td>
                                            <td class="num"><?php echo e(number_format($row['count'])); ?></td>
                                            <td class="num"><?php echo e(number_format($row['count'] / $crime['total'] * 100, 1)); ?>%</td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div>
                        <h4 class="mt-2">Outcomes</h4>
                        <div class="table-scroll">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Outcome</th>
                                        <th class="num">Crimes</th>
                                        <th class="num">Share</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($crime['outcomes'] as $row): ?>
                                        <tr>
                                            <td><?php echo e($row['label']); ?></td>
                                            <td class="num"><?php echo e(number_format($row['count'])); ?></td>
                                            <td class="num"><?php echo e(number_format($row['count'] / $crime['total'] * 100, 1)); ?>%</td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php if ($crime['streets'] !== []): ?>
                    <h4 class="mt-3">Where they were recorded</h4>
                    <?php if ($crime['street_count'] > count($crime['streets'])): ?>
                        <p class="text-muted">
                            The <?php echo e((string) count($crime['streets'])); ?> approximate locations with the most crimes,
                            of <?php echo e(number_format($crime['street_count'])); ?> in total.
                        </p>
                    <?php endif; ?>
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Location</th>
                                    <th class="num">Crimes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($crime['streets'] as $row): ?>
                                    <tr>
                                        <td><?php echo e($row['label']); ?></td>
                                        <td class="num"><?php echo e(number_format($row['count'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>

        <h3 class="mt-4">Registered companies in <?php echo e($pcodeDisplay); ?></h3>
        <?php if ($companyTotal === 0): ?>
            <p>No registered companies are listed for this postcode.</p>
        <?php else: ?>
        <?php if ($companyPages > 1): ?>
            <p class="text-muted">
                Showing <?php echo e(number_format((($companyPage - 1) * $companyPageSize) + 1)); ?>–<?php
                echo e(number_format((($companyPage - 1) * $companyPageSize) + count($companiesHere)));
                ?> of <?php echo e(number_format($companyTotal)); ?>.
            </p>
        <?php endif; ?>
        <ul class="record-list">
            <?php foreach ($companiesHere as $comp_data): ?>
                <li class="record">
                    <div class="record__title">
                        <a href="/company/number/<?php echo eUrl($comp_data['CompanyNumber']); ?>">
                            <?php echo e($comp_data['CompanyName']); ?>
                        </a>
                        <span class="record__meta"><?php echo e($comp_data['CompanyNumber']); ?></span>
                    </div>
                    <div class="record__body">
                        <?php
                        $addr = array_filter([
                            $comp_data['RegAddress_CareOf']      ?? '',
                            $comp_data['RegAddress_POBox']       ?? '',
                            $comp_data['RegAddress_AddressLine1'] ?? '',
                            $comp_data['RegAddress_AddressLine2'] ?? '',
                            $comp_data['RegAddress_Town']        ?? '',
                            $comp_data['RegAddress_County']      ?? '',
                            $comp_data['RegAddress_Postcode']    ?? '',
                            $comp_data['RegAddressCountry']      ?? '',
                        ], static function ($v) { return $v !== '' && $v !== null; });
                        echo e(implode(', ', $addr));
                        ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($companyPages > 1): ?>
            <?php
            $companyPageUrl = static function (int $page) use ($pcode_string): string {
                $base = '/postalcode/postcode/' . rawurlencode($pcode_string);
                return $page <= 1 ? $base : $base . '/page/' . $page;
            };
            ?>
            <p class="btn-row">
                <?php if ($companyPage > 1): ?>
                    <a class="btn btn-outline" href="<?php echo eAttr($companyPageUrl($companyPage - 1)); ?>">Previous</a>
                <?php endif; ?>
                <?php if ($companyPage < $companyPages): ?>
                    <a class="btn btn-outline" href="<?php echo eAttr($companyPageUrl($companyPage + 1)); ?>">Next</a>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php endif; ?>

    </div>
</section>
