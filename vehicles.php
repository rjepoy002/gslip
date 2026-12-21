<?php
session_start();
require_once 'includes/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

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

/* Vehicle ownership is determined by the authenticated user's department. */
$departmentName = '';
$departmentStmt = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
if ($departmentStmt) {
    $departmentStmt->bind_param('i', $department);
    $departmentStmt->execute();
    $departmentRow = $departmentStmt->get_result()->fetch_assoc();
    $departmentName = trim((string) ($departmentRow['name'] ?? ''));
    $departmentStmt->close();
}
$isIsdDepartment = strcasecmp($departmentName, 'ISD') === 0;

// Add or update vehicle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['plate_no'])) {

    header('Content-Type: application/json');

    $form_mode  = $_POST['form_mode'] ?? 'add';
    $vehicle_id = isset($_POST['vehicle_id']) ? (int)$_POST['vehicle_id'] : 0;

    $plate_no  = trim($_POST['plate_no'] ?? '');
    $brand     = trim($_POST['brand'] ?? '');
    $model     = trim($_POST['model'] ?? '');
    $category  = trim($_POST['category'] ?? '');
    $ownership = trim($_POST['ownership'] ?? '');
    $status    = trim($_POST['status'] ?? '');
    $remarks   = trim($_POST['remarks'] ?? '');

    $isEdit = $form_mode === 'edit' && $vehicle_id > 0;
    $allowedOwnership = ['private', 'coop-owned'];

    /*
     * Ownership permission applies to both Add and Edit operations.
     * Never trust an ownership value submitted by a non-ISD user.
     */
    if (!$isIsdDepartment) {
        $ownership = 'private';
    } elseif (!in_array($ownership, $allowedOwnership, true)) {
        $ownership = 'private';
    }

    $km_per_liter = isset($_POST['km_per_liter']) && $_POST['km_per_liter'] !== ''
        ? (float)$_POST['km_per_liter']
        : null;

    $idling_rate = ($category === 'trucks' && !empty($_POST['idling_rate']))
        ? (float)$_POST['idling_rate']
        : null;

    /* ================= VALIDATION ================= */

    if (!$plate_no || !$brand || !$model || !$category || !$ownership || !$status) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Required fields are missing.'
        ]);
        exit;
    }

    /* ================= DUPLICATE CHECK ================= */

    if ($form_mode === 'edit') {

        $check = $conn->prepare("SELECT id FROM vehicles WHERE plate_no = ? AND id != ?");
        $check->bind_param("si", $plate_no, $vehicle_id);

    } else {

        $check = $conn->prepare("SELECT id FROM vehicles WHERE plate_no = ?");
        $check->bind_param("s", $plate_no);
    }

    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Vehicle with this plate number already exists.'
        ]);
        exit;
    }

    /* ================= UPDATE ================= */

    if ($isEdit) {

        $stmt = $conn->prepare("
            UPDATE vehicles SET
                plate_no = ?,
                brand = ?,
                model = ?,
                km_per_liter = ?,
                idling_rate = ?,
                category = ?,
                ownership = ?,
                status = ?,
                remarks = ?
            WHERE id = ?
        ");

        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => $conn->error]);
            exit;
        }

        $stmt->bind_param(
            "sssddssssi",
            $plate_no,
            $brand,
            $model,
            $km_per_liter,
            $idling_rate,
            $category,
            $ownership,
            $status,
            $remarks,
            $vehicle_id
        );

    } else {

        /* ================= INSERT ================= */

        $stmt = $conn->prepare("
            INSERT INTO vehicles 
            (plate_no, brand, model, km_per_liter, idling_rate, category, ownership, status, remarks)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => $conn->error]);
            exit;
        }

        $stmt->bind_param(
            "sssddssss",
            $plate_no,
            $brand,
            $model,
            $km_per_liter,
            $idling_rate,
            $category,
            $ownership,
            $status,
            $remarks
        );
    }

    /* ================= EXECUTE ================= */

    if (!$stmt->execute()) {
        echo json_encode([
            'status' => 'error',
            'message' => $stmt->error
        ]);
        exit;
    }

    echo json_encode([
        'status' => 'success',
        'message' => $isEdit
            ? 'Vehicle updated successfully.'
            : 'Vehicle added successfully.'
    ]);

    exit;
}


/* 🔎 DEBUG — TEMPORARY */
// var_dump($dateFrom, $dateTo);
// exit;
// var_dump($_SESSION['role'], $_SESSION['user_id'], $_SESSION['area'], $_SESSION['department_id']);
// exit;

/* =========================================================
  FETCH VEHICLE LIST
========================================================= */
$conn->begin_transaction();

