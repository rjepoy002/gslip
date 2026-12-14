<?php
require_once 'includes/auth.php';
require_once 'includes/auth_security.php';
require_once 'includes/gas_slip_data.php';
require_once 'includes/recommender_assignment.php';

$success = isset($_GET['success']);
$error   = $_GET['error'] ?? '';
$submissionError = $_SESSION['swal_error'] ?? '';
unset($_SESSION['swal_error']);

$editMode = $editMode ?? false;
$gasSlip  = $gasSlip ?? null;
$fuelRows = $fuelRows ?? [];

$templateId = isset($_GET['template_id'])
    ? (int) $_GET['template_id']
    : 0;

// ==========================
// LOAD USER TEMPLATES
// ==========================
$conn = getDBConnection();

$userId = $_SESSION['user_id'];

$assignmentStmt = $conn->prepare('SELECT assigned_recommender_id FROM users WHERE id = ? LIMIT 1');
$assignmentStmt->bind_param('i', $userId);
$assignmentStmt->execute();
$currentAssignment = $assignmentStmt->get_result()->fetch_assoc();
$assignmentStmt->close();

$eligibleRecommenders = getEligibleRecommendersForPreparer($conn, $userId);
$assignedRecommenderIsValid = isEligibleAssignedRecommender(
    $conn,
    $userId,
    (int) ($currentAssignment['assigned_recommender_id'] ?? 0)
);

