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
$role = $_SESSION['role'] ?? '';
$department = $_SESSION['department_id'] ?? 0;
$area = $_SESSION['area'];

$dashboardViewScope = gasSlipPermissionSql("view", $userId);
$isAdmin            = ($role === 'admin');
$isRecommender      = !empty($_SESSION['is_recommender']);
$isApprover         = !empty($_SESSION['is_approver']);
$isPrivateApprover  = !empty($_SESSION['is_private_approver']);

/* =========================================
   TOP 10 DRIVERS (Requested By)
========================================= */

if ($isPrivateApprover || $isAdmin) {

    $sqlTopDrivers = "
        SELECT
            gs.requested_by AS driver,
            COUNT(DISTINCT gs.id) AS total_slips,
            SUM(fr.quantity) AS total_fuel

        FROM fuel_requests fr

        INNER JOIN gas_slips gs
            ON gs.id = fr.gas_slip_id

        WHERE
            gs.status IN ('approved','printed') AND $dashboardViewScope
            AND YEAR(gs.date_issued) = ?

        GROUP BY gs.requested_by

        ORDER BY total_fuel DESC

        LIMIT 10
    ";

} else {

    $sqlTopDrivers = "
        SELECT
            gs.requested_by AS driver,
            COUNT(DISTINCT gs.id) AS total_slips,
            SUM(fr.quantity) AS total_fuel

        FROM fuel_requests fr

        INNER JOIN gas_slips gs
            ON gs.id = fr.gas_slip_id

        INNER JOIN users u
            ON u.id = gs.user_id

        WHERE
            -- u.department_id = $department
            gs.status IN ('approved','printed') AND $dashboardViewScope
            AND YEAR(gs.date_issued) = ?

        GROUP BY gs.requested_by

        ORDER BY total_fuel DESC

        LIMIT 10
    ";
}

$topDriverResult = $conn->execute_query($sqlTopDrivers, [$dashboardYear ?? (int)date('Y')]);