$stmt = $conn->prepare("
  SELECT
    id, 
    plate_no, 
    brand, 
    model, 
    km_per_liter, 
    idling_rate, 
    category, 
    ownership, 
    status, 
    remarks

  FROM vehicles
  ORDER BY id DESC

");

$stmt->execute();
$result = $stmt->get_result();


?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Vehicles Management | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/bulk-processing.css?v=<?= filemtime(__DIR__ . '/assets/css/bulk-processing.css') ?>">
    <link rel="stylesheet" href="assets/css/pending.css?v=<?= filemtime(__DIR__ . '/assets/css/pending.css') ?>">
    <link rel="stylesheet" href="assets/css/account-approvals.css?v=<?= filemtime(__DIR__ . '/assets/css/account-approvals.css') ?>">
    <link rel="stylesheet" href="assets/css/fuel-items.css?v=<?= filemtime(__DIR__ . '/assets/css/fuel-items.css') ?>">
    <link rel="stylesheet" href="assets/css/vehicles.css?v=<?= filemtime(__DIR__ . '/assets/css/vehicles.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
    <script src="assets/js/sweetalert2.all.min.js"></script>
    
</head>

<body class="account-approvals management-page vehicles-page">

<?php include 'includes/sidebar.php'; ?>
<?php include 'includes/km_modal.php'; ?>
<?php include 'includes/add_vehicle_modal.php'; ?>

<div class="app-content">

    <!-- Main Page Content -->
    <main class="main-content" id="account-list">
        <div class="panel-container">
            <div class="page-header bulk-page-header">
              <i class="fas fa-car" aria-hidden="true"></i>
              <div class="bulk-page-heading">
                <h1 class="mb-1">Vehicles Management</h1>
                <p class="page-subtitle mb-0">View and maintain all active and inactive vehicles available for gas slip transactions.</p>
              </div>
            </div>

            <div class="bulk-table-scroll">
            <button type="button" class="btn btn-primary btn-sm" id="vehicle-add"
              data-bs-toggle="modal" data-bs-target="#addVehicleModal" onclick="resetVehicleForm()">
                <i class="fas fa-plus me-1" aria-hidden="true"></i> Add Vehicle
            </button>
            <select id="vehicle-sort" class="form-select form-select-sm d-lg-none" aria-label="Sort vehicles"></select>

            <table class="styled-table excel-table" id="vehicleTable">
                <thead>
                    <tr class="group-header">
                      <th>No.</th>
                      <th>Plate Number</th>
                      <th>Brand</th>
                      <th>Model</th>
                      <th>KM/L</th>
                      <th>IDL_RT</th>
                      <th>Category</th>
                      <th>Ownership</th>
                      <th>Status</th>
                      <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($result->num_rows > 0): ?>
                  <?php $no = 1; ?>
                  <?php while ($row = $result->fetch_assoc()): ?>

                    <tr class="vehicle-row approval-row"
                        data-id="<?= $row['id'] ?>"
                        data-plate="<?= htmlspecialchars($row['plate_no']) ?>"
                        data-brand="<?= htmlspecialchars($row['brand'] ?? '') ?>"
                        data-model="<?= htmlspecialchars($row['model'] ?? '') ?>"
                        data-kmpl="<?= htmlspecialchars($row['km_per_liter'] ?? '') ?>"
                        data-idling="<?= htmlspecialchars($row['idling_rate'] ?? '') ?>"
                        data-category="<?= htmlspecialchars($row['category']) ?>"
                        data-ownership="<?= htmlspecialchars($row['ownership']) ?>"
                        data-status="<?= htmlspecialchars($row['status']) ?>"
                        data-remarks="<?= htmlspecialchars($row['remarks'] ?? '') ?>">
                      <td><?= $no++; ?> </td>
                      <td><button type="button" class="account-name"><?= htmlspecialchars($row['plate_no']) ?></button></td>
                      <td data-label="Brand"><?= htmlspecialchars($row['brand'] ?? '') ?></td>
                      <td data-label="Model"><?= htmlspecialchars($row['model'] ?? '') ?></td>
                      <td data-label="KM/L"><?= htmlspecialchars($row['km_per_liter'] ?? '') ?></td>
                      <td data-label="IDL_RT"><?= htmlspecialchars($row['idling_rate'] ?? '') ?></td>
                      <td data-label="Category"><?= htmlspecialchars($row['category']) ?></td>
                      <td data-label="Ownership" class="<?= $row['ownership'] === 'coop-owned' ? 'coop' : 'private-owner' ?>"><?= htmlspecialchars($row['ownership']) ?></td>
                      <td class="management-status"><span class="badge rounded-pill <?= $row['status'] === 'active' ? 'management-active' : '' ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                      <td data-label="Remarks"><?= htmlspecialchars($row['remarks'] ?? '') ?></td>
                    </tr>
                  <?php endwhile; ?>
                <?php endif; ?>
                </tbody>

            </table>
            </div>

        </div>
    </main>

</div>

<script src="assets/js/jquery.min.js"></script>
<script src="assets/js/jquery.dataTables.min.js"></script>
<script src="assets/js/management-table.js?v=<?= filemtime(__DIR__ . '/assets/js/management-table.js') ?>"></script>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js"></script>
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
const canAddCoopOwnedVehicle = <?= $isIsdDepartment ? 'true' : 'false' ?>;

function configureVehicleOwnership(mode) {
  const isRestrictedOwnership = !canAddCoopOwnedVehicle;
  const ownership = $('#ownership');

  ownership.prop('disabled', isRestrictedOwnership);
  if (isRestrictedOwnership) {
    ownership.val('private');
  }

  $('#ownershipRestrictionHint').toggleClass('d-none', !isRestrictedOwnership);
}

$(function () {

/* =========================================
   DATATABLE INITIALIZATION
========================================= */

if ($.fn.DataTable.isDataTable('#vehicleTable')) {
  $('#vehicleTable').DataTable().destroy();
}

const table = $('#vehicleTable').DataTable({
  autoWidth: false,
  paging: true,
  searching: true,
  ordering: true,
  responsive: true,
  pageLength: 15,
  pagingType: "full_numbers",
  lengthMenu: [[15, 25, 50, 75, 100], [15, 25, 50, 75, 100]],
  language: {
    lengthMenu: 'Rows per page: _MENU_',
    search: '',
    searchPlaceholder: 'Search',
    emptyTable: 'No vehicles found',
    infoCallback: function (settings, start, end, max, total) {
      return 'Entries: ' + start + '–' + end + '  |  Total: ' + total;
    },
    paginate: {
      first: 'First',
      previous: '<',
      next: '>',
      last: 'Last'
    }
  },
  dom: '<"management-tools"fl>rt<"management-footer"ip>'
});

setupManagementTable(table, '#vehicle-add', '#vehicle-sort', 'Search vehicles');

/* =========================================
   KM MODAL → SELECT VALUE
========================================= */

$(document).on('click', '.select-km', function () {

  const km = $(this).data('kmpl');

  $('#km_per_liter').val(km);

  const kmModal = bootstrap.Modal.getInstance(document.getElementById('kmModal'));
  kmModal.hide();

  const vehicleModal = new bootstrap.Modal(document.getElementById('addVehicleModal'));
  vehicleModal.show();

});
/* =========================================
   ROW CLICK → EDIT MODE
========================================= */

$(document).on('click', '.vehicle-row', function () {

  const modal = new bootstrap.Modal(document.getElementById('addVehicleModal'));

  $('#vehicle_id').val($(this).data('id'));
  $('#plate_no').val($(this).data('plate'));
  $('#brand').val($(this).data('brand'));
  $('#model').val($(this).data('model'));
  $('#km_per_liter').val($(this).data('kmpl'));
  $('#idling_rate').val($(this).data('idling'));
  $('#category').val($(this).data('category')).trigger('change');
  $('#ownership').val($(this).data('ownership'));
  $('#status').val($(this).data('status'));
  $('#remarks').val($(this).data('remarks'));

  $('#formTitle').text('Edit Vehicle');
  $('#addBtn').addClass('d-none');
  $('#updateBtn').removeClass('d-none');
  $('#form_mode').val('edit');
  configureVehicleOwnership('edit');

  modal.show();
});

/* =========================================
   IDLE RATE TOGGLE
========================================= */

const categorySelect = document.getElementById('category');
const idlingRateRow = document.getElementById('idlingRateRow');
const idlingRateInput = document.getElementById('idling_rate');

function syncIdlingRateVisibility() {
  if (!categorySelect || !idlingRateRow) return;
  idlingRateRow.style.display = categorySelect.value === 'trucks' ? '' : 'none';
}

function toggleIdlingRate() {
  if (!categorySelect || !idlingRateRow) return;
  syncIdlingRateVisibility();
  if (categorySelect.value !== 'trucks' && idlingRateInput) idlingRateInput.value = '';
}

// Edit and reset set the category programmatically. Only synchronize the layout here.
document.getElementById('addVehicleModal').addEventListener('show.bs.modal', syncIdlingRateVisibility);

if (categorySelect) {
  categorySelect.addEventListener('change', toggleIdlingRate);
  toggleIdlingRate();
}

/* =========================================
   SAVE VEHICLE (AJAX)
========================================= */

$('#vehicleForm').on('submit', function (e) {

  e.preventDefault();

  $.ajax({
    url: 'vehicles.php',
    type: 'POST',
    data: $(this).serialize(),
    dataType: 'json',

    success: function (response) {

      if (response.status === 'success') {

        Swal.fire({
          icon: 'success',
          title: 'Success',
          text: response.message,
          timer: 2000,
          showConfirmButton: false
        }).then(() => {
          location.reload();
        });

      } else {

        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: response.message
        });

      }
    },

    error: function (xhr) {

      let message = "Unknown server error.";

      try {
        const json = JSON.parse(xhr.responseText);
        if (json.message) {
          message = json.message;
        }
      } catch (e) {
        message = xhr.responseText;
      }

      Swal.fire({
        icon: 'error',
        title: 'Server Error',
        text: message
      });
    }
  });

});

});

function resetVehicleForm() {

    $('#vehicleForm')[0].reset();
    $('#vehicle_id').val('');
    $('#form_mode').val('add');
    configureVehicleOwnership('add');

    $('#formTitle').text('Add New Vehicle');
    $('#addBtn').removeClass('d-none');
    $('#updateBtn').addClass('d-none');
}
</script>

</body>
</html>
