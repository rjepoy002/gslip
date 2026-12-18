<?php
$deptLabels = $deptTotals = [];
$distribution = $conn->execute_query("
    SELECT CASE WHEN d.name='ASOD' THEN CONCAT('S-',a.area_name)
                WHEN d.name='ANOD' THEN CONCAT('N-',a.area_name)
                ELSE d.name END AS label, COUNT(DISTINCT gs.id) AS slips
    FROM departments d
    LEFT JOIN department_areas da ON da.department_id=d.id AND d.name IN ('ASOD','ANOD')
    LEFT JOIN areas a ON a.id=da.area_id
    LEFT JOIN users u ON u.department_id=d.id
    LEFT JOIN gas_slips gs ON gs.user_id=u.id AND (d.name NOT IN ('ASOD','ANOD') OR gs.area_id=a.id)
        AND $completedScope
    GROUP BY d.id, label ORDER BY d.id, label");
foreach ($distribution as $row) {
    $deptLabels[] = $row['label'];
    $deptTotals[] = (int)$row['slips'];
}
