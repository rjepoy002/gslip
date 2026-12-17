<?php
$printStatus = [0=>'unprinted', 1=>'all', 2=>'printed'][(int)($_SESSION['show_printed'] ?? 1)] ?? 'all';
$filterChips = [];
if (($search ?? '') !== '') $filterChips['search'] = 'Search: ' . $search;
if ($printStatus !== 'all') $filterChips['status'] = ucfirst($printStatus);
if (!empty($hasDates)) {
    $filterChips['dates'] = 'Approved ' . ($dateFrom && $dateTo ? "$dateFrom – $dateTo" : ($dateFrom ? "from $dateFrom" : "through $dateTo"));
}
?>
<div class="bulk-actions bulk-print-actions">
    <button class="btn btn-primary btn-sm text-nowrap" id="printSelected"
        <?= isset($result) && !$result->num_rows ? 'hidden disabled' : '' ?>>
        <i class="bi bi-printer"></i> Print Selected
    </button>
    <button type="button" class="btn btn-sm ms-auto approved-filter-toggle <?= $filterChips ? 'btn-primary' : 'btn-outline-primary' ?>"
        data-bs-toggle="modal" data-bs-target="#filterModal" title="Filter Gas Slips" aria-label="Filter Gas Slips">
        <i class="bi bi-funnel" aria-hidden="true"></i><span class="d-none d-lg-inline">Filters</span>
        <?php if ($filterChips): ?><span class="badge rounded-pill bg-white text-primary"><?= count($filterChips) ?></span><?php endif; ?>
    </button>
</div>
