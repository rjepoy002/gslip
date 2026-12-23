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

<body class="gas-slip-create">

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

        <div class="panel-container create-slip-panel">
            <div class="page-header mb-2">
            <div class="gas-slip-title-line">
              <span class="gas-slip-mobile-only gas-slip-menu-slot"></span>
              <h1 class="mb-1"><i class="gas-slip-desktop-only fa-solid fa-file-circle-plus me-2" aria-hidden="true"></i>Create Gas Slip</h1>
            </div>
            <p class="page-subtitle mb-1">
                Create and submit fuel requisition slips.
            </p>


            <div class="d-flex justify-content-between align-items-center text-muted small flex-wrap gap-2 gas-slip-header-meta">

            <!-- Left -->
            <div class="gas-slip-issued">
              <i class="gas-slip-desktop-only fa-regular fa-calendar me-1" aria-hidden="true"></i><strong>Date Issued:</strong>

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
              <div class="d-flex align-items-center gap-2 gas-slip-template-actions">

                <i class="gas-slip-desktop-only fa-regular fa-copy template-icon" aria-hidden="true"></i>
                <select id="quickTemplateLoad" aria-label="Select Template"
                        class="form-select form-select-sm">
                  <option value="">Select Template</option>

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
                        aria-label="Save Template"
                        data-bs-toggle="modal"
                        data-bs-target="#templateModal">
                  <i class="fas fa-bookmark me-1" aria-hidden="true"></i>
                  <span class="gas-slip-desktop-only">Save Template</span><span class="gas-slip-mobile-only">Save</span>
                </button>

              </div>

            </div>

            </div>
            <?php if ($editMode): ?>
                <input type="hidden" name="gas_slip_id" value="<?= $gasSlip['id'] ?>">
            <?php endif; ?>

            <div class="slip-section">
              <h2 id="slipDetailsTitle">Gas Slip Details</h2>
              <span aria-hidden="true">&middot;</span>
              <span data-slip-count role="status">1 gas slip</span>
            </div>
            <table class="styled-table excel-table" id="gasSlipGrid" aria-label="Gas Slip Details">
                <thead>
                <tr class="sub-header">
                <th>#</th>
                <th>Validity Until<button type="button" class="validity-date-help ms-1"
                  aria-label="For Advance Withdrawal, enter the actual date the fuel was claimed at the gas station. Advance withdrawals do not expire."><i class="fa-solid fa-circle-info" aria-hidden="true"></i></button></th>
                <th>Purpose</th>
                <th>Requested By</th>

                <th>Vehicle</th>
                <th>Destinations</th>
                <th>Fuel Request</th>
                </tr>
                </thead>

                <tbody>
                <tr>
                <td class="text-center row-index">
                  <span class="row-number">1</span>
                  <button type="button" class="gas-slip-mobile-only gas-slip-card-toggle" aria-expanded="true">
                    <span class="gas-slip-card-number">01</span>
                    <span class="gas-slip-card-heading">
                      <span class="gas-slip-card-title">
                        <span data-card-plate></span> · <span data-card-model></span> · <span data-card-date></span>
                      </span>
                      <span class="gas-slip-card-summary">
                        <span data-card-advance hidden>Advance</span>
                        <span data-card-requester></span> · <span data-card-note></span>
                      </span>
                    </span>
                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                  </button>
                  <button type="button"
                          class="btn btn-sm text-danger remove-row"
                          title="Remove gas slip" aria-label="Remove gas slip"
                          style="visibility:hidden; font-weight: 800;">
                    <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                  </button>
                </td>

                <!-- SLIP DETAILS -->
                <td class="gas-slip-date-cell">
                    <div class="gas-slip-mobile-only gas-slip-field-label">
                      Validity Until<button type="button" class="validity-date-help ms-1"
                        aria-label="For Advance Withdrawal, enter the actual date the fuel was claimed at the gas station. Advance withdrawals do not expire."><i class="fa-solid fa-circle-info" aria-hidden="true"></i></button>
                    </div>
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

                    <div class="gas-slip-date-control">
                      <input type="date"
                            name="validity_until[]"
                            aria-label="Validity Until"
                            class="table-input"
                            value="<?= htmlspecialchars($validityValue) ?>">
                      <i class="gas-slip-mobile-only gas-slip-calendar-icon fa-regular fa-calendar" aria-hidden="true"></i>
                    </div>
                </td>

                <td class="request-purpose-cell">
                    <span class="gas-slip-mobile-only gas-slip-field-label">Purpose</span>
                    <button type="button" class="gas-slip-mobile-only gas-slip-card-control gas-slip-purpose-preview"
                            aria-haspopup="dialog" aria-controls="requestPurposeModal">
                      <span data-card-purpose>Enter purpose...</span>
                      <i class="fa-solid fa-pen" aria-hidden="true"></i>
                    </button>
                    <input type="text"
                          name="purpose[]"
                          aria-label="Purpose" placeholder="Enter purpose"
                          role="button"
                          aria-haspopup="dialog"
                          aria-controls="requestPurposeModal"
                          readonly
                          class="excel-input"
                          value="<?= $editMode && isset($gasSlip['purpose'])
                              ? htmlspecialchars($gasSlip['purpose'])
                              : '' ?>">
                    <i class="fa-solid fa-up-right-and-down-left-from-center request-purpose-indicator" aria-hidden="true"></i>
                </td>

                <td class="gas-slip-requester-cell">
                    <span class="gas-slip-mobile-only gas-slip-field-label">Requested By</span>
                    <input type="text"
                          name="requested_by[]"
                          aria-label="Requested By"
                          placeholder="Enter full name"
                          class="excel-input"
                          value="<?= $editMode && isset($gasSlip['requested_by'])
                              ? htmlspecialchars($gasSlip['requested_by'])
                              : '' ?>">
                </td>

                <!-- VEHICLE -->
                <td class="vehicle-cell">
                  <span class="gas-slip-mobile-only gas-slip-trip-heading">Trip &amp; Fuel Details</span>
                  <button type="button" class="gas-slip-mobile-only gas-slip-summary-row gas-slip-vehicle-preview"
                          aria-haspopup="dialog" aria-controls="vehicleModal">
                    <span class="gas-slip-summary-icon" aria-hidden="true"><i class="fa-solid fa-car" data-card-vehicle-icon></i></span>
                    <span class="gas-slip-summary-copy">
                      <span class="gas-slip-summary-label">Vehicle</span>
                      <strong data-card-vehicle>Select vehicle</strong>
                      <span class="gas-slip-summary-secondary" data-card-vehicle-model></span>
                    </span>
                    <i class="fa-solid fa-chevron-right gas-slip-summary-chevron" aria-hidden="true"></i>
                  </button>

                  <input type="hidden"
                         name="vehicle_id[]"
                         value="<?= $editMode ? htmlspecialchars($gasSlip['vehicle_id']) : '' ?>">

                  <input type="text"
                        class="excel-input vehicle-display"
                        placeholder="Select vehicle" aria-label="Vehicle"
                        aria-haspopup="dialog" aria-controls="vehicleModal"
                        value="<?= $editMode ? htmlspecialchars($gasSlip['plate_no'] . " - " . $gasSlip['brand'] . " " . $gasSlip['model']) : '' ?>"
                        readonly>

                  <i class="gas-slip-desktop-only fa-solid fa-chevron-down vehicle-caret" aria-hidden="true"></i>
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
                    data-id="<?= (int) ($gasSlip['id'] ?? 0) ?>"
                    aria-haspopup="dialog" aria-controls="destinationsModal">
                    <span class="gas-slip-desktop-only"><i class="fa-solid fa-location-dot me-1" aria-hidden="true"></i><span data-selection-label>Add</span></span>
                    <span hidden class="dest-count">0</span>
                    <span class="gas-slip-mobile-only gas-slip-summary-row">
                      <span class="gas-slip-summary-icon" aria-hidden="true"><i class="fa-solid fa-route"></i></span>
                      <span class="gas-slip-summary-copy">
                        <span class="gas-slip-summary-label">Route / Destination</span>
                        <strong data-card-route>Select destination</strong>
                        <span class="gas-slip-summary-secondary" data-card-distance></span>
                      </span>
                      <i class="fa-solid fa-chevron-right gas-slip-summary-chevron" aria-hidden="true"></i>
                    </span>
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
                          class="btn btn-sm btn-outline-primary fuel-btn" aria-haspopup="dialog" aria-controls="fuelModal">
                    <span class="gas-slip-desktop-only"><i class="fa-solid fa-gas-pump me-1" aria-hidden="true"></i><span data-selection-label>Add</span></span>
                    <span hidden class="fuel-count">0</span>
                    <span class="gas-slip-mobile-only gas-slip-summary-row">
                      <span class="gas-slip-summary-icon" aria-hidden="true"><i class="fa-solid fa-gas-pump"></i></span>
                      <span class="gas-slip-summary-copy">
                        <span class="gas-slip-summary-label">Fuel Request</span>
                        <span data-card-fuel>Configure fuel request</span>
                      </span>
                      <i class="fa-solid fa-chevron-right gas-slip-summary-chevron" aria-hidden="true"></i>
                    </span>
                  </button>
                  <div class="advance-fuel-badge d-none mt-1"><span class="badge">Advance</span></div>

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
                          <i class="fas fa-plus" aria-hidden="true"></i> Add Gas Slip
                        </button>

                        <button type="submit"
                                name="save_gasslip"
                                id="btnSave"
                                class="btn btn-primary">
                          <i class="fa-solid fa-paper-plane me-1" aria-hidden="true"></i>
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

