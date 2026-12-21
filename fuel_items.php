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


/* =========================================================
   ADD / UPDATE FUEL ITEM
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json');

    $id = $_POST['fuel_item_id'] ?? null;
    $mode = $_POST['form_mode'] ?? '';

    $name = $_POST['fuel_name'] ?? '';
    $unit = $_POST['unit'] ?? '';
    $status = $_POST['status'] ?? '';
    $remarks = $_POST['remarks'] ?? '';

    if ($mode === 'add') {

        /*
         * Container is intentionally not included.
         * The database column remains untouched.
         */
        $stmt = $conn->prepare("
            INSERT INTO fuel_items
                (name, unit, status, remarks)
            VALUES
                (?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "ssss",
            $name,
            $unit,
            $status,
            $remarks
        );

    } else {

        /*
         * Container is intentionally not updated.
         * Existing container value remains unchanged.
         */
        $stmt = $conn->prepare("
            UPDATE fuel_items
            SET
                name = ?,
                unit = ?,
                status = ?,
                remarks = ?
            WHERE id = ?
        ");

        $stmt->bind_param(
            "ssssi",
            $name,
            $unit,
            $status,
            $remarks,
            $id
        );
    }

    if ($stmt->execute()) {

        echo json_encode([
            'status' => 'success',
            'message' => $mode === 'add'
                ? 'Fuel item added successfully.'
                : 'Fuel item updated successfully.'
        ]);

    } else {

        echo json_encode([
            'status' => 'error',
            'message' => $stmt->error
        ]);
    }

    exit;
}


/* =========================================================
   DEACTIVATE FUEL ITEM
========================================================= */

