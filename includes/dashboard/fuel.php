<?php
$fuelResult = $conn->execute_query("
    SELECT MONTH(gs.date_issued) AS month_num,
        SUM(CASE WHEN fi.name='Diesel' THEN fr.quantity ELSE 0 END) AS diesel,
        SUM(CASE WHEN fi.name='Unleaded' THEN fr.quantity ELSE 0 END) AS unleaded
    FROM gas_slips gs JOIN users u ON u.id=gs.user_id
    JOIN fuel_requests fr ON fr.gas_slip_id=gs.id
    JOIN fuel_items fi ON fi.id=fr.fuel_item_id
    WHERE fi.name IN ('Diesel','Unleaded') AND $completedScope AND $annualSql
    GROUP BY MONTH(gs.date_issued)", $annualArgs);
$dieselData = $unleadedData = array_fill(0, 12, 0);
$hasFuelMonths = $fuelResult->num_rows > 0;
foreach ($fuelResult as $row) {
    $index = (int)$row['month_num'] - 1;
    $dieselData[$index] = (float)$row['diesel'];
    $unleadedData[$index] = (float)$row['unleaded'];
}