<div class="modal" id="requestPurposeModal" tabindex="-1" aria-labelledby="requestPurposeTitle" aria-describedby="requestPurposeHint" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <i class="fa-solid fa-file-pen" aria-hidden="true"></i>
        <div>
          <h2 class="modal-title" id="requestPurposeTitle">Edit Purpose</h2>
          <p id="requestPurposeHint" class="mb-0">Enter the purpose of this gas slip.</p>
        </div>
        <button type="button" class="btn-close" data-editor-close aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <textarea id="modalPurpose" class="form-control" rows="5" aria-label="Purpose" placeholder="Enter purpose..."
                  aria-describedby="modalPurposeCount modalPurposeMessage"></textarea>
        <div id="modalPurposeCount" class="small text-end" data-editor-count></div>
        <p id="modalPurposeMessage" class="small mb-0" data-editor-message role="status" hidden></p>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-outline-secondary" data-editor-cancel>Cancel</button>
        <button type="button" class="btn btn-primary" data-editor-apply><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Apply Purpose</button>
      </div>
    </div>
  </div>
</div>

<!-- /* ================================
   VEHICLE SELECTION MODAL
 ================================ */-->
<div class="modal fade gas-slip-picker" id="vehicleModal" tabindex="-1" aria-labelledby="vehicleModalTitle">

  <div class="modal-dialog modal-xl modal-dialog-scrollable">

    <div class="modal-content">

      <div class="modal-header">
        <h5 class="modal-title" id="vehicleModalTitle"><i class="fa-solid fa-car" aria-hidden="true"></i> Select Vehicle</h5>
        <button type="button"
                class="btn-close"
                aria-label="Close"
                data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        <!-- Filters -->
        <div class="d-flex gap-2 gas-slip-vehicle-filters">
          <?php
          $vehicleFilters = [
            'Category' => [
              ['', 'All', 'All categories', 'fa-layer-group'],
              ['4-wheels', '4W', '4-wheel vehicles', 'fa-car'],
              ['2-wheels', '2W', '2-wheel vehicles', 'fa-motorcycle'],
              ['trucks', 'Trucks', 'Trucks', 'fa-truck'],
            ],
            'Ownership' => [
              ['', 'All', 'All ownership types', 'fa-list'],
              ['coop-owned', 'Coop', 'Cooperative-owned vehicles', 'fa-building'],
              ['private', 'Private', 'Private vehicles', 'fa-user'],
            ],
          ];
          foreach ($vehicleFilters as $group => $options): ?>
            <div class="btn-group vehicle-segments" id="filter<?= $group ?>"
                 role="radiogroup" aria-label="Vehicle <?= strtolower($group) ?>">
              <?php foreach ($options as [$value, $label, $description, $icon]):
                $filterId = 'vehicle' . $group . '-' . ($value ?: 'all');
              ?>
                <input class="btn-check" type="radio" name="vehicle<?= $group ?>"
                       id="<?= $filterId ?>" value="<?= $value ?>" autocomplete="off"
                       aria-label="<?= $description ?>" <?= $value === '' ? 'checked' : '' ?>>
                <label class="btn" for="<?= $filterId ?>" title="<?= $description ?>">
                  <i class="fa-solid <?= $icon ?>" aria-hidden="true"></i><?= $label ?>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>

          <div class="vehicle-search">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="text" id="vehicleSearch" class="form-control"
                   aria-label="Search vehicles" placeholder="Search vehicles">
          </div>
        </div>

        <div class="vehicle-results">
        <table class="w-100" id="vehicleTable">
          <thead>
            <tr>
              <th scope="col">No.</th>
              <th scope="col">Plate</th>
              <th scope="col">Vehicle</th>
              <th scope="col">Category</th>
              <th scope="col">Ownership</th>
              <th scope="col">Km/L</th>
            </tr>
          </thead>
          <tbody>

            <?php foreach ($vehicle_options as $v): ?>
              <?php
                $vehicleName = trim($v['brand'] . ' ' . $v['model']);
                $categoryLabel = ['2-wheels' => '2-Wheels', '4-wheels' => '4-Wheels', 'trucks' => 'Trucks'][$v['category']] ?? $v['category'];
                $ownershipLabel = ucfirst((string)$v['ownership']);
                $efficiencyLabel = is_numeric($v['km_per_liter']) ? number_format((float)$v['km_per_liter'], 2, '.', '') : '';
                $categoryIcon = ['2-wheels' => 'fa-motorcycle', 'trucks' => 'fa-truck'][$v['category']] ?? 'fa-car';
              ?>

              <tr
                data-id="<?= (int)$v['id'] ?>"
                data-category="<?= $v['category'] ?>"
                data-ownership="<?= $v['ownership'] ?>"
                data-efficiency="<?= htmlspecialchars((string)$v['km_per_liter']) ?>"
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

                <td class="row-number">
                  <span class="vehicle-row-number"></span>
                  <button type="button" class="gas-slip-mobile-only vehicle-list-card" aria-pressed="false">
                    <i class="fa-solid <?= $categoryIcon ?> vehicle-list-icon" aria-hidden="true"></i>
                    <span class="vehicle-list-text">
                      <strong><?= htmlspecialchars($v['plate_no']) ?></strong>
                      <span><?= htmlspecialchars($vehicleName) ?></span>
                      <span class="vehicle-list-meta">
                        <span><?= htmlspecialchars($categoryLabel) ?> &middot; <?= htmlspecialchars($ownershipLabel) ?></span>
                        <?php if ($efficiencyLabel !== ''): ?>
                          <span><?= $efficiencyLabel ?>&nbsp;km/L</span>
                        <?php endif; ?>
                      </span>
                    </span>
                    <i class="fa-solid fa-chevron-right vehicle-list-next" aria-hidden="true"></i>
                    <i class="fa-solid fa-check vehicle-list-selected" aria-hidden="true"></i>
                  </button>
                </td>

                <td data-label="Plate"><?= htmlspecialchars($v['plate_no']) ?></td>
                <td data-label="Vehicle"><?= htmlspecialchars($vehicleName) ?></td>
                <td data-label="Category"><?= htmlspecialchars($categoryLabel) ?></td>
                <td data-label="Ownership"><?= htmlspecialchars($ownershipLabel) ?></td>
                <td data-label="Km/L"><?= $efficiencyLabel ?></td>
              </tr>

            <?php endforeach; ?>

          </tbody>

        </table>
        <div id="vehicleEmpty" role="status" hidden>
          <i class="fa-solid fa-car" aria-hidden="true"></i>
          <strong><?= $vehicle_options ? 'No matching vehicles' : 'No vehicles available' ?></strong>
          <?php if ($vehicle_options): ?>Try another search or change the filters.<?php endif; ?>
        </div>
        </div>

      </div>

    </div>

  </div>