if (isset($_GET['delete'])) {

    $id = intval($_GET['delete']);

    $conn->query("
        UPDATE fuel_items
        SET status = 'inactive'
        WHERE id = $id
    ");
}


/* =========================================================
   FETCH FUEL ITEMS LIST
========================================================= */

$conn->begin_transaction();

$stmt = $conn->prepare("
    SELECT
        id,
        name,
        unit,
        status,
        remarks
    FROM fuel_items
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

    <title>Fuel Items Management | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/bulk-processing.css?v=<?= filemtime(__DIR__ . '/assets/css/bulk-processing.css') ?>">
    <link rel="stylesheet" href="assets/css/pending.css?v=<?= filemtime(__DIR__ . '/assets/css/pending.css') ?>">
    <link rel="stylesheet" href="assets/css/account-approvals.css?v=<?= filemtime(__DIR__ . '/assets/css/account-approvals.css') ?>">
    <link rel="stylesheet" href="assets/css/fuel-items.css?v=<?= filemtime(__DIR__ . '/assets/css/fuel-items.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">

    <script src="assets/js/sweetalert2.all.min.js"></script>

</head>

<body class="account-approvals fuel-items-page">

<?php include 'includes/sidebar.php'; ?>

<?php include 'includes/add_fuelitems_modal.php'; ?>


<div class="app-content">

    <!-- Main Page Content -->
    <main class="main-content" id="account-list">

        <div class="panel-container">

            <div class="page-header bulk-page-header">
                <i class="fas fa-gas-pump" aria-hidden="true"></i>
                <div class="bulk-page-heading">
                    <h1 class="mb-1">Fuel Items Management</h1>
                    <p class="page-subtitle mb-0">Manage fuel items, units and availability for fuel requests.</p>
                </div>
            </div>

            <div class="bulk-table-scroll">
            <button type="button" id="fuel-add" class="btn btn-primary btn-sm"
                    data-bs-toggle="modal" data-bs-target="#addFuelItemsModal"
                    onclick="resetFuelItemsForm()">
                <i class="fas fa-plus me-1" aria-hidden="true"></i> Add Fuel Item
            </button>
            <select id="fuel-sort" class="form-select form-select-sm d-lg-none" aria-label="Sort fuel items"></select>

            <table
                class="styled-table excel-table"
                id="FuelItemsTable"
            >

                <thead>

                    <tr class="group-header">

                        <th>No.</th>

                        <th>Fuel Name</th>

                        <th>Unit</th>

                        <th>Status</th>

                        <th>Remarks</th>

                    </tr>

                </thead>


                <tbody>

                <?php if ($result->num_rows > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = $result->fetch_assoc()): ?>

                        <tr
                            class="FuelItems-row approval-row"
                            data-id="<?= $row['id'] ?>"
                            data-name="<?= htmlspecialchars($row['name']) ?>"
                            data-unit="<?= htmlspecialchars($row['unit']) ?>"
                            data-status="<?= htmlspecialchars($row['status']) ?>"
                            data-remarks="<?= htmlspecialchars($row['remarks'] ?? '') ?>"
                        >

                            <td>
                                <?= $no++; ?>
                            </td>

                            <td>
                                <button type="button" class="account-name"><?= htmlspecialchars($row['name']) ?></button>
                            </td>

                            <td data-label="Unit">
                                <?= htmlspecialchars($row['unit']) ?>
                            </td>

                            <td class="fuel-status">
                                <span class="badge rounded-pill <?= $row['status'] === 'active' ? 'fuel-active' : '' ?>"><?= htmlspecialchars($row['status']) ?></span>
                            </td>

                            <td data-label="Remarks">
                                <?= $row['remarks'] !== null
                                    ? htmlspecialchars($row['remarks'])
                                    : '' ?>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php endif; ?>

                </tbody>

            </table>
            </div>

        </div>

    </main>

</div>


<!-- JS -->
<script src="assets/js/jquery.min.js"></script>

<script src="assets/js/jquery.dataTables.min.js"></script>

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

<?php
unset($_SESSION['swal_success']);
endif;
?>


<script>

$(function () {


    /* =========================================
       DATATABLE INITIALIZATION
    ========================================= */

    if ($.fn.DataTable.isDataTable('#FuelItemsTable')) {

        $('#FuelItemsTable').DataTable().destroy();

    }


    const table = $('#FuelItemsTable').DataTable({

        autoWidth: false,
        paging: true,

        searching: true,

        ordering: true,

        responsive: true,

        pageLength: 15,

        pagingType: "full_numbers",

        lengthMenu: [
            [15, 25, 50, 75, 100],
            [15, 25, 50, 75, 100]
        ],

        language: {

            lengthMenu: 'Rows per page: _MENU_',

            search: '',

            searchPlaceholder: 'Search',
            emptyTable: 'No fuel items found',

            infoCallback: function (
                settings,
                start,
                end,
                max,
                total
            ) {

                return 'Entries: ' +
                    start +
                    '–' +
                    end +
                    '  |  Total: ' +
                    total;

            },

            paginate: {

                first: 'First',

                previous: '<',

                next: '>',

                last: 'Last'

            }

        },

        dom:
            '<"fuel-tools"fl>' +
            'rt' +
            '<"fuel-footer"ip>'

    });


    // Keep DataTables as the sole source of search, ordering and paging state.
    const toolbar = $(table.table().container()).find('.fuel-tools');
    toolbar.find('input[type="search"]').attr('aria-label', 'Search fuel items')
        .before('<i class="fas fa-search" aria-hidden="true"></i>');
    toolbar.find('.dataTables_filter').after($('#fuel-add'));
    const sort = $('#fuel-sort').appendTo(toolbar);
    table.columns().every(function () {
        const label = this.header().textContent.trim();
        for (const direction of ['asc', 'desc']) {
            sort.append(new Option(label + (direction === 'asc' ? ' \u2191' : ' \u2193'), this.index() + ':' + direction));
        }
    });
    function syncSort() {
        sort.val(table.order()[0].slice(0, 2).join(':'));
    }
    syncSort();
    table.on('order.dt', syncSort);
    sort.on('change', function () {
        const [column, direction] = this.value.split(':');
        table.order([Number(column), direction]).draw();
    });

    /* =========================================
       ROW CLICK → EDIT MODE
    ========================================= */

    $(document).on('click', '.FuelItems-row', function () {

        const modal = new bootstrap.Modal(
            document.getElementById('addFuelItemsModal')
        );


        $('#fuel_item_id').val(
            $(this).data('id')
        );


        $('#fuel_name').val(
            $(this).data('name')
        );


        $('#unit').val(
            $(this).data('unit')
        );


        $('#status').val(
            $(this).data('status')
        );


        $('#remarks').val(
            $(this).data('remarks')
        );


        $('#formTitle').text(
            'Edit Fuel Item'
        );


        $('#addBtn').addClass('d-none');


        $('#updateBtn').removeClass('d-none');


        $('#form_mode').val('edit');


        modal.show();

    });


    /* =========================================
       SAVE FUEL ITEMS (AJAX)
    ========================================= */

    $('#fuelitemsform').on('submit', function (e) {

        e.preventDefault();


        $.ajax({

            url: 'fuel_items.php',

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

                let message =
                    "Unknown server error.";


                try {

                    const json =
                        JSON.parse(
                            xhr.responseText
                        );

                    if (json.message) {

                        message =
                            json.message;

                    }

                } catch (e) {

                    message =
                        xhr.responseText;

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


/* =========================================
   RESET FUEL ITEMS FORM
========================================= */

function resetFuelItemsForm() {

    $('#fuelitemsform')[0].reset();


    $('#fuel_item_id').val('');


    $('#form_mode').val('add');


    $('#formTitle').text(
        'Add Fuel Item'
    );


    $('#addBtn').removeClass('d-none');


    $('#updateBtn').addClass('d-none');

}

</script>

</body>

</html>
