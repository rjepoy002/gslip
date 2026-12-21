<?php
session_start();
require_once 'includes/config.php';
require_once __DIR__ . '/includes/gas_slip_access.php';
require_once __DIR__ . '/includes/login_session.php';
require_once __DIR__ . '/includes/dashboard/years.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Cache-Control: private, no-store');
$rankRequest = ($_GET['panel'] ?? '') === 'insights';
try {
    $conn = getDBConnection();
    $actor = currentGasSlipActor($conn);
    if (!$actor || !isset($actor['department_id'], $actor['area_id'])) {
        rememberClearSessionIdentity();
        if ($rankRequest) {
            http_response_code(401);
            exit('Session expired. Sign in again.');
        }
        $_SESSION['dashboard_expired'] = true;
        header('Location: index.php');
        exit;
    }
    refreshWorkflowSession($conn, $actor);
    unset($actor);
} catch (mysqli_sql_exception $error) {
    http_response_code(503);
    exit('Could not verify your session. Please retry.');
}

$department = (int)$_SESSION['department_id'];
$area = (int)$_SESSION['area'];
require __DIR__ . '/includes/dashboard/user.php';
$showInsights = $isAdmin || $isApprover || $isRecommender;
if ($rankRequest && !$showInsights) {
    http_response_code(403);
    exit('Usage insights are unavailable for this account.');
}
$dashboardErrors = [];
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
try {
    $dashboardYears = dashboardAvailableYears($conn, $userId);
} catch (mysqli_sql_exception $exception) {
    $dashboardYears = [];
    $dashboardErrors = array_fill_keys(['approved', 'fuel', 'vehicles', 'routes', 'fuel_items', 'drivers'], true);
    error_log("Dashboard year lookup failed (" . $exception->getCode() . ")");
}
$dashboardYear = dashboardSelectedYear($dashboardYears, $_GET['year'] ?? null);
$period = in_array($_GET['period'] ?? '', ['3','6'], true) ? (int)$_GET['period'] : 0;
$allTime = ($_GET['ranking'] ?? '') === 'all';
$modules = $rankRequest ? [] : ['counts', 'recent'];
if ($dashboardYear !== null) {
    [$annualSql, $annualArgs] = dashboardWindow($dashboardYear, 0, $today);
    if (!$rankRequest) {
        $modules[] = 'approved';
        if ($isApprover || $isAdmin) $modules[] = 'fuel';
    }
    if ($showInsights) {
        [$rankSql, $rankArgs] = $allTime ? ['1=1', []] : dashboardWindow($dashboardYear, $period, $today);
        array_push($modules, 'vehicles', 'routes', 'fuel_items', 'drivers');
    }
}
if (!$rankRequest && ($isAdmin || $isPrivateApprover)) $modules[] = 'departments';
foreach ($modules as $module) {
    try {
        require __DIR__ . "/includes/dashboard/$module.php";
    } catch (mysqli_sql_exception $exception) {
        $dashboardErrors[$module] = true;
        error_log("Dashboard $module query failed (" . $exception->getCode() . ")");
    }
}
if ($rankRequest) {
    if (!$allTime && isset($_GET['year']) && (string)$dashboardYear !== $_GET['year'] && !$dashboardErrors) {
        http_response_code(409);
        exit('Analytics years changed. Refresh the dashboard.');
    }
    require_once __DIR__ . '/includes/display_format.php';
    require __DIR__ . '/includes/dashboard/insights.php';
    exit;
}

/* =========================================================
   ASSIGNMENT NOTICES
========================================================= */

