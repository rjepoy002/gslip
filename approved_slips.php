<?php
require_once __DIR__ . '/includes/display_format.php';
session_start();
$bulkPageContext = 'approved';

require_once 'includes/config.php';
require_once 'includes/gas_slip_access.php';
require_once 'includes/pagination_setup.php';
require_once 'includes/system_settings.php';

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

// Default: Include printed gas slips
if (!isset($_SESSION['show_printed'])) {
    $_SESSION['show_printed'] = 1;
}

$isAdmin            = ($role === 'admin');
$isRecommender      = !empty($_SESSION['is_recommender']);
$isApprover         = !empty($_SESSION['is_approver']);
$isPrivateApprover  = !empty($_SESSION['is_private_approver']);
$printOnceEnabled   = isPrintOnceEnabled($conn);

$showPrinted = !empty($_SESSION['show_printed']);

$search = isset($_SESSION['approved_slips_search'])
    ? trim($_SESSION['approved_slips_search'])
    : '';

$hasDates = !empty($_SESSION['date_from']) || !empty($_SESSION['date_to']);

$dateFrom = !empty($_SESSION['date_from'])
    ? $_SESSION['date_from']
    : null;

$dateTo = !empty($_SESSION['date_to'])
    ? $_SESSION['date_to']
    : null;


/* =========================================================
   FILTER CONDITIONS
========================================================= */

require_once __DIR__ . '/includes/bulk_processing.php';
$viewScope = gasSlipPermissionSql("view", $userId) . ' AND (' . bulkHistoryGroupSql($conn, (int)$userId, $listFailed) . ')';
$whereExtra = " AND $viewScope ";


/* ---------------------------------------------------------
   Printed filter
--------------------------------------------------------- */

if ($_SESSION['show_printed'] === 2) {
    $whereExtra .= " AND gs.printed_at IS NOT NULL ";
} elseif (!$showPrinted) {
    $whereExtra .= " AND gs.printed_at IS NULL ";
}


/* ---------------------------------------------------------
   Date filters
--------------------------------------------------------- */

if (!empty($dateFrom)) {

    $dateFromEscaped = $conn->real_escape_string($dateFrom);

    $whereExtra .= "
        AND DATE(gs.approved_at) >= '{$dateFromEscaped}'
    ";
}

if (!empty($dateTo)) {

    $dateToEscaped = $conn->real_escape_string($dateTo);

    $whereExtra .= "
        AND DATE(gs.approved_at) <= '{$dateToEscaped}'
    ";
}


/* ---------------------------------------------------------
   Search filter
--------------------------------------------------------- */

if ($search !== '') {

    $searchEscaped = $conn->real_escape_string($search);
    $searchLike = "%{$searchEscaped}%";

    $whereExtra .= "
        AND (
            gs.gas_slip_id LIKE '{$searchLike}'
            OR gs.requested_by LIKE '{$searchLike}'
            OR gs.purpose LIKE '{$searchLike}'

            OR EXISTS (
                SELECT 1
                FROM gas_slip_routes gsr_search

                LEFT JOIN routes r_search
                    ON r_search.id = gsr_search.route_id

                WHERE gsr_search.gas_slip_id = gs.id

                AND (
                    r_search.origin LIKE '{$searchLike}'
                    OR r_search.destination LIKE '{$searchLike}'
                )
            )
        )
    ";
}


$conn->begin_transaction();


/* =========================================================
   RECOMMENDER
========================================================= */

