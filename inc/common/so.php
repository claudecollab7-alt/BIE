<?php
// 2026-12-24 rules and saves of the sales order (gen_so.php, modal_so_reject_dets.php). Refusals are SaveRefused (inc/common/save_guard.php).
// A sales order is a copy of its approved quotation: items, prices and charges are read from the quotation, never from the page

// may the user change this sales order now: '' or the reason. Draft or rejected ones only
function fnSoLocked($so)
{
	if (!$so) {
		return "Sales order not found..!";
	}
	if ($so->bie_branch_id != $_SESSION['_user_branch']) {
		return "Sales order " . $so->so_refno . " is of another branch - it cannot be changed here..!";
	}
	if ($so->so_cancel_status == 1) {
		return "Sales order " . $so->so_refno . " is cancelled..!";
	}
	if ($so->so_status == 5 || ($so->so_approve_status == 3 && $so->pay_status == 4)) {
		return "Sales order " . $so->so_refno . " is approved - it cannot be changed..!";
	}
	return $so->so_status == 4 || $so->accounts_status == 0 ? '' : "Sales order " . $so->so_refno . " is sent to accounts - it cannot be changed..!";
}

// the quotation of a new sales order: array(quotation, '' or why no sales order can be made from it)
function fnSoSource($conn, $quo_id)
{
	$q = $conn->query("SELECT * FROM tbl_quotation WHERE quo_id = " . (int)$quo_id)->fetch(PDO::FETCH_OBJ);
	if (!$q || $q->rec_del_status == 1) {
		return array(null, "Quotation not found..!");
	}
	$no = '';
	if ($q->bie_branch_id != $_SESSION['_user_branch']) {
		$no = " is of another branch - its sales order is made there..!";
	} elseif ($q->quo_approve_status != 1) {
		$no = " is not approved - no sales order can be made..!";
	} elseif ($q->inv_gen_status == 1) {
		$no = " is invoiced already..!";
	} elseif ($q->so_gen_status == 1) {
		$no = " has a sales order already..!";
	}
	return array($q, $no == '' ? '' : "Quotation " . $q->quo_refno . $no);
}

// SELECTs of the items and of the charges, from the sales order ($so_id > 0) or from the quotation, with the same names
function fnSoSql($so_id, $quo_id)
{
	return $so_id > 0 ? array(
		"SELECT item_id, so_qty, so_unit, so_selling_price, so_discount, so_discount_amt, so_vat, so_value, so_tax_value, item_total FROM tbl_sales_order_details WHERE so_id = " . (int)$so_id . " ORDER BY so_details_id",
		"SELECT pack_decp, pack_percent, pack_text, pack_taxable_val, gst_id, pack_vat, pack_value, pack_total FROM tbl_sales_order_pack_dts WHERE so_id = " . (int)$so_id . " ORDER BY pack_details_id",
	) : array(
		"SELECT item_id, quo_qty AS so_qty, quo_unit AS so_unit, selling_price AS so_selling_price, quo_discount AS so_discount, quo_discount_amt AS so_discount_amt, vat AS so_vat, quo_value AS so_value,
		 tax_value AS so_tax_value, net_value AS item_total FROM tbl_quotation_details WHERE quo_id = " . (int)$quo_id . " ORDER BY details_id",
		"SELECT quo_pack_decp AS pack_decp, quo_pack_percent AS pack_percent, quo_pack_text AS pack_text, quo_pack_taxable_val AS pack_taxable_val, gst_id, quo_pack_vat AS pack_vat, quo_pack_value AS pack_value,
		 quo_pack_total AS pack_total FROM tbl_quo_pack_details WHERE quo_pack_decp > 0 AND quo_id = " . (int)$quo_id . " ORDER BY pack_quo_details_id",
	);
}

// a typed date between two dates, else refused
function fnSoDate($field, $name, $from, $to)
{
	$v = isset($_REQUEST[$field]) ? (string)$_REQUEST[$field] : '';
	$d = DateTime::createFromFormat('!Y-m-d', $v);
	if (!$d || $d->format('Y-m-d') !== $v || $v < $from || ($to != '' && $v > $to)) {
		throw new SaveRefused("Sales order not saved - check the " . $name . ", it must be from " . date('d-m-Y', strtotime($from)) . ($to != '' ? " up to today" : " on") . "..!");
	}
	return $v;
}

