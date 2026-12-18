<?php
$topFuelItemResult = $conn->execute_query("
    SELECT fi.name, fi.unit, COUNT(fr.id) AS total_requests, SUM(fr.quantity) AS total_quantity
    FROM gas_slips gs $rankCreatorJoin
    JOIN fuel_requests fr ON fr.gas_slip_id=gs.id
    JOIN fuel_items fi ON fi.id=fr.fuel_item_id
    WHERE $completedScope AND $rankSql
    GROUP BY fi.id, fi.name, fi.unit ORDER BY total_requests DESC, fi.name, fi.id LIMIT 10", $rankArgs);
