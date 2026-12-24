<?php
// 2026-12-25 needs the employee screen's right and the token, and the file name comes from the record - it took any path from the page,
// so any file of the site could be deleted
session_start();
require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/csrf.php");
require_once("../common/access.php");

fnAjaxGuard();
if (!fnPageAllowed('mst_employee_add.php')) {
	fnAccessDenied(true);
}

$conn = new dbconnect();
$st = $conn->prepare("SELECT * FROM mst_employee_certificate WHERE auto_id = ?");
$st->execute(array(isset($_POST['no']) ? (int)$_POST['no'] : 0));
if ($cert = $st->fetch(PDO::FETCH_OBJ)) {
	$conn->prepare("DELETE FROM mst_employee_certificate WHERE auto_id = ?")->execute(array($cert->auto_id));
	$file = '../../project_img/emp_certificates/' . basename((string)$cert->emp_cert_copy);
	if (is_file($file)) {
		unlink($file);
	}
}
