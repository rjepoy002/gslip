<?php
// Only the disposable HTTP/SQL fixture from gas_slip_access.php.
if (!defined('GSLIP_TEMPLATE_TEST') || !str_starts_with($db, 'gslip_access_test_')) exit(1);
foreach (['create_gas_slip.php','load_template.php','check_duplicate_gas_slips.php','includes/gas_slip_data.php'] as $file) {
    copy(__DIR__.'/../'.$file, $sandbox.'/'.$file);
}
foreach (['templates_modal','dark-mode-preload'] as $stub) file_put_contents("$sandbox/includes/$stub.php", '');
file_put_contents("$sandbox/includes/sidebar.php", '<link rel="stylesheet" href="assets/css/mobile.css">');
file_put_contents("$sandbox/includes/auth.php", '<?php session_start();');
mkdir("$sandbox/assets/js",0777,true);
mkdir("$sandbox/assets/css");
foreach (['js','css'] as $ext) {
    foreach (glob(__DIR__."/../assets/$ext/*.$ext") as $file) {
        if (is_file($file) && basename($file) !== 'notifications.js') copy($file, "$sandbox/assets/$ext/".basename($file));
    }
}
file_put_contents("$sandbox/pending_gas_slips.php",'Saved');
file_put_contents($routerPath, str_replace('??10','??20',file_get_contents($routerPath)));
file_put_contents("$sandbox/save_gas_slip.php",str_replace('session_start();', <<<'PHP'
session_start();
header('X-Fixture-Types: '.json_encode($_POST['transaction_type'] ?? null));
PHP, file_get_contents(__DIR__.'/../save_gas_slip.php')));
foreach ([
    "ALTER TABLE routes ADD route VARCHAR(10) DEFAULT 'R1'",
    "CREATE TABLE templates (id INT AUTO_INCREMENT PRIMARY KEY,template_name VARCHAR(200),created_by INT,status VARCHAR(10),created_at DATETIME DEFAULT '2025-01-01 10:11:00')",
    "CREATE TABLE template_rows (id INT AUTO_INCREMENT PRIMARY KEY,template_id INT,vehicle_id INT,purpose VARCHAR(80),requested_by VARCHAR(40),row_order INT)",
    "CREATE TABLE templates_routes (id INT AUTO_INCREMENT PRIMARY KEY,template_id INT,row_no INT,row_id INT,route_id INT,route_order INT)",
    "CREATE TABLE templates_fuel (id INT AUTO_INCREMENT PRIMARY KEY,template_id INT,row_no INT,row_id INT,fuel_item_id INT,quantity VARCHAR(10),container VARCHAR(3))",
    "INSERT INTO templates VALUES (1,'Test',20,'active',DEFAULT)",
    "INSERT INTO template_rows VALUES (1,1,1,'Template fixture','Test requester',1)",
    "INSERT INTO templates_routes VALUES (1,1,1,1,9001,1)",
    "INSERT INTO templates_fuel VALUES (1,1,1,1,9001,'12.05','no')"
] as $sql) $conn->query($sql);
$process = proc_open(['node', __DIR__.'/legacy_template_ui.cjs', 'http://'.$address], [], $pipes);
$code = proc_close($process);
if ($code) throw new RuntimeException(substr(file_get_contents("$sandbox/server.log"),-1100));
$stored = $conn->query("SELECT gs.transaction_type, fr.quantity FROM gas_slips gs JOIN fuel_requests fr ON fr.gas_slip_id=gs.id WHERE gs.purpose='Template fixture' ORDER BY gs.id")->fetch_all(MYSQLI_NUM);
$normal = ['normal','5'];
$expected = [$normal,$normal,$normal,$normal,$normal,['advance','12.05'],$normal,['advance','9.75'],$normal,$normal];
verifyAccess($stored === array_merge($expected,$expected), 'Both viewports persisted exact types and quantities with no failed or extra rows');

// Exercise the management UI using the same disposable schema and HTTP server.
file_put_contents("$sandbox/assets/js/notifications.js", '');
file_put_contents("$sandbox/favicon.ico", '');
foreach (['templates.php','save_template.php','update_template.php','delete_template.php',
          'includes/templates_modal.php','includes/pagination_setup.php'] as $file) {
    copy(__DIR__.'/../'.$file, $sandbox.'/'.$file);
}
file_put_contents("$sandbox/includes/sidebar.php", <<<'HTML'
<link rel="stylesheet" href="assets/css/mobile.css">
<aside class="app-sidebar"><a href="create_gas_slip.php">Create</a><a href="templates.php">Templates</a></aside>
<script defer src="assets/js/mobile-layout.js"></script>
HTML);
foreach (['css','webfonts'] as $dir) {
    mkdir("$sandbox/assets/fontawesome/$dir", 0777, true);
    foreach (glob(__DIR__."/../assets/fontawesome/$dir/*") as $file) {
        if (is_file($file)) copy($file, "$sandbox/assets/fontawesome/$dir/".basename($file));
    }
}
$conn->query("INSERT INTO templates (template_name,created_by,status) VALUES ('Private',10,'active'),('Hidden',20,'inactive')");
for ($n = 1; $n <= 16; $n++) {
    $name = $n === 16 ? 'Fleet '.str_repeat('VeryLong', 15) : "Fleet $n";
    $conn->execute_query("INSERT INTO templates (template_name,created_by,status,created_at)
        VALUES (?,20,'active',DATE_ADD('2026-01-01 12:05:00',INTERVAL ? DAY))", [$name,$n]);
}
$process = proc_open(['node', __DIR__.'/templates_ui.cjs', 'http://'.$address], [], $pipes);
if (proc_close($process)) throw new RuntimeException(substr(file_get_contents("$sandbox/server.log"),-1200));
verifyAccess($conn->query("SELECT template_name,status FROM templates WHERE id=2")->fetch_row() === ['Private','active'],
    'Other owner template survives unauthorized rename and delete');
