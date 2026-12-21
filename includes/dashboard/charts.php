<?php
require_once __DIR__ . '/../display_format.php';
$showFuel = $isAdmin || $isApprover;
$showDepartments = $isPrivateApprover || $isAdmin;
$dashboardPlot = static function ($id, $title, $hasData, $error, $empty, $subtitle = '') {
    $departmentPlot = $id === 'departmentPieChart';
    ?>
    <article class="dash-box dash-plot" data-plot="<?= $id ?>">
        <?php if ($departmentPlot): ?>
            <div class="dash-section-head">
                <div class="dash-heading">
                    <i class="dash-title-icon bi bi-diagram-3" aria-hidden="true"></i>
                    <div><h2><?= htmlspecialchars($title) ?></h2><small><?= htmlspecialchars($subtitle) ?></small></div>
                </div>
            </div>
            <div class="dash-body" id="departments-body">
        <?php else: ?>
            <div class="dash-heading dash-chart-heading">
                <i class="dash-title-icon bi <?= $id === 'fuelBarChart' ? 'bi-fuel-pump' : 'bi-bar-chart-line' ?>" aria-hidden="true"></i>
                <div>
                    <h3><?= htmlspecialchars($title) ?></h3>
                    <small><?= htmlspecialchars($subtitle) ?></small>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($error || !$hasData): ?>
            <p class="dash-empty"><i class="bi bi-<?= $error ? 'exclamation-circle' : 'bar-chart' ?>"></i>
                <?= $error ? 'Could not load chart data.' : $empty ?></p>
        <?php else: ?>
            <div class="dash-canvas"><canvas id="<?= $id ?>" role="img" aria-label="<?= htmlspecialchars($title) ?>"></canvas></div>
        <?php endif; ?>
        <?php if ($departmentPlot): ?></div><?php endif; ?>
    </article>
    <?php
};
?>
<section class="dash-analytics" aria-labelledby="analytics-title">
    <div class="dash-section-head">
        <div class="dash-controls">
            <div class="dash-heading">
                <i class="dash-title-icon bi bi-graph-up-arrow" aria-hidden="true"></i>
                <h2 id="analytics-title">Monthly Analytics</h2>
            </div>
            <?php if (count($dashboardYears) > 1): ?>
                <form method="get" action="dashboard.php#analytics-title">
                    <label for="dash-year" class="visually-hidden">Analytics year</label>
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    <select id="dash-year" name="year">
                        <?php foreach ($dashboardYears as $y): ?>
                            <option <?= $y === $dashboardYear ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit">Apply</button></noscript>
                </form>
                <?php elseif ($dashboardYear !== null): ?>
                <div class="dash-year-label">
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    <span class="visually-hidden">Analytics year</span> <?= $dashboardYear ?>
                </div>
                <?php endif; ?>

        <?php if ($dashboardYear !== null): ?>
        <select id="dash-period" aria-label="Reporting period">
            <option value="0">Full Year</option>
            <option value="6">Last 6 Months</option>
            <option value="3">Last 3 Months</option>
        </select>
        <?php endif; ?>
        </div>
        <?php if ($dashboardYear !== null): ?><small id="dash-range" aria-live="polite"></small><?php endif; ?>
    </div>
    <div class="dash-body" id="analytics-body">
    <?php if ($dashboardYear === null): ?>
        <p class="dash-box dash-empty"><?= isset($dashboardErrors['approved']) ? 'Could not load analytics years.' : 'No authorized gas slips available.' ?></p>
    <?php else: ?>
    <?php if ($showFuel): ?>
        <div class="dash-tabs dash-switch" role="group" aria-label="Monthly chart">
            <button type="button" aria-pressed="true" data-chart="approvedLineChart">Gas Slips</button>
            <button type="button" aria-pressed="false" data-chart="fuelBarChart">Fuel Allocation</button>
        </div>
    <?php endif; ?>
    <div class="dash-plots">
        <?php
        $dashboardPlot('approvedLineChart', 'Monthly Gas Slips', !empty($hasApprovedMonths),
            isset($dashboardErrors['approved']), 'No approved or printed slips this year.', 'Approved & Printed · By Issue Month');
        if ($showFuel) {
            $dashboardPlot('fuelBarChart', 'Monthly Fuel Allocation', !empty($hasFuelMonths),
                isset($dashboardErrors['fuel']), 'No fuel allocations this year.', 'Diesel & Unleaded · Approved & Printed · By Issue Month');
        }
        ?>
    </div>
    <?php endif; ?>
    </div>
</section>
<section class="dash-box dash-mix" aria-labelledby="mix-title">
    <div class="dash-section-head">
        <div class="dash-heading">
            <i class="dash-title-icon bi bi-layers" aria-hidden="true"></i>
            <h2 id="mix-title">Withdrawal Types</h2>
        </div>
    </div>
    <div class="dash-body" id="mix-body">
    <?php if (isset($dashboardErrors['approved'])): ?>
        <p class="dash-empty">Could not load withdrawal types.</p>
    <?php else: ?>
        <div class="mix-values" aria-live="polite">
            <span>Normal Withdrawal <b id="mix-normal"></b></span>
            <span>Advance Withdrawal <b id="mix-advance"></b></span>
            <span>Total <b id="mix-total"></b></span>
        </div>
        <div class="mix-track" aria-hidden="true"><div></div></div>
    <?php endif; ?>
    </div>
</section>
<?php if ($showDepartments || $isRecommender || $isApprover): ?>
<div class="dash-plots">
    <?php
    if ($isAdmin || $isApprover || $isRecommender) include __DIR__ . '/insights.php';
    if ($showDepartments) {
        $dashboardPlot('departmentPieChart', 'Department Gas Slip Distribution', !empty($deptTotals) && array_sum($deptTotals),
            isset($dashboardErrors['departments']), 'No department activity found.', 'Approved & Printed · All Time');
    }
    ?>
</div>
<?php endif; ?>

<section class="dash-box dash-recent" aria-labelledby="recent-title">
    <div class="dash-section-head">
        <div class="dash-heading">
            <i class="dash-title-icon bi bi-clock-history" aria-hidden="true"></i>
            <h2 id="recent-title">Recent Gas Slips <small>Approved &amp; Printed</small></h2>
        </div>
    </div>
    <div class="dash-body" id="recent-body">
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
    </div>
</section>