</div>

<!-- ================================
     DESTINATIONS MODAL
================================ -->
<div class="modal fade gas-slip-picker" id="destinationsModal" tabindex="-1" aria-labelledby="destinationsModalTitle">

  <div class="modal-dialog modal-lg modal-dialog-scrollable">

    <div class="modal-content">

      <div class="modal-header">

        <h5 class="modal-title" id="destinationsModalTitle"><i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> Select Destinations</h5>

        <button type="button"
                class="btn-close"
                aria-label="Close"
                data-bs-dismiss="modal"></button>

      </div>

      <div class="modal-body">

        <!-- Origin -->
        <dl class="destination-origin">
          <dt><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Origin:</dt>
          <dd id="destOriginDisplay"></dd>
        </dl>

        <h6 id="selectedDestinationHeading">Selected Destinations
          <span id="selectedDestinationCount" aria-live="polite">0</span>
        </h6>
        <div class="destination-selection">
          <table id="selectedDestinationsTable" aria-labelledby="selectedDestinationHeading">
            <thead>
              <tr>
                <th scope="col">#</th>
                <th scope="col">Destination</th>
                <th scope="col">KM</th>
                <th scope="col">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
          <p class="destination-empty" hidden>
            <i class="fa-solid fa-map-pin" aria-hidden="true"></i> No destinations selected.
          </p>
        </div>

        <div class="selected-destination-distance">
          <span><i class="fa-solid fa-route" aria-hidden="true"></i> Estimated Distance</span>
          <strong id="destinationDistance">0.00 km</strong>
        </div>

        <div class="destination-toolbar">
          <h6 id="availableDestinationHeading">Available Destinations</h6>
          <div class="form-check form-switch destination-route-switch">
            <input
              class="form-check-input"
              type="checkbox"
              id="useRoutes"
              role="switch"
              <?php if ($editMode && $gasSlip['category'] === '2-wheels') echo 'checked'; ?> 
            >

            <label class="form-check-label"
                   for="useRoutes">
              Use approved routes
            </label>

          </div>

        </div>

        <div class="destination-search">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input type="text" id="destinationSearch" class="form-control"
                 aria-label="Search routes or destinations"
                 placeholder="Search route or destination..." autocomplete="off">
        </div>

        <div id="destinationList" role="group" aria-labelledby="availableDestinationHeading"></div>
        <p class="destination-empty" id="destinationNoResults" role="status" hidden>
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> No matching destinations found.
        </p>
      </div>

      <div class="modal-footer">

        <button type="button"
                class="btn btn-outline-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button"
                class="btn btn-primary"
                id="saveDestinationsBtn">
          <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Destinations
        </button>

      </div>

    </div>

  </div>

