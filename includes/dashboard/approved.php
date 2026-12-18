<?php
// Retain the original analytics scope for overlapping recommender/approver assignments.
$analyticsScope = $totalScope;
$analyticsArgs = $totalArgs;
if ($isRecommender) {
    $analyticsScope = $completedScope;
    $analyticsArgs = [];
}
$result = $conn->execute_query("
    SELECT MONTH(gs.date_issued) AS month_num, COUNT(*) AS slips,
           SUM(gs.transaction_type='advance') AS advances
    FROM gas_slips gs WHERE $analyticsScope AND $annualSql
    GROUP BY MONTH(gs.date_issued)", [...$analyticsArgs, ...$annualArgs]);
$monthlyData = $advanceData = array_fill(0, 12, 0);
$hasApprovedMonths = $result->num_rows > 0;
foreach ($result as $row) {
    $index = (int)$row['month_num'] - 1;
    $monthlyData[$index] = (int)$row['slips'];
    $advanceData[$index] = (int)$row['advances'];
}
