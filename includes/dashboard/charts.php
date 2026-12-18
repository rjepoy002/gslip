<?php
require_once __DIR__ . '/../display_format.php';
$showFuel = $isAdmin || $isApprover;
$showDepartments = $isPrivateApprover || $isAdmin;
$chartScope = $department_name;
if (in_array($department_name, ['ASOD', 'ANOD'], true) && !$isApprover) {
    $chartScope = $isRecommender ? $area_name : '';
} elseif ($showDepartments) {
    $chartScope = '';
}
$dashboardPlot = static function ($id, $title, $hasData, $error, $empty) {
    ?>
    <article class="dash-box dash-plot" data-plot="<?= $id ?>">
        <h3><?= htmlspecialchars($title) ?></h3>
        <?php if ($error || !$hasData): ?>
            <p class="dash-empty"><i class="bi bi-<?= $error ? 'exclamation-circle' : 'bar-chart' ?>"></i>
                <?= $error ? 'Could not load chart data.' : $empty ?></p>
        <?php else: ?>
            <div class="dash-canvas"><canvas id="<?= $id ?>" role="img" aria-label="<?= htmlspecialchars($title) ?>"></canvas></div>
        <?php endif; ?>
    </article>
    <?php
};
?>
<section class="dash-analytics" aria-labelledby="analytics-title">
    <h2 id="analytics-title">Monthly Analytics<?php if ($dashboardYear !== null): ?> <small><?= $dashboardYear ?></small><?php endif; ?></h2>
    <?php if ($dashboardYear === null): ?>
        <p class="dash-box dash-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>
            <?= isset($dashboardErrors['approved']) ? 'Could not load analytics years.' : 'No gas slip activity available.' ?></p>
    <?php else: ?>
    <?php if ($showFuel): ?>
        <div class="dash-tabs dash-switch" role="group" aria-label="Monthly chart">
            <button type="button" aria-pressed="true" data-chart="approvedLineChart">Gas Slips</button>
            <button type="button" aria-pressed="false" data-chart="fuelBarChart">Fuel Usage</button>
        </div>
    <?php endif; ?>
    <div class="dash-plots">
        <?php
        $dashboardPlot('approvedLineChart', trim($chartScope . ' Monthly Approved Gas Slips'),
            !empty($hasApprovedMonths), isset($dashboardErrors['approved']), 'No approved gas slips for this year.');
        if ($showFuel) {
            $dashboardPlot('fuelBarChart', 'Monthly Fuel Consumption (L)', !empty($hasFuelMonths),
                isset($dashboardErrors['fuel']), 'No fuel consumption records available.');
        }
        ?>
    </div>
    <?php endif; ?>
</section>
<?php if ($showDepartments || $isRecommender || $isApprover): ?>
<div class="dash-plots">
    <?php
    if ($showDepartments) {
        $dashboardPlot('departmentPieChart', 'Department Gas Slip Distribution', !empty($deptTotals) && array_sum($deptTotals),
            isset($dashboardErrors['counts']), 'No department activity found.');
    }
    if ($isAdmin || $isApprover || $isRecommender) include __DIR__ . '/insights.php';
    ?>
</div>
<?php endif; ?>

<section class="dash-box dash-recent" aria-labelledby="recent-title">
    <h2 id="recent-title">Recent Gas Slips</h2>
    <?php if (!empty($recentResult) && $recentResult->num_rows): ?>
    <table>
        <thead><tr><th>No.</th><th>Gas Slip No.</th><th>Date Issued</th><th>Requested By</th><th>Purpose</th><th>Route</th></tr></thead>
        <tbody>
        <?php $no = 1; while ($row = $recentResult->fetch_assoc()): ?>
            <tr class="gas-slip-row recent-gas-slip<?= advanceWithdrawalRowClass($row['transaction_type']) ?>"
                data-id="<?= (int)$row['id'] ?>" tabindex="0"
                aria-label="View gas slip <?= htmlspecialchars($row['gas_slip_id']) ?> details">
                <td><?= $no++ ?></td>
                <td class="dash-number">
                    <strong><?= htmlspecialchars($row['gas_slip_id']) ?></strong>
                    <?php if ($row['status'] === 'printed'): ?>
                        <span class="badge bg-primary ms-1" title="Printed">P</span>
                    <?php else: ?>
                        <span class="badge bg-success ms-1" title="Approved">A</span>
                    <?php endif; ?>
                    <?= advanceWithdrawalTag($row['transaction_type']) ?>
                    <i class="bi bi-chevron-right d-lg-none ms-auto" aria-hidden="true"></i>
                </td>
                <td class="dash-date">
                    <span class="d-none d-lg-inline"><?= date('M d, Y · h:i A', strtotime($row['date_issued'])) ?></span>
                    <span class="d-lg-none">Issued <?= date('m/d/y', strtotime($row['date_issued'])) ?></span>
                </td>
                <td class="dash-person">
                    <?= htmlspecialchars(formatRequestedBy($row['requested_by'])) ?>
                    <?php if (!empty($row['plate_no'])): ?>
                        <small class="d-lg-none"> · <?= htmlspecialchars($row['plate_no']) ?></small>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars(formatPurpose($row['purpose'] ?? '')) ?></td>
                <td><?= htmlspecialchars(formatRoute($row['route_path'])) ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    <?php if ($recentResult->num_rows > 5): ?>
        <button class="dash-more d-lg-none" aria-expanded="false" type="button">Show More</button>
    <?php endif; ?>
    <?php else: ?>
        <?= gasSlipEmptyState(empty($recentResult) ? 'error' : 'recent') ?>
    <?php endif; ?>
</section>
