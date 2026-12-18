<?php
$recentResult = $conn->execute_query("
    SELECT recent.*, v.plate_no,
        CONCAT((SELECT first_route.origin FROM gas_slip_routes first_link
                JOIN routes first_route ON first_route.id=first_link.route_id
                WHERE first_link.gas_slip_id=recent.id ORDER BY first_link.sequence_no, first_link.id LIMIT 1),
               ' → ', (SELECT GROUP_CONCAT(r.destination ORDER BY link.sequence_no, link.id SEPARATOR ' → ')
                FROM gas_slip_routes link JOIN routes r ON r.id=link.route_id
                WHERE link.gas_slip_id=recent.id)) AS route_path
    FROM (SELECT gs.id, gs.gas_slip_id, gs.date_issued, gs.requested_by, gs.purpose,
                 gs.transaction_type, gs.status, gs.vehicle_id
          FROM gas_slips gs WHERE $completedScope
          ORDER BY gs.date_issued DESC, gs.id DESC LIMIT 10) recent
    LEFT JOIN vehicles v ON v.id=recent.vehicle_id
    ORDER BY recent.date_issued DESC, recent.id DESC");
