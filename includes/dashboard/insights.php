<?php
// SQL ranks each period separately before applying the top-ten limit.
$rankings = ['vehicles' => [], 'fuel_items' => [], 'routes' => [], 'drivers' => []];
foreach ($topVehicleLabels ?? [] as $index => $plate) {
    $liters = $topVehicleData[$index];
    $rankings['vehicles'][] = [$plate, number_format($liters, 2) . ' L', $liters];
}
foreach ($topFuelItemResult ?? [] as $item) {
    $rankings['fuel_items'][] = [$item['name'], number_format($item['total_requests']) . ' request lines · ' . number_format($item['total_quantity'], 2) . ' ' . $item['unit']];
}
foreach ($topRouteResult ?? [] as $route) {
    $rankings['routes'][] = [formatRoute($route['origin']) . ' → ' . formatRoute($route['destination']), number_format($route['total_slips']) . ' slips'];
}
foreach ($topDriverResult ?? [] as $driver) {
    $rankings['drivers'][] = [$driver['requester'], number_format($driver['total_slips']) . ' slips'];
}
$rankNames = ['vehicles'=>'Vehicles', 'fuel_items'=>'Fuel', 'routes'=>'Routes', 'drivers'=>'Requesters'];
?>
<section class="dash-box dash-insights" aria-labelledby="insights-title">
    <div class="dash-section-head">
    <div class="dash-controls">
        <div class="dash-heading">
            <i class="dash-title-icon bi bi-pie-chart" aria-hidden="true"></i>
            <h2 id="insights-title">Usage Insights</h2>
        </div>
        <select id="rank-period" aria-label="Usage period">
            <option value="period">Selected period</option>
            <option value="all" <?= !empty($allTime) ? 'selected' : '' ?>>All Time</option>
        </select>
    </div>
    <small id="rank-label" role="status"></small>
    </div>
    <div class="dash-body" id="insights-body">
    <div class="dash-tabs" role="group" aria-label="Usage ranking">
        <?php foreach ($rankNames as $key => $name): ?>
            <button type="button" data-rank="<?= $key ?>" aria-pressed="<?= $key === 'vehicles' ? 'true' : 'false' ?>"><?= $name ?></button>
        <?php endforeach; ?>
    </div>
    <?php foreach ($rankings as $key => $entries): ?>
        <div data-ranking="<?= $key ?>" <?= $key === 'vehicles' ? '' : 'hidden' ?>>
            <?php if (isset($dashboardErrors[$key]) || !$entries): ?>
                <p class="dash-empty"><i class="bi bi-list-ol"></i>
                    <?= isset($dashboardErrors[$key]) ? 'Could not load usage records.' : 'No usage records found.' ?></p>
            <?php else: ?>
                <ol>
                    <?php foreach ($entries as $index => $entry): ?>
                        <li>
                            <small><?= $index + 1 ?></small>
                            <div><?= htmlspecialchars($entry[0] ?? '—') ?>
                                <?php if ($key === 'vehicles'): ?>
                                    <progress aria-label="Fuel allocated in liters" value="<?= $entry[2] ?>" max="<?= max(1, $topVehicleData[0]) ?>"></progress>
                                <?php endif; ?>
                            </div>
                            <b><?= htmlspecialchars($entry[1], ENT_QUOTES | ENT_SUBSTITUTE) ?></b>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if (count($entries) > 5): ?>
                    <button type="button" class="dash-more" aria-expanded="false">View All <?= count($entries) ?></button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>
</section>
