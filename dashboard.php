<?php
session_start();
require_once 'includes/config.php';
$conn = getDBConnection();
// 🔐 AUTH GUARD
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['session_token']) ||
    !isset($_SESSION['role']) ||
    !isset($_SESSION['department_id']) ||
    !isset($_SESSION['area'])
) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$department = $_SESSION['department_id'] ?? 0;
$area = $_SESSION['area'];

$isAdmin        = ($role === 'admin');
$isRecommender  = !empty($_SESSION['is_recommender']);
$isApprover     = !empty($_SESSION['is_approver']);
$isPrivateApprover     = !empty($_SESSION['is_private_approver']);


require_once __DIR__ . '/includes/dashboard/years.php';
$dashboardErrors = [];
try {
    $dashboardYears = dashboardAvailableYears($conn, (int)$userId);
} catch (mysqli_sql_exception $exception) {
    $dashboardYears = [];
    $dashboardErrors = array_fill_keys(['approved', 'fuel', 'fuel_items', 'drivers'], true);
    error_log("Dashboard year lookup failed (" . $exception->getCode() . ")");
}
$dashboardYear = dashboardSelectedYear($dashboardYears, $_GET['year'] ?? null);
$modules = ['counts', 'recent', 'user'];
if ($dashboardYear !== null) {
    $modules[] = 'approved';
    if ($isApprover || $isAdmin) $modules[] = 'fuel';
}
if ($isAdmin || $isApprover || $isRecommender) {
    array_push($modules, 'vehicles', 'routes');
    if ($dashboardYear !== null) array_push($modules, 'fuel_items', 'drivers');
}
foreach ($modules as $module) {
    try {
        require __DIR__ . "/includes/dashboard/$module.php";
        // Support installations where mysqli returns false instead of throwing.
        $loaded = match ($module) {
            'approved' => $result, 'fuel' => $fuelResult, 'vehicles' => $topVehicleResult,
            'drivers' => $topDriverResult, 'routes' => $topRouteResult, 'fuel_items' => $topFuelItemResult,
            'recent' => $recentResult, default => true,
        };
        if ($loaded === false) $dashboardErrors[$module] = true;
    } catch (mysqli_sql_exception $exception) {
        $dashboardErrors[$module] = true;
        error_log("Dashboard $module query failed (" . $exception->getCode() . ")");
    }
}

/* =========================================================
   SECONDARY RECOMMENDER DELEGATION NOTICE
========================================================= */

$secondaryDelegation = null;

