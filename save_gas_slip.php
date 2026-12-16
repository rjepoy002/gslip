<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/notifications.php';
require_once 'includes/recommender_assignment.php';
require_once 'includes/duplicate_gas_slips.php';
require_once 'includes/auth_security.php';
require_once 'includes/gas_slip_fuel_validation.php';

authRequireCsrf();
$conn = getDBConnection();
$userId = (int) ($_SESSION['user_id'] ?? 0);
$sessionToken = $_SESSION['session_token'] ?? '';
$stmt = $conn->prepare("SELECT department_id, area_id, assigned_recommender_id FROM users
    WHERE id = ? AND session_token = ? AND status = 'active'");
$stmt->bind_param('is', $userId, $sessionToken);
$stmt->execute();
$actor = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$actor || $sessionToken === '' || !canUserCreateGasSlip($conn, $userId)) {
    http_response_code(403);
    exit('You are not authorized to save gas slips.');
}

$wantsJson = ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
$isEdit = array_key_exists('gas_slip_id', $_POST);
$editId = $isEdit ? filter_var($_POST['gas_slip_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
$area = (int) $actor['area_id'];

$conn->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
$conn->begin_transaction();
try {
    lockRecommenderDepartment($conn, (int) $actor['department_id']);

    $vehicles = $_POST['vehicle_id'] ?? null;
    $rowCount = is_array($vehicles) ? count($vehicles) : 0;
    if (!$rowCount || ($isEdit && (!$editId || $rowCount !== 1))) {
        throw new InvalidArgumentException('A draft edit must contain exactly one valid row.');
    }
    $keys = range(0, $rowCount - 1);
    foreach (['vehicle_id', 'purpose', 'requested_by', 'validity_until', 'destinations', 'fuel_requests'] as $field) {
        $values = $_POST[$field] ?? null;
        if (!is_array($values) || array_keys($values) !== $keys || count(array_filter($values, 'is_string')) !== $rowCount) {
            throw new InvalidArgumentException('Invalid gas slip fields.');
        }
    }
    $postedTypes = array_key_exists('transaction_type', $_POST)
        ? $_POST['transaction_type'] : array_fill(0, $rowCount, 'normal');
    if (!is_array($postedTypes) || array_keys($postedTypes) !== $keys) {
        throw new InvalidArgumentException('Invalid gas slip transaction types.');
    }
    $types = array_map('gasSlipTransactionType', $postedTypes);

    $historicalFuel = [];
    if ($isEdit) {
        $stmt = $conn->prepare("SELECT area_id, transaction_type FROM gas_slips WHERE id = ? AND user_id = ? AND status = 'draft' FOR UPDATE");
        $stmt->bind_param('ii', $editId, $userId);
        $stmt->execute();
        $draft = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$draft) {
            throw new InvalidArgumentException('This draft is unavailable or has already been submitted.');
        }
        $area = (int) $draft['area_id'];
        $stmt = $conn->prepare("SELECT fuel_item_id, quantity FROM fuel_requests WHERE gas_slip_id = ? AND container = 'yes' FOR UPDATE");
        $stmt->bind_param('i', $editId);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $entry) {
            $itemId = (int) $entry['fuel_item_id'];
            if (array_key_exists($itemId, $historicalFuel)) {
                throw new InvalidArgumentException('This draft has duplicate historical fuel entries that need review.');
            }
            $historicalFuel[$itemId] = $entry['quantity'];
        }
        $stmt->close();
        if (!array_key_exists('transaction_type', $_POST)) {
            $types[0] = gasSlipTransactionType($draft['transaction_type']);
        }
    }

    $submittedAssignment = filter_var($_POST['assigned_recommender_id'] ?? 0, FILTER_VALIDATE_INT);
    $stmt = $conn->prepare('SELECT assigned_recommender_id FROM users WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $currentAssignment = (int) ($stmt->get_result()->fetch_assoc()['assigned_recommender_id'] ?? 0);
    $stmt->close();
    if (!isEligibleAssignedRecommender($conn, $userId, $submittedAssignment ?: $currentAssignment)) {
        throw new InvalidArgumentException('Please select an available recommender for your department/area before submitting a gas slip.');
    }
    if ($submittedAssignment > 0 && $submittedAssignment !== $currentAssignment) {
        $stmt = $conn->prepare('UPDATE users SET assigned_recommender_id = ? WHERE id = ?');
        $stmt->bind_param('ii', $submittedAssignment, $userId);
        $stmt->execute();
        $stmt->close();
    }

    $rows = [];
    $today = date('Y-m-d');
    foreach ($vehicles as $i => $vehicle) {
        $type = $types[$i];
        $purpose = trim($_POST['purpose'][$i]);
        $requester = trim($_POST['requested_by'][$i]);
        $validity = $_POST['validity_until'][$i];
        $routes = json_decode($_POST['destinations'][$i] ?: '[]', true);
        $items = json_decode($_POST['fuel_requests'][$i] ?: '[]', true);

        try {
            if (!is_array($routes) || !array_is_list($routes) || !is_array($items) || !array_is_list($items)) {
                throw new InvalidArgumentException('Invalid destination or fuel request data.');
            }
            if (!$isEdit && $type === 'normal' && $vehicle === '' && !$routes && !$items && $purpose === '' && $requester === '') {
                continue;
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $validity);
            if (!$date || $date->format('Y-m-d') !== $validity || $purpose === '' || $requester === '' ||
                mb_strlen($purpose, 'UTF-8') > 255 || mb_strlen($requester, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Enter a valid date, purpose (up to 255 characters) and requester (up to 100 characters).');
            }
            if ($type === 'advance' && $validity > $today) {
                throw new InvalidArgumentException('Fuel claimed date cannot be later than today.');
            }
            $vehicleId = gasSlipCatalogId($vehicle);
            $routeIds = array_map(static function ($route) {
                return gasSlipCatalogId(is_array($route) ? ($route['route_id'] ?? null) : null);
            }, $routes);
            $fuel = validateGasSlipFuel($conn, $type, $vehicleId, $area, $routeIds, $items, $historicalFuel);
            $rows[] = compact('type', 'purpose', 'requester', 'validity', 'vehicleId', 'routeIds', 'fuel');
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException('Row ' . ($i + 1) . ': ' . $e->getMessage());
        }
    }
    if (!$rows) {
        throw new InvalidArgumentException('Enter at least one gas slip.');
    }
    if (($_POST['duplicate_confirmed'] ?? '') !== '1' &&
        findPossibleDuplicateGasSlips($conn, getDuplicateProposalsFromPost($_POST), $editId)) {
        throw new InvalidArgumentException('A possible duplicate was found. Review it and select Continue Anyway to submit.');
    }

    $savedIds = [];
    foreach ($rows as $row) {
        if ($isEdit) {
            $id = $editId;
            $stmt = $conn->prepare("UPDATE gas_slips SET date_issued = NOW(), validity_until = ?, vehicle_id = ?,
                purpose = ?, transaction_type = ?, requested_by = ?, status = 'pending'
                WHERE id = ? AND user_id = ? AND status = 'draft'");
            $stmt->bind_param('sisssii', $row['validity'], $row['vehicleId'], $row['purpose'], $row['type'], $row['requester'], $id, $userId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                throw new InvalidArgumentException('The draft could not be updated.');
            }
            $stmt->close();
            foreach ([
                'DELETE FROM gas_slip_routes WHERE gas_slip_id = ?',
                "DELETE FROM fuel_requests WHERE gas_slip_id = ? AND container <> 'yes'",
                "DELETE FROM notifications WHERE gas_slip_id = ? AND type = 'new_pending'",
            ] as $sql) {
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO gas_slips
                (user_id, date_issued, validity_until, vehicle_id, purpose, transaction_type, requested_by, area_id, status)
                VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, 'pending')");
            $stmt->bind_param('isisssi', $userId, $row['validity'], $row['vehicleId'], $row['purpose'], $row['type'], $row['requester'], $area);
            $stmt->execute();
            $id = $conn->insert_id;
            $stmt->close();
            $number = date('Y') . str_pad($userId, 3, '0', STR_PAD_LEFT) . str_pad($id, 6, '0', STR_PAD_LEFT);
            $stmt = $conn->prepare('UPDATE gas_slips SET gas_slip_id = ? WHERE id = ?');
            $stmt->bind_param('si', $number, $id);
            $stmt->execute();
            $stmt->close();
        }

        $stmt = $conn->prepare('INSERT INTO gas_slip_routes (gas_slip_id, route_id, sequence_no) VALUES (?, ?, ?)');
        foreach ($row['routeIds'] as $index => $routeId) {
            $sequence = $index + 1;
            $stmt->bind_param('iii', $id, $routeId, $sequence);
            $stmt->execute();
        }
        $stmt->close();

        $stmt = $conn->prepare('INSERT INTO fuel_requests (gas_slip_id, fuel_item_id, quantity, container) VALUES (?, ?, ?, ?)');
        foreach ($row['fuel'] as $entry) {
            $stmt->bind_param('iiss', $id, $entry['fuel_item_id'], $entry['quantity'], $entry['container']);
            $stmt->execute();
        }
        $stmt->close();
        $savedIds[] = $id;
    }
    // Use the existing notification queue to send external pushes only after commit.
    $GLOBALS['bulkNotificationPushQueue'] = [];
    foreach ($savedIds as $id) {
        notifyGasSlipCreated($conn, $id);
    }
    $conn->commit();
    $pushes = $GLOBALS['bulkNotificationPushQueue'];
    unset($GLOBALS['bulkNotificationPushQueue']);
    foreach ($pushes as $push) {
        try {
            sendWebPushToUser(...$push);
        } catch (Throwable $pushError) {
            error_log('Gas slip push failed: ' . get_class($pushError));
        }
    }
    $_SESSION['swal_success'] = $isEdit ? 'Gas slip successfully updated.' : 'Gas slip successfully created.';
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
    header('Location: pending_gas_slips.php');
} catch (Throwable $e) {
    $conn->rollback();
    unset($GLOBALS['bulkNotificationPushQueue']);
    if (!$e instanceof InvalidArgumentException) {
        error_log('Gas slip save failed: ' . get_class($e));
    }
    $message = $e instanceof InvalidArgumentException
        ? $e->getMessage() : 'The gas slip could not be saved. Please try again.';
    if ($wantsJson) {
        http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }
    $_SESSION['swal_error'] = $message;
    header('Location: ' . ($isEdit && $editId ? 'edit_gas_slip.php?id=' . $editId : 'create_gas_slip.php'));
}
exit;