// new sales order from a quotation ($id = 0), or a changed one. $send: send to accounts. Returns the sales order number
function fnSoSave($conn, $id, $quo_id, $send)
{
	fnSaveLock($conn, 'so');
	db_begin($conn);
	$so = null;
	if ($id > 0) {
		$so = $conn->query("SELECT * FROM tbl_sales_order WHERE so_id = " . (int)$id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		$no = fnSoLocked($so);
		if ($no != '') {
			throw new SaveRefused($no);
		}
		fnEditStampCheck($conn, 'SO', $id);
		$q = $conn->query("SELECT * FROM tbl_quotation WHERE quo_id = " . (int)$so->quo_id)->fetch(PDO::FETCH_OBJ);
	} else {
		$conn->query("SELECT quo_id FROM tbl_quotation WHERE quo_id = " . (int)$quo_id . " FOR UPDATE")->fetchAll();
		list($q, $no) = fnSoSource($conn, $quo_id);
		if ($no != '') {
			throw new SaveRefused($no);
		}
	}
	$supp_id = $so ? $so->supp_id : $q->supp_id;
	$cus_branch = isset($_REQUEST['select_branch_id']) ? (int)$_REQUEST['select_branch_id'] : 0;
	if ($cus_branch > 0 && db_value($conn, "SELECT supp_id FROM mst_customer_branch WHERE branch_id = :b", array(':b' => $cus_branch)) != $supp_id) {
		throw new SaveRefused("Sales order not saved - the branch is not one of this customer..!");
	}
	$from = $q ? $q->quo_date : $so->so_date;
	$date = fnSoDate('so_date', 'Date', $so && $so->so_date < $from ? $so->so_date : $from, date('Y-m-d'));
	$now = date('Y-m-d H:i:s');
	$head = array(
		'so_date' => $date, 'despatch_date' => fnSoDate('despatch_date', 'Despatch Date', $date, ''), 'branch_id' => $cus_branch,
		'so_ref' => mb_substr(trim((string)$_REQUEST['so_ref']), 0, 35), 'so_remarks' => mb_substr(trim((string)$_REQUEST['so_remarks']), 0, 250),
		'modify_by' => $_SESSION['_user_id'], 'modify_date_time' => $now,
	);
	if ($so && $so->so_status == 4 && !$send && $head['so_remarks'] == '') {	// the reason of the rejection stays until it is sent again
		unset($head['so_remarks']);
	}
	if ($send) {
		$head['accounts_status'] = 1;
		if ($so && $so->so_status == 4) {	// corrected after a rejection: to the approver again. It stayed rejected for ever
			$head += array('so_status' => 1, 'so_approve_status' => 0, 'so_approve_by' => 0);
		}
	}
	if ($id > 0) {
		$conn->prepare("UPDATE tbl_sales_order SET " . implode(' = ?, ', array_keys($head)) . " = ? WHERE so_id = " . (int)$id)->execute(array_values($head));
		$refno = $so->so_refno;
	} else {
		$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
		$slno = 1 + (int)db_value($conn, "SELECT MAX(so_slno) FROM tbl_sales_order WHERE so_finyr = :f", array(':f' => $finyr));	// one row of numbers for all branches
		$refno = 'SO/' . leadingZeros($slno, 4) . '/BIE/' . db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$q->bie_branch_id)) . '/' . $finyr;
		$id = fnInvoiceInsert($conn, 'tbl_sales_order', $head + array('so_finyr' => $finyr, 'so_slno' => $slno, 'so_refno' => $refno, 'bie_branch_id' => $q->bie_branch_id, 'quo_id' => $q->quo_id, 'supp_id' => $q->supp_id,
			'item_net_val' => $q->quo_value, 'bal_value' => $q->quo_value, 'so_status' => 1, 'created_by' => $_SESSION['_user_id'], 'created_dtm' => $now));
		list($items, $charges) = fnSoSql(0, $q->quo_id);
		$rows = $conn->query($items)->fetchAll(PDO::FETCH_ASSOC);
		if (count($rows) == 0) {
			throw new SaveRefused("Sales order not saved - the quotation has no items..!");
		}
		foreach ($rows as $r) {
			fnInvoiceInsert($conn, 'tbl_sales_order_details', array('so_id' => $id) + $r);
		}
		foreach ($conn->query($charges)->fetchAll(PDO::FETCH_ASSOC) as $r) {
			fnInvoiceInsert($conn, 'tbl_sales_order_pack_dts', array('so_id' => $id) + $r);
		}
		$conn->exec("UPDATE tbl_quotation SET so_gen_status = 1, quo_so_id = " . (int)$id . " WHERE quo_id = " . (int)$q->quo_id);
	}
	db_commit($conn);
	return $refno;
}

