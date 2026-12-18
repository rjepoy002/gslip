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
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$conn->begin_transaction();

// Literal substring search, including names containing % or underscores.
$match = "LOCATE(?, t.template_name) > 0";
$totals = $conn->execute_query("
    SELECT COUNT(*) AS owner_total, COUNT(CASE WHEN $match THEN 1 END) AS matches_count
    FROM templates t
    WHERE t.created_by = ? AND t.status = 'active'
", [$search, $userId])->fetch_assoc();
$totalRecords = (int) $totals['matches_count'];
$totalPages = max(1, (int) ceil($totalRecords / $recordsPerPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $recordsPerPage;
$pageLink = static fn(int $target) => '?' . htmlspecialchars(http_build_query(
    ['page' => $target] + ($search === '' ? [] : ['q' => $search])
), ENT_QUOTES);

$sql = "
    SELECT
        t.id,
        t.template_name,
        t.created_at,
        t.status,
        COUNT(DISTINCT tr.id) AS total_rows,
        COUNT(DISTINCT tf.id) AS total_fuel_items,
        COUNT(DISTINCT tro.id) AS total_routes
    FROM templates t

    LEFT JOIN template_rows tr
        ON tr.template_id = t.id

    LEFT JOIN templates_fuel tf
        ON tf.template_id = t.id

    LEFT JOIN templates_routes tro
        ON tro.template_id = t.id

    WHERE t.created_by = ?
      AND t.status = 'active'
      AND $match
    GROUP BY t.id

    ORDER BY t.created_at DESC
    LIMIT ?, ?;
";

$stmt = $conn->prepare($sql);
$stmt->bind_param(
    "isii",
    $userId,
    $search,
    $offset,
    $recordsPerPage
);
$stmt->execute();

$result = $stmt->get_result();
$templates = $result->fetch_all(MYSQLI_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Templates | e-GSlip</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/templates.css?v=<?= filemtime(__DIR__ . '/assets/css/templates.css') ?>">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <?php include 'includes/dark-mode-preload.php'; ?>
</head>

<body class="templates-page">

<?php include 'includes/sidebar.php'; ?>

<div class="app-content">

  <main class="template-panel">
    <header class="template-heading">
      <i class="fa-regular fa-copy" aria-hidden="true"></i>
      <div>
        <h1>Templates</h1>
        <p>Manage reusable gas slip configurations.</p>
      </div>
    </header>
    <div class="template-tools">
      <strong><?= number_format($totals['owner_total']) ?> <?= $totals['owner_total'] == 1 ? 'template' : 'templates' ?></strong>
      <form role="search" action="templates.php" method="get">
        <button type="submit" aria-label="Search templates" title="Search templates"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
        <input type="search" name="q" aria-label="Template name" placeholder="Search templates..."
               value="<?= htmlspecialchars($search, ENT_QUOTES) ?>">
        <?php if ($search !== ''): ?>
          <a href="templates.php" aria-label="Clear search" title="Clear search"><i class="fa-solid fa-xmark" aria-hidden="true"></i></a>
        <?php endif; ?>
      </form>
    </div>

    <?php if ($templates): ?>
      <table class="template-list" aria-label="Saved templates">
        <thead>
          <tr>
            <th>No.</th><th>Template Name</th><th>Date Created</th>
            <th>Rows</th><th>Fuel Items</th><th>Routes</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($templates as $index => $row): ?>
            <tr class="template-row" data-id="<?= (int) $row['id'] ?>">
              <td><?= $offset + $index + 1 ?></td>
              <td>
                <button type="button" aria-haspopup="dialog" class="template-open">
                  <i class="fa-regular fa-copy" aria-hidden="true"></i>
                  <span><?= htmlspecialchars($row['template_name'], ENT_QUOTES) ?></span>
                  <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
              </td>
              <td><?= date('M d, Y · h:i A', strtotime($row['created_at'])) ?></td>
              <?php foreach (['total_rows'=>'Rows', 'total_fuel_items'=>'Fuel Items', 'total_routes'=>'Routes'] as $key => $label): ?>
                <td class="template-metric"><?= (int) $row[$key] ?><span><?= $label ?></span></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <footer class="template-pages">
        <span>Showing <?= $offset + 1 ?>&ndash;<?= $offset + count($templates) ?> of <?= number_format($totalRecords) ?> <?= $totalRecords === 1 ? 'template' : 'templates' ?></span>
        <?php if ($totalPages > 1): ?>
          <nav aria-label="Template pages">
            <?php if ($page > 1): ?><a href="<?= $pageLink($page - 1) ?>">Previous</a>
            <?php else: ?><span aria-disabled="true">Previous</span><?php endif; ?>
            <strong aria-current="page">Page <?= $page ?> of <?= $totalPages ?></strong>
            <?php if ($page < $totalPages): ?><a href="<?= $pageLink($page + 1) ?>">Next</a>
            <?php else: ?><span aria-disabled="true">Next</span><?php endif; ?>
          </nav>
        <?php endif; ?>
      </footer>
    <?php else: ?>
      <div class="template-empty">
        <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
        <h2><?= $search === '' ? 'No templates yet' : 'No matching templates' ?></h2>
        <p><?= $search === '' ? 'Saved gas slip templates will appear here.' : 'Try a different template name.' ?></p>
      </div>
    <?php endif; ?>
  </main>
</div>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script src="assets/js/app-ui.js"></script>
<script src="assets/js/notifications.js"></script>

<?php if (!empty($_SESSION['swal_success'])): ?>
<script>
Swal.fire({
  icon: 'success',
  title: 'Success',
  text: <?= json_encode($_SESSION['swal_success'], JSON_HEX_TAG) ?>,
  customClass: {popup: 'template-dialog'},
  timer: 2000,
  showConfirmButton: false
});
</script>
<?php unset($_SESSION['swal_success']); endif; ?>

<script src="assets/js/template-list.js?v=<?= filemtime(__DIR__ . '/assets/js/template-list.js') ?>"></script>
</body>
</html>
