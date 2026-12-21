<?php
require_once __DIR__ . '/recommender_assignment.php';

// Completed recommendations belong to their persisted author, never a current assignment.
// Missing identities fail closed and are reported by tools/audit_approval_queue.php.
function gasSlipIndependentApprovalSql($userId)
{
    return '(gs.recommended_by IS NOT NULL AND gs.recommended_by > 0 AND gs.recommended_by <> ' . (int)$userId . ')';
}

/* SQL policies require only the outer gas_slips alias "gs". They can be used
 * in lists, counts and single-record checks without trusting session role flags.
 * Area eligibility never replaces a preparer's selected primary recommender. */
function gasSlipPermissionSql($permission, $userId)
{
    $id = (int) $userId;
    $assigned = assignedRecommenderAccessSql($id, 'policy_preparer');
    $privateApprover = "EXISTS (SELECT 1 FROM approval_global_settings policy_global WHERE policy_global.private_vehicle_approver_user_id = policy_actor.id)";
    $departmentApprover = "EXISTS (SELECT 1 FROM department_approvers policy_da
        WHERE policy_da.user_id = policy_actor.id AND policy_da.department_id = policy_preparer.department_id
          AND policy_actor.department_id = policy_da.department_id)";
    $operationalApprover = "($departmentApprover AND EXISTS (SELECT 1 FROM department_areas policy_scope
        WHERE policy_scope.department_id = policy_preparer.department_id AND policy_scope.area_id = policy_preparer.area_id))";
    $recommend = "(gs.status = 'pending' AND (
        (policy_vehicle.ownership <> 'private' AND $assigned)
        OR (policy_vehicle.ownership = 'private' AND $departmentApprover AND NOT $privateApprover)))";
    $independent = gasSlipIndependentApprovalSql($id);
    // Separate the actor's authority from the stage at which approval can occur.
    $approvalScope = "($independent AND (
        (policy_vehicle.ownership = 'private' AND $privateApprover
            AND EXISTS (SELECT 1 FROM department_approvers policy_private_da
                WHERE policy_private_da.user_id = policy_actor.id AND policy_private_da.department_id = policy_actor.department_id))
        OR (policy_vehicle.ownership = 'coop-owned' AND NOT $privateApprover AND $operationalApprover)))";
    $approve = "(gs.status = 'recommended' AND $approvalScope)";
    $area = recommenderAreaSql('policy_dr.department_id', 'policy_actor.id', 'gs.area_id', 'policy_actor.area_id');
    $currentRecommender = "EXISTS (SELECT 1 FROM department_recommenders policy_dr
        WHERE policy_dr.user_id = policy_actor.id AND policy_dr.department_id = policy_preparer.department_id
          AND policy_actor.department_id = policy_preparer.department_id
          AND ($area OR EXISTS (SELECT 1 FROM departments policy_department
              WHERE policy_department.id = policy_dr.department_id AND UPPER(TRIM(policy_department.name)) NOT IN ('ANOD','ASOD'))))";
    switch ($permission) {
        case 'recommend': $condition = $recommend; break;
        case 'approve': $condition = $approve; break;
        case 'print_approval_scope': $condition = "(gs.status IN ('approved','printed') AND $approvalScope)"; break;
        case 'reject': $condition = "($recommend OR $approve)"; break;
        case 'edit': $condition = "(gs.status = 'draft' AND gs.user_id = policy_actor.id)"; break;
        case 'view':
            $condition = "(policy_actor.role = 'admin' OR gs.user_id = policy_actor.id OR (gs.status <> 'draft' AND (
                gs.recommended_by = policy_actor.id OR gs.approved_by = policy_actor.id OR gs.rejected_by = policy_actor.id
                OR $recommend OR $approve
                OR (policy_vehicle.ownership = 'private' AND ($departmentApprover OR $privateApprover))
                OR (policy_vehicle.ownership <> 'private' AND $operationalApprover)
                OR (gs.status IN ('approved','printed') AND $currentRecommender))))";
            break;
        default: throw new InvalidArgumentException('Unknown gas slip permission.');
    }
    return "EXISTS (SELECT 1 FROM users policy_actor
        LEFT JOIN users policy_preparer ON policy_preparer.id = gs.user_id
        LEFT JOIN vehicles policy_vehicle ON policy_vehicle.id = gs.vehicle_id
        WHERE policy_actor.id = $id AND policy_actor.status = 'active' AND $condition)";
}

function canUserAccessGasSlip($conn, $userId, $gasSlipId, $permission = 'view')
{
    $scope = gasSlipPermissionSql($permission, $userId);
    $stmt = $conn->prepare("SELECT 1 FROM gas_slips gs WHERE gs.id = ? AND $scope");
    $stmt->bind_param('i', $gasSlipId);
    $stmt->execute();
    $authorized = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $authorized;
}

