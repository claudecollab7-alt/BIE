<?php
// 2026-12-24 Receipt (pay_receipt.php), payment confirm and mark as credit: the rules and the saves. Refusals are SaveRefused (inc/common/save_guard.php).
// tbl_sales_order.pay_status: 0 = in accounts, 1 = paid in full, 2 = part payment confirmed, 3 = credit asked, 4 = credit approved

function fnReceiptModes()
{
	// code => name, field that must be filled, its label
	return array(
		'C' => array('Cash', '', ''),
		'Q' => array('Cheque', 'pay_chq_no', 'Cheque No.'),
		'B' => array('Card', 'pay_cardno', 'Card No'),
		'N' => array('Net Banking', 'pay_refno', 'Ref No'),
		'A' => array('Account Transfer', 'pay_refno', 'Ref No'),
	);
}

// why the receipts of this sales order cannot be opened; '' = they can
function fnReceiptRefused($so)
{
	if (!$so) {
		return "Sales order not found..!";
	}
	if (!fnMenuCan('lst_sales_receipt.php') && !fnTaskCan('SALES_RECEIPT', 'V', $so->bie_branch_id)) {
		return "You are not allowed to enter receipts - the menu Sales Order in Accounts is needed..!";
	}
	if ((int)$so->bie_branch_id != (int)$_SESSION['_user_branch'] && !fnTaskCan('SALES_RECEIPT', 'W') && !fnTaskCan('SALES_RECEIPT', 'V', $so->bie_branch_id)) {
		return "Sales order " . $so->so_refno . " is of another branch..!";
	}
	return '';
}

// why no receipt can be added; '' = it can
function fnReceiptClosed($so)
{
	if ($so->so_cancel_status == 1) {
		return "Sales order " . $so->so_refno . " is cancelled - no receipt can be added..!";
	}
	if ($so->accounts_status != 1) {
		return "Sales order " . $so->so_refno . " is not sent to accounts yet..!";
	}
	return (float)$so->bal_value <= 0 ? "Sales order " . $so->so_refno . " is paid in full..!" : '';
}

function fnReceived($conn, $so_id)
{
	return round((float)db_value($conn, "SELECT IFNULL(SUM(pay_amount), 0) FROM tbl_receipt WHERE pay_status = 0 AND so_id = :s", array(':s' => (int)$so_id)), 2);
}

// may the payment be confirmed / the order be marked as credit now
function fnReceiptCanConfirm($so)
{
	return $so->accounts_status == 1 && $so->pay_status == 0 && $so->so_status == 1 && $so->so_cancel_status == 0 && fnTaskCan('SALES_RECEIPT', 'V', $so->bie_branch_id);
}

