<?php
// 2026-12-17 quotation screen asks before saving / on customer change whether the item rows' discounts are allowed
// for the chosen customer - same rule the save checks (inc/common/quotation_discount.php).
// Answers JSON: {"ok":true} or {"ok":false,"errors":["CODE: 50% given, allowed 0% to 10%", ...]}
ob_start();
session_start();

require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/quotation_discount.php");

$conn = new dbconnect();

if (empty($_SESSION['_user_id'])) {
	http_response_code(403);
	die('Not allowed');
}
$branch_id = isset($_SESSION['_user_branch']) ? $_SESSION['_user_branch'] : 0;
session_write_close();

$errors = fnQdErrors($conn, isset($_POST['supp_id']) ? $_POST['supp_id'] : 0, $branch_id,
	isset($_POST['item_id']) ? $_POST['item_id'] : array(), isset($_POST['disc']) ? $_POST['disc'] : array());

ob_end_clean();
header('Content-Type: application/json');
echo json_encode(array('ok' => !$errors, 'errors' => $errors));
