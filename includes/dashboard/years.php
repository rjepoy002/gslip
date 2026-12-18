<?php
require_once __DIR__ . '/../gas_slip_access.php';

function dashboardAvailableYears(mysqli $conn, int $userId): array
{
    $scope = gasSlipPermissionSql('view', $userId);
    $result = $conn->execute_query("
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

// Month numbers are inclusive, SQL boundaries half-open in local issuance time.
function dashboardWindow(int $year, int $period, DateTimeImmutable $today): array
{
    $end = $period && $year === (int)$today->format('Y') ? (int)$today->format('n') : 12;
    $start = $period ? max(1, $end - $period + 1) : 1;
    $from = sprintf('%04d-%02d-01', $year, $start);
    $until = (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $end)))->modify('+1 month');
    return ['gs.date_issued >= ? AND gs.date_issued < ?', [$from, $until->format('Y-m-d')]];
}
