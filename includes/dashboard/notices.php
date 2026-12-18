<?php
$secondaryDelegation = $conn->execute_query("
    SELECT rd.start_date, rd.end_date,
        CONCAT(p.first_name, ' ', IF(COALESCE(p.middle_name,'')='', '', CONCAT(LEFT(p.middle_name,1), '. ')), p.last_name) AS primary_name
    FROM recommender_delegations rd
    JOIN users p ON p.id=rd.primary_recommender_id
    JOIN department_recommenders dr ON dr.department_id=rd.department_id AND dr.user_id=p.id
    WHERE rd.secondary_recommender_id=? AND rd.department_id=? AND p.area_id=?
        AND p.status='active' AND rd.status='active' AND CURDATE() BETWEEN rd.start_date AND rd.end_date
    ORDER BY rd.id DESC LIMIT 1", [$userId, $department, $area])->fetch_assoc();

$secondaryApprover = $conn->execute_query("
    SELECT d.name AS department_name, p.designation AS primary_designation,
        CONCAT(p.first_name, ' ', IF(COALESCE(p.middle_name,'')='', '', CONCAT(LEFT(p.middle_name,1), '. ')), p.last_name) AS primary_name
    FROM department_approvers da
    JOIN departments d ON d.id=da.department_id
    JOIN department_approvers primary_da ON primary_da.department_id=da.department_id AND primary_da.is_primary=1
    JOIN users p ON p.id=primary_da.user_id
    WHERE da.user_id=? AND da.is_primary=0 AND d.status='active'
    ORDER BY da.id DESC LIMIT 1", [$userId])->fetch_assoc();

if ($isRecommender) {
    $recommenderOnlyApproval = $conn->execute_query("
        SELECT 1 FROM department_approval_settings
        WHERE department_id=? AND area_id=? AND recommender_only=1 LIMIT 1",
        [$department, $area])->num_rows > 0;
}
