<?php
session_start();
require_once 'includes/config.php';
require_once __DIR__.'/includes/auth_security.php';
header('Cache-Control: no-store');
authCsrf();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') authRequireCsrf();

$conn = getDBConnection();

$token = $_GET['token'] ?? '';
$token = trim($token);

$validToken = false;
$userId = null;

if ($token) {
    $stmt = $conn->prepare("
        SELECT id 
        FROM users
        WHERE reset_token = ?
          AND reset_expires > NOW()
          AND status = 'active'
        LIMIT 1
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $validToken = true;
        $userId = $row['id'];
    }
    $stmt->close();
}

/* ===============================
   Handle password reset submit
=============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token    = $_POST['token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!$token || !$password || !$confirm || $password !== $confirm || strlen($password) < 8) {
        header("Location: reset_password.php?token={$token}&error=invalid");
        exit;
    }

    $hashed = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $conn->prepare("
        UPDATE users
        SET password = ?,
            reset_token = NULL,
            reset_expires = NULL
        WHERE reset_token = ?
          AND reset_expires > NOW()
          AND status = 'active'
        LIMIT 1
    ");
    $stmt->bind_param("ss", $hashed, $token);
    $stmt->execute();

    if ($stmt->affected_rows === 1) {
        $stmt->close();
        $conn->close();
        header("Location: index.php?reset=success");
        exit;
    }

    $stmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset Password</title>

  <link rel="stylesheet" href="assets/css/bootstrap.min.css">
  <link rel="stylesheet" href="assets/css/sweetalert2.min.css">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/mobile.css">
  <link rel="stylesheet" href="assets/css/password-toggle.css">
  <link rel="stylesheet" href="assets/css/icons/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/login.css?v=<?= filemtime(__DIR__ . '/assets/css/login.css') ?>">
  <script src="assets/js/password-toggle.js" defer></script>
</head>
<body class="reset-page">
<main class="modal-content recovery-panel">
  <header class="modal-header">
    <h1 class="modal-title"><i class="bi bi-lock" aria-hidden="true"></i> Reset Password</h1>
  </header>

  <?php if (!$validToken): ?>
    <div class="modal-body">
      <div class="alert alert-danger mb-0" role="alert">Invalid or expired reset link.</div>
      <a href="index.php">Back to Login</a>
    </div>
  <?php else: ?>

    <form method="POST" id="resetForm">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(authCsrf()) ?>">
      <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

      <div class="modal-body">
        <div>
          <label class="form-label" for="newPassword">New Password</label>
          <input type="password" name="password" id="newPassword" class="form-control"
                 autocomplete="new-password" aria-describedby="passwordHelp" required>
          <p class="form-text" id="passwordHelp">Use at least 8 characters.</p>
        </div>
        <div>
          <label class="form-label" for="confirmPassword">Confirm Password</label>
          <input type="password" name="confirm_password" id="confirmPassword" class="form-control"
                 autocomplete="new-password" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" id="cancelReset">Cancel</button>
        <button type="submit" class="btn btn-primary">Reset Password</button>
      </div>
    </form>

  <?php endif; ?>

</main>

<script src="assets/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/sweetalert2.all.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

  const params = new URLSearchParams(window.location.search);
  const resetForm = document.getElementById('resetForm');
  const cancelBtn = document.getElementById('cancelReset');

  if (params.get('error') === 'invalid') {
    Swal.fire({
      icon: 'error',
      title: 'Reset Failed',
      text: 'Password reset failed. Please try again.'
    });
  }

  if (resetForm) {
    resetForm.addEventListener('submit', function (e) {
      const pwd = resetForm.querySelector('[name="password"]').value;
      const confirm = resetForm.querySelector('[name="confirm_password"]').value;

      if (pwd !== confirm) {
        e.preventDefault();
        Swal.fire({
          icon: 'error',
          title: 'Password Mismatch',
          text: 'Passwords do not match. Enter the same password in both fields.'
        });
        return;
      }

      if (pwd.length < 8) {
        e.preventDefault();
        Swal.fire({
          icon: 'warning',
          title: 'Weak Password',
          text: 'Password must be at least 8 characters long.'
        });
      }
    });
  }

  if (cancelBtn) {
    cancelBtn.addEventListener('click', function () {
      Swal.fire({
        icon: 'question',
        title: 'Cancel Password Reset?',
        text: 'Any changes will be lost.',
        showCancelButton: true,
        confirmButtonText: 'Yes, go back',
        cancelButtonText: 'Stay here'
      }).then((result) => {
        if (result.isConfirmed) {
          window.location.href = 'index.php';
        }
      });
    });
  }

});
</script>

</body>
</html>
