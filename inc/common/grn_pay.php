<?php
// 2026-12-24 GRN Payment (grn_pay_receipt.php): the rules and the saves of the supplier bill and of its payments

function fnGrnPayModes()
{
	// code => name, field that must be filled, its label
	return array(
		'C' => array('Cash', '', ''),
		'Q' => array('Cheque', 'pay_chq_no', 'Cheque No.'),
		'B' => array('Card', 'pay_cardno', 'Card No.'),
		'N' => array('Net Banking', 'pay_netbank', 'Net Banking Reference No.'),
		'A' => array('Account Transfer', 'pay_at', 'Account Transfer No.'),
		'CN' => array('Credit Note', 'pay_creditcardno', 'Credit Note No.'),
		'DN' => array('Debit Note', 'pay_debitcardno', 'Debit Note No.'),
	);
}

// why the payment of this GRN cannot be opened or saved; '' = it can
function fnGrnPayRefused($g)
{
	if (!$g || $g->grn_status != 2) {
		return "GRN not found, or it is not saved yet..!";
	}
	if (!fnTaskCan('GRN_PAYMENT', 'W') && !fnTaskCan('GRN_PAYMENT', 'A', $g->branch_id) && (int)$g->branch_id != (int)$_SESSION['_user_branch']) {
		return "This GRN is of another branch..!";
	}
	return '';
}

function fnGrnPaid($conn, $grn_id)
{
	return round((float)db_value($conn, "SELECT IFNULL(SUM(pay_amount), 0) FROM tbl_grn_pay_receipt WHERE grn_id = :g", array(':g' => (int)$grn_id)), 2);
}

