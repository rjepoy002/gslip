<?php
require_once __DIR__ . '/includes/display_format.php';
session_start();
require_once 'includes/config.php';
require_once 'includes/pagination_setup.php';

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

/* =========================================================
   COUNT GAS SLIPS (FIXED)
========================================================= */

$conn->begin_transaction();

$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM gas_slips gs
    LEFT JOIN users u ON u.id = gs.user_id
    WHERE gs.status = 'draft'
    AND u.id = ?
");

$countStmt->bind_param('i', $userId);
$countStmt->execute();

$totalRecords = $countStmt
    ->get_result()
    ->fetch_assoc()['total'];

$totalPages = max(1, ceil($totalRecords / $recordsPerPage));

/* =========================================================
   FETCH DRAFT GAS SLIPS (FIXED)
========================================================= */
$stmt = $conn->prepare("
  SELECT 
      gs.id AS gs_id,
      gs.gas_slip_id,
      gs.date_issued,
      gs.requested_by,
      gs.purpose, gs.transaction_type,
      gs.status,
      gs.printed_at,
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

  WHERE gs.status = 'draft'
  AND u.id = ?

  GROUP BY gs.id
  ORDER BY gs.date_issued DESC
  LIMIT ?, ?;

");

$stmt->bind_param(
  'iii',
  $userId,
  $offset,
  $recordsPerPage
);

$stmt->execute();
$result = $stmt->get_result();
$totalPages = max(1, ceil($totalRecords / $recordsPerPage));


?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Draft Gas Slips | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <script src="assets/js/sweetalert2.all.min.js"></script>
    <link rel="stylesheet" href="assets/css/drafts.css?v=<?= filemtime(__DIR__ . '/assets/css/drafts.css') ?>">
</head>

<body class="drafts-page">

<?php include 'includes/sidebar.php'; ?>

<div class="app-content">

    <main class="draft-panel">
        <header class="draft-heading">
            <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
            <div>
                <h1>Draft Gas Slips <span><?= number_format($totalRecords) ?> <?= $totalRecords == 1 ? 'draft' : 'drafts' ?></span></h1>
                <p>Withdrawn gas slips available for editing and resubmission.</p>
            </div>
        </header>

        <?php if ($result->num_rows > 0): ?>
            <table class="draft-list">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Gas Slip No.</th>
                        <th>Date Requested</th>
                        <th>Requested By</th>
                        <th>Purpose</th>
                        <th>Route</th>
                    </tr>
                </thead>
                <tbody>
                <?php $no = 1; ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <?php $issued = strtotime($row['date_issued']); ?>
                    <tr class="gas-slip-row<?= advanceWithdrawalRowClass($row['transaction_type']) ?>"
                        data-id="<?= htmlspecialchars($row['gs_id']) ?>" tabindex="0">
                        <td>
                            <span class="d-none d-lg-inline"><?= $no ?></span>
                            <button type="button" class="draft-toggle d-lg-none" aria-expanded="false"
                                    aria-controls="route-<?= $no ?>" aria-label="Details for gas slip <?= htmlspecialchars($row['gas_slip_id']) ?>">
                                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                            </button>
                        </td>
                        <td>
                            <strong><?= htmlspecialchars($row['gas_slip_id']) ?></strong>
                            <button type="button" class="draft-tag badge bg-secondary no-modal ms-1" aria-label="Draft">D</button>
                            <?= advanceWithdrawalTag($row['transaction_type']) ?>
                        </td>
                        <td>
                            <span class="d-none d-lg-inline"><?= date('Y-m-d', $issued) ?></span>
                            <span class="d-lg-none"><i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                <span class="visually-hidden">Date Requested</span> <?= date('m/d/y', $issued) ?></span>
                        </td>
                        <td><span class="draft-label">Requested By</span><?= htmlspecialchars(formatRequestedBy($row['requested_by'])) ?></td>
                        <td><span class="draft-label">Purpose</span><?= htmlspecialchars(formatPurpose($row['purpose'] ?? '')) ?></td>
                        <td id="route-<?= $no++ ?>">
                            <span class="draft-label">Route</span><?= htmlspecialchars(formatRoute($row['route_path'])) ?>
                            <button type="button" class="draft-open d-lg-none"><i class="fa-solid fa-file-pen" aria-hidden="true"></i> View draft</button>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <?= gasSlipEmptyState($totalRecords ? 'page' : 'draft') ?>
        <?php endif; ?>
        <?php if ($totalRecords > 0): ?>
            <footer>
                <?php if ($totalRecords == 1): ?>
                    <small class="text-muted">Showing page <?= $page ?> of <?= $totalPages ?> (1 record)</small>
                <?php else: ?>
                    <?php include 'includes/pagination.php'; ?>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </main>

</div>

<!-- Gas Slip Details Modal -->
<div class="modal fade" id="gasSlipModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg  modal-dialog-scrollable">
    <div class="modal-content">

      <!-- MODAL HEADER (STATIC) -->
      <div class="modal-header">
        <h5 class="modal-title d-flex align-items-center gap-2 fs-6"
            id="gasSlipModalTitle">
          Gas Slip Details
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <!-- MODAL BODY (DYNAMIC CONTENT GOES HERE) -->
      <div class="modal-body">
        <div id="gasSlipModalBody" style="font-size:14px;">
          <div class="spinner-border text-primary"></div>
          <div class="mt-2">Loading details…</div>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js?v=<?= filemtime(__DIR__ . '/assets/js/app-ui.js') ?>"></script>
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
// Keep desktop row activation. On cards only the explicit action opens the shared modal.
const draftCards = window.matchMedia('(max-width: 991.98px)');
const draftRows = document.querySelectorAll('.draft-list tbody tr');
function syncDraftLayout() {
  draftRows.forEach(row => {
    row.classList.toggle('no-modal', draftCards.matches);
    row.tabIndex = draftCards.matches ? -1 : 0;
  });
}
syncDraftLayout();
draftCards.addEventListener('change', syncDraftLayout);
draftRows.forEach(row => {
  const toggle = row.querySelector('.draft-toggle');
  toggle.addEventListener('click', () => {
    toggle.setAttribute('aria-expanded', String(row.classList.toggle('expanded')));
  });
  row.querySelector('.draft-open').addEventListener('click', () => openGasSlipDetails(row.dataset.id));
});

// document.addEventListener('click', function (e) {
//   const btn = e.target.closest('.btn-cancel-draft');
//   if (!btn) return;

//   const id = btn.getAttribute('data-id');

//   const modalBody = document.getElementById('gasSlipModalBody');
//   const modalTitle = document.getElementById('gasSlipModalTitle');

//   // change title
//   modalTitle.innerHTML = 'Confirm Cancel';

//   // replace modal content
//   modalBody.innerHTML = `
//     <div class="text-center py-3">
//       <p class="mb-4">Are you sure you want to cancel this draft?</p>

//       <form method="POST" action="cancel_gas_slip.php">
//         <input type="hidden" name="id" value="${id}">
        
//         <button type="submit" class="btn btn-danger me-2">
//           <i class="fas fa-times"></i> Yes, Cancel
//         </button>

//         <button type="button" class="btn btn-secondary" id="btnBackToDetails">
//           Back
//         </button>
//       </form>
//     </div>
//   `;
// });

document.addEventListener('click', function (e) {

const btn = e.target.closest('.btn-cancel-draft');
if (!btn) return;

const id = btn.dataset.id;

Swal.fire({
  title: 'Cancel Draft?',
  text: 'This draft gas slip will be permanently deleted.',
  icon: 'warning',
  showCancelButton: true,
  customClass: { confirmButton: 'dialog-danger' },
  confirmButtonText: 'Yes, Cancel Draft',
  cancelButtonText: 'Keep Draft',
  confirmButtonColor: '#dc3545'
}).then((result) => {

  if (!result.isConfirmed) return;

  const form = document.createElement('form');
  form.method = 'POST';
  form.action = 'cancel_gas_slip.php';

  const input = document.createElement('input');
  input.type = 'hidden';
  input.name = 'id';
  input.value = id;

  form.appendChild(input);
  document.body.appendChild(form);
  form.submit();

});

});

// document.addEventListener('click', function (e) {
//   if (e.target.id === 'btnBackToDetails') {
//     const id = document.querySelector('[name="id"]').value;

//     const modalBody = document.getElementById('gasSlipModalBody');
//     const modalTitle = document.getElementById('gasSlipModalTitle');

//     modalTitle.innerHTML = 'Gas Slip Details';

//     modalBody.innerHTML = `
//       <div class="text-center py-5">
//         <div class="spinner-border text-primary"></div>
//       </div>
//     `;

//     fetch(`view_gas_slip_modal.php?id=${id}&mode=body`)
//       .then(r => r.text())
//       .then(html => modalBody.innerHTML = html);
//   }
// });

</script>
</body>
</html>
