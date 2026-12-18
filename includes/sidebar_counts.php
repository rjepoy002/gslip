<?php
$counts = [];
try {
    $pendingSql = pendingListSql($userId, $isRecommender, $isApprover, $isPrivateApprover);
    [$approvedSql, $sidebarArgs] = approvedListSql($userId, $isRecommender, $isApprover, $_SESSION);
    $badgeFields = [
        "COUNT(CASE WHEN $pendingSql THEN 1 END) AS pending",
        "COUNT(CASE WHEN $approvedSql THEN 1 END) AS approved",
    ];
    if ($canCreateGasSlip) {
        $badgeFields[] = "COUNT(CASE WHEN gs.user_id=? AND gs.status='draft' AND gs.printed_at IS NULL THEN 1 END) AS draft";
        $sidebarArgs[] = $userId;
    }
    if ($isRecommender || ($isApprover && !$isPrivateApprover)) {
        $sidebarView = gasSlipPermissionSql('view', $userId);
        $badgeFields[] = "COUNT(CASE WHEN gs.recommended_by=? AND gs.status='recommended' AND $sidebarView THEN 1 END) AS recommended";
        $sidebarArgs[] = $userId;
    }
    $counts = $conn->execute_query('SELECT ' . implode(', ', $badgeFields) . ' FROM gas_slips gs', $sidebarArgs)->fetch_assoc();
} catch (mysqli_sql_exception $error) {
    error_log('Sidebar count lookup failed (' . $error->getCode() . ')');
}