function recommenderPendingSlipSql($userId)
{
    $id = (int) $userId;
    $recommend = gasSlipPermissionSql('recommend', $id);
    $approve = gasSlipPermissionSql('approve', $id);
    // Creator visibility is independent of workflow authority. The shared view
    // policy also requires an existing, active database actor.
    $view = gasSlipPermissionSql('view', $id);
    return "((gs.status = 'pending' AND $recommend)
        OR (gs.status = 'recommended' AND $approve)
        OR (gs.status = 'rejected' AND gs.user_id = $id)
        OR (gs.user_id = $id AND gs.status IN ('pending','recommended') AND $view))";
}

// Completed-slip display scope only; workflow and print permissions are separate.
function recommenderApprovedSlipSql($userId)
{
    $id = (int) $userId;
    $view = gasSlipPermissionSql('view', $id);
    return "(gs.status IN ('approved','printed') AND $view
        AND (gs.recommended_by = $id OR gs.user_id = $id))";
}

// Only fetch the fields needed to refresh dashboard assignments and verify direct actions.
function currentGasSlipActor(mysqli $conn): ?array
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['session_token'])) return null;
    return $conn->execute_query("SELECT id, role, department_id, area_id FROM users
        WHERE id=? AND BINARY session_token=? AND status='active'",
        [(int)$_SESSION['user_id'], $_SESSION['session_token']])->fetch_assoc();
}

// Manila calendar date. Advance validity_until is a declared claim date.
function gasSlipDateEligibleSql(): string
{
    return "(gs.transaction_type = 'advance' OR (gs.transaction_type = 'normal'
        AND gs.validity_until >= DATE(UTC_TIMESTAMP() + INTERVAL 8 HOUR)))";
}

// Base list scopes operate on gs alone. Keep the existing list branch order.
function pendingListSql(int $id, bool $recommender, bool $approver, bool $private): string
{
    if ($recommender) return recommenderPendingSlipSql($id);
    if (!$approver) return "gs.user_id = $id AND gs.status IN ('pending','recommended','rejected')";
    $approve = gasSlipPermissionSql('approve', $id);
    if ($private) return "$approve AND EXISTS (SELECT 1 FROM vehicles pv
        WHERE pv.id=gs.vehicle_id AND pv.ownership='private')";
    $recommend = gasSlipPermissionSql('recommend', $id);
    return "EXISTS (SELECT 1 FROM vehicles pv WHERE pv.id=gs.vehicle_id AND
        ((pv.ownership='private' AND $recommend) OR (pv.ownership='coop-owned' AND $approve)))";
}

// Includes saved filters on an ordinary sidebar visit. URL group filters belong to the list only.
function approvedListSql(int $id, bool $recommender, bool $approver, array $session): array
{
    $scope = gasSlipPermissionSql('view', $id) . " AND gs.status IN ('approved','printed')";
    if ($recommender) {
        $scope = recommenderApprovedSlipSql($id);
    } elseif ($approver) {
        $scope .= " AND EXISTS (SELECT 1 FROM vehicles av
            WHERE av.id=gs.vehicle_id AND (
              (av.ownership='private' AND (gs.recommended_by=$id OR gs.approved_by=$id OR EXISTS
                (SELECT 1 FROM approval_global_settings ag WHERE ag.private_vehicle_approver_user_id=$id)))
              OR (av.ownership='coop-owned' AND EXISTS (
                SELECT 1 FROM users creator JOIN department_areas da ON da.area_id=creator.area_id
                JOIN users actor ON actor.department_id=da.department_id
                WHERE creator.id=gs.user_id AND actor.id=$id))))";
    } else {
        $scope .= " AND gs.user_id=$id";
    }
    $print = $session['show_printed'] ?? 1;
    if ($print === 2) $scope .= ' AND gs.printed_at IS NOT NULL';
    elseif (!$print) $scope .= ' AND gs.printed_at IS NULL';
    $args = [];
    foreach (['date_from'=>'>=', 'date_to'=>'<='] as $key=>$op) {
        if (!empty($session[$key])) {
            $scope .= " AND DATE(gs.approved_at) $op ?";
            $args[] = $session[$key];
        }
    }
    $term = trim($session['approved_slips_search'] ?? '');
    if ($term !== '') {
        $scope .= " AND (gs.gas_slip_id LIKE ? OR gs.requested_by LIKE ? OR gs.purpose LIKE ?
            OR EXISTS (SELECT 1 FROM gas_slip_routes sr JOIN routes r ON r.id=sr.route_id
                WHERE sr.gas_slip_id=gs.id AND (r.origin LIKE ? OR r.destination LIKE ?)))";
        array_push($args, ...array_fill(0, 5, "%$term%"));
    }
    return [$scope, $args];
}
