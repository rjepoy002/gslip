<?php
session_start();
if (!isset($_SESSION['user_id'], $_SESSION['session_token'], $_SESSION['role'], $_SESSION['department_id'], $_SESSION['area'])) {
    header('Location: index.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['approved_filter_token'])
    || !is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['approved_filter_token'], $_POST['token'])) {
    http_response_code(403);
    exit('Reopen Approved Gas Slips and try again.');
}

function validApprovedDate($date): bool {
    return $date === '' || (is_string($date) && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
        && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]));
}

$from = $_POST['date_from'] ?? '';
$to = $_POST['date_to'] ?? '';
$status = $_POST['print_status'] ?? '';
$search = $_POST['search'] ?? '';
$statuses = ['all'=>1, 'unprinted'=>0, 'printed'=>2];
if (!is_string($status) || !isset($statuses[$status]) || !is_string($search)
    || !validApprovedDate($from) || !validApprovedDate($to) || ($to !== '' && $from > $to)) {
    http_response_code(422);
    exit('Invalid filters. Check the approved date range.');
}

// Keep the original session values for All and Unprinted.
$_SESSION['show_printed'] = $statuses[$status];
$_SESSION['approved_slips_search'] = trim($search);
$_SESSION['date_from'] = $from ?: null;
$_SESSION['date_to'] = $to ?: null;
$group = (int)($_POST['bulk_group'] ?? 0);
header('Location: approved_slips.php' . ($group > 0 ? '?bulk_group=' . $group : ''), true, 303);
exit;
