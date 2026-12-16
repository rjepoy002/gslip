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
    "ALTER TABLE fuel_items ADD unit VARCHAR(10) DEFAULT 'L'",
    "ALTER TABLE routes ADD route VARCHAR(10) DEFAULT 'R1'",
    "CREATE TABLE templates (id INT,template_name VARCHAR(40),created_by INT,status VARCHAR(10))",
    "CREATE TABLE template_rows (id INT,template_id INT,vehicle_id INT,purpose VARCHAR(80),requested_by VARCHAR(40),row_order INT)",
    "CREATE TABLE templates_routes (row_id INT,route_id INT,route_order INT)",
    "CREATE TABLE templates_fuel (row_id INT,fuel_item_id INT,quantity VARCHAR(10),container VARCHAR(3))",
    "INSERT INTO templates VALUES (1,'Test',20,'active')",
    "INSERT INTO template_rows VALUES (1,1,1,'Template fixture','Test requester',1)",
    "INSERT INTO templates_routes VALUES (1,9001,1)",
    "INSERT INTO templates_fuel VALUES (1,9001,'12.05','no')"
] as $sql) $conn->query($sql);
$process = proc_open(['node', __DIR__.'/legacy_template_ui.cjs', 'http://'.$address], [], $pipes);
$code = proc_close($process);
if ($code) throw new RuntimeException(substr(file_get_contents("$sandbox/server.log"),-1100));
$stored = $conn->query("SELECT gs.transaction_type, fr.quantity FROM gas_slips gs JOIN fuel_requests fr ON fr.gas_slip_id=gs.id WHERE gs.purpose='Template fixture' ORDER BY gs.id")->fetch_all(MYSQLI_NUM);
$normal = ['normal','5'];
$expected = [$normal,$normal,$normal,$normal,$normal,['advance','12.05'],$normal,['advance','9.75'],$normal,$normal];
verifyAccess($stored === array_merge($expected,$expected), 'Both viewports persisted exact types and quantities with no failed or extra rows');
