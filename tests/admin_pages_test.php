<?php
// Error Log, Daily Check, ids in the address
require 'lib.php';

$admin = new Browser('admin@bie.com');
$staff = new Browser('stores');

echo "Error log\n";
$log = dirname(__DIR__) . '/logs/error_' . date('Y-m') . '.log';
$size = is_file($log) ? filesize($log) : 0;
$staff->post('po_prepare.php', array('SAVE' => 1));
clearstatcache();
$new = is_file($log) ? file_get_contents($log, false, null, $size) : '';
check('a refused save is recorded with page and user', strpos($new, 'refused - ') !== false && strpos($new, 'po_prepare.php') !== false && strpos($new, 'user 6') !== false, $new);
$r = $admin->get('error_log_view.php?type=Refused&q=po_prepare.php');
check('the admin sees it', strpos($r, 'form submitted twice') !== false);
check('staff cannot open the error log', strpos($staff->get('error_log_view.php'), 'Error Log</title>') === false);

echo "Daily check\n";
$item = val("SELECT item_id FROM tbl_item_stock WHERE ho_stock > 0 LIMIT 1");
$was = val("SELECT ho_stock FROM tbl_item_stock WHERE item_id = $item LIMIT 1");
$code = val("SELECT item_purchase_code FROM tbl_item_details WHERE item_id = $item");
$db->exec("UPDATE tbl_item_stock SET ho_stock = -77 WHERE item_id = $item");
$r = $admin->get('daily_check.php?from_date=' . date('Y') . '-01-01');
$db->exec("UPDATE tbl_item_stock SET ho_stock = $was WHERE item_id = $item");
check('every check runs', strpos($r, 'Daily Check</title>') !== false && strpos($r, 'Could not run') === false);
check('stock below zero is listed', strpos($r, '>-77.000<') !== false);
check('staff cannot open it', strpos($staff->get('daily_check.php'), 'Daily Check</title>') === false);

echo "Ids in the address\n";
check('a changed id is stopped', strpos($staff->get('po_print.php?po_id=' . urlencode("1 UNION SELECT 1")), 'Not a valid po_id') !== false);
$po = val("SELECT MAX(po_id) FROM tbl_purchase_order");
check('a normal id opens', strpos($staff->get("po_print.php?po_id=$po"), 'Not a valid') === false);

finish();
