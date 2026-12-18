<?php
require_once __DIR__ . "/../gas_slip_access.php";
$conn = getDBConnection();
// 🔐 AUTH GUARD
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['session_token']) ||
    !isset($_SESSION['role']) ||
    !isset($_SESSION['department_id']) ||
    !isset($_SESSION['area'])
) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$role     = $_SESSION['role'] ?? '';
$department = $_SESSION['department_id'];
$area = $_SESSION['area'];

$isAdmin        = ($role === 'admin');
$isRecommender  = !empty($_SESSION['is_recommender']);
$isApprover     = !empty($_SESSION['is_approver']);
$isPrivateApprover     = !empty($_SESSION['is_private_approver']);
$listScope = pendingListSql($userId, $isRecommender, $isApprover, $isPrivateApprover);
$listArgs = [];

$conn->begin_transaction();
$totalRecords = (int)$conn->execute_query("SELECT COUNT(*) FROM gas_slips gs WHERE $listScope", $listArgs)->fetch_row()[0];
$result = $conn->execute_query("
    SELECT gs.id AS gs_id, gs.gas_slip_id, gs.date_issued, gs.requested_by,
           gs.purpose, gs.transaction_type, gs.status, gs.validity_until, gs.printed_at,
           gs.approved_at, v.ownership, v.plate_no, v.brand, v.model,
           CONCAT(MIN(r.origin), ' → ', GROUP_CONCAT(r.destination ORDER BY gsr.id SEPARATOR ' → ')) AS route_path
    FROM gas_slips gs
    LEFT JOIN vehicles v ON v.id = gs.vehicle_id
    LEFT JOIN gas_slip_routes gsr ON gsr.gas_slip_id = gs.id
    LEFT JOIN routes r ON r.id = gsr.route_id
    WHERE $listScope
    GROUP BY gs.id ORDER BY gs.date_issued DESC, gs.id DESC LIMIT ?, ?
", [...$listArgs, $offset, $recordsPerPage]);
$totalPages = max(1, ceil($totalRecords / $recordsPerPage));
?>