$secondaryDelegation = $secondaryApprover = $recommenderOnlyApproval = null;
try {
    require __DIR__ . '/includes/dashboard/notices.php';
} catch (mysqli_sql_exception $error) {
    $dashboardErrors['notices'] = true;
    error_log('Dashboard notice lookup failed (' . $error->getCode() . ')');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/css/dashboard.css') ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
    <script src="assets/js/chart.js/chart.min.js"></script>
</head>
<body>

<?php
ob_start();
try {
    include 'includes/sidebar.php';
    ob_end_flush();
} catch (mysqli_sql_exception $error) {
    ob_end_clean();
    error_log('Dashboard navigation unavailable (' . $error->getCode() . ')');
    exit('<p role="alert">Could not load dashboard navigation. Please reload the page.</p></body></html>');
}
?>

<div class="app-content dashboard-content">

    <main class="main-content dash" id="dashboard" data-preference-scope="<?= hash('sha256', 'gslip.dashboard.' . (int)$userId) ?>">
            <header class="dash-header">
                <i class="dash-title-icon bi bi-speedometer2 d-none d-lg-grid" aria-hidden="true"></i>
                <div><h1>Dashboard</h1><p>Gas slip activity and fuel allocation</p></div>
            </header>

            <?php
            $assignmentCount = count(array_filter([$secondaryDelegation, $secondaryApprover, $recommenderOnlyApproval]));
            $assignmentError = isset($dashboardErrors['notices']);
            ?>
            <?php if ($assignmentCount || $assignmentError): ?>
            <div class="dash-assignments">
                <?php if ($assignmentError): ?>
                <div class="assignment-row assignment-warning" role="alert">
                    <i class="assignment-icon fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>
                        <h2>Assignment information incomplete</h2>
                        <p>Some assignments could not be loaded. Refresh the dashboard to try again.</p>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($assignmentCount): ?>
                <section class="assignment-panel" aria-label="Approval &amp; Assignments">
                    <?php if ($assignmentCount > 1): ?>
                    <h2><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Approval &amp; Assignments</h2>
                    <?php endif; ?>

                    <?php if ($secondaryDelegation): ?>
                    <div class="assignment-row">
                        <i class="assignment-icon fa-solid fa-user-check" aria-hidden="true"></i>
                        <div>
                            <strong class="assignment-title">Secondary Recommender</strong>
                            <div class="assignment-meta">
                                <span>Delegated by: <b><?= htmlspecialchars(strtoupper($secondaryDelegation['primary_name'])) ?></b></span>
                                <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> Delegation period:
                                    <b><?= date('F j, Y', strtotime($secondaryDelegation['start_date'])) ?> –
                                    <?= date('F j, Y', strtotime($secondaryDelegation['end_date'])) ?></b></span>
                            </div>
                            <p>Recommend eligible gas slips within your assigned department and area during this period.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($secondaryApprover): ?>
                    <div class="assignment-row">
                        <i class="assignment-icon fa-solid fa-user-shield" aria-hidden="true"></i>
                        <div>
                            <strong class="assignment-title">Secondary Approver</strong>
                            <div class="assignment-meta">
                                <span>Alternate approver for <b><?= htmlspecialchars($secondaryApprover['department_name']) ?></b>.</span>
                                <span>Primary approver: <b><?= htmlspecialchars(strtoupper($secondaryApprover['primary_name'])) ?></b><?php if (!empty($secondaryApprover['primary_designation'])): ?>
                                    · <?= htmlspecialchars($secondaryApprover['primary_designation']) ?><?php endif; ?></span>
                            </div>
                            <p>Approve eligible gas slips when the primary approver is unavailable.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($recommenderOnlyApproval): ?>
                    <div class="assignment-row">
                        <i class="assignment-icon bi bi-shield-check" aria-hidden="true"></i>
                        <div>
                            <strong class="assignment-title">Final Approval by Recommender</strong>
                            <p><b>Your recommendation is final</b> for eligible non-private gas slips in areas where this setting is enabled.</p>
                            <p class="assignment-meta">Review carefully before submitting. Private vehicle slips still require separate approval.</p>
                        </div>
                    </div>
                    <?php endif; ?>
                </section>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php include 'includes/dashboard/cards.php'; ?>
            <?php include 'includes/dashboard/charts.php'; ?>


    </main>

</div>

<?php include 'includes/gas_slip_details_modal.php'; ?>

<script>
window.egslipPushPromptOnLogin = true;
</script>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js?v=<?= filemtime(__DIR__ . '/assets/js/app-ui.js') ?>"></script>
<script src="assets/js/gas-slip.js"></script>


<?php if (!empty($_SESSION['swal_success'])): ?>
<script>
Swal.fire({
  icon: 'success',
  title: 'Success',
  text: <?= json_encode($_SESSION['swal_success'], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
  timer: 2000,
  showConfirmButton: false
});
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<script>
window.dashboardData = <?= json_encode([
    'monthlyData' => $monthlyData ?? [],
    'advanceData' => $advanceData ?? [],
    'year' => $dashboardYear,
    'period' => $period ?? 0,
    'currentYear' => (int)$today->format('Y'),
    'currentMonth' => (int)$today->format('n'),
    ...($showFuel ? ['dieselData' => $dieselData ?? [], 'unleadedData' => $unleadedData ?? []] : []),
    ...($showDepartments ? ['deptLabels' => $deptLabels ?? [], 'deptTotals' => $deptTotals ?? []] : []),
], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>

<script src="assets/js/dashboard.js?v=<?= filemtime(__DIR__ . '/assets/js/dashboard.js') ?>"></script>
<script src="assets/js/notifications.js"></script>

<?php
$autoRefreshTime = 60000;
include 'includes/autorefresh.php';
?>

</body>
</html>