// the sales order locked for the save
function fnReceiptLock($conn, $so_id)
{
	fnSaveLock($conn, 'receipt');
	db_begin($conn);
	return $conn->query("SELECT * FROM tbl_sales_order WHERE so_id = " . (int)$so_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
}

// a typed date from $from up to $to ('' = no limit), else refused
function fnReceiptDate($field, $name, $from, $to)
{
	$v = isset($_POST[$field]) ? (string)$_POST[$field] : '';
	$d = DateTime::createFromFormat('!Y-m-d', $v);
	if (!$d || $d->format('Y-m-d') !== $v || $v < $from || ($to != '' && $v > $to)) {
		throw new SaveRefused("Not saved - check the " . $name . ($to != '' ? ", it must be from " . date('d-m-Y', strtotime($from)) . " up to today" : "") . "..!");
	}
	return $v;
}

// the notes of a cash receipt: cash_id => array(value of the note, count). Their sum must be the amount
function fnReceiptCash($conn, $amount, $table = 'tbl_cash_details', $ids = 'receipt_cash_id', $counts = 'cash_count')
{
	$ids = isset($_POST[$ids]) ? array_values((array)$_POST[$ids]) : array();
	$counts = isset($_POST[$counts]) ? array_values((array)$_POST[$counts]) : array();
	$out = array();
	$sum = 0;
	foreach ($ids as $i => $cash_id) {
		$note = db_value($conn, "SELECT cash_name FROM " . $table . " WHERE cash_id = :c", array(':c' => (int)$cash_id));
		$n = isset($counts[$i]) ? trim((string)$counts[$i]) : '';
		if ($note === '' || !preg_match('/^\d{1,6}$/', $n) || (int)$n == 0) {
			throw new SaveRefused("Not saved - check the Cash Count, it must be a whole number..!");
		}
		$out[(int)$cash_id] = array((float)$note, (isset($out[(int)$cash_id]) ? $out[(int)$cash_id][1] : 0) + (int)$n);
		$sum += (float)$note * (int)$n;
	}
	if (abs($sum - $amount) > 0.005) {
		throw new SaveRefused("Not saved - the cash details come to " . number_format($sum, 2) . ", the Amount is " . number_format($amount, 2) . "..!");
	}
	return $out;
}

// saves one receipt; returns the message for the user
function fnReceiptSave($conn, $so_id)
{
	$so = fnReceiptLock($conn, $so_id);
	$no = fnReceiptRefused($so);
	$no = $no != '' ? $no : fnReceiptClosed($so);
	if ($no != '') {
		throw new SaveRefused($no);
	}
	fnEditStampCheck($conn, 'RECEIPT', $so_id);
	$balance = round((float)$so->bal_value, 2);
	$typed = trim((string)$_POST['pay_amount']);
	$amount = preg_match('/^\d{1,9}(\.\d{1,2})?$/', $typed) ? (float)$typed : 0;
	if ($amount <= 0) {
		throw new SaveRefused("Receipt not saved - enter an Amount above 0..!");
	}
	if ($amount > $balance + 10) {	// 2026-11-17 up to Rs. 10 over the balance is taken as round-off
		throw new SaveRefused("Receipt not saved - the balance is " . number_format($balance, 2) . ", less than the Amount entered..!");
	}
	$date = fnReceiptDate('pay_date', 'Receipt Dt.', date('Y-m-d', strtotime('-1 year')), date('Y-m-d'));
	$ledger = isset($_POST['ledger_id']) ? (int)$_POST['ledger_id'] : 0;
	if (db_value($conn, "SELECT COUNT(*) FROM mst_ledger WHERE ledger_status = 1 AND ledger_id = :l", array(':l' => $ledger)) == 0) {
		throw new SaveRefused("Receipt not saved - select the Ledger..!");
	}
	$modes = fnReceiptModes();
	$type = isset($_POST['pay_type']) ? (string)$_POST['pay_type'] : '';
	if (!isset($modes[$type])) {
		throw new SaveRefused("Receipt not saved - select the Pay Mode..!");
	}
	list($mode, $field, $label) = $modes[$type];
	$ref = array('pay_cardno' => '', 'pay_refno' => '', 'pay_chq_no' => '');
	$ref_date = '0000-00-00';
	$cash = array();
	$note = '';
	if ($field == '') {
		$cash = fnReceiptCash($conn, $amount);
	} else {
		$ref[$field] = mb_substr(trim((string)$_POST[$field]), 0, $type == 'Q' ? 10 : 50);
		if ($ref[$field] === '') {
			throw new SaveRefused("Receipt not saved - enter the " . $label . "..!");
		}
		$ref_date = fnReceiptDate('pay_chq_dt', $type == 'Q' ? 'Cheque Dt.' : 'Date of the payment', '2000-01-01', $type == 'Q' ? '' : date('Y-m-d'));	// a cheque may be dated later
		// one payment entered twice: refused on the same sales order, told on another one (one transfer may pay two orders)
		$same = $conn->prepare("SELECT s.so_id, s.so_refno FROM tbl_receipt r JOIN tbl_sales_order s ON s.so_id = r.so_id WHERE r.pay_status = 0 AND r.pay_type = ? AND r." . $field . " = ? AND r.pay_amount = ?
								ORDER BY r.so_id = ? DESC, r.receipt_id DESC LIMIT 1");
		$same->execute(array($type, $ref[$field], $amount, (int)$so_id));
		$same = $same->fetch(PDO::FETCH_OBJ);
		if ($same && $same->so_id == $so_id) {
			throw new SaveRefused("Receipt not saved - " . $label . " " . $ref[$field] . " of " . number_format($amount, 2) . " is already entered on this sales order..!");
		}
		$note = $same ? " Please check: the same " . $label . " and amount are also on " . $same->so_refno . "..!" : '';
	}
	$now = date('Y-m-d H:i:s');
	$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
	$row = $ref + array('so_id' => (int)$so_id, 'supp_id' => (int)$so->supp_id, 'pay_finyr' => $finyr,
		'pay_slno' => 1 + (int)db_value($conn, "SELECT MAX(pay_slno) FROM tbl_receipt WHERE pay_finyr = :f", array(':f' => $finyr)), 'ledger_id' => $ledger, 'pay_date' => $date, 'pay_type' => $type, 'pay_amount' => $amount,
		'pay_chq_dt' => $ref_date, 'chq_passed' => $type == 'C' ? 'NO' : '', 'pay_remarks' => mb_substr(trim((string)$_POST['pay_remarks']), 0, 250), 'created_by' => $_SESSION['_user_id'], 'created_dtm' => $now, 'modify_date_time' => $now);
	$conn->prepare("INSERT INTO tbl_receipt (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
	$receipt_id = $conn->lastInsertId();
	foreach ($cash as $cash_id => $c) {
		$conn->prepare("INSERT INTO tbl_receipt_details (receipt_id, cash_id, cash_count, cash_value) VALUES (?, ?, ?, ?)")->execute(array($receipt_id, $cash_id, $c[1], $c[0] * $c[1]));
	}
	$left = round($balance - $amount, 2);
	$conn->prepare("UPDATE tbl_sales_order SET bal_value = ?, modify_by = ?, modify_date_time = ? WHERE so_id = ?")->execute(array($left, $_SESSION['_user_id'], $now, (int)$so_id));
	if ($left <= 0 && $so->so_approve_status != 3) {	// an order approved as credit sales stays so, else no DC could be made any more
		fnReceiptVerified($conn, $so, 1, 'E');
	}
	db_commit($conn);
	return "Receipt of " . number_format($amount, 2) . " for " . $so->so_refno . " saved..!" . $note;
}

// accounts are done with the order: it goes to the approval. Who and when is kept from the first time
function fnReceiptVerified($conn, $so, $pay_status, $by)
{
	$conn->prepare("UPDATE tbl_sales_order SET pay_status = ?, so_user_approve_by = ?, so_verify_by = IF(so_verify_status = 1, so_verify_by, ?), so_verify_date_time = IF(so_verify_status = 1, so_verify_date_time, ?), so_verify_status = 1
					WHERE so_id = ?")->execute(array($pay_status, $by, $_SESSION['_user_id'], date('Y-m-d H:i:s'), (int)$so->so_id));
}

// Confirm payment ($credit false) or Mark as Credit Sales; returns the message for the user
function fnReceiptConfirm($conn, $so_id, $credit, $remarks)
{
	$so = fnReceiptLock($conn, $so_id);
	if (!$so) {
		throw new SaveRefused("Sales order not found..!");
	}
	if (!fnReceiptCanConfirm($so)) {
		throw new SaveRefused("Not saved - sales order " . $so->so_refno . ($so->so_cancel_status == 1 ? " is cancelled" : ($so->accounts_status != 1 ? " is not sent to accounts yet" : " is confirmed already")) . "..!");
	}
	if ($credit) {
		if (trim($remarks) == '') {
			throw new SaveRefused("Not saved - enter the Remarks for the credit sales..!");
		}
		if ((float)$so->bal_value <= 0) {
			throw new SaveRefused("Not saved - sales order " . $so->so_refno . " is paid in full, confirm the payment..!");
		}
		$conn->prepare("UPDATE tbl_sales_order SET pay_remarks = ? WHERE so_id = ?")->execute(array(mb_substr(trim($remarks), 0, 250), (int)$so_id));
		fnReceiptVerified($conn, $so, 3, 'A');
	} else {
		if (fnReceived($conn, $so_id) <= 0) {
			throw new SaveRefused("Not saved - no receipt is entered for " . $so->so_refno . ". Enter it, or mark the order as credit sales..!");
		}
		fnReceiptVerified($conn, $so, (float)$so->bal_value <= 0 ? 1 : 2, 'E');
	}
	db_commit($conn);
	return $so->so_refno . ($credit ? " marked as credit sales, sent for credit approval..!" : " payment confirmed, sent for approval..!");
}

// the answer to the buttons Confirm payment and Mark as Credit Sales (so_verify.php, jquery_so_pay_status.php): the message is shown on the next page
function fnReceiptConfirmPost($conn, $so_id, $credit, $remarks)
{
	try {
		$_SESSION['_msg'] = fnMsgText(fnReceiptConfirm($conn, $so_id, $credit, $remarks));
	} catch (Exception $e) {
		db_rollback($conn);
		$e instanceof SaveRefused ? fnLogRefused($e) : fnLogError($e);
		$_SESSION['_msg_err'] = $e instanceof SaveRefused ? fnMsgText($e->getMessage()) : "Not saved because of an error. It is recorded in the error log - please tell the admin..!";
	}
}

// the whole save request of the form
function fnReceiptPost($conn)
{
	if (!isset($_POST['SAVE'])) {
		return;
	}
	if (!csrf_check('pay_receipt')) {
		csrf_fail('lst_sales_receipt.php');
	}
	$so_id = isset($_POST['so_id']) ? (int)$_POST['so_id'] : 0;
	try {
		$_SESSION['_msg'] = fnMsgText(fnReceiptSave($conn, $so_id));
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'pay_receipt.php?so_id=' . $so_id);
	}
	header("location:lst_sales_receipt.php");
	die();
}

// the sales order shown in the form; one that cannot be opened goes back to the list
function fnReceiptOpen($conn)
{
	$so = $conn->query("SELECT o.*, s.supp_name FROM tbl_sales_order o LEFT JOIN mst_supplier_new s ON s.supp_id = o.supp_id WHERE o.so_id = " . (isset($_REQUEST['so_id']) ? (int)$_REQUEST['so_id'] : 0))->fetch(PDO::FETCH_OBJ);
	$no = fnReceiptRefused($so);
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {	// keep the reason of a save refused just now
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:" . (fnMenuCan('lst_sales_receipt.php') ? "lst_sales_receipt.php" : "home.php"));
		die();
	}
	return $so;
}

// how a receipt was paid, for the tables: name, date and number
function fnReceiptMode($r)
{
	$modes = fnReceiptModes();
	if (!isset($modes[$r->pay_type])) {
		return '';
	}
	list($name, $field) = $modes[$r->pay_type];
	return $name . ($field == '' ? '' : ($r->pay_chq_dt >= '2000-01-01' ? ' dt. ' . date('d-m-Y', strtotime($r->pay_chq_dt)) : '') . '<br><small>' . htmlspecialchars($r->$field) . '</small>');
}

// ---- payments of a credit invoice (mng_credit.php) ----

// why the payments of this invoice cannot be opened; '' = they can
function fnCreditPayRefused($v)
{
	if (!$v || $v->inv_status != 1 || $v->pay_id != 7) {
		return "Not a saved credit invoice..!";
	}
	if (!fnMenuCan('invoice_list.php') || ((int)$v->branch_id != (int)$_SESSION['_user_branch'] && !fnTaskCan('INVOICE', 'W'))) {
		return "Invoice " . $v->inv_refno . " is not open for you..!";
	}
	return '';
}

function fnCreditPaySave($conn, $inv_id)
{
	fnSaveLock($conn, 'invoice');
	db_begin($conn);
	$v = $conn->query("SELECT * FROM tbl_invoice WHERE inv_id = " . (int)$inv_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
	$no = fnCreditPayRefused($v);
	if ($no != '') {
		throw new SaveRefused($no);
	}
	fnEditStampCheck($conn, 'CREDIT_PAY', $inv_id);
	$balance = round((float)$v->inv_tot_value - (float)db_value($conn, "SELECT IFNULL(SUM(paid_amount), 0) FROM tbl_invoice_credit_details WHERE inv_id = :i", array(':i' => (int)$inv_id)), 2);
	$typed = trim((string)$_POST['amount']);
	$amount = preg_match('/^\d{1,9}(\.\d{1,2})?$/', $typed) ? (float)$typed : 0;
	if ($amount <= 0 || $amount > $balance) {
		throw new SaveRefused("Payment not saved - enter an Amount up to the balance of " . number_format($balance, 2) . "..!");
	}
	$modes = array(1 => array('', ''), 2 => array('pay_chq_no', 'Cheque No.'), 3 => array('pay_cardno', 'Card No'), 4 => array('pay_refno', 'Ref No'), 5 => array('pay_refno', 'Ref No'), 6 => array('pay_refno', 'Ref No'));
	$pay_id = (int)$_POST['pay_id'];
	if (!isset($modes[$pay_id])) {
		throw new SaveRefused("Payment not saved - select the Pay Mode..!");
	}
	$ref = array('pay_refno' => '', 'pay_chq_no' => '', 'pay_cardno' => '');
	list($field, $label) = $modes[$pay_id];
	if ($field != '') {
		$ref[$field] = mb_substr(trim((string)$_POST[$field]), 0, 50);
		if ($ref[$field] === '') {
			throw new SaveRefused("Payment not saved - enter the " . $label . "..!");
		}
	}
	$date = fnReceiptDate('pay_chq_dt', 'Date', '2000-01-01', $pay_id == 2 ? '' : date('Y-m-d'));
	$cash = $pay_id == 1 ? fnReceiptCash($conn, $amount, 'mst_cash_details', 'temp_cash_id', 'temp_cash_count') : array();
	$conn->prepare("INSERT INTO tbl_invoice_credit_details (inv_id, pay_id, cash_id, paid_amount, paid_date, remarks, pay_refno, pay_chq_no, pay_cardno) VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?)")
		->execute(array((int)$inv_id, $pay_id, $amount, $date, mb_substr(trim((string)$_POST['inv_remarks']), 0, 250), $ref['pay_refno'], $ref['pay_chq_no'], $ref['pay_cardno']));
	$crd_id = $conn->lastInsertId();
	foreach ($cash as $cash_id => $c) {
		$conn->prepare("INSERT INTO tbl_invoice_denomination_details (inv_id, crd_id, cash_id, den_name, den_count, den_total) VALUES (?, ?, ?, ?, ?, ?)")->execute(array((int)$inv_id, $crd_id, $cash_id, $c[0], $c[1], $c[0] * $c[1]));
	}
	$conn->prepare("UPDATE tbl_invoice SET inv_bal_value = ? WHERE inv_id = ?")->execute(array(round($balance - $amount, 2), (int)$inv_id));
	db_commit($conn);
	return "Payment of " . number_format($amount, 2) . " for " . $v->inv_refno . " saved..!";
}

// the save request of the form, and the invoice it shows
function fnCreditPayOpen($conn)
{
	$inv_id = isset($_REQUEST['inv_id']) ? (int)$_REQUEST['inv_id'] : 0;
	if (isset($_POST['UPDATE'])) {
		if (!csrf_check('mng_credit')) {
			csrf_fail('invoice_list.php');
		}
		$inv_id = isset($_POST['txtHid']) ? (int)$_POST['txtHid'] : 0;
		try {
			$_SESSION['_msg'] = fnMsgText(fnCreditPaySave($conn, $inv_id));
		} catch (Exception $e) {
			fnSaveFail($conn, $e, 'mng_credit.php?inv_id=' . $inv_id);
		}
		header("location:invoice_list.php");
		die();
	}
	$v = $conn->query("SELECT * FROM tbl_invoice WHERE inv_id = " . $inv_id)->fetch(PDO::FETCH_OBJ);
	$no = fnCreditPayRefused($v);
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:invoice_list.php");
		die();
	}
	return $v;
}
