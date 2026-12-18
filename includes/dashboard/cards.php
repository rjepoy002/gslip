<?php
$personal = !$isAdmin && !$isApprover && !$isRecommender;
$department_name ??= '';
$area_name ??= '';
$dashboardScope = in_array($department_name, ['ASOD', 'ANOD'], true) ? $area_name : $department_name;
$summaryTotal = isset($dashboardErrors['counts']) ? null : (($isApprover || $isAdmin) ? $area_total : $total);
$pendingTotal = isset($counts['pending']) && (!$personal || isset($counts['recommended']))
    ? $counts['pending'] + ($personal ? $counts['recommended'] : 0) : null;
?>
<section class="dash-totals" aria-label="Gas slip summary">
    <div class="dash-box dash-total">
        <i class="bi bi-files" aria-hidden="true"></i>
        <div>Total Gas Slips
            <strong><?= $summaryTotal === null ? 'Unavailable' : number_format($summaryTotal) ?></strong>
            <?php if ($isRecommender): ?><small><?= htmlspecialchars($dashboardScope) ?></small><?php endif; ?>
        </div>
        <?php if (!$isApprover && !empty($canCreateGasSlip) && isset($counts['draft'])): ?>
            <a href="draft_gas_slips.php">Drafts (<?= number_format($counts['draft']) ?>)</a>
        <?php endif; ?>
    </div>
    <a class="dash-box dash-pending" href="pending_gas_slips.php">
        <i class="bi bi-clock" aria-hidden="true"></i>
        <div>Pending<strong><?= $pendingTotal === null ? 'Unavailable' : number_format($pendingTotal) ?></strong></div>
    </a>
    <a class="dash-box dash-approved" href="approved_slips.php">
        <i class="bi bi-check-circle" aria-hidden="true"></i>
        <div>Approved<strong><?= isset($counts['approved']) ? number_format($counts['approved']) : 'Unavailable' ?></strong></div>
    </a>
</section>
