<?php
session_start();
require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/maintenance.php';
$conn = getDBConnection();
header('Cache-Control: no-store');
$state = maintenanceState($conn);
$actor = maintenanceActor($conn);
$admin = $actor && $actor['role'] === 'admin';
$_SESSION['maintenance_csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!$actor || !hash_equals($_SESSION['maintenance_csrf'], $_POST['csrf'] ?? '')) {
        http_response_code(403); echo json_encode(['success'=>false]); exit;
    }
    // Serialize lifecycle changes and logout validation, including rapid reactivation.
    $locked = $conn->query("SELECT GET_LOCK('gslip_maintenance_event', 10)")->fetch_row()[0];
    if ((int)$locked !== 1) { http_response_code(503); echo json_encode(['success'=>false]); exit; }
    try {
        $state = maintenanceState($conn);
        $action = $_POST['action'] ?? '';
        if ($action === 'logout') {
            if ($state['enabled'] && hash_equals($state['id'], $_POST['event_id'] ?? '') && !$admin) {
                // Revocation never issues or consumes a remember credential.
                require_once __DIR__.'/includes/remember_login.php';
                rememberRevokeBrowser($conn);
                $_SESSION = []; session_destroy();
                echo json_encode(['success'=>true,'logout'=>true]);
            } else echo json_encode(['success'=>true,'logout'=>false]);
        } elseif ($admin && in_array($action, ['enable','disable'], true)) {
            if ($action === 'enable' && !$state['enabled']) {
                // Invalidate every device at the start of the event so an offline
                // remembered browser cannot silently sign in after it ends.
                if ($conn->query("SHOW TABLES LIKE 'remember_tokens'")->num_rows) {
                    $conn->query('UPDATE remember_tokens SET revoked_at=UTC_TIMESTAMP() WHERE revoked_at IS NULL');
                }
                $state = ['id'=>bin2hex(random_bytes(12)), 'enabled'=>true,'effective_at'=>time()+60,'ended_at'=>0,
                    'reason'=>mb_substr(trim($_POST['reason'] ?? ''),0,80)];
            } elseif ($action === 'disable') {
                $state['enabled'] = false; $state['ended_at'] = time();
            }
            unset($state['phase'], $state['server_time']);
            $json = json_encode($state, JSON_UNESCAPED_UNICODE);
            // Existing setting_value is VARCHAR(255); reject overflow instead of truncating JSON.
            if (mb_strlen($json) > 255) throw new RuntimeException('Reason is too long.');
            $s = $conn->prepare("INSERT INTO system_settings(setting_key,setting_value) VALUES('maintenance_event',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
            $s->bind_param('s',$json); $s->execute();
            echo json_encode(['success'=>true]);
        } else { http_response_code(403); echo json_encode(['success'=>false]); }
    } catch (Throwable $e) {
        error_log('Maintenance: '.$e->getMessage()); http_response_code(500);
        echo json_encode(['success'=>false,'message'=>'Unable to change maintenance state.']);
    } finally { $conn->query("SELECT RELEASE_LOCK('gslip_maintenance_event')"); }
    exit;
}
if (isset($_GET['state'])) {
    header('Content-Type: application/json');
    // Public state has no user data; service workers can validate delayed events.
    echo json_encode(['state'=>$state,'server_time_ms'=>(int)round(microtime(true)*1000),'admin'=>$admin,'authenticated'=>(bool)$actor,
        'csrf'=>$actor ? $_SESSION['maintenance_csrf'] : null]); exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>System Maintenance | e-GSlip</title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
    <?php include __DIR__.'/includes/dark-mode-preload.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/maintenance.css?v=<?= filemtime(__DIR__.'/assets/css/maintenance.css') ?>">
    <script src="assets/js/sweetalert2.all.min.js"></script>
</head>
<body class="maintenance-page<?= $admin ? '' : ' maintenance-guest' ?>">
<?php if ($admin): ?>
    <?php include __DIR__.'/includes/sidebar.php'; ?>
<?php endif; ?>
<div class="app-content dashboard-content">
    <main class="main-content dash" id="dashboard">
        <header class="dash-header">
            <i class="dash-title-icon bi bi-tools d-none d-lg-grid" aria-hidden="true"></i>
            <div>
                <h1>System Maintenance</h1>
                <p><?= $admin ? 'Manage system availability and keep users informed during planned updates.' : 'Check system availability and maintenance updates.' ?></p>
            </div>
        </header>
        <div class="maintenance-grid">
            <section class="dash-box maintenance-card" id="maintenance-availability" data-phase="<?= $state['phase'] ?? 'ended' ?>" aria-labelledby="maintenance-status-title">
                <div class="maintenance-heading">
                    <div class="dash-heading">
                        <i class="dash-title-icon bi bi-activity" aria-hidden="true"></i>
                        <h2 id="maintenance-status-title">System Availability</h2>
                    </div>
                    <span id="maintenance-badge" class="badge rounded-pill maintenance-badge"><?= !$state['enabled'] ? 'Operational' : ($state['phase'] === 'warning' ? 'Warning' : 'Active') ?></span>
                </div>
                <div id="maintenance-summary" class="maintenance-summary<?= $state['enabled'] ? '' : ' is-completed' ?>" role="status">
                    <span class="maintenance-summary-icon"><i id="maintenance-summary-icon" class="fa-solid <?= $state['enabled'] ? 'fa-shield-halved' : 'fa-circle-check' ?>" aria-hidden="true"></i></span>
                    <div>
                        <h3 id="maintenance-completion-heading" class="h6 mb-1" <?= $state['enabled'] || empty($state['effective_at']) ? 'hidden' : '' ?>>System Maintenance Completed.</h3>
                        <p id="maintenance-status" class="mb-0"><?= $state['enabled'] ? 'Checking current maintenance status...' : 'GSLIP is now available. You may log in to continue using the system.' ?></p>
                    </div>
                </div>
                <div id="maintenance-warning" class="maintenance-countdown-panel" hidden>
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div><h3 class="h6 mb-1">Maintenance starts soon</h3><p class="small mb-0">Please finish your work before access is restricted.</p></div>
                        <span id="maintenance-countdown" class="maintenance-countdown" aria-label="Seconds until maintenance starts">60<span>s</span></span>
                    </div>
                    <div id="maintenance-progress" class="progress" role="progressbar" aria-label="Maintenance warning countdown" aria-valuemin="0" aria-valuemax="60" aria-valuenow="60">
                        <div id="maintenance-progress-bar" class="progress-bar" style="width:100%"></div>
                    </div>
                </div>
                <div id="maintenance-details" <?= empty($state['effective_at']) ? 'hidden' : '' ?>>
                    <h3 id="maintenance-details-title"><?= $state['enabled'] ? 'Current maintenance' : 'Previous maintenance' ?></h3>
                    <dl class="maintenance-details mb-0">
                        <div><dt>Maintenance reason</dt><dd id="maintenance-reason"><?= htmlspecialchars($state['reason'] ?: 'No reason provided.', ENT_QUOTES, 'UTF-8') ?></dd></div>
                        <div><dt>Enabled at</dt><dd id="maintenance-activated">Not available</dd></div>
                    </dl>
                </div>
                <?php if (!$admin): ?>
                    <div class="maintenance-safe-actions">
                        <a href="index.php" class="btn btn-outline-secondary"><i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Return to Login</a>
                        <button id="maintenance-acknowledge" type="button" class="btn btn-warning" hidden>Acknowledge and log out</button>
                    </div>
                <?php endif; ?>
            </section>
            <?php if ($admin): ?>
            <section class="dash-box maintenance-card" aria-labelledby="maintenance-controls-title">
                <div class="dash-heading">
                    <i class="dash-title-icon bi bi-sliders" aria-hidden="true"></i>
                    <h2 id="maintenance-controls-title">Maintenance Controls</h2>
                </div>
                <p class="maintenance-help">Users receive a 60-second warning before maintenance access restrictions begin. Administrators retain access.</p>
                <form id="maintenance-controls">
                    <label for="maintenance-reason-input" class="form-label fw-semibold">Reason <span class="text-muted fw-normal">(optional)</span></label>
                    <textarea id="maintenance-reason-input" class="form-control" name="reason" rows="3" maxlength="80" placeholder="e.g. Updating the system to improve performance" aria-describedby="maintenance-reason-help maintenance-count"></textarea>
                    <div class="reason-meta">
                        <span id="maintenance-reason-help">Up to 80 characters. This message is shown to users.</span>
                        <output for="maintenance-reason-input" id="maintenance-count">0/80</output>
                    </div>
                    <div class="maintenance-control-actions">
                        <button type="submit" name="action" value="enable" class="btn btn-primary" <?= $state['enabled'] ? 'disabled' : '' ?>><i class="fa-solid fa-power-off me-2" aria-hidden="true"></i>Enable maintenance</button>
                        <button type="submit" name="action" value="disable" class="btn btn-outline-secondary" <?= !$state['enabled'] ? 'disabled' : '' ?>><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Disable maintenance</button>
                    </div>
                </form>
                <p id="maintenance-action-feedback" role="status"></p>
                <div class="maintenance-help"><i class="fa-solid fa-circle-info me-2" aria-hidden="true"></i>Disabling maintenance cancels the current warning and restores normal access.</div>
            </section>
            <?php endif; ?>
        </div>
    </main>
</div>
<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app-ui.js"></script>
<?php if (!$admin): ?>
<script src="assets/js/dark-mode.js"></script>
<script src="assets/js/maintenance.js" defer></script>
<?php endif; ?>
</body>
</html>
