<?PHP

ob_start();
session_start();
require_once("inc/common/userclass.php");
require_once("inc/common/save_guard.php");
require_once("inc/common/receipt.php");


isAdmin();

$conn = new dbconnect();
$dbconn= new dbhandler();

// 2026-12-24 Confirm payment through inc/common/receipt.php: only once, only with a receipt, not on a cancelled or approved order; who and when is saved
// 2026-10-13 csrf + check - users holding the Sales Order in Accounts menu, so_id bound
// 2026-10-13 verifier from Task Settings (SALES_RECEIPT V) - was the Sales Order in Accounts menu

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

fnAjaxGuard();
$so_id = isset($_POST["dataId"]) ? (int)$_POST["dataId"] : 0;
if (!fnTaskCan('SALES_RECEIPT', 'V', $dbconn->GetSingleReconrd("tbl_sales_order", "bie_branch_id", "so_id", $so_id))) {
	fnAccessDenied(true);
}

if (isset($_POST["task"]) && $_POST["task"] == 'SO') {
	fnReceiptConfirmPost($conn, $so_id, false, '');
}
