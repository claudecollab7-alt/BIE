<?php
// 2026-12-24 guards used by the save of every form: one save at a time, the edit lock, the same-time edit warning

// a save refused by a rule: shown to the user, written to the error log as "refused"
class SaveRefused extends Exception {}

// saves of one kind run one after the other, so two at the same moment cannot take the same number or make the same
// document twice (the database lets go of the lock when the page ends)
function fnSaveLock($conn, $name)
{
	if ((int)$conn->query("SELECT GET_LOCK('bie_" . $name . "_save', 15)")->fetchColumn() != 1) {
		throw new SaveRefused("Not saved - another user is saving now. Please try again..!");
	}
}

// what a form edits: head table first, then its lines
function fnEditDoc($doc)
{
	$docs = array(
		'PO' => array('id' => 'po_id', 'name' => 'PO', 'tables' => array('tbl_purchase_order', 'tbl_purchase_order_details', 'tbl_po_print_details')),
		'PO_PREPARE' => array('id' => 'po_prepare_id', 'name' => 'PO Prepare', 'tables' => array('tbl_po_prepare', 'tbl_po_prepare_dets')),
		'STORE_INDENT' => array('id' => 'si_id', 'name' => 'Store Indent', 'tables' => array('tbl_store_indent', 'tbl_store_indent_details')),
		'GRN' => array('id' => 'grn_id', 'name' => 'GRN', 'tables' => array('tbl_grn', 'tbl_grn_details')),
		'PURCHASE_RETURN' => array('id' => 'rtn_id', 'name' => 'Purchase Return', 'tables' => array('tbl_purchase_return', 'tbl_purchase_return_details')),
		'GRN_PAY' => array('id' => 'grn_id', 'name' => 'GRN payment', 'tables' => array('tbl_grn', 'tbl_grn_pay_receipt')),
		'DC' => array('id' => 'dc_id', 'name' => 'DC', 'tables' => array('tbl_dc', 'tbl_dc_details', 'tbl_package_box_details')),
		'QUOTATION' => array('id' => 'quo_id', 'name' => 'Quotation', 'tables' => array('tbl_quotation', 'tbl_quotation_details', 'tbl_quo_pack_details')),
		'SO' => array('id' => 'so_id', 'name' => 'Sales Order', 'tables' => array('tbl_sales_order', 'tbl_sales_order_details', 'tbl_sales_order_pack_dts')),
		'RECEIPT' => array('id' => 'so_id', 'name' => 'Sales Order', 'tables' => array('tbl_sales_order', 'tbl_receipt')),
		'CREDIT_PAY' => array('id' => 'inv_id', 'name' => 'Invoice', 'tables' => array('tbl_invoice', 'tbl_invoice_credit_details')),
		'ITEM' => array('id' => 'item_id', 'name' => 'item', 'tables' => array('tbl_item_details')),
		'CUSTOMER' => array('id' => 'supp_id', 'name' => 'customer', 'tables' => array('mst_supplier_new', 'mst_customer_branch')),
		'SUPPLIER' => array('id' => 'supp_id', 'name' => 'supplier', 'tables' => array('mst_supplier_new')),
		'ITEM_GROUP' => array('id' => 'item_group_id', 'name' => 'group', 'tables' => array('tbl_item_group', 'tbl_item_group_details')),
		'REPAIR' => array('id' => 'sal_repair_id', 'name' => 'Repair Indent', 'tables' => array('tbl_sales_repair', 'tbl_sales_repair_details')),
		'SC' => array('id' => 'sc_id', 'name' => 'Service Call', 'tables' => array('tbl_service_call_register', 'tbl_sc_complaints')),
		'SC_COMPLAINT' => array('id' => 'complaint_id', 'name' => 'Complaint', 'tables' => array('tbl_sc_complaints', 'tbl_sc_complaint_details')),
		'INVOICE' => array('id' => 'inv_id', 'name' => 'Invoice', 'tables' => array('tbl_invoice', 'tbl_invoice_details', 'tbl_invoice_pack_details', 'tbl_invoice_denomination_details')),
	);
	return $docs[$doc];
}

// the record as it is now, in one short text. The form carries it, so a save can see that the record changed meanwhile
function fnEditStamp($conn, $doc, $id)
{
	$d = fnEditDoc($doc);
	$all = array();
	foreach ($d['tables'] as $t) {
		$all[] = $conn->query("SELECT * FROM " . $t . " WHERE " . $d['id'] . " = " . (int)$id . " ORDER BY 1")->fetchAll(PDO::FETCH_NUM);
	}
	return md5(json_encode($all, JSON_PARTIAL_OUTPUT_ON_ERROR));
}

// hidden input for the form
function fnEditStampField($conn, $doc, $id)
{
	echo '<input type="hidden" name="edit_stamp" value="' . ((int)$id > 0 ? fnEditStamp($conn, $doc, $id) : '') . '">' . "\n";
}

// first thing in the save of an existing record, after fnSaveLock(): refused when somebody saved it after this form was opened
function fnEditStampCheck($conn, $doc, $id)
{
	$sent = isset($_POST['edit_stamp']) ? (string)$_POST['edit_stamp'] : '';
	if ($sent !== '' && hash_equals(fnEditStamp($conn, $doc, $id), $sent)) {
		return;
	}
	$d = fnEditDoc($doc);
	$r = $conn->query("SELECT u.usr_name, IFNULL(t.modify_dtm, t.created_dtm) AS dtm FROM " . $d['tables'][0] . " t
					   LEFT JOIN tbl_user u ON u.usr_id = IF(t.modify_by > 0, t.modify_by, t.created_by) WHERE t." . $d['id'] . " = " . (int)$id)->fetch(PDO::FETCH_OBJ);
	$who = $r && $r->usr_name != '' ? $r->usr_name : 'another user';
	$when = $r && $r->dtm >= '2000-01-01' ? ' at ' . date('h:i A', strtotime($r->dtm)) . (substr($r->dtm, 0, 10) == date('Y-m-d') ? '' : ' on ' . date('d-m-Y', strtotime($r->dtm))) : '';
	throw new SaveRefused("Not saved - this " . $d['name'] . " was changed by " . $who . $when . " after you opened it. It is opened again below, please enter your changes again..!");
}

// a refused or failed save: undo, log, tell the user, go back
function fnSaveFail($conn, $e, $back)
{
	db_rollback($conn);
	if ($e instanceof SaveRefused || substr($e->getMessage(), -3) === '..!') {	// our own messages end with ..!
		fnLogRefused($e);
		$_SESSION['_msg_err'] = fnMsgText($e->getMessage());
	} else {
		fnLogError($e);
		$_SESSION['_msg_err'] = "Not saved because of an error. It is recorded in the error log - please tell the admin..!";
	}
	header("location:" . $back);
	die();
}

// text safe inside the '...' of the page's message script
function fnMsgText($s)
{
	return htmlspecialchars(str_replace(array("'", '"', "\\", "\r", "\n"), array('', '', '', ' ', ' '), $s), ENT_NOQUOTES);
}

// a typed quantity: number up to 3 decimals, blank = 0, anything else = -1
function fnTypedQty($v)
{
	$v = trim((string)$v);
	return $v === '' ? 0 : (is_numeric($v) ? round((float)$v, 3) : -1);
}