if ($isRecommender) {

    $approvedScope = recommenderApprovedSlipSql($userId);

    // COUNT APPROVED GAS SLIPS FOR RECOMMENDER
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total

        FROM gas_slips gs

        WHERE $approvedScope

        {$whereExtra}
    ");

    $countStmt->execute();

    $totalRecords = $countStmt
        ->get_result()
        ->fetch_assoc()['total'];


    // MAIN QUERY FOR RECOMMENDER
    $stmt = $conn->prepare("
        SELECT 
            gs.id AS gs_id,
            gs.gas_slip_id,
            gs.date_issued,
            gs.requested_by,
            gs.purpose, gs.transaction_type,
            gs.validity_until, v.plate_no, v.brand, v.model,
            gs.status,
            gs.printed_at,
            gs.approved_at,

            CONCAT(
                MIN(r.origin),
                ' → ',
                GROUP_CONCAT(
                    r.destination
                    ORDER BY gsr.id
                    SEPARATOR ' → '
                )
            ) AS route_path

        FROM gas_slips gs
        LEFT JOIN vehicles v ON v.id = gs.vehicle_id

        LEFT JOIN gas_slip_routes gsr
            ON gsr.gas_slip_id = gs.id

        LEFT JOIN routes r
            ON r.id = gsr.route_id

        WHERE $approvedScope

        {$whereExtra}

        GROUP BY gs.id

        ORDER BY gs.date_issued DESC

        LIMIT ?, ?
    ");

    $stmt->bind_param(
        'ii',
        $offset,
        $recordsPerPage
    );


/* =========================================================
   APPROVER
========================================================= */

} elseif ($isApprover) {

    // COUNT APPROVED GAS SLIPS FOR APPROVER
    $countStmt = $conn->prepare("
        SELECT COUNT(DISTINCT gs.id) AS total

        FROM gas_slips gs

        LEFT JOIN users u
            ON u.id = gs.user_id

        LEFT JOIN users a
            ON a.id = ?

        LEFT JOIN vehicles v
            ON v.id = gs.vehicle_id

        WHERE
            gs.status IN ('approved', 'printed')

            AND (

                /* PRIVATE VEHICLES */
                (
                    v.ownership = 'private'

                    AND (
                        EXISTS (
                            SELECT 1
                            FROM approval_global_settings ags
                            WHERE ags.private_vehicle_approver_user_id = a.id
                        )

                        OR gs.recommended_by = ?

                        OR gs.approved_by = ?
                    )
                )

                OR

                /* COOP-OWNED VEHICLES */
                (
                    v.ownership = 'coop-owned'

                    AND NOT EXISTS (
                        SELECT 1
                        FROM approval_global_settings ags
                        WHERE ags.private_vehicle_approver_user_id = a.id
                    )

                    AND EXISTS (
                        SELECT 1
                        FROM department_areas da
                        WHERE da.department_id = a.department_id
                        AND da.area_id = u.area_id
                    )
                )

            )

            {$whereExtra}
    ");

    $countStmt->bind_param(
        'iii',
        $userId,
        $userId,
        $userId
    );

    $countStmt->execute();

    $totalRecords = $countStmt
        ->get_result()
        ->fetch_assoc()['total'];


    // MAIN QUERY FOR APPROVER
    $stmt = $conn->prepare("
        SELECT 
            gs.id AS gs_id,
            gs.gas_slip_id,
            gs.date_issued,
            gs.requested_by,
            gs.purpose, gs.transaction_type,
            gs.validity_until, v.plate_no, v.brand, v.model,
            gs.status,
            gs.printed_at,
            gs.approved_at,

            CONCAT(
                MIN(r.origin),
                ' → ',
                GROUP_CONCAT(
                    r.destination
                    ORDER BY gsr.id
                    SEPARATOR ' → '
                )
            ) AS route_path

        FROM gas_slips gs

        LEFT JOIN users u
            ON u.id = gs.user_id

        LEFT JOIN users a
            ON a.id = ?

        LEFT JOIN vehicles v
            ON v.id = gs.vehicle_id

        LEFT JOIN gas_slip_routes gsr
            ON gsr.gas_slip_id = gs.id

        LEFT JOIN routes r
            ON r.id = gsr.route_id

        WHERE
            gs.status IN ('approved', 'printed')

            AND (

                /* PRIVATE VEHICLES */
                (
                    v.ownership = 'private'

                    AND (
                        EXISTS (
                            SELECT 1
                            FROM approval_global_settings ags
                            WHERE ags.private_vehicle_approver_user_id = a.id
                        )

                        OR gs.recommended_by = ?

                        OR gs.approved_by = ?
                    )
                )

                OR

                /* COOP-OWNED VEHICLES */
                (
                    v.ownership = 'coop-owned'

                    AND EXISTS (
                        SELECT 1
                        FROM department_areas da
                        WHERE da.department_id = a.department_id
                        AND da.area_id = u.area_id
                    )
                )

            )

            {$whereExtra}

        GROUP BY gs.id

        ORDER BY gs.date_issued DESC

        LIMIT ?, ?
    ");

    $stmt->bind_param(
        'iiiii',
        $userId,
        $userId,
        $userId,
        $offset,
        $recordsPerPage
    );


/* =========================================================
   NORMAL USER
========================================================= */

} else {

    // COUNT APPROVED GAS SLIPS FOR NORMAL USERS
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total

        FROM gas_slips gs

        WHERE gs.user_id = ?
        AND gs.status IN ('approved', 'printed')

        {$whereExtra}
    ");

    $countStmt->bind_param(
        'i',
        $userId
    );

    $countStmt->execute();

    $totalRecords = $countStmt
        ->get_result()
        ->fetch_assoc()['total'];


    // MAIN QUERY FOR NORMAL USERS
    $stmt = $conn->prepare("
        SELECT 
            gs.id AS gs_id,
            gs.gas_slip_id,
            gs.date_issued,
            gs.requested_by,
            gs.purpose, gs.transaction_type,
            gs.validity_until, v.plate_no, v.brand, v.model,
            gs.status,
            gs.printed_at,
            gs.approved_at,

            CONCAT(
                MIN(r.origin),
                ' → ',
                GROUP_CONCAT(
                    r.destination
                    ORDER BY gsr.id
                    SEPARATOR ' → '
                )
            ) AS route_path

        FROM gas_slips gs
        LEFT JOIN vehicles v ON v.id = gs.vehicle_id

        LEFT JOIN gas_slip_routes gsr
            ON gsr.gas_slip_id = gs.id

        LEFT JOIN routes r
            ON r.id = gsr.route_id

        WHERE gs.user_id = ?
        AND gs.status IN ('approved', 'printed')

        {$whereExtra}

        GROUP BY gs.id

        ORDER BY gs.date_issued DESC

        LIMIT ?, ?
    ");

    $stmt->bind_param(
        'iii',
        $userId,
        $offset,
        $recordsPerPage
    );
}


$stmt->execute();

$result = $stmt->get_result();

$totalPages = max(
    1,
    ceil($totalRecords / $recordsPerPage)
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Dashboard | e-GSlip</title>

    <link rel="stylesheet" href="assets/css/approved-filters.css?v=<?= filemtime(__DIR__ . '/assets/css/approved-filters.css') ?>">
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/bulk-processing.css?v=<?= filemtime(__DIR__ . '/assets/css/bulk-processing.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">

    <script src="assets/js/sweetalert2.all.min.js"></script>

</head>

<body>

<?php include 'includes/sidebar.php'; ?>

<div class="app-content">

    <!-- Main Page Content -->
    <main class="main-content">

        <div class="panel-container">

            <!-- Page Header -->
            <?php
            $bulkPageTitle = 'Approved Gas Slips';
            $bulkPageSubtitle = 'Overview of gas slip requests that have been approved';
            include 'includes/bulk_processing_ui.php';
            ?>


            <?php if ($filterChips): ?>
            <div class="approved-chips" role="group" aria-label="Active filters">
                <?php foreach ($filterChips as $category => $chip): ?>
                    <button type="button" data-remove-filter="<?= $category ?>">
                        <span><?= htmlspecialchars($chip, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                        <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Remove filter</span>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- APPROVED GAS SLIPS TABLE -->
            <div class="bulk-table-scroll" role="region" aria-label="Gas slips table" tabindex="0">
            <?php if ($result->num_rows > 0): ?>
            <table class="styled-table excel-table">

                <thead>

                    <tr class="group-header">

                        <th class="no-modal check-all-cell">
                            <input
                                type="checkbox"
                                id="checkAll"
                                aria-label="Select all printable gas slips on this page"
                            >
                            <label for="checkAll">Select All</label>
                            <span id="print-selected-count" role="status"></span>
                        </th>

                        <th>No.</th>

                        <th>Gas Slip No.</th>

                        <th>Date Approved</th>

                        <th>Requested By</th>

                        <th>Purpose</th>

                        <th>Route</th>

                        <th>Date Printed</th>

                    </tr>

                </thead>


                <tbody>
                    <?php $no = 1; ?>

                    <?php while ($row = $result->fetch_assoc()): ?>

                        <tr
                            class="gas-slip-row<?= advanceWithdrawalRowClass($row['transaction_type']) ?>"
                            data-id="<?= htmlspecialchars($row['gs_id']); ?>"
                            tabindex="0"
                        >

                            <td class="no-modal check-cell">

                                <?php
                                $canPrintRow = $row['status'] === 'approved'
                                    || ($row['status'] === 'printed' && !$printOnceEnabled);
                                ?>

                                <?php if ($canPrintRow): ?>

                                    <input
                                        type="checkbox"
                                        class="print-check"
                                        aria-label="Select gas slip <?= htmlspecialchars($row['gas_slip_id']) ?> for printing"
                                        value="<?= htmlspecialchars($row['gs_id']); ?>"
                                    >

                                <?php endif; ?>

                            </td>


                            <td>
                                <?= $no++; ?>
                            </td>


                            <td class="slip-list-number">

                                <strong>
                                    <?= htmlspecialchars($row['gas_slip_id']); ?>
                                </strong>

                                <?php

                                if ($row['status'] === 'printed') {

                                    echo '
                                        <span
                                            class="badge bg-primary"
                                            title="Printed"
                                        >
                                            P
                                        </span>
                                    ';

                                } elseif (!empty($row['printed_at'])) {

                                    echo '
                                        <span
                                            class="badge bg-primary"
                                            title="Approved"
                                        >
                                            <i class="bi bi-check-lg"></i>
                                        </span>
                                    ';

                                } else {

                                    switch ($row['status']) {

                                        case 'recommended':

                                            echo '
                                                <span
                                                    class="badge bg-warning ms-1"
                                                    title="Recommended"
                                                >
                                                    R
                                                </span>
                                            ';

                                            break;


                                        case 'approved':

                                            echo '
                                                <span
                                                    class="badge bg-success ms-1"
                                                    title="Approved"
                                                >
                                                    A
                                                </span>
                                            ';

                                            break;


                                        case 'cancelled':

                                            echo '
                                                <span
                                                    class="badge bg-danger ms-1"
                                                    title="Cancelled"
                                                >
                                                    C
                                                </span>
                                            ';

                                            break;


                                        default:

                                            echo '
                                                <span
                                                    class="badge bg-light ms-1"
                                                    title="Unknown"
                                                >
                                                    ?
                                                </span>
                                            ';

                                    }

                                }

                                ?>
                                <?= advanceWithdrawalTag($row['transaction_type']) ?>
                                <?= gasSlipListSummary($row) ?>

                            </td>


                            <td>

                                <?= date(
                                    'M d, Y · h:i A',
                                    strtotime($row['approved_at'])
                                ); ?>

                            </td>


                            <td>

                                <?= htmlspecialchars(
                                    formatRequestedBy($row['requested_by'])
                                ); ?>

                            </td>


                            <td
                                class="text-truncate"
                                style="max-width: 240px;"
                            >

                                <?= htmlspecialchars(
                                    formatPurpose($row['purpose'] ?? '')
                                ); ?>

                            </td>


                            <td>

                                <?= htmlspecialchars(
                                    formatRoute($row['route_path'])
                                ); ?>

                            </td>


                            <td>

                                <?= !empty($row['printed_at'])

                                    ? date(
                                        'M d, Y · h:i A',
                                        strtotime($row['printed_at'])
                                    )

                                    : '<span class="text-muted">
                                        Not printed
                                      </span>';
                                ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>
                </tbody>

            </table>
            <?php else: ?>
                <?= gasSlipQueueEmptyState($bulkPageContext, $totalRecords, $showBulkProcessing, !empty($listFailed), $search !== '' || $hasDates || $printStatus !== 'all') ?>
            <?php endif; ?>
            </div>


            <?php if ($totalRecords > 0) include 'includes/pagination.php'; ?>

        </div>

    </main>

</div>


<?php include 'includes/gas_slip_details_modal.php'; ?>

<?php /* Legacy inline modal markup retained below only as source history; the shared include above is rendered.
<!-- =========================================================
     GAS SLIP DETAILS MODAL
========================================================= -->

<div
    class="modal fade"
    id="gasSlipModal"
    tabindex="-1"
    aria-hidden="true"
>

    <div
        class="modal-dialog modal-lg modal-dialog-scrollable"
    >

        <div class="modal-content">


            <!-- MODAL HEADER -->
            <div class="modal-header">

                <h5
                    class="modal-title d-flex align-items-center gap-2 fs-6"
                    id="gasSlipModalTitle"
                >
                    Gas Slip Details
                </h5>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                ></button>

            </div>


            <!-- MODAL BODY -->
            <div class="modal-body">

                <div
                    id="gasSlipModalBody"
                    style="font-size:14px;"
                >

                    <div class="spinner-border text-primary"></div>

                    <div class="mt-2">
                        Loading details…
                    </div>

                </div>

            </div>

        </div>

    </div>

</div>


*/ ?>
<!-- =========================================================
     FILTER MODAL
========================================================= -->

<div class="modal fade" id="filterModal" tabindex="-1" aria-hidden="true" aria-labelledby="approvedFilterTitle">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" action="save_filters.php" method="post" autocomplete="off" data-timezone="<?= htmlspecialchars(date_default_timezone_get()) ?>">
            <?php $_SESSION['approved_filter_token'] ??= bin2hex(random_bytes(32)); ?>
            <input type="hidden" name="token" value="<?= $_SESSION['approved_filter_token'] ?>">
            <input type="hidden" name="bulk_group" value="<?= (int)($_GET['bulk_group'] ?? 0) ?>">
            <div class="modal-header">
                <i class="bi bi-funnel me-2 text-primary fs-5" aria-hidden="true"></i>
                <div>
                    <h2 class="modal-title fs-6 fw-semibold" id="approvedFilterTitle">Filter Gas Slips</h2>
                    <small>Approved gas slips</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="approvedSlipsSearch">Search</label>
                <div class="position-relative">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input class="form-control" type="text" id="approvedSlipsSearch" name="search"
                        placeholder="Gas slip no., requester, route..." value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <button type="button" id="clearApprovedSlipsSearch" aria-label="Clear search" hidden><i class="bi bi-x-circle"></i></button>
                </div>
                <fieldset>
                    <legend>Print status</legend>
                    <div class="filter-options">
                        <?php foreach (['all','unprinted','printed'] as $status): ?>
                            <input type="radio" class="btn-check" id="print-<?= $status ?>" name="print_status" value="<?= $status ?>"
                                <?= ($printStatus ?? 'all') === $status ? 'checked' : '' ?>>
                            <label for="print-<?= $status ?>"><?= ucfirst($status) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>Approved date</legend>
                    <div class="filter-options">
                        <?php foreach (['any'=>'Any date','today'=>'Today','week'=>'This week','month'=>'This month'] as $key=>$label): ?>
                            <button type="button" data-range="<?= $key ?>" aria-pressed="false"><?= $label ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="filter-dates">
                        <label>From<input type="date" class="form-control" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>"></label>
                        <label>To<input type="date" class="form-control" name="date_to" value="<?= htmlspecialchars($dateTo ?? '') ?>"></label>
                    </div>
                </fieldset>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-link" id="resetApprovedFilters"><i class="bi bi-arrow-counterclockwise"></i> Reset Filters</button>
                <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
            </div>
        </form>
    </div>
</div>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js?v=<?= filemtime(__DIR__ . '/assets/js/app-ui.js') ?>"></script>
<script src="assets/js/gas-slip.js"></script>
<script src="assets/js/notifications.js"></script>

<?php if (!empty($_SESSION['print_error'])): ?>
<script>
Swal.fire({
    icon: 'error',
    title: 'Printing Not Allowed',
    text: <?= json_encode($_SESSION['print_error']) ?>
});
</script>
<?php unset($_SESSION['print_error']); endif; ?>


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

<?php

unset($_SESSION['swal_success']);

endif;

?>


<script src="assets/js/approved-filters.js?v=<?= filemtime(__DIR__ . '/assets/js/approved-filters.js') ?>"></script>
<script>/* =========================================================
   PRINT SELECTED
========================================================= */

document
    .getElementById('printSelected')
    .addEventListener('click', function () {

        const checked =
            Array.from(document.querySelectorAll('.bulk-table-scroll .print-check:checked:enabled'))
                .filter(input => input.closest('tr')?.getClientRects().length);


        if (checked.length === 0) {

            Swal.fire({

                icon: 'info',

                title: 'Selection Required',

                text: 'Please select at least one gas slip before continuing.',

                confirmButtonText: 'Got it',

                confirmButtonColor: '#0d6efd'

            });

            return;

        }


        const ids =
            Array.from(checked)
                .map(cb => cb.value);


        window.location.href =
            'print_gas_slip.php?ids=' +
            encodeURIComponent(ids.join(','));

    });


</script>


<?php

$autoRefreshTime = 60000;

include 'includes/autorefresh.php';

?>

</body>
</html>
