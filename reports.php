<?php
session_start();
require_once 'includes/config.php';
// require_once 'includes/pagination_setup.php';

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
$role = $_SESSION['role'];
$department = $_SESSION['department_id'];
$area = $_SESSION['area'];
$hasDates = !empty($_SESSION['date_from']) || !empty($_SESSION['date_to']);

$isAdmin        = ($role === 'admin');
$isRecommender  = !empty($_SESSION['is_recommender']);
$isApprover     = !empty($_SESSION['is_approver']);
$isPrivateApprover     = !empty($_SESSION['is_private_approver']);
$isFullReport         = !empty($_SESSION['is_full_report']);
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to'] ?? date('Y-m-d');

// Departments allowed to generate reports for all departments
$fullReportDepartments = [
    4,  // FSD
    5,  // Audit
];

$canViewAllReports = in_array($department, $fullReportDepartments);
// Is the user requesting all departments?
$viewAllDepartments = $canViewAllReports && isset($_GET['view_all']);

$departmentFilter = '';

if (
    !$isAdmin &&
    !$isPrivateApprover &&
    !$viewAllDepartments
) {
    $departmentFilter = " AND u.department_id = {$department} ";
}

/* 🔎 DEBUG — TEMPORARY */
// var_dump($dateFrom, $dateTo);
// exit;
// var_dump($_SESSION['role'], $_SESSION['user_id'], $_SESSION['area'], $_SESSION['department_id']);
// exit;



?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reports | e-GSlip</title>
    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/css/dashboard.css') ?>">
    <link rel="stylesheet" href="assets/css/reports.css?v=<?= filemtime(__DIR__ . '/assets/css/reports.css') ?>">
    <script src="assets/js/sweetalert2.all.min.js"></script>
</head>

<body class="reports-page">

<?php include 'includes/sidebar.php'; ?>

<?php
$reportType = $_GET['report_type'] ?? '';
$reportTitles = [
    'gas_slips' => 'Gas Slip Transactions',
    'vehicle_consumption' => 'Vehicle Fuel Consumption',
    'route_utilization' => 'Route Utilization',
    'fuel_utilization' => 'Fuel Item Utilization',
];
?>
<div class="app-content dashboard-content">
<main class="main-content dash" id="dashboard">
    <header class="dash-header">
        <i class="dash-title-icon bi bi-file-earmark-bar-graph d-none d-lg-grid" aria-hidden="true"></i>
        <div>
            <h1>Reports</h1>
            <p>Generate, analyze, and export gas slip reports and utilization statistics</p>
        </div>
    </header>

    <section class="dash-box" aria-labelledby="parameter-title">
        <div class="dash-heading">
            <i class="dash-title-icon bi bi-sliders" aria-hidden="true"></i>
            <h2 id="parameter-title">Report Parameters</h2>
        </div>
        <form method="GET" id="reportForm">
            <div>
                <label class="form-label" for="date_from">Date From</label>
                <input type="text" name="date_from" id="date_from" class="form-control"
                       placeholder="Select start date" value="<?= htmlspecialchars($dateFrom); ?>">
            </div>
            <div>
                <label class="form-label" for="date_to">Date To</label>
                <input type="text" name="date_to" id="date_to" class="form-control"
                       placeholder="Select end date" value="<?= htmlspecialchars($dateTo); ?>">
            </div>
            <div>
                <label class="form-label" for="reportType">Report Type</label>
                <select name="report_type" id="reportType" class="form-select" required>
                    <option value="">-- Select Report --</option>
                    <?php foreach ($reportTitles as $key => $label): ?>
                        <option value="<?= $key ?>" <?= $reportType === $key ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn report-preview">
                <i class="fas fa-search" aria-hidden="true"></i>
                <span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                <span aria-live="polite">Preview</span>
            </button>
            <?php if ($canViewAllReports): ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="view_all" name="view_all" value="1"
                           <?= isset($_GET['view_all']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="view_all">Include All Departments</label>
                </div>
            <?php endif; ?>
        </form>
    </section>

    <?php if ($reportType === ''): ?>
        <div class="slip-empty" role="status">
            <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
            <h3>No report generated</h3>
            <p>Select a date range and report type, then click Preview.</p>
        </div>
    <?php elseif (!is_string($reportType) || !isset($reportTitles[$reportType])): ?>
        <div class="alert alert-warning" role="alert">Invalid report type</div>
    <?php else: ?>
        <section class="report-results" aria-labelledby="report-title">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="dash-heading">
                    <i class="dash-title-icon bi bi-table" aria-hidden="true"></i>
                    <h2 id="report-title"><?= $reportTitles[$reportType] ?></h2>
                </div>
                <a href="export_report.php?<?= htmlspecialchars(http_build_query($_GET)); ?>" class="btn report-export">
                    <i class="fas fa-file-csv" aria-hidden="true"></i> Export
                </a>
            </div>
            <div class="table-responsive">
            <?php
            try {
                switch ($reportType) {

                    case 'gas_slips':
                        include 'reports/report_gas_slips.php';
                        break;

                    case 'vehicle_consumption':
                        include 'reports/report_vehicle_consumption.php';
                        break;

                    case 'route_utilization':
                        include 'reports/report_route_utilization.php';
                        break;

                    case 'fuel_utilization':
                        include 'reports/report_fuel_utilization.php';
                        break;

                }
            } catch (mysqli_sql_exception $error) {
                error_log($error->getMessage());
                echo '<div class="alert alert-danger" role="alert">Unable to generate the report. Please try again.</div>';
            }
            ?>
            </div>
        </section>
    <?php endif; ?>
</main>
</div>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="assets/js/bootstrap.bundle.min.js"></script>

<script src="assets/js/app-ui.js?v=<?= filemtime(__DIR__ . '/assets/js/app-ui.js') ?>"></script>
<script src="assets/js/notifications.js"></script>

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
const reportForm = document.getElementById('reportForm');
const preview = reportForm.querySelector('.report-preview');
function previewBusy(busy) {
    preview.disabled = busy;
    preview.querySelector('i').classList.toggle('d-none', busy);
    preview.querySelector('.spinner-border').classList.toggle('d-none', !busy);
    preview.querySelector('[aria-live]').textContent = busy ? 'Generating...' : 'Preview';
}
reportForm.addEventListener('submit', event => {
    if (preview.disabled) event.preventDefault();
    else if (!event.defaultPrevented) previewBusy(true);
});
window.addEventListener('pageshow', () => previewBusy(false));

const fromPicker = flatpickr("#date_from", {
    dateFormat: "Y-m-d",
    allowInput: true,
    maxDate: "today",
    onChange: function(selectedDates) {
        if (selectedDates.length) {
            toPicker.set('minDate', selectedDates[0]);
        }
    }
});

const toPicker = flatpickr("#date_to", {
    dateFormat: "Y-m-d",
    allowInput: true,
    maxDate: "today"
});
</script>

</body>
</html>