$delegationStmt = $conn->prepare("
    SELECT
        rd.id,
        rd.start_date,
        rd.end_date,
        CONCAT(
            primary_user.first_name,
            ' ',
            CASE
                WHEN primary_user.middle_name IS NOT NULL
                     AND primary_user.middle_name != ''
                THEN CONCAT(LEFT(primary_user.middle_name, 1), '. ')
                ELSE ''
            END,
            primary_user.last_name
        ) AS primary_name
    FROM recommender_delegations rd

    INNER JOIN users primary_user
        ON primary_user.id = rd.primary_recommender_id

    INNER JOIN users secondary_user
        ON secondary_user.id = rd.secondary_recommender_id

    WHERE rd.secondary_recommender_id = ?
      AND rd.department_id = ?
      AND secondary_user.area_id = ?
      AND rd.status = 'active'
      AND CURDATE() BETWEEN rd.start_date AND rd.end_date

    ORDER BY rd.id DESC
    LIMIT 1
");

if ($delegationStmt) {

    $delegationStmt->bind_param(
        "iii",
        $userId,
        $department,
        $area
    );

    $delegationStmt->execute();

    $delegationResult = $delegationStmt->get_result();

    if ($delegationResult->num_rows > 0) {
        $secondaryDelegation = $delegationResult->fetch_assoc();
    }

    $delegationStmt->close();
}

/* =========================================================
   SECONDARY APPROVER ASSIGNMENT NOTICE
========================================================= */

$secondaryApprover = null;

$secondaryApproverStmt = $conn->prepare("
    SELECT
        da.id,
        da.department_id,
        d.name AS department_name,

        CONCAT(
            primary_user.first_name,
            ' ',
            CASE
                WHEN primary_user.middle_name IS NOT NULL
                     AND primary_user.middle_name != ''
                THEN CONCAT(LEFT(primary_user.middle_name, 1), '. ')
                ELSE ''
            END,
            primary_user.last_name
        ) AS primary_name,

        primary_user.designation AS primary_designation

    FROM department_approvers da

    INNER JOIN departments d
        ON d.id = da.department_id

    INNER JOIN department_approvers primary_da
        ON primary_da.department_id = da.department_id
        AND primary_da.is_primary = 1

    INNER JOIN users primary_user
        ON primary_user.id = primary_da.user_id

    WHERE da.user_id = ?
      AND da.is_primary = 0
      AND d.status = 'active'

    ORDER BY da.id DESC
    LIMIT 1
");

if ($secondaryApproverStmt) {

    $secondaryApproverStmt->bind_param(
        "i",
        $userId
    );

    $secondaryApproverStmt->execute();

    $secondaryApproverResult = $secondaryApproverStmt->get_result();

    if ($secondaryApproverResult->num_rows > 0) {
        $secondaryApprover = $secondaryApproverResult->fetch_assoc();
    }

    $secondaryApproverStmt->close();
}

/* =========================================================
   RECOMMENDER ONLY APPROVAL NOTICE
========================================================= */

$recommenderOnlyApproval = null;

if ($isRecommender) {

    $recommenderOnlyStmt = $conn->prepare("
        SELECT
            recommender_only
        FROM department_approval_settings
        WHERE department_id = ?
          AND area_id = ?
          AND recommender_only = 1
        LIMIT 1
    ");

    if ($recommenderOnlyStmt) {

        $recommenderOnlyStmt->bind_param(
            "ii",
            $department,
            $area
        );

        $recommenderOnlyStmt->execute();

        $recommenderOnlyResult =
            $recommenderOnlyStmt->get_result();

        if ($recommenderOnlyResult->num_rows > 0) {
            $recommenderOnlyApproval = true;
        }

        $recommenderOnlyStmt->close();
    }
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
    <script src="assets/js/sweetalert2.all.min.js"></script>
    <script src="assets/js/chart.js/chart.min.js"></script>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="app-content dashboard-content">

    <main class="main-content dash" id="dashboard">
            <header class="dash-header">
                <div><h1>Dashboard</h1><p>Gas slip activity and fuel usage</p></div>
                <?php if (count($dashboardYears) > 1): ?>
                <form method="get">
                    <label for="dash-year" class="visually-hidden">Analytics year</label>
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    <select id="dash-year" name="year">
                        <?php foreach ($dashboardYears as $y): ?>
                            <option <?= $y === $dashboardYear ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit">Apply</button></noscript>
                </form>
                <?php elseif ($dashboardYear !== null): ?>
                <div class="dash-year-label">
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    <span class="visually-hidden">Analytics year</span> <?= $dashboardYear ?>
                </div>
                <?php endif; ?>
            </header>

            <?php if ($secondaryDelegation): ?>

            <div class="secondary-recommender-notice mb-4">

                <div class="secondary-notice-icon">
                    <i class="fa-solid fa-user-check"></i>
                </div>

                <div class="secondary-notice-content">

                    <div class="secondary-notice-title">
                        Secondary Recommender Assignment
                    </div>

                    <div class="secondary-notice-text">
                        You have been designated as a Secondary Recommender by
                        <strong>
                            <?= htmlspecialchars(strtoupper($secondaryDelegation['primary_name'])) ?>
                        </strong>.
                    </div>

                    <div class="secondary-notice-period">
                        <span>
                            <i class="fa-regular fa-calendar"></i>
                            Delegation Period:
                        </span>

                        <strong>
                            <?= date('F j, Y', strtotime($secondaryDelegation['start_date'])) ?>
                            –
                            <?= date('F j, Y', strtotime($secondaryDelegation['end_date'])) ?>
                        </strong>
                    </div>

                    <div class="secondary-notice-note">
                        You may recommend gas slips within your assigned department and area
                        during this period.
                    </div>

                </div>

            </div>

            <?php endif; ?>

            <?php if ($secondaryApprover): ?>

            <div class="secondary-recommender-notice mb-4">

                <div class="secondary-notice-icon">
                    <i class="fa-solid fa-user-shield"></i>
                </div>

                <div class="secondary-notice-content">

                    <div class="secondary-notice-title">
                        
                        <span class="secondary-notice-status">Secondary Approver Assignment</span>
                    </div>

                    <div class="secondary-notice-text">
                        You have been designated as a Secondary Approver for
                        <strong>
                            <?= htmlspecialchars($secondaryApprover['department_name']) ?>
                        </strong>.
                    </div>

                    <div class="secondary-notice-period">
                        <span>
                            <i class="fa-solid fa-user-check"></i>
                            Primary Approver:
                        </span>

                        <strong>
                            <?= htmlspecialchars(strtoupper($secondaryApprover['primary_name'])) ?>
                        </strong>
                    </div>

                    <?php if (!empty($secondaryApprover['primary_designation'])): ?>
                    <div class="secondary-notice-note">
                        <?= htmlspecialchars($secondaryApprover['primary_designation']) ?>
                    </div>
                    <?php endif; ?>

                    <div class="secondary-notice-note">
                        You may approve gas slips as an alternate approver when
                        the primary approver is unavailable.
                    </div>

                </div>

            </div>

            <?php endif; ?>

            <?php if ($recommenderOnlyApproval): ?>

            <div class="secondary-recommender-notice mb-4">

                <div class="secondary-notice-icon">
                    <i class="fa-solid fa-user-check"></i>
                </div>

                <div class="secondary-notice-content">

                    <div class="secondary-notice-title">
                        Recommender Only Approval
                    </div>

                    <div class="secondary-notice-text">
                        You are authorized to provide
                        <strong>FINAL APPROVAL</strong>
                        for gas slips in your assigned area.
                    </div>

                    <div class="secondary-notice-note">
                        The Approver step will be skipped. Please review the gas slip
                        carefully before providing your final approval.
                    </div>

                </div>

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
  text: '<?= $_SESSION['swal_success']; ?>',
  timer: 2000,
  showConfirmButton: false
});
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<script>
window.dashboardData = <?= json_encode([
    'monthlyData' => $monthlyData ?? [],
    'dieselData' => $dieselData ?? [],
    'unleadedData' => $unleadedData ?? [],
    'deptLabels' => $showDepartments ? ($deptLabels ?? []) : [],
    'deptTotals' => $showDepartments ? ($deptTotals ?? []) : [],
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
