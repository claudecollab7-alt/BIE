<?php
session_start();

require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/db_txn.php");
require_once("../common/quotation_discount.php");
require_once("../common/save_guard.php");
require_once("../common/quotation.php");

$conn = new dbconnect();

// 2026-11-03 part qty (0.5, 1.25 - up to 3 decimals) shown without trailing zeros (fnQty); qty columns are decimal (db/post_upload_031126.sql)
// 2026-12-24 rows made by fnQuoRow() with the price, unit and GST read here. A group took the price of the item master instead of the
// branch's price, and the GST of one set only

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$branch_id = (int)$_SESSION['_user_branch'];

if (isset($_POST['item_id'])) {
	$item = fnQuoItem($conn, $_POST['item_id'], $branch_id);
	$qty = fnTypedQty($_POST['quo_qty']);
	if ($item && $qty > 0) {
		$price = $item->item_type == 6 ? round((float)$_POST['quo_selling_price'], 2) : $item->price;	// type 6 has no fixed price
		echo fnQuoRow($conn, fnQuoLine($item->item_id, $qty, $item->unit, $price, (float)$_POST['quo_discount'], $item->vat));
	}
} elseif (isset($_POST['group_id'])) {
	$set = fnTypedQty($_POST['quo_set']);
	$st = $conn->prepare("SELECT item_id, SUM(item_qty) AS qty FROM tbl_item_group_details WHERE item_group_id = ? GROUP BY item_id ORDER BY MIN(item_position)");
	$st->execute(array((int)$_POST['group_id']));
	foreach ($st->fetchAll(PDO::FETCH_OBJ) as $g) {
		$item = fnQuoItem($conn, $g->item_id, $branch_id);
		if ($item && $set > 0) {
			echo fnQuoRow($conn, fnQuoLine($item->item_id, round($g->qty * $set, 3), $item->unit, $item->price, 0, $item->vat));
		}
	}
}