$stmtTemplates = $conn->prepare("
    SELECT
        id,
        template_name
    FROM templates
    WHERE created_by = ?
      AND status = 'active'
    ORDER BY template_name ASC
");

$stmtTemplates->bind_param("i", $userId);
$stmtTemplates->execute();

$templates = $stmtTemplates
    ->get_result()
    ->fetch_all(MYSQLI_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    
    <?php include 'includes/dark-mode-preload.php'; ?>

    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <script src="assets/js/sweetalert2.all.min.js"></script>
</head>

<body>

<?php if ($submissionError !== ''): ?>
<script>
  Swal.fire({
    icon: 'error',
    title: 'Unable to Submit Gas Slip',
    text: <?= json_encode($submissionError, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
  });
</script>
<?php endif; ?>

<?php include 'includes/sidebar.php'; ?>

<div class="app-content">

    <!-- Main Page Content -->
    <main class="main-content">
      
      <?php include 'includes/templates_modal.php'; ?>

      <form id="gasSlipForm" method="post" action="save_gas_slip.php">

        <input type="hidden" name="csrf" value="<?= htmlspecialchars(authCsrf(), ENT_QUOTES) ?>">
         <input type="hidden" name="save_template" id="save_template_flag">

        <div class="panel-container">
            <div class="page-header mb-2">
            <h1 class="mb-1">Create Gas Slip</h1>
            <p class="page-subtitle mb-1">
                Enter gas slip details directly in the table below. Each row represents one gas slip.
            </p>
            <br>
            
            <div class="d-flex justify-content-between align-items-center text-muted small flex-wrap gap-2">

            <!-- Left -->
            <div>
              <strong>Date Issued:</strong>

              <?php
                $currentDate = date('Y-m-d');

                if ($editMode && !empty($gasSlip['date_issued'])) {

                    $savedDate = date('Y-m-d', strtotime($gasSlip['date_issued']));

                    $displayDate = ($savedDate < $currentDate)
                        ? $currentDate
                        : $savedDate;

                } else {

                    $displayDate = $currentDate;
                }

                echo date('F d, Y', strtotime($displayDate));
              ?>
            </div>

              <!-- Right -->
              <div class="d-flex align-items-center gap-2">

                <select id="quickTemplateLoad"
                        class="form-select form-select-sm"
                        style="width:240px;">
                  <option value="">--- Select Template ---</option>

                  <?php foreach ($templates as $t): ?>
                    <option
                      value="<?= $t['id'] ?>"
                      <?= $templateId == $t['id'] ? 'selected' : '' ?>
                    >
                      <?= htmlspecialchars($t['template_name']) ?>
                    </option>
                  <?php endforeach; ?>

                </select>

                <button type="button"
                        id="btnTemplate"
                        class="btn btn-sm btn-outline-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#templateModal">
                  <i class="fas fa-bookmark me-1"></i> Save Template
                </button>

              </div>

            </div>

            <?php if ($editMode): ?>
                <input type="hidden" name="gas_slip_id" value="<?= $gasSlip['id'] ?>">
            <?php endif; ?>

            <table class="styled-table excel-table" id="gasSlipGrid">

                <thead>
                <tr class="group-header">
                <th rowspan="2">#</th>

                <th colspan="3">Slip Details</th>
                <th colspan="1">Vehicle</th>
                <th rowspan="2">Destinations</th>
                <th rowspan="2">Fuel Request</th>
                </tr>

                <tr class="sub-header">
                <th>Validity Until<button type="button" class="validity-date-help ms-1"
                  aria-label="For Advance Withdrawal, enter the actual date the fuel was claimed at the gas station. Advance withdrawals do not expire."><i class="fa-solid fa-circle-info" aria-hidden="true"></i></button></th>
                <th>Purpose</th>
                <th>Requested By</th>

                <th>Plate / Brand / Model</th>
                </tr>
                </thead>

                <tbody>
                <tr>
                <td class="text-center row-index">
                  <span class="row-number">1</span>
                  <button type="button"
                          class="btn btn-sm text-danger remove-row"
                          title="Remove row"
                          style="visibility:hidden; font-weight: 800;">
                    ✕
                  </button>
                </td>

                <!-- SLIP DETAILS -->
                <td>
                    <?php
                        $validityValue = '';

                        if ($editMode && !empty($gasSlip['validity_until'])) {

                            $savedValidity = date('Y-m-d', strtotime($gasSlip['validity_until']));
                            $today         = date('Y-m-d');

                            // If expired/older than today → set to tomorrow
                            if (($gasSlip['transaction_type'] ?? null) !== 'advance' && $savedValidity < $today) {
                                $validityValue = date('Y-m-d', strtotime('+1 day'));
                            } else {
                                $validityValue = $savedValidity;
                            }
                        }
                    ?>

                    <input type="date"
                          name="validity_until[]"
                          class="table-input"
                          value="<?= htmlspecialchars($validityValue) ?>">
                </td>

                <td>
                    <input type="text"
                          name="purpose[]"
                          class="excel-input"
                          value="<?= $editMode && isset($gasSlip['purpose'])
                              ? htmlspecialchars($gasSlip['purpose'])
                              : '' ?>">
                </td>

                <td>
                    <input type="text"
                          name="requested_by[]"
                          class="excel-input"
                          value="<?= $editMode && isset($gasSlip['requested_by'])
                              ? htmlspecialchars($gasSlip['requested_by'])
                              : '' ?>">
                </td>

                <!-- VEHICLE -->
                <td class="vehicle-cell">

                  <input type="hidden"
                         name="vehicle_id[]"
                         value="<?= $editMode ? htmlspecialchars($gasSlip['vehicle_id']) : '' ?>">

                  <input type="text"
                        class="excel-input vehicle-display"
                        placeholder="Select Vehicle"
                        value="<?= $editMode ? htmlspecialchars($gasSlip['plate_no'] . " - " . $gasSlip['brand'] . " " . $gasSlip['model']) : '' ?>"
                        readonly>

                  <input type="hidden"
                        class="vehicle-efficiency">

                </td>

                <!-- DESTINATIONS -->
                <td class="text-center destination-cell"
                  <?= isset($editMode) && $editMode ? 'data-gas-slip-id="'.$gasSlip['id'].'"' : '' ?>>

                <input type="hidden"
                  name="destinations[]"
                  class="destinations-data"
                  value='<?= htmlspecialchars(
                      json_encode($gasSlip['destinations'] ?? []),
                      ENT_QUOTES
                  ) ?>'>

                <input type="hidden"
                       name="vehicle_category[]"
                       class="vehicle-category">

                <button 
                    type="button" 
                    class="btn btn-sm btn-outline-primary"
                    data-id="<?= $gasSlip['id'] ?>">
                    👁 View (<span class="dest-count"><?=$gasSlip['route_count']?? 0 ?></span>)
                </button>

                </td>

                <!-- FUEL REQUEST -->
                <td class="text-center fuel-cell">
                  <input type="hidden" name="transaction_type[]" class="transaction-type"
                         value="<?= ($gasSlip['transaction_type'] ?? 'normal') === 'advance' ? 'advance' : 'normal' ?>">

                  <!-- REQUIRED: must default to [] -->
                  <input type="hidden"
                        name="fuel_requests[]"
                        class="fuel-data"
                        value='<?= htmlspecialchars(json_encode($fuelRows ?? []), ENT_QUOTES) ?>'>

                  <button type="button"
                          class="btn btn-sm btn-outline-primary fuel-btn">
                    👁 View (<span class="fuel-count">0</span>)
                  </button>
                  <div class="advance-fuel-badge d-none mt-1"><span class="badge bg-warning text-dark">ADVANCE</span></div>

                </td>

                </tr>
                </tbody>

                <tfoot>
                  <tr>
                    <td colspan="7">
                      <div class="d-flex align-items-center justify-content-between">

                        <!-- Left -->
                        <button type="button"
                                id="btnAddRow"
                                class="btn btn-sm btn-outline-primary">
                          <i class="fas fa-plus"></i> Add Row
                        </button>

                        <!-- Right -->
                        <button type="submit"
                                name="save_gasslip"
                                id="btnSave"
                                class="btn btn-primary">
                          Submit Gas Slip
                        </button>
                        
                      </div>
                    </td>

                  </tr>
                </tfoot>

            </table>

            <pre id="templateOutput" class="mt-2"></pre>

        </div>

      </form>

    </main>

</div>

<!-- /* ================================ 
   VEHICLE SELECTION MODAL
================================ */-->
<div class="modal fade" id="vehicleModal" tabindex="-1">

  <div class="modal-dialog modal-xl modal-dialog-scrollable">

    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title">Select Vehicle</h5>
        <button type="button"
                class="btn-close"
                data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        <!-- Filters -->
        <div class="d-flex gap-2 mb-3">

          <select id="filterCategory" class="form-select">
            <option value="">All Categories</option>
            <option value="4-wheels">4-wheels</option>
            <option value="2-wheels">2-wheels</option>
            <option value="trucks">Trucks</option>
          </select>

          <select id="filterOwnership" class="form-select">
            <option value="">All Ownership</option>
            <option value="coop-owned">Coop-owned</option>
            <option value="private">Private</option>
          </select>

          <input type="text"
                 id="vehicleSearch"
                 class="form-control"
                 placeholder="Search vehicle">

        </div>

        <!-- Vehicle Table -->
        <table class="styled-table w-100" id="vehicleTable">

          <thead>
            <tr>
              <th style="width:40px">#</th>
              <th>Plate</th>
              <th>Brand</th>
              <th>Model</th>
              <th>Category</th>
              <th>Ownership</th>
              <th>Fuel Eff. (Km/L)</th>
            </tr>
          </thead>

          <tbody>

            <?php foreach ($vehicle_options as $v): ?>

              <tr
                data-id="<?= (int)$v['id'] ?>"
                data-category="<?= $v['category'] ?>"
                data-ownership="<?= $v['ownership'] ?>"
                data-idling-rate="<?= $v['idling_rate'] ?>"

                onclick="selectVehicleFromModal(
                  this,
                  <?= (int)$v['id'] ?>,
                  '<?= htmlspecialchars($v['plate_no']) ?>',
                  '<?= htmlspecialchars($v['brand']) ?>',
                  '<?= htmlspecialchars($v['model']) ?>',
                  '<?= $v['km_per_liter'] ?>',
                  '<?= $v['category'] ?>'
                )"

                style="cursor:pointer"
              >

                <td class="row-number"></td>

                <td><?= htmlspecialchars($v['plate_no']) ?></td>
                <td><?= htmlspecialchars($v['brand']) ?></td>
                <td><?= htmlspecialchars($v['model']) ?></td>
                <td><?= htmlspecialchars($v['category']) ?></td>
                <td><?= htmlspecialchars($v['ownership']) ?></td>
                <td><?= htmlspecialchars($v['km_per_liter']) ?></td>

              </tr>

            <?php endforeach; ?>

          </tbody>

        </table>

      </div>

    </div>

  </div>

</div>

<!-- ================================
     DESTINATIONS MODAL
================================ -->
<div class="modal fade" id="destinationsModal" tabindex="-1">

  <div class="modal-dialog modal-lg modal-dialog-scrollable">

    <div class="modal-content">

      <div class="modal-header">

        <h5 class="modal-title">Select Destinations</h5>

        <button type="button"
                class="btn-close"
                data-bs-dismiss="modal"></button>

      </div>

      <div class="modal-body">

        <!-- Origin -->
        <div class="mb-3 d-flex align-items-center gap-2">

          <!-- <strong class="text-nowrap fs-5">Origin:</strong> -->

          <h6 class="text-nowrap mb-2">
            Origin:
          </h6>

          <span id="destOriginDisplay"
                class="origin-text fs-5 fw-semibold"></span>

        </div>

        <!-- Selected Destinations -->
        <div class="mb-3">

          <table class="styled-table excel-table"
                 id="selectedDestinationsTable">

            <thead class="table-light">

              <tr>
                <th style="width:40px">#</th>
                <th>Destination</th>
                <th>KM</th>
                <th>Action</th>
              </tr>

            </thead>

            <tbody>

              <tr>

                <td colspan="3"
                    class="text-center text-muted">
                  No destinations selected
                </td>

              </tr>

            </tbody>

          </table>

        </div>
        
        <!-- Header row -->
        <div class="d-flex align-items-center justify-content-between mb-2">

          <h6 class="mb-0 text-nowrap">
            Available Destinations:
          </h6>

          <div class="form-check mb-0">

            <input
              class="form-check-input"
              type="checkbox"
              id="useRoutes"
              <?php if ($editMode && $gasSlip['category'] === '2-wheels') echo 'checked'; ?> 
            >

            <label class="form-check-label"
                   for="useRoutes">
              Use approved routes
            </label>

          </div>

        </div>

        <!-- =================================================
             SEARCH DESTINATION
        ================================================= -->
        <div class="mb-2">

          <input
            type="text"
            id="destinationSearch"
            class="form-control"
            placeholder="Search route or destination..."
            autocomplete="off">

        </div>

        <!-- Destination list -->
        <div id="destinationList"
            class="border rounded p-2"
            style="max-height:260px; overflow:auto;">

          <!-- checkboxes injected here -->

        </div>

      </div>

      <div class="modal-footer">

        <button type="button"
                class="btn btn-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button"
                class="btn btn-primary"
                id="saveDestinationsBtn">
          Save Destinations
        </button>

      </div>

    </div>

  </div>

</div>

<!-- ===================== -->
<!-- 🔥 FUEL REQUEST MODAL -->
<!-- ===================== -->
<div class="modal fade" id="fuelModal" tabindex="-1">

  <div class="modal-dialog modal-lg modal-dialog-scrollable">

    <div class="modal-content">

      <div class="modal-header">

        <h5 class="modal-title">Fuel Requests</h5>

        <button type="button"
                class="btn-close"
                data-bs-dismiss="modal"></button>

      </div>

      <div class="modal-body">
        <label class="advance-withdrawal-card form-switch mb-3" for="advanceWithdrawal">
          <input type="checkbox" class="form-check-input advance-withdrawal-switch" id="advanceWithdrawal"
                 role="switch" aria-labelledby="advanceWithdrawalLabel" aria-describedby="advanceWithdrawalHelp">
          <i class="fas fa-gas-pump advance-withdrawal-icon" aria-hidden="true"></i>
          <span class="advance-withdrawal-copy">
            <span class="d-block fw-semibold" id="advanceWithdrawalLabel">Advance Withdrawal</span>
            <span class="small d-block advance-withdrawal-help" id="advanceWithdrawalHelp">
              <span class="advance-withdrawal-off">Enable for fuel that has already been withdrawn.</span>
              <span class="advance-withdrawal-on">Enter the actual quantity of fuel already withdrawn.</span>
            </span>
          </span>
        </label>
        <div id="fuelRequestError" class="alert alert-danger d-none" role="alert"></div>

        <table class="styled-table excel-table">

          <thead class="table-light">

            <tr>
              <th style="width:40px">#</th>
              <th>Fuel Item</th>
              <th style="width:30%" id="fuelQuantityHeading">Qty</th>
              <th style="width:80px">Action</th>
            </tr>

          </thead>

          <tbody id="fuelRequestBody">
            <!-- rows injected by JS -->
          </tbody>

        </table>

        <button type="button"
                class="btn btn-sm btn-outline-success mt-2"
                id="addFuelRowBtn"
                onclick="addFuelRow()">
          + Add Fuel Row
        </button>

      </div>

      <div class="modal-footer">

        <button type="button"
                class="btn btn-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button"
                class="btn btn-primary"
                id="saveFuelBtn">
          Save Fuel Requests
        </button>

      </div>

    </div>

  </div>

</div>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/notifications.js"></script>

<?php

$areaName = '';

if (!empty($_SESSION['area'])) {

    $stmtArea = $conn->prepare("
        SELECT area_name
        FROM areas
        WHERE id = ?
        LIMIT 1
    ");

    $stmtArea->bind_param("i", $_SESSION['area']);
    $stmtArea->execute();

    $areaResult = $stmtArea->get_result()->fetch_assoc();

    $areaName = $areaResult['area_name'] ?? '';
}

?>

<script>

  window.APP = {

    USER_ORIGIN_NAME:
      <?= json_encode($areaName) ?>,

    USER_ORIGIN:
      <?= json_encode($_SESSION['area'] ?? '') ?>,

    USER_ID:
      <?= json_encode($_SESSION['user_id'] ?? 0) ?>

  };

  window.TEMPLATE_ID =
    <?= $templateId ?>;

  window.APP_FUEL_ITEMS =
    <?= json_encode(
      is_array($fuel_items)
        ? array_map(function ($f) {
            return [
              'id'        => (int) ($f['id'] ?? 0),
              'name'      => (string) ($f['name'] ?? ''),
              'unit'      => (string) ($f['unit'] ?? '')
            ];
          }, $fuel_items)
        : []
    ) ?>;

</script>

<script src="assets/js/app-ui.js?v=<?= filemtime(__DIR__ . '/assets/js/app-ui.js') ?>"></script>
<script src="assets/js/grid.js?v=<?= filemtime(__DIR__ . '/assets/js/grid.js') ?>"></script>
<script src="assets/js/destinations.js?v=<?= filemtime(__DIR__ . '/assets/js/destinations.js') ?>"></script>
<script src="assets/js/fuel_requests.js?v=<?= filemtime(__DIR__ . '/assets/js/fuel_requests.js') ?>"></script>
<script src="assets/js/vehicles.js?v=<?= filemtime(__DIR__ . '/assets/js/vehicles.js') ?>"></script>
<script src="assets/js/templates.js?v=<?= filemtime(__DIR__ . '/assets/js/templates.js') ?>"></script>
<script src="assets/js/template_loader.js?v=<?= filemtime(__DIR__ . '/assets/js/template_loader.js') ?>"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script>

  // ===============================
  // FORM SAFETY GUARDS (SWEETALERT)
  // ===============================

  document.getElementById('destOriginDisplay').textContent =
    USER_ORIGIN_NAME;

  const form =
    document.getElementById('gasSlipForm');

  const saveBtn =
    document.getElementById('btnSave');

  if (form && saveBtn) {

    window.isDirty = false;

    const assignedRecommenderIsValid = <?= $assignedRecommenderIsValid ? 'true' : 'false' ?>;
    const eligibleRecommenders = <?= json_encode(
      array_map(static function ($recommender) {
        return [
          'id' => (int) $recommender['id'],
          'name' => $recommender['full_name']
        ];
      }, $eligibleRecommenders),
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    const escapeHtml = (value) => String(value).replace(/[&<>'"]/g, character => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
    })[character]);

    const finalizeGasSlipSubmission = () => {
      form.querySelectorAll(gasSlipDateSelector).forEach(updateGasSlipDateRules);
      if (!form.reportValidity()) return;
      saveBtn.disabled = true;
      window.isDirty = false;
      form.submit();
    };

    const duplicateStatusClass = (status) => {
      const classes = {
        draft: 'duplicate-slip-status--draft',
        pending: 'duplicate-slip-status--pending',
        recommended: 'duplicate-slip-status--recommended',
        approved: 'duplicate-slip-status--approved',
        printed: 'duplicate-slip-status--printed',
        rejected: 'duplicate-slip-status--rejected',
        cancelled: 'duplicate-slip-status--cancelled'
      };
      return classes[String(status).toLowerCase()] || 'duplicate-slip-status--default';
    };

    const formatDuplicateDate = (value) => {
      const date = new Date(`${value}T00:00:00`);
      return Number.isNaN(date.getTime())
        ? escapeHtml(value)
        : date.toLocaleDateString('en-US', {
          month: 'short', day: 'numeric', year: 'numeric'
        });
    };

    const renderDuplicateSlipCard = (duplicate) => {
        if (duplicate.source === 'batch') {
          return `<article class="duplicate-slip-card duplicate-slip-card--batch">
            <div class="duplicate-slip-header">
              <span class="duplicate-slip-number">CURRENT BATCH · ROW ${escapeHtml(duplicate.row)}</span>
              <span class="duplicate-slip-status duplicate-slip-status--batch">REPEATED</span>
            </div>
            <div class="duplicate-slip-destination">Matches row(s): ${duplicate.duplicate_rows.map(escapeHtml).join(', ')}</div>
          </article>`;
        }

        const viewLink = duplicate.can_view && duplicate.view_url
          ? `<div class="duplicate-slip-actions"><a target="_blank" rel="noopener" href="${escapeHtml(duplicate.view_url)}">View Gas Slip <span aria-hidden="true">→</span></a></div>`
          : '';

        return `<article class="duplicate-slip-card">
          <div class="duplicate-slip-header">
            <div>
              <div class="duplicate-slip-label">Gas Slip No.</div>
              <div class="duplicate-slip-number">${escapeHtml(duplicate.gas_slip_id)}</div>
            </div>
            <span class="duplicate-slip-status ${duplicateStatusClass(duplicate.status)}">${escapeHtml(String(duplicate.status).toUpperCase())}</span>
          </div>
          <div class="duplicate-slip-vehicle">${escapeHtml(duplicate.plate_no)}</div>
          <div class="duplicate-slip-destination">${duplicate.destinations.map(escapeHtml).join(', ')}</div>
          <div class="duplicate-slip-meta">
            <div><span>${duplicate.transaction_type === 'advance' ? 'Fuel Claimed Date' : 'Valid until'}</span><strong>${formatDuplicateDate(duplicate.validity_until)}</strong></div>
            <div><span>Created by</span><strong>${escapeHtml(duplicate.created_by)}</strong></div>
          </div>
          ${viewLink}
        </article>`;
    };

    const showDuplicateWarning = (duplicates) => {
      const databaseMatches = duplicates.filter(duplicate => duplicate.source === 'database').length;
      const subtitle = databaseMatches === 1
        ? 'A matching gas slip was created today.'
        : databaseMatches > 1
          ? `${databaseMatches} matching gas slips were created today.`
          : 'Matching entries were found in the current batch.';
      const reviewText = duplicates.length === 1
        ? 'Review the existing slip before continuing.'
        : 'Review the existing slips before continuing.';
      const details = duplicates.map(renderDuplicateSlipCard).join('');

      Swal.fire({
        title: duplicates.length === 1 ? 'Possible Duplicate Gas Slip' : 'Possible Duplicate Gas Slips',
        html: `<p class="duplicate-slip-subtitle">${subtitle}</p><div class="duplicate-slip-list">${details}</div><p class="duplicate-slip-review">${reviewText}</p>`,
        icon: 'warning',
        width: 'min(560px, calc(100% - 2rem))',
        customClass: { popup: 'duplicate-slip-dialog' },
        showCancelButton: true,
        confirmButtonText: 'Continue Anyway',
        cancelButtonText: 'Cancel / Review',
        reverseButtons: true
      }).then(result => {
        if (!result.isConfirmed) {
          saveBtn.disabled = false;
          return;
        }

        let confirmationInput = form.querySelector('[name="duplicate_confirmed"]');
        if (!confirmationInput) {
          confirmationInput = document.createElement('input');
          confirmationInput.type = 'hidden';
          confirmationInput.name = 'duplicate_confirmed';
          form.appendChild(confirmationInput);
        }
        confirmationInput.value = '1';
        finalizeGasSlipSubmission();
      });
    };

    const submitGasSlip = async () => {
      saveBtn.disabled = true;

      try {
        const response = await fetch('check_duplicate_gas_slips.php', {
          method: 'POST',
          body: new FormData(form)
        });
        const result = await response.json();

        if (!result.success) {
          throw new Error(result.message || 'Unable to check for duplicate gas slips.');
        }

        if (result.duplicate) {
          showDuplicateWarning(result.duplicates || []);
          return;
        }

        finalizeGasSlipSubmission();
      } catch (error) {
        saveBtn.disabled = false;
        Swal.fire({
          icon: 'error',
          title: 'Duplicate Check Failed',
          text: error.message || 'Unable to check for possible duplicate gas slips. Please try again.'
        });
      }
    };

    const confirmGasSlipSubmission = () => {
      if (saveBtn.disabled) return;
      saveBtn.disabled = true;
      Swal.fire({
        title: 'Save Gas Slip?',
        text: 'Please confirm that all details are correct.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Save',
        cancelButtonText: 'Review',
        reverseButtons: true
      }).then(result => {
        if (result.isConfirmed) {
          submitGasSlip();
        } else {
          saveBtn.disabled = false;
        }
      });
    };

    const requestAssignedRecommender = () => {
      if (saveBtn.disabled) return;
      if (eligibleRecommenders.length === 0) {
        Swal.fire({
          icon: 'error',
          title: 'No Recommender Available',
          text: 'No recommender is currently available for your department/area. Please contact the administrator.'
        });
        return;
      }

      const options = eligibleRecommenders.map(recommender =>
        `<option value="${recommender.id}">${escapeHtml(recommender.name)}</option>`
      ).join('');

      saveBtn.disabled = true;
      Swal.fire({
        title: 'Recommender Required',
        html: `Please select your assigned recommender before submitting this gas slip.
          <select id="assignedRecommenderSelect" class="swal2-select">\n<option value="">Select Recommender</option>${options}</select>`,
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: 'Save & Submit',
        cancelButtonText: 'Cancel',
        preConfirm: () => {
          const recommenderId = document.getElementById('assignedRecommenderSelect').value;
          if (!recommenderId) {
            Swal.showValidationMessage('Please select a recommender.');
            return false;
          }
          return recommenderId;
        }
      }).then(result => {
        saveBtn.disabled = false;
        if (!result.isConfirmed) return;

        let assignmentInput = form.querySelector('[name="assigned_recommender_id"]');
        if (!assignmentInput) {
          assignmentInput = document.createElement('input');
          assignmentInput.type = 'hidden';
          assignmentInput.name = 'assigned_recommender_id';
          form.appendChild(assignmentInput);
        }
        assignmentInput.value = result.value;
        confirmGasSlipSubmission();
      });
    };
       
    // Mark form as dirty
    form.querySelectorAll(
      'input, select, textarea'
    ).forEach(el => {

      el.addEventListener(
        'change',
        () => window.isDirty = true
      );

    });

    // Leave warning
    window.addEventListener(
      'beforeunload',
      (e) => {

        if (!window.isDirty) return;

        e.preventDefault();
        e.returnValue = '';

      }
    );
          
    // Submit handler
    form.addEventListener(
      'submit',
      (e) => {

        e.preventDefault();
        if (saveBtn.disabled) return;

        let errors = [];

        const rows =
          document.querySelectorAll(
            '#gasSlipGrid tbody tr'
          );

        rows.forEach((row, index) => {

          const rowNum = index + 1;

          const vehicle =
            row.querySelector(
              '[name="vehicle_id[]"]'
            )?.value;

          const destData =
            row.querySelector(
              '.destinations-data'
            )?.value;

          const purpose =
            row.querySelector(
              '[name="purpose[]"]'
            )?.value.trim();

          const requestedBy =
            row.querySelector(
              '[name="requested_by[]"]'
            )?.value.trim();

          const fuelData =
            row.querySelector(
              '.fuel-data'
            )?.value;

          let fuelItems = [];
          let destinations = [];

          try {

            fuelItems = fuelData
              ? JSON.parse(fuelData)
              : [];

          } catch (err) {

            console.error(
              'Fuel JSON ERROR:',
              err
            );

          }

          try {

            destinations = destData
              ? JSON.parse(destData)
              : [];

          } catch (err) {

            console.error(
              'Destination JSON ERROR:',
              err
            );

          }

          // =====================================================
          // FULL DEBUG
          // =====================================================

          console.log(
            '=========================='
          );

          console.log(
            'ROW:',
            rowNum
          );

          console.log(
            'VEHICLE:',
            vehicle
          );

          console.log(
            'DEST RAW:',
            destData
          );

          console.log(
            'DEST ARRAY:',
            destinations
          );

          console.log(
            'DEST COUNT:',
            destinations.length
          );

          console.log(
            'FUEL RAW:',
            fuelData
          );

          console.log(
            'FUEL ARRAY:',
            fuelItems
          );

          console.log(
            'FUEL COUNT:',
            fuelItems.length
          );

          console.log(
            'PURPOSE:',
            purpose
          );

          console.log(
            'REQUESTED BY:',
            requestedBy
          );

          console.log(
            '=========================='
          );

          let rowErrors = [];

          if (row.querySelector('.transaction-type')?.value === 'advance') {
            const error = advanceFuelError(row, fuelItems);
            if (error) errors.push(`Row ${rowNum}: ${error}`);
          }

          if (!vehicle)
            rowErrors.push('Vehicle');

          if (destinations.length === 0)
            rowErrors.push('Destination');

          if (!purpose)
            rowErrors.push('Purpose');

          if (!requestedBy)
            rowErrors.push('Requested By');

          if (fuelItems.length === 0)
            rowErrors.push('Fuel Items');

          if (rowErrors.length > 0) {

            errors.push(
              `Row ${rowNum}: ${rowErrors.join(', ')}`
            );

            row.classList.add(
              'table-danger'
            );

          } else {

            row.classList.remove(
              'table-danger'
            );

          }

        });

        if (errors.length > 0) {

          Swal.fire({

            icon: 'error',

            title: 'Incomplete Gas Slip',

            html: errors.join('<br>')

          });

          return;

        }

        if (assignedRecommenderIsValid) {
          confirmGasSlipSubmission();
        } else {
          requestAssignedRecommender();
        }

      }
    );

  }

  document.getElementById('btnAddRow')
    .addEventListener('click', () => {

      const tbody =
        document.querySelector(
          '#gasSlipGrid tbody'
        );

      const rows =
        tbody.querySelectorAll('tr');

      const newRow =
        rows[0].cloneNode(true);

      // clear inputs
      newRow.querySelectorAll('input')
        .forEach(i => i.value = '');

      // RESET counters
      const destCount =
        newRow.querySelector('.dest-count');

      if (destCount)
        destCount.textContent = '0';

      const fuelCount =
        newRow.querySelector('.fuel-count');

      if (fuelCount)
        fuelCount.textContent = '0';

      // Optional: clear hidden JSON fields
      newRow.querySelectorAll(
        'input[type="hidden"]'
      ).forEach(i => i.value = '');

      const transactionType = newRow.querySelector('.transaction-type');
      if (transactionType) transactionType.value = 'normal';
      newRow.querySelector('.advance-fuel-badge')?.classList.add('d-none');
      // Do not inherit route or vehicle calculation metadata from the source row.
      for (const key of Object.keys(newRow.dataset)) delete newRow.dataset[key];

      // Auto set validity
      setValidityPlusOne(newRow);
      updateGasSlipDateRules(newRow.querySelector('input[name="validity_until[]"]'));

      tbody.appendChild(newRow);

      renumberRows();

    });

  function setValidityPlusOne(row) {

    const issuedInput =
      row.querySelector(
        'input[name="date_issued[]"]'
      );

    const validityInput =
      row.querySelector(
        'input[name="validity_until[]"]'
      );

    if (!validityInput) return;

    const baseDate =
      issuedInput?.value
        ? new Date(issuedInput.value)
        : new Date();

    baseDate.setDate(
      baseDate.getDate() + 1
    );

    validityInput.value =
      baseDate.toISOString()
        .split('T')[0];

  }

  function renumberRows() {

    const rows =
      document.querySelectorAll(
        '#gasSlipGrid tbody tr'
      );

    rows.forEach((row, index) => {

      row.querySelector(
        '.row-number'
      ).textContent = index + 1;

      const removeBtn =
        row.querySelector(
          '.remove-row'
        );

      removeBtn.style.visibility =
        index === 0
          ? 'hidden'
          : 'visible';

    });

  }

  document.addEventListener(
    'click',
    function (e) {

      if (
        !e.target.classList.contains(
          'remove-row'
        )
      ) return;

      const tbody =
        document.querySelector(
          '#gasSlipGrid tbody'
        );

      const rows =
        tbody.querySelectorAll('tr');

      if (rows.length === 1) return;

      e.target
        .closest('tr')
        .remove();

      renumberRows();

    }
  );

</script>

</body>
</html>
