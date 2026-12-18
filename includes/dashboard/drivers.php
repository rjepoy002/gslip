<?php
$topDriverResult = $conn->execute_query("
    SELECT gs.requested_by AS requester, COUNT(DISTINCT gs.id) AS total_slips
    FROM gas_slips gs $rankCreatorJoin
    WHERE $completedScope AND $rankSql
    GROUP BY gs.requested_by ORDER BY total_slips DESC, gs.requested_by LIMIT 10", $rankArgs);