// the whole save request of the form: checks, save, message, back to the list
function fnSoPost($conn)
{
	$send = isset($_POST['ACCOUNTS']);
	if (!$send && !isset($_POST['SAVE']) && !isset($_POST['UPDATE'])) {
		return;
	}
	if (!csrf_check('gen_so')) {
		csrf_fail('lst_sales_order.php');
	}
	$id = isset($_POST['SAVE']) || !isset($_POST['txtHid']) ? 0 : max(0, (int)$_POST['txtHid']);
	$quo_id = isset($_POST['quo_id']) ? (int)$_POST['quo_id'] : 0;
	try {
		if ($id == 0 && !isset($_POST['SAVE'])) {
			throw new SaveRefused("Sales order not found..!");
		}
		$refno = fnSoSave($conn, $id, $quo_id, $send);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'gen_so.php?' . ($id > 0 ? 'so_id=' . $id : 'quo_id=' . $quo_id));
	}
	$_SESSION['_msg'] = $refno . ($send ? " sent to accounts..!" : " saved..!");
	header("location:lst_sales_order.php");
	die();
}

// what the form shows: array(sales order or null, quotation). One that cannot be changed or made goes back to the list with the reason
function fnSoOpen($conn)
{
	$so = null;
	if (!empty($_REQUEST['so_id'])) {
		$so = $conn->query("SELECT * FROM tbl_sales_order WHERE so_id = " . (int)$_REQUEST['so_id'])->fetch(PDO::FETCH_OBJ);
		$no = fnSoLocked($so);
		$q = $so ? $conn->query("SELECT * FROM tbl_quotation WHERE quo_id = " . (int)$so->quo_id)->fetch(PDO::FETCH_OBJ) : null;
	} else {
		list($q, $no) = fnSoSource($conn, isset($_REQUEST['quo_id']) ? $_REQUEST['quo_id'] : 0);
	}
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {	// keep the reason of a save refused just now
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:" . (empty($_REQUEST['so_id']) ? "lst_quotation.php" : "lst_sales_order.php"));
		die();
	}
	return array($so, $q);
}

// may the sales order be cancelled now: '' or the reason. Allowed until the goods are on a DC or an invoice
function fnSoNoCancel($conn, $so)
{
	if (!$so) {
		return "Sales order not found..!";
	}
	if ($so->so_cancel_status == 1) {
		return "Sales order " . $so->so_refno . " is cancelled already..!";
	}
	$doc = db_value($conn, "SELECT dc_refno FROM tbl_dc WHERE dc_status = 1 AND so_id = :s ORDER BY dc_id LIMIT 1", array(':s' => (int)$so->so_id));
	$doc = $doc != '' ? $doc : db_value($conn, "SELECT inv_refno FROM tbl_invoice WHERE so_id = :s ORDER BY inv_id LIMIT 1", array(':s' => (int)$so->so_id));
	return $doc != '' ? "Sales order " . $so->so_refno . " has " . $doc . " - it cannot be cancelled..!" : '';
}

function fnSoCancel($conn, $so_id, $reason)
{
	fnSaveLock($conn, 'so');
	db_begin($conn);
	$no = fnSoNoCancel($conn, $conn->query("SELECT * FROM tbl_sales_order WHERE so_id = " . (int)$so_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ));
	if ($no == '' && trim($reason) == '') {
		$no = "Sales order not cancelled - enter the reason..!";
	}
	if ($no != '') {
		throw new SaveRefused($no);
	}
	$conn->prepare("UPDATE tbl_sales_order SET so_cancel_by = ?, so_cancel_date_time = ?, so_cancel_reason = ?, so_status = 6, so_approve_status = 0, so_cancel_status = 1, so_credit_days = 0,
					accounts_status = 0, pay_status = 0 WHERE so_id = ?")->execute(array($_SESSION['_user_id'], date('Y-m-d H:i:s'), mb_substr(trim($reason), 0, 250), (int)$so_id));
	db_commit($conn);
}

// the status of a sales order on the lists: array(text, badge colour)
function fnSoStatus($so)
{
	if ($so->so_cancel_status == 1) {
		return array('Cancelled', 'danger');
	}
	if ($so->so_status == 4) {
		return array('Approval Rejected', 'danger');
	}
	if ($so->so_status == 5 || ($so->so_approve_status == 3 && $so->pay_status == 4)) {
		return array('Approved', 'success');
	}
	if ($so->accounts_status == 0) {
		return array('Processing', 'primary');
	}
	if ($so->pay_status == 3) {
		return array('In Credit Sales', 'danger');
	}
	return $so->so_verify_status == 1 ? array('In Approval', 'warning') : array('In Accounts', 'grey');
}