</div>

<!-- ===================== -->
<!-- 🔥 FUEL REQUEST MODAL -->
<!-- ===================== -->
<div class="modal fade gas-slip-picker" id="fuelModal" tabindex="-1" aria-labelledby="fuelModalTitle">

  <div class="modal-dialog modal-lg modal-dialog-scrollable">

    <div class="modal-content">

      <div class="modal-header">

        <h5 class="modal-title" id="fuelModalTitle"><i class="fa-solid fa-gas-pump" aria-hidden="true"></i> Fuel Requests</h5>

        <button type="button"
                class="btn-close"
                aria-label="Close"
                data-bs-dismiss="modal"></button>

      </div>

      <div class="modal-body">
        <label class="advance-withdrawal-card form-switch" for="advanceWithdrawal">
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

        <table class="fuel-request-table" aria-labelledby="fuelModalTitle">
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col">Fuel Item</th>
              <th scope="col" id="fuelQuantityHeading">Qty</th>
              <th scope="col">Action</th>
            </tr>
          </thead>
          <tbody id="fuelRequestBody"></tbody>
        </table>

        <div class="fuel-row-actions">
          <button type="button" class="btn btn-sm btn-outline-success"
                  id="addFuelRowBtn" onclick="addFuelRow()">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Fuel
          </button>
          <span id="fuelRowCount" role="status"></span>
        </div>

        <p class="fuel-claim-notice">
          <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
          Fuel already claimed. Do not claim again.
        </p>
      </div>

      <div class="modal-footer">

        <button type="button"
                class="btn btn-outline-secondary"
                data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="button"
                class="btn btn-primary"
                id="saveFuelBtn">
          <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Fuel Requests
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
<script src="assets/js/gas-slip-cards.js?v=<?= filemtime(__DIR__ . '/assets/js/gas-slip-cards.js') ?>"></script>
<script src="assets/js/gas-slip-picker-layout.js?v=<?= filemtime(__DIR__ . '/assets/js/gas-slip-picker-layout.js') ?>"></script>
<script src="assets/js/request-details.js?v=<?= filemtime(__DIR__ . '/assets/js/request-details.js') ?>"></script>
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

    const finalizeGasSlipSubmission = async () => {
      if (window.requestDetails?.blockPending() || window.requestDetails?.validateInline() === false) {
        saveBtn.disabled = false;
        return;
      }
      form.querySelectorAll(gasSlipDateSelector).forEach(updateGasSlipDateRules);
      if (!form.reportValidity()) {
        saveBtn.disabled = false;
        return;
      }
      saveBtn.disabled = true;
      form.inert = true;
      try {
        const response = await fetch(form.action, {
          method: 'POST',
          headers: { Accept: 'application/json' },
          body: new FormData(form)
        });
        const result = await response.json();
        if (response.ok && result.success === true) {
          window.isDirty = false;
          window.location.assign('pending_gas_slips.php');
          return;
        }
        const failedRow = /^Row (\d+):/.exec(result.message || '');
        if (failedRow) window.gasSlipCards?.expand(document.querySelector('#gasSlipGrid tbody').rows[Number(failedRow[1]) - 1]);
        Swal.fire({ icon: 'error', title: 'Unable to Submit Gas Slip', text: result.message });
      } catch {
        Swal.fire({ icon: 'error', title: 'Unable to Confirm Submission',
          text: 'Check Pending Gas Slips before retrying. Your entries are still here.' });
      }
      form.inert = false;
      saveBtn.disabled = false;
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
      form.querySelector('[name="duplicate_confirmed"]')?.remove();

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
        iconHtml: '<i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>',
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

        if (!window.isDirty && !window.requestDetails?.hasUnapplied()) return;

        e.preventDefault();
        e.returnValue = '';

      }
    );
          
    function submissionIssues(row) {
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

      const issues = new Map();
      const fieldError = (label, selector, detail = '') => {
        const fields = [...row.querySelectorAll(selector)];
        const previous = issues.get(label);
        issues.set(label, {fields, detail: detail || previous?.detail});
      };

      const type = row.querySelector('[name="transaction_type[]"]')?.value;
      if (type !== 'normal' && type !== 'advance') {
        fieldError('Fuel Request', '.fuel-btn', 'Invalid gas slip transaction type.');
      } else if (type === 'advance') {
        const error = advanceFuelError(row, fuelItems);
        if (error) {
          fieldError('Fuel Request', '.fuel-btn', error);
        }
      }

      if (!vehicle)
        fieldError('Vehicle', '.gas-slip-vehicle-preview, .vehicle-display');

      if (destinations.length === 0)
        fieldError('Destinations', '.destination-cell button');

      if (!purpose)
        fieldError('Purpose', '.gas-slip-purpose-preview, input[name="purpose[]"]');

      if (!requestedBy)
        fieldError('Requested By', 'input[name="requested_by[]"]');

      if (fuelItems.length === 0)
        fieldError('Fuel Request', '.fuel-btn');

      // Follow the rendered field order, which differs on mobile.
      return new Map([...issues].sort(([, a], [, b]) => {
        if (!a.fields.length || !b.fields.length) return a.fields.length ? -1 : b.fields.length ? 1 : 0;
        const position = a.fields[0].compareDocumentPosition(b.fields[0]);
        return position & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
      }));
    }

    const flagged = new WeakSet();
    function highlight(row, issues) {
      row.querySelectorAll('[data-slip-error]').forEach(field => {
        field.removeAttribute('data-slip-error');
        if (!field.validity?.customError) field.removeAttribute('aria-invalid');
      });
      if (!issues.size) {
        flagged.delete(row);
        return;
      }
      flagged.add(row);
      for (const {fields} of issues.values()) {
        for (const field of fields) {
          field.setAttribute('data-slip-error', '');
          field.setAttribute('aria-invalid', 'true');
        }
      }
    }

    // Picker commits update hidden values, including when applying a template.
    const slips = form.querySelector('#gasSlipGrid tbody');
    function recheck(row) {
      if (flagged.has(row)) highlight(row, submissionIssues(row));
    }
    for (const name of ['input', 'change', 'gas-slip-editor-commit', 'gas-slip-transaction-change']) {
      slips.addEventListener(name, event => {
        const row = event.target.closest('tr');
        queueMicrotask(() => recheck(row));
      });
    }
    new MutationObserver(records => {
      const changed = new Set();
      for (const record of records) {
        if (record.type === 'attributes') changed.add(record.target.closest('tr'));
        for (const node of record.addedNodes) {
          // Cloning a marked row must not copy its validation state.
          if (!node.matches?.('tr') || flagged.has(node)) continue;
          if (node.querySelector('[data-slip-error]')) highlight(node, new Map());
        }
      }
      changed.forEach(recheck);
    }).observe(slips, {subtree: true, childList: true, attributes: true, attributeFilter: ['value']});

    function showIncomplete(entries) {
      const previous = document.activeElement;
      const summary = document.createElement('div');
      summary.textContent = 'Please complete the required fields.';
      const list = document.createElement('div');
      list.className = 'slip-issue-list';
      summary.append(list);
      let target;
      for (const {row, number, issues} of entries) {
        const button = document.createElement('button');
        button.type = 'button';
        const title = document.createElement('strong');
        title.textContent = `Gas Slip ${number}`;
        const count = document.createElement('small');
        count.textContent = `${issues.size} field${issues.size === 1 ? '' : 's'} to complete`;
        button.append(title, count);
        for (const [label, {detail}] of issues) {
          const item = document.createElement('span');
          item.textContent = detail ? label + ' - ' + detail : label;
          button.append(item);
        }
        button.addEventListener('click', () => {
          target = row;
          Swal.close();
        });
        list.append(button);
      }
      Swal.fire({
        icon: 'warning',
        iconHtml: '<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>',
        title: entries.length === 1 ? 'Incomplete Gas Slip' : 'Incomplete Gas Slips',
        html: summary,
        customClass: {popup: 'slip-validation'},
        confirmButtonText: '<i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Complete Details',
        returnFocus: false,
        preConfirm: () => { target = entries[0].row; },
        didClose() {
          if (!target || !slips.contains(target)) {
            previous?.focus();
            return;
          }
          window.gasSlipCards?.expand(target);
          const field = [...target.querySelectorAll('[data-slip-error]')].find(el => el.getClientRects().length);
          const mobile = matchMedia('(max-width: 991.98px)').matches;
          const focus = mobile && field?.matches('input:not([readonly])')
            ? target.querySelector('.gas-slip-card-toggle') : field;
          focus?.focus({preventScroll: true});
          (mobile ? target : field || target).scrollIntoView({block: mobile ? 'start' : 'center'});
        }
      });
    }

    // Submit handler
    form.addEventListener(
      'submit',
      (e) => {

        e.preventDefault();
        if (saveBtn.disabled) return;
        if (window.requestDetails?.blockPending() || window.requestDetails?.validateInline() === false) return;

        const errors = [];
        [...slips.rows].forEach((row, index) => {
          const issues = submissionIssues(row);
          highlight(row, issues);
          if (issues.size) errors.push({row, number: index + 1, issues});
        });
        if (errors.length) {
          showIncomplete(errors);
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
      window.gasSlipCards?.added(newRow);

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

      const remove = e.target.closest('#gasSlipGrid .remove-row');
      if (!remove) return;
      e.stopPropagation();

      const tbody =
        document.querySelector(
          '#gasSlipGrid tbody'
        );

      const rows =
        tbody.querySelectorAll('tr');

      const row = remove.closest('tr');
      if (rows.length === 1 || row === rows[0]) return;
      if (window.requestDetails?.blockPending(row)) return;
      row.remove();

      renumberRows();

    }
  );

</script>

</body>
</html>
