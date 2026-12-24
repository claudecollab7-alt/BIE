<?php
ob_start();

session_start();

require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/access.php");
require_once("../common/receipt.php");

$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-12-24 customer and sales order number from the receipt, not from the page; not for a receipt the user cannot open
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$r = $conn->query("SELECT r.*, o.so_refno, o.bie_branch_id, s.supp_name FROM tbl_receipt r JOIN tbl_sales_order o ON o.so_id = r.so_id LEFT JOIN mst_supplier_new s ON s.supp_id = r.supp_id WHERE r.receipt_id = " . $id)->fetch(PDO::FETCH_OBJ);
if (!$r || empty($_SESSION['_user_id']) || fnReceiptRefused($r) != '') {
	die('Receipt not found~~');
}
$rows = '';
$total = 0;
foreach ($conn->query("SELECT d.*, c.cash_name FROM tbl_receipt_details d LEFT JOIN tbl_cash_details c ON c.cash_id = d.cash_id WHERE d.receipt_id = " . $id . " ORDER BY c.cash_name DESC")->fetchAll() as $d) {
	$rows .= '<tr><td align="right">' . $d->cash_name . '</td><td align="right">' . $d->cash_count . '</td><td align="right">' . number_format($d->cash_value, 2) . '</td></tr>';
	$total += $d->cash_value;
}
$cash = '<div class="pb-2 pt-2">
	<div class="row">
		<label class="col-lg-4"><h6>Pay Date - <b>' . MyFormatDate($r->pay_date) . '</b></h6></label>
		<label class="col-lg-3"><h6>Pay Mode - <b>Cash</b></h6></label>
		<label class="col-lg-5" style="text-align: right;"><h6>Received Amount : <b>' . number_format($r->pay_amount, 2) . '</b></h6></label>
	</div>
	<table class="table table-xs table-bordered" style="font-size: small !important;">
		<thead><tr class="bg-teal"><th>Cash Denomination</th><th>Cash Count</th><th>Cash Value</th></tr></thead>
		<tbody>' . $rows . '</tbody>
		<tr style="font-weight:bold"><td></td><td align="right">Total</td><td align="right">' . number_format($total, 2) . '</td></tr>
	</table>
	' . ($r->pay_remarks != '' ? '<div class="pt-2">Remarks : ' . htmlspecialchars(str_replace('~', '-', $r->pay_remarks)) . '</div>' : '') . '
</div>';
echo htmlspecialchars(str_replace('~', '-', (string)$r->supp_name)) . '~' . $cash . '~' . $r->so_refno;
