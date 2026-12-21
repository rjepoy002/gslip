<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/system_settings.php';
require_once 'includes/print_access.php';
require_once __DIR__ . '/vendor/autoload.php';

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

$conn = getDBConnection();

if (
    empty($_SESSION['user_id']) ||
    empty($_SESSION['session_token']) ||
    !isset($_SESSION['role'])
) {
    header('Location: index.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$role = (string)$_SESSION['role'];
$printOnceEnabled = isPrintOnceEnabled($conn);
$printColumns = printAccessColumnsSql($userId);

function denyPrintAccess(string $message): void
{
    $_SESSION['print_error'] = $message;
    header('Location: approved_slips.php');
    exit;
}

// Get selected IDs from GET (string)
$ids = $_GET['ids'] ?? '';

if ($ids === '') {
    header("Location: main.php?alert=no_selection");
    exit;
}

// Convert string → array → sanitize
$idsArray = array_filter(
    array_map('intval', explode(',', $ids))
);

if (empty($idsArray)) {
    denyPrintAccess('Please select a valid gas slip to print.');
}

$slips = [];
foreach ($idsArray as $id) {

    ob_start();

    // Fetch gas slip
    $slip_stmt = $conn->prepare("
        SELECT
            gs.id AS gs_id,
            gs.gas_slip_id,
            gs.date_issued,
            gs.validity_until,
            gs.requested_by,
            gs.purpose, gs.transaction_type,
            gs.status,
            $printColumns,
            gs.approved_at,
            u.department_id,
            u.area_id,
            v.plate_no,
            v.brand,
            v.model,
            v.ownership,
            a.fuel_supplier,
            a.office_address,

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
        LEFT JOIN gas_slip_routes gsr ON gsr.gas_slip_id = gs.id
        LEFT JOIN routes r ON r.id = gsr.route_id
        LEFT JOIN users u ON u.id = gs.user_id
        LEFT JOIN vehicles v ON v.id = gs.vehicle_id
        LEFT JOIN areas a ON a.id = gs.area_id

        WHERE gs.id = ?
        GROUP BY gs.id
    ");
    $slip_stmt->bind_param("i", $id);
    $slip_stmt->execute();
    $slip = $slip_stmt->get_result()->fetch_assoc();
    $slip_stmt->close();

    if (!$slip) {
        denyPrintAccess('The requested gas slip was not found.');
    }

    $canPrint = $slip['status'] === 'approved'
        || ($slip['status'] === 'printed' && !$printOnceEnabled);

    if (!$canPrint) {
        denyPrintAccess(
            'This gas slip has already been printed and Print Once is currently enabled.'
        );
    }

    if (!canAccessPrintGasSlip($slip, $userId, $role)) {
        denyPrintAccess('You are not authorized to print this gas slip.');
    }

    // Generate QR Code
    $gs  = $slip['gas_slip_id'];
    $sig = hash_hmac('sha256', $gs, QR_SECRET_KEY);

    $verifyUrl = VERIFY_BASE_URL . '/verify_gas_slip.php'
            . '?gs=' . urlencode($gs)
            . '&sig=' . $sig;

    $qrCode = new QrCode($verifyUrl);

    $writer = new PngWriter();
    $qrResult = $writer->write($qrCode);
    $qrBase64 = base64_encode($qrResult->getString());

    // Fetch fuel items
    $fuel_stmt = $conn->prepare("
        SELECT 
            fi.name AS fuel_name,
            fr.quantity,
            fr.container,
            fi.unit
        FROM fuel_requests fr
        LEFT JOIN fuel_items fi ON fi.id = fr.fuel_item_id
        WHERE fr.gas_slip_id = ?
    ");
    $fuel_stmt->bind_param("i", $id);
    $fuel_stmt->execute();
    $fuel_items = $fuel_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $fuel_stmt->close();

    // echo "FUEL SUPPLIER: " . $slip['fuel_supplier'];
    // ✅ Fetch settings for this slip’s area
    // $settings_stmt = $conn->prepare("SELECT * FROM areas WHERE area_name = ? LIMIT 1");
    // $settings_stmt->bind_param("s", $slip['area']);
    // $settings_stmt->execute();
    // $settings = $settings_stmt->get_result()->fetch_assoc();
    // $settings_stmt->close();

    // if (!$settings) {
    //     die("Settings not found for area: " . htmlspecialchars($slip['area']));
    // }

    $qrData = 'GAS-SLIP:' . $slip['gas_slip_id'];
    $qrData = json_encode([
    'gas_slip_id' => $slip['gas_slip_id'],
    'issued'      => $slip['date_issued'],
    ]);

    $isApproved = in_array($slip['status'], ['approved', 'printed'], true);

    // Shared document layout; the print controls below retain their existing behavior.
    $documentTimestampLabel = 'Date Printed';
    ob_start();
    require __DIR__ . '/includes/gas_slip_document_template.php';
    $slips[] = ob_get_clean();
    continue;

    ?>

    <div class="print-area" style="border: none;">
        <h6 style="font-size: 11px; font-weight: 600; text-align: center; margin-bottom: 2px;">
            PALAWAN ELECTRIC COOPERATIVE
        </h6>

        <?php if (!empty(trim($slip['office_address'] ?? ''))): ?>
            <p style="font-size: 10px; text-align: center; margin: 0 0 2px 0;">
                <?= htmlspecialchars($slip['office_address'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php else: ?>
            <div style="height: 12px;"></div>
        <?php endif; ?>

        <table class="no-border">
            <tr>
                <td><strong>Gas slip #:</strong> <?= $slip['gas_slip_id'] ?></td>
                <td class="right"><strong>Date:</strong> <?= date('M j, Y', strtotime($slip['date_issued'])) ?></td>
            </tr>
        </table>

        <p style="font-size: 10px; text-align: center; margin: 5px 0px;">
            FUEL/OIL REQUISITION SLIP
        </p>

        <table class="no-border mb-0">
            <tr>
                <td>
                    TO: <strong><u><?= strtoupper($slip['fuel_supplier']) ?></u></strong><br>
                    Please issue:<br>
                    Vehicles: <strong><?= ucfirst($slip['ownership']) ?></strong>
                </td>
            </tr>
        </table>

        <table >
            <tr>
                <th class="center" style="width: 10%;">No</th>
                <th class="center" style="width: 50%;">Fuel Items</th>
                <th class="center" style="width: 20%;">Qty</th>
                <th class="center" style="width: 20%;">Unit</th>
            </tr>
            <?php $counter = 1; foreach ($fuel_items as $fuel): ?>
                <tr>
                    <td class="center"><?= $counter++ ?></td>
                    <td><?= $fuel['fuel_name'] . ($fuel['container'] === 'yes' ? ' (Container)' : '') ?></td>
                    <td class="center"><?= $fuel['quantity'] ?></td>
                    <td class="center"><?= $fuel['unit'] ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <table class="no-border mt-2">
            <tr>
                <td>
                    Type of Vehicle: <u><strong><?= $slip['plate_no'] . " - " . $slip['brand'] . " " . $slip['model'] ?></strong></u>
                    <br>Destination: <u><?= htmlspecialchars($slip['route_path'] ?? '', ENT_QUOTES, 'UTF-8') ?></u>
                    <br>Purpose: <u><?= $slip['purpose'] ?></u>
                    <br>Validity Until: <u><?= date('F j, Y', strtotime($slip['validity_until'])) ?></u>
                </td>
            </tr>
        </table>

        <table class="no-border mt-2">
            <tr>
                <td style="vertical-align: top;">
                    REQUESTED BY:
                    <br><br><u><strong><?= strtoupper($slip['requested_by']) ?></strong></u>
                </td>
                <td style="width: 50%; text-align: left;">
                    RECEIVED BY:
                    <br><br>

                    <table class="no-border" style="width:100%;">
                        <tr>
                            <td style="width:50%;">_____________</td>
                            <td style="width:50%;">ODO: _____________</td>
                        </tr>
                        <tr>
                            <td colspan="2">Driver</td>
                        </tr>
                    </table>
                </td>

            </tr>
        </table>
        <br>
        <table class="no-border mt-0">
            <tr>
                <td class="center" colspan="3" style="font-size: 8px;">
                    <b>NOTE: UP TO FULL TANK CAPACITY ONLY<br>BALANCE FORFEITED</b>
                </td>
            </tr>
        </table>

        <table class="no-border border-top">
            <tr>
                <td style="vertical-align: middle; text-align: left;">
                    <div style="font-size:10px;">
                        <strong>
                        This is a system generated document.
                        </strong>
                        <br>
                        Date Printed: <?= date('M j, Y, g:i A') ?>
                    </div>
                    <div style="font-size:10px; font-style: italic;">
                        <u>
                        Use the QR code to validate the authenticity of this gas slip.</u>
                    </div>
                </td>
                <td style="width: 80px; text-align: center;">
                    <?php if ($isApproved): ?>
                        <img src="data:image/png;base64,<?= $qrBase64 ?>"
                            style="width:90px; height:90px;"
                            alt="Scan to verify gas slip">
                    <?php endif; ?>
                </td>
            </tr>
        </table>
    </div>

    <?php
    $slips[] = ob_get_clean();
}
// $conn->close(); --> comment out to prevent "MySQL connection was not properly closed" warning, since we may still need the connection in sidebar.php for counts

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Gas Slip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" media="screen" href="assets/css/templates.css?v=<?= filemtime(__DIR__ . '/assets/css/templates.css') ?>">
    <link rel="stylesheet" media="screen" href="assets/css/action-menu.css?v=<?= filemtime(__DIR__ . '/assets/css/action-menu.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
    <script src="assets/js/sweetalert2.all.min.js"></script>
</head>
<body>

<div class="no-print">
    <?php include 'includes/sidebar.php'; ?>
</div>


<div class="app-content">
    <!-- Main Page Content -->
    <main class="main-content">
        <!-- Temporary Empty State -->
        <div class="panel-container no-print">
            <!-- Page Header -->
            <div class="page-header mb-2">
              <h1 class="mb-1">Print Gas Slips</h1>
              <p class="page-subtitle mb-2">
                  This page displays the selected gas slips that have been approved and are ready for printing.
              </p>
            </div>
        
            <div class="container">

                <div class="bg-white p-3 rounded shadow-sm mb-2 w-50 no-print">
                    <div class="d-flex align-items-center gap-3 mb-0">
                        <label class="text-primary small" for="copyCount">Number of Copies:</label>
                        <select id="copyCount" class="form-select small-select" onchange="generateCopies()">
                            <option value="1" selected>1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                        </select>

                        <div style="display: flex; gap: 6px;">
                            <a href="<?= APP_BASE_URL ?>/approved_slips.php" class="btn btn-secondary px-2"><i class="fa fa-reply-all"></i> Back</a>
                        </div>
                    </div>
                </div>
        </div>
</div>
                <!-- Output container -->
                <div class="copy-container" id="slipOutput"></div>

                <!-- Templates for each slip -->
                <?php foreach ($slips as $i => $slipHtml): ?>
                <template id="slipTemplate<?= $i ?>">
                    <?= $slipHtml ?>
                </template>
                <?php endforeach; ?>

            </div>
    
        
    </main>


</body>
</html>

<script src="assets/js/app-ui.js"></script>
<script src="assets/js/action-menu.js?v=<?= filemtime(__DIR__ . '/assets/js/action-menu.js') ?>"></script>
<script>
    
function generateCopies() {
    const copies = parseInt(document.getElementById('copyCount').value);
    const output = document.getElementById('slipOutput');
    output.innerHTML = '';

    let page;
    let slipsOnPage = 0;

    document.querySelectorAll('template[id^="slipTemplate"]').forEach(template => {
        for (let i = 0; i < copies; i++) {
            if (slipsOnPage === 0) {
                page = document.createElement('div');
                page.classList.add('print-page');
                output.appendChild(page);
            }

            // The template already has the .print-area element. Append that
            // element directly so it is not nested inside a second slip box.
            page.appendChild(template.content.cloneNode(true));

            slipsOnPage = (slipsOnPage + 1) % 4;
        }
    });
}

const printSlipIds = <?= json_encode(array_values($idsArray)) ?>;
let printDialogOpen = false;
let confirmationOpen = false;
let printStatusUpdating = false;

function waitForPrintableResources() {
    const images = Array.from(
        document.querySelectorAll('#slipOutput img')
    );

    const imagesReady = Promise.all(images.map(image => {
        if (image.complete) {
            return Promise.resolve();
        }

        return new Promise(resolve => {
            image.addEventListener('load', resolve, { once: true });
            image.addEventListener('error', resolve, { once: true });
        });
    }));

    const fontsReady = document.fonts && document.fonts.ready
        ? document.fonts.ready.catch(() => undefined)
        : Promise.resolve();

    const fallback = new Promise(resolve => setTimeout(resolve, 1200));

    return Promise.race([
        Promise.all([imagesReady, fontsReady]),
        fallback
    ]);
}

function startPrintAttempt() {
    if (printDialogOpen || printStatusUpdating) {
        return;
    }

    confirmationOpen = false;
    printDialogOpen = true;

    waitForPrintableResources().then(() => {
        setTimeout(() => window.print(), 300);
    });
}

function markSlipsAsPrinted() {
    if (printStatusUpdating) {
        return Promise.reject(new Error('The print status is already being updated.'));
    }

    printStatusUpdating = true;

    return fetch('update_printed_at.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({ ids: printSlipIds })
    })
    .then(async response => {
        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.error || 'Failed to update the print status.');
        }

        return data;
    })
    .catch(error => {
        printStatusUpdating = false;
        throw error;
    });
}

function showPrintConfirmation() {
    if (confirmationOpen) {
        return;
    }

    confirmationOpen = true;

    Swal.fire({
        ...GslipActions.print(printSlipIds.length, Number(document.getElementById('copyCount').value)),
        allowOutsideClick: false,
        allowEscapeKey: false,
        showLoaderOnConfirm: true,
        preConfirm: () => markSlipsAsPrinted().catch(error => {
            Swal.showValidationMessage(error.message);
            return false;
        })
    }).then(result => {
        if (result.isConfirmed && result.value) {
            window.location.assign('approved_slips.php');
            return;
        }

        printStatusUpdating = false;

        if (result.isDenied) {
            confirmationOpen = false;
            setTimeout(startPrintAttempt, 200);
            return;
        }

        window.location.assign('approved_slips.php');
    });
}

window.addEventListener('afterprint', function () {
    if (!printDialogOpen || confirmationOpen) {
        return;
    }

    printDialogOpen = false;
    showPrintConfirmation();
});

window.addEventListener('load', function () {
    generateCopies();
    startPrintAttempt();
});

// Escape key handler
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    window.location.href = '<?= APP_BASE_URL ?>/approved_slips.php';
    e.preventDefault();
  }
}, true);


</script>
