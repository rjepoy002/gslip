<?php
$topRouteResult = $conn->execute_query("
    SELECT r.origin, r.destination, COUNT(DISTINCT gs.id) AS total_slips
    FROM gas_slips gs $rankCreatorJoin
    JOIN gas_slip_routes link ON link.gas_slip_id=gs.id
    JOIN routes r ON r.id=link.route_id
    WHERE $completedScope AND $rankSql
    GROUP BY r.id, r.origin, r.destination ORDER BY total_slips DESC, r.origin, r.destination, r.id LIMIT 10", $rankArgs);
