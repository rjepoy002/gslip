<?php

require_once __DIR__ . '/gas_slip_access.php';

// All three callers join the creator as u and evaluate current scope in their
// own record query. No permission flags come from the browser or list filters.
function printAccessColumnsSql(int $userId): string
{
    $scope = gasSlipPermissionSql('print_approval_scope', $userId);
    return "u.id AS user_id, gs.recommended_by, gs.approved_by,
            CASE WHEN $scope THEN $userId END AS authorized_print_approver";
}

function canAccessPrintGasSlip(array $slip, int $userId, string $role): bool
{
    if ($role === 'admin') {
        return true;
    }

    return (int)($slip['user_id'] ?? 0) === $userId
        || (int)($slip['recommended_by'] ?? 0) === $userId
        || (int)($slip['approved_by'] ?? 0) === $userId
        || (int)($slip['authorized_print_approver'] ?? 0) === $userId;
}
