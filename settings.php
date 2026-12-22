<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/system_settings.php';
require_once 'includes/monitoring_access.php';
require_once 'includes/settings/load_departments.php';
require_once 'includes/settings/load_recommenders.php';
require_once 'includes/settings/load_department_approvers.php';

$conn = getDBConnection();

/* =========================================================
   AUTH GUARD
========================================================= */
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

$userId     = $_SESSION['user_id'];
$role       = $_SESSION['role'];
$department = $_SESSION['department_id'];
$area       = $_SESSION['area'];
$isAdmin    = ($role === 'admin');
$printOnceEnabled = $isAdmin && isPrintOnceEnabled($conn);

function formatUserDisplayName($user)
{
    $middleInitial = '';

    if (!empty($user['middle_name'])) {

        $middleInitial =
            strtoupper(substr($user['middle_name'], 0, 1)) . '.';
    }

    return trim(
        $user['last_name'] . ', ' .
        $user['first_name'] . ' ' .
        $middleInitial
    );
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Settings | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/css/dashboard.css') ?>">
    <link rel="stylesheet" href="assets/css/settings.css?v=<?= filemtime(__DIR__ . '/assets/css/settings.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">

    <script src="assets/js/sweetalert2.all.min.js"></script>
</head>

<body class="settings-view">

<?php include 'includes/sidebar.php'; ?>
<?php include 'includes/modals/recommender_modal.php'; ?>
<?php include 'includes/modals/recommender_areas_modal.php'; ?>
<?php include 'includes/modals/primary_approver_modal.php'; ?>
<?php include 'includes/modals/secondary_approver_modal.php'; ?>
<?php include 'includes/modals/private_vehicle_approver_modal.php'; ?>
<?php include 'includes/modals/department_approver_modal.php'; ?>

<div class="app-content dashboard-content">
    <main class="main-content dash" id="dashboard">
        <header class="dash-header">
            <i class="dash-title-icon bi bi-gear d-none d-lg-grid" aria-hidden="true"></i>
            <div>
                <h1>Settings</h1>
                <p>Configure department approval assignments, recommenders, approvers, and system-wide e-GSlip settings.</p>
            </div>
        </header>

        <div class="settings-grid">
            <div class="settings-stack">
                <?php include 'includes/settings/cards/recommender_card.php'; ?>
                <?php include 'includes/settings/cards/fuel_supplier_card.php'; ?>
                <?php include 'includes/settings/cards/office_address_card.php'; ?>
                <?php if ($isAdmin): ?>
                    <?php include 'includes/settings/cards/print_once_card.php'; ?>
                <?php endif; ?>
            </div>
            <div class="settings-stack">
                <?php include 'includes/settings/cards/primary_approver_card.php'; ?>
                <?php if (monitoringActorIsAdmin($conn, (int)$userId)): ?>
                    <?php include 'includes/settings/cards/monitoring_access_card.php'; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js"></script>
<script src="assets/js/gas-slip.js"></script>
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

window.recommenderCsrf = <?= json_encode($_SESSION['recommender_csrf']); ?>;
window.departmentApprovers =
    <?= json_encode($departmentApprovers); ?>;

</script>

<script src="assets/js/settings.js?v=<?= filemtime(__DIR__ . '/assets/js/settings.js') ?>"></script>
<script src="assets/js/recommender-areas.js"></script>

</body>
</html>
