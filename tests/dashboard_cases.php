<?php
// Runs only inside the disposable access harness.
(static function (mysqli $conn) {
    require_once __DIR__ . '/../includes/login_session.php';
    require_once __DIR__ . '/../includes/monitoring_access.php';
    $saved = $_SESSION;
    $conn->begin_transaction();
    try {
        $jan = new DateTimeImmutable('2026-01-15');
        verifyAccess(dashboardWindow(2026,6,$jan)[1]===['2026-01-01','2026-02-01']
            && dashboardWindow(2025,3,$jan)[1]===['2025-10-01','2026-01-01'], 'January clamp and historical December boundary');
        $conn->query("INSERT INTO system_settings VALUES ('monitoring_departments','[1]')");
        $conn->query("UPDATE gas_slips SET date_issued='2021-01-05', validity_until='2020-01-01' WHERE id IN (108,109,110)");
        $conn->query("UPDATE gas_slips SET status='printed', printed_at=NOW(), transaction_type='advance' WHERE id=108");
        $conn->query("INSERT INTO gas_slips (id,user_id,area_id,status,date_issued,requested_by) VALUES
            (611,21,2,'approved','2021-01-05','No lines'), (612,21,2,'rejected','2021-02-01','No lines'),
            (613,21,2,'cancelled','2021-02-01','No lines'),(614,21,2,'printed','2021-01-05','No lines')");
        $conn->query("INSERT INTO routes VALUES (11,'Alpha','Second'), (12,'Zulu','First')");
        $conn->query("INSERT INTO gas_slip_routes VALUES (1,614,11,2),(2,614,12,1),(3,614,11,3)");
        $conn->query("INSERT INTO fuel_items VALUES (2,'Filters','pc')");
        $conn->query("INSERT INTO fuel_requests (id,gas_slip_id,fuel_item_id,quantity) VALUES (4,108,2,99)");
        $conn->query("INSERT INTO department_approvers VALUES (4,1,10,0)");
        [$annualSql,$annualArgs] = [$rankSql,$rankArgs] = dashboardWindow(2021,0,$jan);
        foreach ([21,10,40,30,91,90,11] as $id) {
            $_SESSION = ['user_id'=>$id,'session_token'=>'fixture'];
            refreshWorkflowSession($conn,$conn->query("SELECT * FROM users WHERE id=$id")->fetch_assoc());
            include __DIR__.'/../includes/dashboard/user.php';
            include __DIR__.'/../includes/dashboard/counts.php';
            include __DIR__.'/../includes/dashboard/approved.php';
            $canCreateGasSlip = canUserCreateGasSlip($conn,$id);
            include __DIR__.'/../includes/sidebar_counts.php';
            $visible = array_intersect(permissionIds($conn,$id), [108,109,110,611,614]);
            verifyAccess($total===count($visible) && array_sum($monthlyData)===$total
                && array_sum($advanceData)===(int)in_array(108,$visible), "Completed visibility and withdrawal totals for $id");
            if ($id===21) {
                verifyAccess(canAccessMonitoring($conn,21) && $total===4 && $counts['pending']==4 && $counts['approved']==4,
                    'Monitoring requester retains own scope and Pending includes rejected');
                $_SESSION['show_printed']=2;
                include __DIR__.'/../includes/sidebar_counts.php';
                verifyAccess($counts['approved']==1, 'Saved printed filter matches printed_at including legacy nulls');
            }
            if ($id===40) verifyAccess($isRecommender && $counts['pending']==1,'Active delegate receives only assigned area queue');
            if ($id===10) verifyAccess($isApprover && $isRecommender && $total===4, 'Overlapping roles do not multiply records');
            if ($id===90) {
                foreach (['recent','routes','drivers','fuel_items','fuel','departments'] as $module) include __DIR__."/../includes/dashboard/$module.php";
                verifyAccess($recentResult->fetch_assoc()['route_path']==='Zulu → First → Second → Second'
                    && $topRouteResult->fetch_assoc()['total_slips']==1,'Sequence then ID origin and distinct route counts');
                $requesters = array_column($topDriverResult->fetch_all(MYSQLI_ASSOC),'total_slips','requester');
                verifyAccess($requesters['No lines']==2 && $requesters['Test']==3,'Requester ranks include fuel-free slips and ignore duplicate lines');
                $items = $topFuelItemResult->fetch_all(MYSQLI_ASSOC);
                verifyAccess($items[0]['unit']==='L' && $items[1]['unit']==='pc' && array_sum($dieselData)==3,'Line-count ranking preserves units and excludes filters from liters');
                verifyAccess(array_sum($deptTotals)===5,'Department distribution does not duplicate mapped rows');
            }
        }
        $conn->query("UPDATE recommender_delegations SET end_date=CURDATE()-INTERVAL 1 DAY");
        refreshWorkflowSession($conn,$conn->query('SELECT * FROM users WHERE id=40')->fetch_assoc());
        verifyAccess(!$_SESSION['is_recommender'] && !canUserAccessGasSlip($conn,40,101,'recommend'), 'Expired delegation removes panel and action authority');
    } finally {
        $conn->rollback();
        $_SESSION = $saved;
    }
})($conn);
