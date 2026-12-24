<?php
session_start();
require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/csrf.php");
require_once("../common/access.php");
require_once("../common/db_txn.php");
require_once("../common/save_guard.php");
require_once("../common/receipt.php");
$conn = new dbconnect();
$dbconn= new dbhandler();

// 2026-12-24 Mark as Credit Sales through inc/common/receipt.php: only an order in accounts, remarks needed. The unused "employee" part is removed
// 2026-10-13 login + csrf + check - users holding the Sales Order in Accounts menu; verifier saved from _user_id
// 2026-10-13 verifier from Task Settings (SALES_RECEIPT V) - was the Sales Order in Accounts menu
fnAjaxGuard();
$so_id = isset($_POST["so_id"]) ? (int)$_POST["so_id"] : 0;
if (!fnTaskCan('SALES_RECEIPT', 'V', $dbconn->GetSingleReconrd("tbl_sales_order", "bie_branch_id", "so_id", $so_id))) {
	fnAccessDenied(true);
}

fnReceiptConfirmPost($conn, $so_id, true, isset($_POST["remarks"]) ? (string)$_POST["remarks"] : '');
