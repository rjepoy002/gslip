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
$isAdmin        = ($role === 'admin');
$isRecommender  = !empty($_SESSION['is_recommender']);
$isApprover     = !empty($_SESSION['is_approver']);
$isPrivateApprover     = !empty($_SESSION['is_private_approver']);

// Printed slips remain part of approved graph totals for Admins and approvers.
$graphStatusScope = ($isAdmin || $isApprover)
    ? "gs.status IN ('approved', 'printed')"
    : "gs.status = 'approved'";



// ===== Monthly Approved Gas Slips (Selected Year) =====
$monthly = array_fill(1, 12, 0);
    if(!$isRecommender && !$isApprover && !$isAdmin){
        $sql = "
            SELECT 
                MONTH(date_issued) AS month_num,
                COUNT(*) AS total
            FROM gas_slips
            WHERE 
                user_id = $userId
                AND status IN ('approved', 'printed')
                AND YEAR(date_issued) = ?
            GROUP BY MONTH(date_issued)
            ORDER BY month_num;
        ";
    }elseif($isRecommender){
        
        if($isAdmin){
            $sql = "
            SELECT 
                MONTH(gs.date_issued) AS month_num,
                COUNT(*) AS total
            FROM gas_slips gs
            LEFT JOIN users u ON u.id = gs.user_id
            WHERE  
                $graphStatusScope AND $dashboardViewScope
                AND YEAR(gs.date_issued) = ?
            GROUP BY MONTH(gs.date_issued)
            ORDER BY month_num;
            ";
        }else{
            $sql = "
                SELECT 
                    MONTH(gs.date_issued) AS month_num,
                    COUNT(*) AS total
                FROM gas_slips gs
                LEFT JOIN users u ON u.id = gs.user_id
                WHERE 
                    $dashboardViewScope
                    AND $graphStatusScope
                    AND YEAR(gs.date_issued) = ?
                GROUP BY MONTH(gs.date_issued)
                ORDER BY month_num;
            ";
        }

        
    }elseif($isApprover || $isAdmin){

        // For approvers, we want to count approved slips for all users in their area, regardless of department
        if($isPrivateApprover || $isAdmin){
            $sql = "
                SELECT 
                    MONTH(gs.date_issued) AS month_num,
                    COUNT(*) AS total
                FROM gas_slips gs
                LEFT JOIN users u ON u.id = gs.user_id
                WHERE  
                    $graphStatusScope AND $dashboardViewScope
                    AND YEAR(gs.date_issued) = ?
                GROUP BY MONTH(gs.date_issued)
                ORDER BY month_num;
            ";
        }else{
            $sql = "
                SELECT 
                    MONTH(gs.date_issued) AS month_num,
                    COUNT(*) AS total
                FROM gas_slips gs
                LEFT JOIN users u ON u.id = gs.user_id
                WHERE 
                    u.department_id = $department
                    AND $graphStatusScope AND $dashboardViewScope
                    AND YEAR(gs.date_issued) = ?
                GROUP BY MONTH(gs.date_issued)
                ORDER BY month_num;
            ";
        }

    } 

$result = $conn->execute_query($sql, [$dashboardYear ?? (int)date('Y')]);

$hasApprovedMonths = $result && $result->num_rows > 0;
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $monthly[(int)$row['month_num']] = (int)$row['total'];
    }
}

$monthlyData = array_values($monthly);

?>
