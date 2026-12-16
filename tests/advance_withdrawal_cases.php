<?php
// Loaded only by advance_withdrawal.php after the existing access regressions.
foreach (['save_gas_slip.php', 'includes/auth_security.php', 'includes/duplicate_gas_slips.php',
    'includes/gas_slip_fuel_validation.php'] as $file) {
    copy(__DIR__ . '/../' . $file, $sandbox . '/' . $file);
}

foreach ([
    "ALTER TABLE users ADD session_token VARCHAR(50) NOT NULL DEFAULT 'fixture'",
    "ALTER TABLE gas_slips MODIFY id INT NOT NULL AUTO_INCREMENT",
    "ALTER TABLE gas_slip_routes MODIFY id INT NOT NULL AUTO_INCREMENT, ADD sequence_no INT",
    "ALTER TABLE fuel_requests MODIFY id INT NOT NULL AUTO_INCREMENT, MODIFY quantity VARCHAR(10)",
    "ALTER TABLE vehicles ADD category VARCHAR(20) DEFAULT '4-wheels', ADD status VARCHAR(20) DEFAULT 'active',
        ADD km_per_liter DECIMAL(5,2) DEFAULT 10, ADD idling_rate DECIMAL(5,2) DEFAULT 0",
    "ALTER TABLE routes ADD area VARCHAR(100) DEFAULT 'Roxas', ADD status VARCHAR(20) DEFAULT 'active',
        ADD distance_km DECIMAL(6,2) DEFAULT 49, ADD fuel_allocation DECIMAL(6,2) DEFAULT 3.50, ADD is_fixed_fuel TINYINT DEFAULT 0",
    "ALTER TABLE fuel_items ADD container VARCHAR(3) DEFAULT 'yes', ADD status VARCHAR(20) DEFAULT 'active'",
    "INSERT INTO routes (id,origin,destination) VALUES (9001,'Origin','Fixture destination')",
    "INSERT INTO fuel_items (id,name) VALUES (9001,'Diesel'),(9002,'Unleaded'),(9003,'Coolant')",
    "UPDATE users SET assigned_recommender_id = 10 WHERE id IN (10,20)",
    "INSERT IGNORE INTO recommender_area_assignments (department_id,recommender_id,area_id) VALUES (1,10,1)",
] as $sql) {
    $conn->query($sql);
}

$routerPath = $sandbox . '/router.php';
$router = file_get_contents($routerPath);
file_put_contents($routerPath, str_replace('session_write_close();', '$_SESSION["auth_csrf"]="fixture-save-csrf"; session_write_close();', $router));

function submitAdvanceFixture(array $payload, int $actor = 20): string
{
    global $address;
    $body = stream_context_create(['http' => [
        'method' => 'POST', 'follow_location' => 0, 'ignore_errors' => true,
        'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: PHPSESSID=advancetest$actor",
        'content' => http_build_query($payload), 'timeout' => 5
    ]]);
    file_get_contents("http://$address/save_gas_slip.php?fixture_user=$actor", false, $body);
    return implode(' ', $http_response_header ?? []);
}

function advanceFixturePayload(array $types = ['normal', 'advance']): array
{
    $count = count($types);
    return [
        'csrf' => 'fixture-save-csrf',
        'vehicle_id' => array_fill(0, $count, 1),
        'transaction_type' => $types,
        'validity_until' => array_map(static fn ($type) => $type === 'advance' ? '2020-06-01' : '2099-06-01', $types),
        'purpose' => array_fill(0, $count, 'phase two synthetic purpose'),
        'requested_by' => array_fill(0, $count, 'Synthetic Actor'),
        'destinations' => array_fill(0, $count, '[{"route_id":9001}]'),
        'fuel_requests' => array_map(static function ($type) {
            return $type === 'advance'
                ? '[{"id":9001,"qty":"12.05","container":"No"},{"id":9003,"qty":"1.25","container":"No"}]'
                : '[{"id":9001,"qty":"5.00","container":"No"},{"id":9002,"qty":"5.00","container":"No"}]';
        }, $types),
        'duplicate_confirmed' => '1',
    ];
}

