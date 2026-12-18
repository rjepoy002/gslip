<?php
require_once __DIR__ . '/../gas_slip_access.php';

function dashboardAvailableYears(mysqli $conn, int $userId): array
{
    $scope = gasSlipPermissionSql('view', $userId);
    $result = $conn->query("
        SELECT DISTINCT YEAR(gs.date_issued) AS issued_year
        FROM gas_slips gs
        WHERE YEAR(gs.date_issued) > 0 AND $scope
        ORDER BY issued_year DESC
    ");
    if (!$result) {
        throw new mysqli_sql_exception('Dashboard year lookup failed', $conn->errno);
    }
    return array_map('intval', array_column($result->fetch_all(MYSQLI_ASSOC), 'issued_year'));
}

function dashboardSelectedYear(array $years, $requested): ?int
{
    $year = is_string($requested) && preg_match('/^[0-9]{4}$/D', $requested) ? (int)$requested : null;
    return in_array($year, $years, true) ? $year : ($years[0] ?? null);
}
