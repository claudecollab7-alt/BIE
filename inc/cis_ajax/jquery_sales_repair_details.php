<?php
// 2026-12-25 rewritten: login and token, price / GST / unit of the item master (they came from the page), row in inc/common/repair.php
session_start();
require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/csrf.php");
require_once("../common/access.php");
require_once("../common/repair.php");

$conn = new dbconnect();
fnAjaxGuard();

$i = fnRepairItem($conn, isset($_POST['repair_item_id']) ? $_POST['repair_item_id'] : 0);
$qty = fnRepairQty(isset($_POST['repair_qty']) ? $_POST['repair_qty'] : '');
if (!$i) {
	die("ERR:Please pick the Item from the list..!");
}
if ($qty <= 0) {
	die("ERR:Qty must be a whole number above 0..!");
}
$l = fnRepairLine($i->item_id, $qty, $i->unit, $i->price, $i->vat);
echo isset($_POST['mode']) && $_POST['mode'] == 'total' ? number_format($l['repair_net_val'], 2, '.', '') : fnRepairRow($i->name, $l);
