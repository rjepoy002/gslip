<?php
$topVehicleResult = $conn->execute_query("
    SELECT v.plate_no, SUM(fr.quantity) AS total_fuel
    FROM gas_slips gs $rankCreatorJoin
    JOIN vehicles v ON v.id=gs.vehicle_id
    JOIN fuel_requests fr ON fr.gas_slip_id=gs.id
    JOIN fuel_items fi ON fi.id=fr.fuel_item_id
    WHERE $completedScope AND $rankSql AND fi.name IN ('Diesel','Unleaded')
    GROUP BY v.id, v.plate_no ORDER BY total_fuel DESC, v.plate_no, v.id LIMIT 10", $rankArgs);
$topVehicleLabels = $topVehicleData = [];
foreach ($topVehicleResult as $row) {
    $topVehicleLabels[] = $row['plate_no'];
    $topVehicleData[] = (float)$row['total_fuel'];
}
