<?php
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
$hasDates = !empty($_SESSION['date_from']) || !empty($_SESSION['date_to']);

$isAdmin        = ($role === 'admin');
$isRecommender  = !empty($_SESSION['is_recommender']);
$isApprover     = !empty($_SESSION['is_approver']);

/* 🔎 DEBUG — TEMPORARY */
// var_dump($dateFrom, $dateTo);
// exit;
// var_dump($_SESSION['role'], $_SESSION['user_id'], $_SESSION['area'], $_SESSION['department_id']);
// exit;


/* =========================================================
 QUERY ACCOUNTS FOR APPROVAL
========================================================= */
// $conn->begin_transaction();

if($isApprover){

    // COUNT PENDING APPROVALS FOR APPROVER
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM users u
        WHERE u.status = 'inactive'
        AND u.department_id = (
            SELECT u2.department_id
            FROM users u2
            WHERE u2.id = ?
        )
    ");

    $countStmt->bind_param('i', $userId);
    $countStmt->execute();

    $totalRecords = $countStmt
        ->get_result()
        ->fetch_assoc()['total'];
        
    //main query for approvers
    $stmt = $conn->prepare("
            SELECT 
                u.*,
                d.name AS department_name,
                a.area_name
            FROM users u

            LEFT JOIN departments d
                ON d.id = u.department_id

            LEFT JOIN areas a
                ON a.id = u.area_id

            WHERE u.status = 'inactive'
            AND u.department_id = (
                SELECT u2.department_id
                FROM users u2
                WHERE u2.id = ?
            )
            ORDER BY u.created_at DESC
            LIMIT ?, ?;
    ");

    $stmt->bind_param(
        'iii',
        $userId,
        $offset,
        $recordsPerPage
    );

}elseif($isAdmin){

    // COUNT ALL PENDING APPROVALS FOR ADMIN
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM users
        WHERE status = 'inactive'
    ");

    $countStmt->execute();

    $totalRecords = $countStmt
        ->get_result()
        ->fetch_assoc()['total'];

    //main query for admins
    $stmt = $conn->prepare("
            SELECT 
                u.*,
                d.name AS department_name,
                a.area_name
            FROM users u

            LEFT JOIN departments d
                ON d.id = u.department_id

            LEFT JOIN areas a
                ON a.id = u.area_id

            WHERE u.status = 'inactive'
            ORDER BY u.created_at DESC
            LIMIT ?, ?;
    ");
    $stmt->bind_param(
        'ii',
        $offset,
        $recordsPerPage
    );
} 

$stmt->execute();
$result = $stmt->get_result();
$totalPages = max(1, ceil($totalRecords / $recordsPerPage));

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>New Accounts for Approval | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">

    <?php include 'includes/dark-mode-preload.php'; ?>
    
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime('assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/bulk-processing.css?v=<?= filemtime('assets/css/bulk-processing.css') ?>">
    <link rel="stylesheet" href="assets/css/pending.css?v=<?= filemtime('assets/css/pending.css') ?>">
    <link rel="stylesheet" href="assets/css/account-approvals.css?v=<?= filemtime('assets/css/account-approvals.css') ?>">
    <link rel="stylesheet" href="assets/css/templates.css?v=<?= filemtime('assets/css/templates.css') ?>">
    <link rel="stylesheet" href="assets/css/action-menu.css?v=<?= filemtime('assets/css/action-menu.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
    <script src="assets/js/sweetalert2.all.min.js"></script>
</head>

<body class="account-approvals">

<?php include 'includes/sidebar.php'; ?>

<div class="app-content">

    <main class="main-content" id="account-list">
        <div class="panel-container">
            <div class="page-header bulk-page-header">
                <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                <div class="bulk-page-heading">
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                        <h1 id="account-heading" class="mb-0">New Accounts for Approval</h1>
                        <span class="badge rounded-pill"><?= number_format($totalRecords) ?> pending</span>
                    </div>
                    <p class="page-subtitle mb-0">Review and manage newly registered user accounts pending verification.</p>
                </div>
            </div>

            <div class="bulk-table-scroll" role="region" aria-labelledby="account-heading">
            <?php if ($result->num_rows > 0): ?>
            <table class="styled-table excel-table" aria-labelledby="account-heading">
                <thead>
                    <tr class="group-header">
                      <th scope="col">No.</th>
                      <th scope="col">Name</th>
                      <th scope="col">Designation</th>
                      <th scope="col">Area</th>
                      <th scope="col">Date Registered</th>
                    </tr>
                </thead>
                <tbody>
                  <?php $no = 1; ?>
                  <?php while ($row = $result->fetch_assoc()): ?>

                      <tr class="approval-row" data-id="<?= $row['id']; ?>">

                      <td><?= $no++; ?> </td>

                      <td>
                        <button type="button" class="account-name" aria-haspopup="dialog">
                          <?= strtoupper(htmlspecialchars(
                              $row['last_name'] . ", " . 
                              $row['first_name'] . " " . 
                              substr($row['middle_name'], 0, 1) . "."
                          )); ?>
                          </button>
                      </td>

                      <td data-label="Designation">
                        <?= htmlspecialchars($row['designation']); ?>
                      </td>

                      <td data-label="Area">
                        <?= htmlspecialchars($row['area_name']); ?>
                      </td>

                      <td data-label="Date Registered">
                        <?= date('M d, Y · h:i A', strtotime($row['created_at'])); ?>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                </tbody>
            </table>
            <?php else: ?>
                <div class="slip-empty" role="status">
                    <i class="fa-solid fa-user-check" aria-hidden="true"></i>
                    <?php if ($totalRecords > 0): ?>
                        <h3>No accounts on this page</h3>
                        <p>Use the page numbers below to return to available records.</p>
                    <?php else: ?>
                        <h3>No accounts pending approval</h3>
                        <p>Newly registered accounts awaiting verification will appear here.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            </div>
            <?php if ($totalRecords > 0) include 'includes/pagination.php'; ?>
        </div>
    </main>

</div>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js"></script>
<script src="assets/js/action-menu.js?v=<?= filemtime('assets/js/action-menu.js') ?>"></script>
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

document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.approval-row').forEach(row => {
        row.addEventListener('click', function () {

            const userId = this.dataset.id;

            Swal.fire(GslipActions.account(this)).then((result) => {

                if (result.isConfirmed) {

                    fetch('approve_user.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: 'id=' + encodeURIComponent(userId)
                    })
                    .then(response => response.json())
                    .then(data => {

                        if (data.success) {
                            Swal.fire('Approved!', 'User account activated.', 'success')
                                .then(() => location.reload());
                        } else {
                            Swal.fire('Error', data.message || 'Something went wrong.', 'error');
                        }

                    })
                    .catch(() => {
                        Swal.fire('Error', 'Server error occurred.', 'error');
                    });

                }else if (result.isDenied) {

                  Swal.fire({
                      title: 'Decline Account',
                      icon: 'warning',
                      iconHtml: '<i class="fa-solid fa-user-xmark" aria-hidden="true"></i>',
                      customClass: { confirmButton: 'dialog-danger' },
                      input: 'textarea',
                      inputLabel: 'Reason for rejection',
                      inputPlaceholder: 'Enter reason here...',
                      inputAttributes: {
                          'aria-label': 'Rejection reason'
                      },
                      showCancelButton: true,
                      confirmButtonText: 'Submit',
                      cancelButtonText: 'Cancel',
                      inputValidator: (value) => {
                          if (!value) {
                              return 'Reason is required';
                          }
                      }
                  }).then((reasonResult) => {

                      if (reasonResult.isConfirmed) {

                          fetch('decline_user.php', {
                              method: 'POST',
                              headers: {
                                  'Content-Type': 'application/x-www-form-urlencoded'
                              },
                              body: 'id=' + encodeURIComponent(userId) +
                                    '&remarks=' + encodeURIComponent(reasonResult.value)
                          })
                          .then(res => res.json())
                          .then(data => {

                              if (data.success) {
                                  Swal.fire('Declined', 'User account rejected.', 'success')
                                      .then(() => location.reload());
                              } else {
                                  Swal.fire('Error', data.message || 'Decline failed.', 'error');
                              }

                          });

                      }

                  });

                } else {
                    console.log('Cancelled');
                }

            });

        });
    });

});


</script>

<?php
$autoRefreshTime = 60000;
include 'includes/autorefresh.php';
?>

</body>
</html>