// what the accepted goods of a GRN cost with GST, by the prices of its PO
function fnGrnValue($conn, $grn_id)
{
	return round((float)db_value($conn, "SELECT SUM(d.grn_accepted_qty * x.unit_net) FROM tbl_grn_details d JOIN tbl_grn g ON g.grn_id = d.grn_id
		JOIN (SELECT po_id, item_id, SUM(net_value) / NULLIF(SUM(po_qty), 0) AS unit_net FROM tbl_purchase_order_details GROUP BY po_id, item_id) x ON x.po_id = g.po_id AND x.item_id = d.grn_item_id
		WHERE g.grn_id = :g", array(':g' => (int)$grn_id)), 2);
}

// other GRNs of the supplier with the same party bill no. on which the bill is entered
function fnGrnSameBill($conn, $g)
{
	if (trim((string)$g->grn_refno) === '') {
		return array();
	}
	$q = $conn->prepare("SELECT grn_id, grn_ref_code, grn_pay_amount, grn_pay_finished_status FROM tbl_grn
		WHERE supp_id = :s AND grn_id <> :g AND TRIM(grn_refno) = :no AND grn_status = 2 AND grn_pay_amount > 0 ORDER BY grn_id");
	$q->execute(array(':s' => (int)$g->supp_id, ':g' => (int)$g->grn_id, ':no' => trim($g->grn_refno)));
	return $q->fetchAll(PDO::FETCH_OBJ);
}

// GRNs that can be put on the bill of this GRN: same supplier and branch, not billed yet, or already on this bill
function fnGrnForBill($conn, $g)
{
	$q = $conn->prepare("SELECT grn_id, grn_ref_code, grn_refno, IF(pay_type = 'N', 1, 0) AS on_bill FROM tbl_grn
		WHERE supp_id = :s AND branch_id = :b AND grn_status = 2 AND grn_id <> :g AND ((pay_type = 'S' AND grn_pay_amount = 0) OR (pay_type = 'N' AND grn_ids = :main))
		ORDER BY (TRIM(grn_refno) = :no) DESC, grn_id DESC");
	$q->execute(array(':s' => (int)$g->supp_id, ':b' => (int)$g->branch_id, ':g' => (int)$g->grn_id, ':main' => (string)$g->grn_id, ':no' => trim((string)$g->grn_refno)));
	$out = array();
	foreach ($q->fetchAll(PDO::FETCH_OBJ) as $r) {
		$out[$r->grn_id] = $r;
	}
	return $out;
}

// the GRN locked for the save, after all checks that the bill and the payment share
function fnGrnPayLock($conn, $id)
{
	fnSaveLock($conn, 'grn_pay');
	db_begin($conn);
	$g = $conn->query("SELECT * FROM tbl_grn WHERE grn_id = " . (int)$id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
	$no = fnGrnPayRefused($g);
	if ($no != '') {
		throw new SaveRefused($no);
	}
	if ($g->pay_type == 'N') {
		throw new SaveRefused("Not saved - this GRN is billed on another GRN (Multiple). Open that one..!");
	}
	fnEditStampCheck($conn, 'GRN_PAY', $id);
	$dn = fnGrnDnActive($conn, $id);
	if ($dn && $dn->gdn_verify_status == 1) {
		throw new SaveRefused("Not saved - this GRN has a debit note " . ($dn->gdn_approve_status == 1 ? "(approved)" : "waiting for approval") . ". Revoke it first..!");
	}
	return $g;
}

// the bill copy chosen in the form, else the one saved before
function fnGrnBillCopy($g)
{
	if (empty($_FILES['grn_bill_copy']['name'])) {
		return (string)$g->grn_bill_copy;
	}
	$f = $_FILES['grn_bill_copy'];
	$name = $f['error'] == UPLOAD_ERR_OK ? post_img((int)$g->grn_id . '_grn_bill.' . pathinfo($f['name'], PATHINFO_EXTENSION), $f['tmp_name'], "project_img/grn_payment/") : '';
	if ($name == '') {
		throw new SaveRefused("Not saved - the Bill Copy could not be taken. Choose a picture, PDF, Word or Excel file, not too large..!");
	}
	return $name;
}

function fnGrnBillSave($conn, $id)
{
	$g = fnGrnPayLock($conn, $id);
	if ((float)$g->grn_pay_amount > 0 && !fnTaskCan('GRN_PAYMENT', 'A', $g->branch_id)) {
		throw new SaveRefused("Not saved - you are not allowed to change the bill amount..!");
	}
	$typed = trim((string)$_POST['grn_pay_amount']);
	$bill = is_numeric($typed) ? round((float)$typed, 2) : 0;
	$paid = fnGrnPaid($conn, $id);
	if ($bill <= 0 || $bill > 9999999999) {
		throw new SaveRefused("Not saved - enter the Bill Amount..!");
	}
	if ($bill < $paid) {
		throw new SaveRefused("Not saved - the Bill Amount cannot be less than the paid amount " . number_format($paid, 2) . "..!");
	}

	// the GRNs picked under Multiple GRN
	$can = fnGrnForBill($conn, $g);
	$ids = array();
	foreach (isset($_POST['grn_ids']) ? (array)$_POST['grn_ids'] : array() as $x) {
		if ((int)$x > 0) {
			if (!isset($can[(int)$x])) {
				throw new SaveRefused("Not saved - one GRN picked under Multiple GRN is already billed. Please pick again..!");
			}
			$ids[(int)$x] = (int)$x;
		}
	}
	ksort($ids);

	// one bill is entered once: the whole amount again on a second GRN would be paid twice
	if (abs($bill - (float)$g->grn_pay_amount) > 0.005) {
		$own = fnGrnValue($conn, $id);
		foreach ($ids as $x) {
			$own += fnGrnValue($conn, $x);
		}
		foreach (fnGrnSameBill($conn, $g) as $o) {
			if ($bill > 1 && abs($bill - (float)$o->grn_pay_amount) < 1 && abs($bill - $own) > max(5, $own * 0.01)) {
				throw new SaveRefused("Not saved - bill " . $g->grn_refno . " of " . number_format((float)$o->grn_pay_amount, 2) . " is already entered on " . $o->grn_ref_code . ". Add this GRN there under Multiple GRN, or enter only the amount of the goods of this GRN..!");
			}
		}
	}

	$copy = fnGrnBillCopy($g);
	$conn->prepare("UPDATE tbl_grn SET pay_type = 'S', grn_ids = NULL, grn_bill_copy = '', grn_pay_amount = 0, grn_bal_value = 0 WHERE pay_type = 'N' AND grn_ids = ?")->execute(array((string)$id));
	if (count($ids) > 0) {
		$conn->prepare("UPDATE tbl_grn SET pay_type = 'N', grn_ids = ?, grn_bill_copy = ?, grn_pay_amount = 0, grn_bal_value = 0 WHERE grn_id IN (" . implode(',', $ids) . ")")->execute(array((string)$id, $copy));
	}
	$conn->prepare("UPDATE tbl_grn SET grn_bill_copy = ?, grn_pay_amount = ?, grn_bal_value = ?, pay_type = ?, grn_ids = ?, grn_bill_status = 1, grn_pay_finished_status = ?, modify_by = ?, modify_date_time = ? WHERE grn_id = ?")
		->execute(array($copy, $bill, $bill - $paid, count($ids) > 0 ? 'M' : 'S', implode(',', $ids), $paid <= 0 ? 1 : ($paid >= $bill ? 3 : 2), $_SESSION['_user_id'], date('Y-m-d H:i:s'), $id));
	db_commit($conn);
	return "Bill of " . $g->grn_ref_code . " saved..!";
}

function fnGrnPaymentSave($conn, $id)
{
	$g = fnGrnPayLock($conn, $id);
	$bill = round((float)$g->grn_pay_amount, 2);
	if ($bill <= 0) {
		throw new SaveRefused("Payment not saved - save the Bill Amount first..!");
	}
	$typed = trim((string)$_POST['pay_amount']);
	$amount = is_numeric($typed) ? round((float)$typed, 2) : 0;
	$paid = fnGrnPaid($conn, $id);
	$balance = round($bill - $paid, 2);
	if ($amount <= 0) {
		throw new SaveRefused("Payment not saved - enter the Amount..!");
	}
	if ($amount > $balance) {
		throw new SaveRefused("Payment not saved - the balance is " . number_format($balance, 2) . ", less than the Amount entered..!");
	}
	$date = (string)$_POST['pay_date'];
	$d = DateTime::createFromFormat('!Y-m-d', $date);
	if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d') || $date < date('Y-m-d', strtotime('-6 days'))) {
		throw new SaveRefused("Payment not saved - the Payment Dt. must be within the last 6 days..!");
	}
	$modes = fnGrnPayModes();
	$type = (string)$_POST['pay_type'];
	if (!isset($modes[$type])) {
		throw new SaveRefused("Payment not saved - select the Pay Mode..!");
	}
	$ref = array('pay_cardno' => '', 'pay_creditcardno' => '', 'pay_debitcardno' => '', 'pay_at' => '', 'pay_netbank' => '', 'pay_chq_no' => '');
	if ($modes[$type][1] != '') {
		$ref[$modes[$type][1]] = mb_substr(trim((string)$_POST[$modes[$type][1]]), 0, $type == 'Q' ? 10 : 50);
		if ($ref[$modes[$type][1]] === '') {
			throw new SaveRefused("Payment not saved - enter the " . $modes[$type][2] . "..!");
		}
	}
	$chq_dt = '0000-00-00';
	if ($type == 'Q') {
		$chq_dt = (string)$_POST['pay_chq_dt'];
		$d = DateTime::createFromFormat('!Y-m-d', $chq_dt);
		if (!$d || $d->format('Y-m-d') !== $chq_dt || $d->format('Y') < 2000) {
			throw new SaveRefused("Payment not saved - enter the Cheque Dt..!");
		}
	}

	$copy = fnGrnBillCopy($g);
	$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = :a", array(':a' => 1));
	$row = $ref + array('grn_id' => (int)$id, 'supp_id' => (int)$g->supp_id, 'pay_finyr' => $finyr,
		'pay_slno' => (int)db_value($conn, "SELECT IFNULL(MAX(pay_slno), 0) FROM tbl_grn_pay_receipt WHERE pay_finyr = :f", array(':f' => $finyr)) + 1,
		'pay_date' => $date, 'pay_type' => $type, 'pay_amount' => $amount, 'pay_chq_dt' => $chq_dt, 'chq_passed' => $type == 'Q' ? 'NO' : '',
		'pay_remarks' => mb_substr(trim((string)$_POST['pay_remarks']), 0, 250), 'pay_status' => 1, 'created_by' => $_SESSION['_user_id'], 'created_dtm' => date('Y-m-d H:i:s'), 'modify_date_time' => date('Y-m-d H:i:s'));
	$conn->prepare("INSERT INTO tbl_grn_pay_receipt (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
	$conn->prepare("UPDATE tbl_grn SET grn_bill_copy = ?, grn_bal_value = ?, grn_pay_status = 1, grn_pay_finished_status = ?, modify_by = ?, modify_date_time = ? WHERE grn_id = ?")
		->execute(array($copy, round($balance - $amount, 2), $amount >= $balance ? 3 : 2, $_SESSION['_user_id'], date('Y-m-d H:i:s'), $id));
	db_commit($conn);
	return "Payment of " . number_format($amount, 2) . " for " . $g->grn_ref_code . " saved..!";
}

// the whole save request of the form: SAVE = the bill, UPDATE = a payment
function fnGrnPayPost($conn)
{
	if (!isset($_POST['SAVE']) && !isset($_POST['UPDATE'])) {
		return;
	}
	if (!csrf_check('grn_pay_receipt')) {
		csrf_fail('grn_payment_details.php');
	}
	$id = (int)$_POST['grn_id'];
	try {
		$_SESSION['_msg'] = isset($_POST['UPDATE']) ? fnGrnPaymentSave($conn, $id) : fnGrnBillSave($conn, $id);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'grn_pay_receipt.php?grn_id=' . $id);
	}
	header("location:" . (isset($_POST['UPDATE']) ? 'grn_payment_details.php' : 'grn_pay_receipt.php?grn_id=' . $id));
	die();
}

// the GRN shown in the form; one that cannot be opened goes back to the list, one billed on another GRN opens that one
function fnGrnPayOpen($conn)
{
	$g = $conn->query("SELECT * FROM tbl_grn WHERE grn_id = " . (isset($_REQUEST['grn_id']) ? (int)$_REQUEST['grn_id'] : 0))->fetch(PDO::FETCH_OBJ);
	$no = fnGrnPayRefused($g);
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {	// keep the reason of a save refused just now
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:grn_payment_details.php");
		die();
	}
	if ($g->pay_type == 'N' && (int)$g->grn_ids > 0 && (int)$g->grn_ids != (int)$g->grn_id) {
		header("location:grn_pay_receipt.php?grn_id=" . (int)$g->grn_ids);
		die();
	}
	return $g;
}