$payload = advanceFixturePayload();
verifyAccess(str_contains(submitAdvanceFixture($payload), 'Location: pending_gas_slips.php'), 'Mixed batch succeeds via the real save endpoint');
$records = $conn->query("SELECT id, gas_slip_id, status, transaction_type, purpose, validity_until FROM gas_slips WHERE purpose='phase two synthetic purpose' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
verifyAccess(array_column($records, 'transaction_type') === ['normal','advance'] &&
    array_column($records, 'status') === ['pending','pending'] && strlen($records[1]['gas_slip_id']) === 13,
    'Mixed batch stores row type, original purpose, pending status and existing numbering');
verifyAccess(array_column($records, 'validity_until') === ['2099-06-01', '2020-06-01'], 'Mixed batch retains each row date');
$normalId = (int) $records[0]['id'];
$advanceId = (int) $records[1]['id'];
$amounts = $conn->query("SELECT quantity, container FROM fuel_requests WHERE gas_slip_id IN ($normalId,$advanceId) ORDER BY id")->fetch_all(MYSQLI_ASSOC);
verifyAccess(array_column($amounts, 'quantity') === ['5','5','12.05','1.25'], 'Computed and independent Advance decimal entries persist');
verifyAccess(array_column($amounts, 'container') === ['no', 'no', 'no', 'no'], 'Mixed batch saves all new entries as container no');
verifyAccess((int) $conn->query("SELECT COUNT(*) FROM notifications WHERE gas_slip_id IN ($normalId,$advanceId) AND type='new_pending' AND user_id=10")->fetch_row()[0] === 2,
    'Both types notify the existing recommender');
$detail = file_get_contents("http://$address/view_gas_slip_modal.php?fixture_user=10&id=$advanceId&mode=body");
verifyAccess(substr_count($detail, '(ADVANCE WITHDRAWAL)') === 1, 'Authorized Advance detail generates one purpose suffix');
verifyAccess(str_contains($detail, 'Fuel Claimed Date') && !str_contains($detail, '(Expired)'),
    'Old Advance date is shown as claimed and receives no expiration warning');

foreach (['2099-06-01', '2020-02-30', ''] as $date) {
    $bad = $payload;
    $bad['validity_until'][1] = $date;
    verifyAccess(str_contains(submitAdvanceFixture($bad), 'Location: create_gas_slip.php'),
        'Advance rejects future, invalid or missing date: ' . var_export($date, true));
}

$bad = $payload;
$bad['transaction_type'][1] = 'unsupported';
verifyAccess(str_contains(submitAdvanceFixture($bad), 'Location: create_gas_slip.php'), 'Invalid type rejected');
$bad = $payload;
$bad['fuel_requests'][1] = '[{"id":9001,"qty":"12.055","container":"No"}]';
verifyAccess(str_contains(submitAdvanceFixture($bad), 'Location: create_gas_slip.php'), 'Invalid second-row decimal rejects the mixed batch');
$bad = $payload;
$bad['fuel_requests'][1] = '[{"id":9001,"qty":"12.05","container":"Yes"}]';
verifyAccess(str_contains(submitAdvanceFixture($bad), 'Location: create_gas_slip.php'), 'Advance rejects an injected container Yes even for an eligible fuel item');
$bad = $payload;
$bad['fuel_requests'][0] = '[{"id":9001,"qty":"5","container":"Yes"}]';
verifyAccess(str_contains(submitAdvanceFixture($bad), 'Location: create_gas_slip.php'), 'Normal rejects a new container Yes');
$bad = $payload;
$bad['fuel_requests'][0] = '[{"id":9001,"qty":"4","container":"No"}]';
verifyAccess(str_contains(submitAdvanceFixture($bad), 'Location: create_gas_slip.php'), 'Altered computed amount rejected against trusted catalog');
$bad = $payload;
$bad['csrf'] = 'incorrect';
verifyAccess(str_contains(submitAdvanceFixture($bad), '403'), 'Invalid CSRF rejected');
verifyAccess(str_contains(submitAdvanceFixture($payload, 30), '403'), 'Actor excluded by creation policy cannot submit');
verifyAccess((int) $conn->query("SELECT COUNT(*) FROM gas_slips WHERE purpose='phase two synthetic purpose'")->fetch_row()[0] === 2, 'Failed batches add no slips');
$today = advanceFixturePayload(['advance']);
$today['validity_until'][0] = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$today['purpose'][0] = 'synthetic claimed today';
verifyAccess(str_contains(submitAdvanceFixture($today), 'Location: pending_gas_slips.php') &&
    $conn->query("SELECT validity_until FROM gas_slips WHERE purpose='synthetic claimed today'")->fetch_row()[0] === $today['validity_until'][0],
    'Advance accepts and stores the current Manila date');

$edit = advanceFixturePayload(['normal']);
$edit['gas_slip_id'] = $advanceId;
verifyAccess(str_contains(submitAdvanceFixture($edit), 'Location: edit_gas_slip.php'), 'Non-draft change rejected');
$conn->query("UPDATE gas_slips SET status='draft' WHERE id=$advanceId");
verifyAccess(str_contains(submitAdvanceFixture($edit, 21), 'Location: edit_gas_slip.php') &&
    $conn->query("SELECT transaction_type FROM gas_slips WHERE id=$advanceId")->fetch_row()[0] === 'advance',
    'Foreign draft edit leaves transaction type intact');
// Simulate a pre-2.1 draft in the disposable fixture only.
$conn->query("UPDATE fuel_requests SET container='yes' WHERE gas_slip_id=$advanceId AND fuel_item_id=9001");
$legacyEdit = advanceFixturePayload(['advance']);
$legacyEdit['gas_slip_id'] = $advanceId;
$legacyEdit['fuel_requests'][0] = '[{"id":9001,"qty":"99.99","container":"Yes"}]';
verifyAccess(str_contains(submitAdvanceFixture($legacyEdit), 'Location: edit_gas_slip.php') &&
    $conn->query("SELECT CONCAT(quantity, ':', container) FROM fuel_requests WHERE gas_slip_id=$advanceId AND fuel_item_id=9001")->fetch_row()[0] === '12.05:yes',
    'Rejected legacy Advance draft submission leaves its saved amount and container intact');
$historicalId = (int) $conn->query("SELECT id FROM fuel_requests WHERE gas_slip_id=$advanceId AND fuel_item_id=9001")->fetch_row()[0];
verifyAccess(str_contains(submitAdvanceFixture($edit), 'Location: edit_gas_slip.php'), 'Draft cannot clear the historical container value');
$edit['fuel_requests'][0] = '[{"id":9001,"qty":"12.05","container":"Yes"},{"id":9002,"qty":"5.00","container":"No"}]';
$edit['purpose'][0] = 'edited synthetic purpose';
verifyAccess(str_contains(submitAdvanceFixture($edit), 'Location: pending_gas_slips.php'), 'Owner can change a draft from Advance to Normal');
verifyAccess($conn->query("SELECT CONCAT(transaction_type, ':', purpose) FROM gas_slips WHERE id=$advanceId")->fetch_row()[0] === 'normal:edited synthetic purpose',
    'Authorized draft edit writes raw purpose and changed type');
verifyAccess($conn->query("SELECT CONCAT(quantity, ':', container) FROM fuel_requests WHERE id=$historicalId")->fetch_row()[0] === '12.05:yes',
    'Successful draft save retains the same historical fuel record, quantity and designation');
verifyAccess(str_contains(submitAdvanceFixture($edit), 'Location: edit_gas_slip.php'), 'Replaying accepted draft edit fails the status guard');

require_once __DIR__ . '/../includes/display_format.php';
verifyAccess(formatPurpose('line at PALECO (ADVANCE WITHDRAWAL)', 'advance') === 'Line at PALECO (ADVANCE WITHDRAWAL)' &&
    formatPurpose('line at PALECO', 'normal') === 'Line at PALECO', 'Purpose formatting is idempotent for Advance and unchanged for Normal');

$slip = ['office_address' => '', 'gas_slip_id' => 'FIXTURE', 'date_issued' => '2026-12-10',
    'fuel_supplier' => 'Station', 'ownership' => 'coop-owned', 'plate_no' => 'TEST', 'brand' => 'Test',
    'model' => 'Fixture', 'purpose' => 'Fixture <purpose>', 'validity_until' => '2026-12-11',
    'requested_by' => 'Fixture'];
$fuel_items = [['fuel_name' => 'Diesel', 'container' => 'no', 'quantity' => '12.05', 'unit' => 'L']];
$isApproved = true;
$qrBase64 = 'fixtureQR';
foreach (['normal', 'advance'] as $type) {
    $slip['transaction_type'] = $type;
    ob_start();
    require __DIR__ . '/../includes/gas_slip_document_template.php';
    $html = ob_get_clean();
    $advance = $type === 'advance';
    $note = 'NOTE: ADVANCE WITHDRAWAL</strong> &mdash; Fuel already claimed. Do not claim again.';
    verifyAccess(str_contains($html, $advance ? 'Fuel Claimed Date:' : 'Validity Until:') &&
        substr_count($html, 'FUEL/OIL REQUISITION SLIP') === 1 &&
        substr_count($html, $note) === (int) $advance &&
        (! $advance || preg_match('/Unit<\/th>.*?<\/table>\s*<div class="advance-print-note">.*?<\/div>\s*<table[^>]*><tr><td>\s*Type of Vehicle:/s', $html)) &&
        str_contains($html, 'BALANCE FORFEITED') === !$advance,
        'Shared print template retains the standard title and positions the applicable note for ' . $type);
    verifyAccess(str_contains($html, 'Fixture &lt;purpose&gt;') && str_contains($html, 'fixtureQR') &&
        !str_contains($html, 'advance-print-banner') &&
        str_contains($html, '(ADVANCE WITHDRAWAL)') === $advance &&
        !str_contains($html, 'Actual withdrawal recorded:') &&
        str_contains($html, 'Please issue:') === ($type === 'normal'),
        'Shared print template preserves escaped purpose and QR handoff for ' . $type);
}

if (defined('GSLIP_TEMPLATE_TEST')) {
    require __DIR__ . '/legacy_template_cases.php';
}
