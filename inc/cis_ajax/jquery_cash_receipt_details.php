<?php
session_start();
require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-12-24 one row for each note, whole numbers only; the save works out the value again (inc/common/receipt.php)
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$cash_id = isset($_POST['cash_id']) ? (int)$_POST['cash_id'] : 0;
$cash_count = isset($_POST['cash_count']) ? (int)$_POST['cash_count'] : 0;
$row_count = isset($_POST['row_count']) ? (int)$_POST['row_count'] : 0;
if (isset($_POST['mode']) && $_POST['mode'] == 'save' && $cash_id > 0 && $cash_count > 0) {
	$cash = (float)$dbconn->GetSingleReconrd("tbl_cash_details", "cash_name", "cash_status = '1' AND cash_id", $cash_id);
	$cash_value = $cash * $cash_count;
	echo '<tr id="cash_' . $cash_id . '">
    <td style = "text-align:center;">' . $row_count . '</td>
    <td style = "text-align:left;">' . number_format($cash, 2) . '<input type="hidden" class="receipt_cash_id" name="receipt_cash_id[]" value="' . $cash_id . '" /></td>
    <td style = "text-align:center;">' . $cash_count . '<input type="hidden" class="cash_count" name="cash_count[]" value="' . $cash_count . '" /></td>
    <td style = "text-align:right;">' . number_format($cash_value, 2) . '<input type="hidden" class="cash_value" value="' . $cash_value . '" /></td>
    <td align="center"><a href="javascript:remove_item(' . $cash_id . ');" title="Remove"><i class="icon-bin bg-delete mr-2"></i></a></td>
    </tr>';
}
