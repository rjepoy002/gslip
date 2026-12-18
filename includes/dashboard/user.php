<?php
// One base slip per row. View uses EXISTS, including when multiple assignments match.
$userId = (int)$_SESSION['user_id'];
$isAdmin = $_SESSION['role'] === 'admin';
$isApprover = !empty($_SESSION['is_approver']);
$isPrivateApprover = !empty($_SESSION['is_private_approver']);
$isRecommender = !empty($_SESSION['is_recommender']);
$dashboardViewScope = gasSlipPermissionSql('view', $userId);
$completedScope = "gs.status IN ('approved','printed') AND $dashboardViewScope";
$totalScope = $completedScope;
$totalArgs = [];
if (!$isAdmin && !$isApprover && !$isRecommender) {
    $totalScope .= ' AND gs.user_id=?';
    $totalArgs[] = $userId;
} elseif (!$isAdmin && $isApprover && !$isPrivateApprover) {
    $totalScope .= ' AND EXISTS (SELECT 1 FROM users creator WHERE creator.id=gs.user_id AND creator.department_id=?)';
    $totalArgs[] = $_SESSION['department_id'];
}

$rankCreatorJoin = ($isAdmin || $isPrivateApprover) ? '' : 'JOIN users u ON u.id=gs.user_id';
