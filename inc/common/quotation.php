<?php
// 2026-12-24 rules and saves of the quotation (quotation.php): new, edit and requote, saved as draft or sent for approval.
// Refusals are SaveRefused (inc/common/save_guard.php)

// may the user edit or requote this quotation now: '' or the reason
function fnQuoLocked($q, $requote)
{
	if (!$q || $q->rec_del_status == 1) {
		return "Quotation not found..!";
	}
	$no = "Quotation " . $q->quo_refno;
	if ($q->bie_branch_id != $_SESSION['_user_branch']) {
		return $no . " is of another branch - it cannot be changed here..!";
	}
	if ($requote) {
		if ($q->inv_gen_status == 1) {
			return $no . " is invoiced already - it cannot be requoted..!";
		}
		return $q->quo_approve_status == 1 ? '' : $no . " is not approved - edit it, a requote is not needed..!";
	}
	if ($q->quo_approve_status == 1) {
		return $no . " is approved - it cannot be changed. Use the edit button of the list to requote it..!";
	}
	return $q->quo_verify_status == 1 && $q->quo_approve_status == 0 ? $no . " is waiting for approval - it cannot be changed..!" : '';
}

// quotation number: 012/BIE/HO/C0001/Q/2627, a requote 012-A/BIE/...
function fnQuoRef($conn, $slno, $version, $branch_id, $supp_id, $finyr)
{
	return leadingZeros($slno, 3) . ($version > 0 ? '-' . chr(64 + $version) : '') . '/BIE/' . db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$branch_id))
		. '/' . db_value($conn, "SELECT supp_code FROM mst_supplier_new WHERE supp_id = :s", array(':s' => (int)$supp_id)) . '/Q/' . $finyr;
}

// number of a new quotation, or the next version of the one that is requoted. A requote stays in the year of its quotation:
// in the new year it pushed the next numbers up (108 to 310 in August 2026)
function fnQuoNext($conn, $src = null)
{
	if ($src) {
		return array($src->quo_finyr, $src->quo_slno, 1 + (int)db_value($conn, "SELECT MAX(quo_version) FROM tbl_quotation WHERE quo_finyr = :f AND quo_slno = :n", array(':f' => $src->quo_finyr, ':n' => $src->quo_slno)));
	}
	$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
	return array($finyr, 1 + (int)db_value($conn, "SELECT MAX(quo_slno) FROM tbl_quotation WHERE quo_finyr = :f", array(':f' => $finyr)), 0);
}

// one line with its amounts. The GST is on the amount after the discount
function fnQuoLine($item_id, $qty, $unit, $price, $disc, $vat)
{
	$value = round((float)$price * (float)$qty * (100 - (float)$disc) / 100, 2);
	$tax = round($value * (float)$vat / 100, 2);
	return array('item_id' => (int)$item_id, 'quo_qty' => $qty, 'show_image' => 'Y', 'quo_unit' => $unit, 'selling_price' => $price, 'quo_discount' => (float)$disc, 'quo_discount_amt' => $value,
		'vat' => (float)$vat, 'quo_value' => $value, 'tax_value' => $tax, 'net_value' => round($value + $tax, 2));
}

// an item as the quotation offers it in this branch. Head Office sells every item, as in the item search
function fnQuoItem($conn, $item_id, $branch_id)
{
	$col = db_value($conn, "SELECT branch_item_selling_price FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$branch_id));
	return $conn->query("SELECT i.item_id, i.item_code AS code, i.item_desciption AS name, i.item_type, i.item_status = 1 AND (" . (int)$branch_id . " = 1 OR FIND_IN_SET(" . (int)$branch_id . ", REPLACE(i.branch_id, ' ', '')) > 0) AS on_sale,
						 IFNULL(u.uom_name, '') AS unit, IFNULL(h.igst, 0) AS vat, IFNULL(s.`" . $col . "`, 0) AS price
						 FROM tbl_item_details i LEFT JOIN mst_uom u ON u.uom_id = i.item_uom LEFT JOIN mst_hsn h ON h.hsn_id = i.item_hsn
						 LEFT JOIN tbl_item_stock s ON s.stock_id = (SELECT MIN(x.stock_id) FROM tbl_item_stock x WHERE x.item_id = i.item_id) WHERE i.item_id = " . (int)$item_id)->fetch(PDO::FETCH_OBJ);
}

// a line as a row of the form's table
function fnQuoRow($conn, $l)
{
	$i = (int)$l['item_id'];
	$item = $conn->query("SELECT item_code, item_desciption FROM tbl_item_details WHERE item_id = " . $i)->fetch(PDO::FETCH_OBJ);
	$cell = function ($text, $fields = array(), $class = 'text-right') {
		$html = '<td class="' . $class . '">' . htmlspecialchars((string)$text);
		foreach ($fields as $name => $v) {
			$html .= '<input type="hidden" class="' . $name . '" name="' . $name . '[]" value="' . htmlspecialchars((string)$v) . '" />';
		}
		return $html . '</td>';
	};
	$money = function ($v) {
		return number_format((float)$v, 2, '.', '');
	};
	return '<tr id="' . $i . '">' . $cell($item ? $item->item_desciption : '', array('temp_item_id' => $i), '') . $cell($item ? $item->item_code : '', array(), '')
		. $cell(fnQty($l['quo_qty']), array('temp_qty' => fnQty($l['quo_qty']))) . $cell($l['quo_unit'])
		. $cell($money($l['selling_price']), array('temp_selling_price' => $money($l['selling_price']))) . $cell(fnQdNum($l['quo_discount']), array('temp_discount_per' => fnQdNum($l['quo_discount'])))
		. $cell($money($l['quo_value']), array('temp_quo_price' => $money($l['quo_value']))) . $cell($money($l['vat']), array('temp_vat' => $money($l['vat'])))
		. $cell($money($l['net_value']), array('temp_net_amt' => $money($l['net_value'])))
		. '<td class="text-center"><a href="javascript:remove_item(' . $i . ');" title="Remove"><i class="icon-bin bg-delete mr-2"></i></a></td></tr>' . "\n";
}

// the posted lines. The price seen by the user must be the one already on the quotation ($src_id) or repair, or today's price;
// items of type 6 have no fixed price, theirs is typed
function fnQuoPostedLines($conn, $src_id, $repair_id, $branch_id, $supp_id)
{
	$saved = array();
	if ($src_id > 0) {
		$sql = "SELECT item_id, quo_unit AS unit, selling_price AS price, vat FROM tbl_quotation_details WHERE quo_id = " . (int)$src_id . " ORDER BY details_id";
	} else {
		$sql = "SELECT d.repair_item_id AS item_id, d.repair_unit AS unit, d.repair_selling_price AS price, d.repair_tax AS vat FROM tbl_sales_repair_details d WHERE d.sal_repair_id = " . (int)$repair_id;
	}
	foreach ($conn->query($sql)->fetchAll(PDO::FETCH_OBJ) as $d) {
		$saved[$d->item_id] = $d;
	}
	$lines = array();
	$discs = array();
	for ($x = 0; $x < fnRowCount('temp_item_id'); $x++) {
		$i = (int)$_REQUEST['temp_item_id'][$x];
		$old = isset($saved[$i]) ? $saved[$i] : false;
		$now = fnQuoItem($conn, $i, $branch_id);
		if (!$now || (!$old && !$now->on_sale)) {
			throw new SaveRefused("Quotation not saved - " . ($now ? $now->code . " is not an item of this branch" : "an item was not found") . ". Remove the line..!");
		}
		if (isset($lines[$i])) {
			throw new SaveRefused("Quotation not saved - " . $now->code . " is on it twice. Remove one line..!");
		}
		$qty = fnTypedQty($_REQUEST['temp_qty'][$x]);
		if ($qty <= 0) {
			throw new SaveRefused("Quotation not saved - check the quantity of " . $now->code . "..!");
		}
		$price = round((float)$_REQUEST['temp_selling_price'][$x], 2);
		$disc = isset($_REQUEST['temp_discount_per'][$x]) ? trim((string)$_REQUEST['temp_discount_per'][$x]) : '';
		if ($disc !== '' && (!is_numeric($disc) || $disc < 0 || $disc > 100)) {
			throw new SaveRefused("Quotation not saved - check the discount of " . $now->code . "..!");
		}
		if ($price <= 0) {
			throw new SaveRefused("Quotation not saved - " . $now->code . " has no selling price..!");
		}
		$disc = round((float)$disc, 2);
		if ($old && abs($price - $old->price) < 0.005) {
			$lines[$i] = fnQuoLine($i, $qty, $old->unit, $old->price, $disc, $old->vat);
		} elseif ($now->item_type == 6 || abs($price - $now->price) < 0.005) {
			$lines[$i] = fnQuoLine($i, $qty, $now->unit, $price, $disc, $now->vat);
		} else {
			throw new SaveRefused("Quotation not saved - the price of " . $now->code . " is now " . number_format((float)$now->price, 2) . ". Remove the line and add it again..!");
		}
		$discs[$i] = $disc;
	}
	if (count($lines) == 0) {
		throw new SaveRefused("Quotation not saved - add at least one item..!");
	}
	$errors = fnQdErrors($conn, $supp_id, $branch_id, array_keys($discs), array_values($discs));
	if (count($errors) > 0) {
		throw new SaveRefused("Quotation not saved - discount not allowed. " . implode('; ', $errors) . "..!");
	}
	return array_values($lines);
}

// $mode: new, edit or requote ($id: the quotation edited or requoted). $send: send for approval. Returns the quotation number
function fnQuoSave($conn, $mode, $id, $send)
{
	fnSaveLock($conn, 'quotation');
	db_begin($conn);
	$q = null;
	if ($mode != 'new') {
		$q = $conn->query("SELECT * FROM tbl_quotation WHERE quo_id = " . (int)$id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		$locked = fnQuoLocked($q, $mode == 'requote');
		if ($locked != '') {
			throw new SaveRefused($locked);
		}
		fnEditStampCheck($conn, 'QUOTATION', $id);
	}
	$branch_id = (int)$_SESSION['_user_branch'];

	$supp_id = (int)$_REQUEST['supp_id'];
	if ($supp_id <= 0 || (!($q && $q->supp_id == $supp_id) && db_value($conn, "SELECT COUNT(*) FROM mst_supplier_new WHERE supp_id = :s AND supp_type = 'C' AND supp_status = 1", array(':s' => $supp_id)) == 0)) {
		throw new SaveRefused("Quotation not saved - select the customer..!");
	}
	$cus_branch = isset($_REQUEST['select_branch_id']) ? (int)$_REQUEST['select_branch_id'] : 0;
	if ($cus_branch > 0 && db_value($conn, "SELECT COUNT(*) FROM mst_customer_branch WHERE branch_id = :b AND supp_id = :s", array(':b' => $cus_branch, ':s' => $supp_id)) == 0) {
		throw new SaveRefused("Quotation not saved - select the Branch again, it is of another customer..!");
	}
	$date = (string)$_REQUEST['quo_date'];
	$d = DateTime::createFromFormat('!Y-m-d', $date);
	if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
		throw new SaveRefused("Quotation not saved - check the Quotation Date, it cannot be later than today..!");
	}
	if ((int)$_REQUEST['tc_group'] <= 0) {
		throw new SaveRefused("Quotation not saved - select the Terms and Condition..!");
	}

	$lines = fnQuoPostedLines($conn, $q ? $id : 0, $q || empty($_REQUEST['sal_repair_id']) ? 0 : (int)$_REQUEST['sal_repair_id'], $branch_id, $supp_id);
	$amount = $net = 0;
	foreach ($lines as $l) {
		$amount += $l['quo_value'];
		$net += $l['net_value'];
	}
	$charges = fnPostedCharges($conn, $amount, 'Quotation');
	foreach ($charges as $c) {
		$net += $c['total'];
	}

	$c = $conn->query("SELECT supp_mobile1, supp_email FROM mst_supplier_new WHERE supp_id = " . $supp_id)->fetch(PDO::FETCH_OBJ);
	$same = $q && $q->supp_id == $supp_id;	// the reference printed is the customer's, kept as it was on a saved quotation
	$head = array('quo_date' => $date, 'supp_id' => $supp_id, 'branch_id' => $cus_branch, 'ref_phone_no' => $same ? $q->ref_phone_no : mb_substr(trim((string)$c->supp_mobile1), 0, 10),
		'ref_email' => $same ? $q->ref_email : trim((string)$c->supp_email), 'show_all_image' => in_array($_REQUEST['show_all_image'], array('1', '2'), true) ? $_REQUEST['show_all_image'] : '',
		'quo_value' => round($net), 'terms_con' => (int)$_REQUEST['tc_group'], 'quo_verify_status' => $send ? 1 : 0, 'quo_verify_by' => $send ? $_SESSION['_user_id'] : 0,
		'quo_verify_date_time' => $send ? date('Y-m-d H:i:s') : '0000-00-00 00:00:00', 'quo_approve_status' => 0);
	for ($n = 1; $n <= 8; $n++) {
		$head['terms_con_id' . $n] = isset($_REQUEST['terms_con_id' . $n]) && (int)$_REQUEST['terms_con_id' . $n] > 0 ? (int)$_REQUEST['terms_con_id' . $n] : null;
	}

	if ($mode == 'edit') {
		$head['quo_refno'] = fnQuoRef($conn, $q->quo_slno, $q->quo_version, $q->bie_branch_id, $supp_id, $q->quo_finyr);
		$head['modify_by'] = $_SESSION['_user_id'];
		$head['modify_date_time'] = date('Y-m-d H:i:s');
		$conn->prepare("UPDATE tbl_quotation SET " . implode(' = ?, ', array_keys($head)) . " = ? WHERE quo_id = " . (int)$id)->execute(array_values($head));
		$conn->exec("DELETE FROM tbl_quotation_details WHERE quo_id = " . (int)$id);
		$conn->exec("DELETE FROM tbl_quo_pack_details WHERE quo_id = " . (int)$id);
	} else {
		list($finyr, $slno, $version) = fnQuoNext($conn, $q);
		$head += array('quo_finyr' => $finyr, 'quo_slno' => $slno, 'quo_version' => $version, 'quo_refno' => fnQuoRef($conn, $slno, $version, $branch_id, $supp_id, $finyr),
			'prev_quo_id' => $q ? (int)$id : 0, 'bie_branch_id' => $branch_id, 'created_by' => $_SESSION['_user_id'], 'created_dtm' => date('Y-m-d H:i:s'));
		$id = fnInvoiceInsert($conn, 'tbl_quotation', $head);
	}
	foreach ($lines as $l) {
		fnInvoiceInsert($conn, 'tbl_quotation_details', array('quo_id' => (int)$id) + $l);
	}
	foreach ($charges as $c) {
		fnInvoiceInsert($conn, 'tbl_quo_pack_details', array('quo_id' => (int)$id, 'quo_pack_decp' => $c['id'], 'quo_pack_percent' => $c['type'], 'quo_pack_text' => $c['text'],
			'quo_pack_taxable_val' => $c['taxable'], 'gst_id' => $c['hsn'], 'quo_pack_vat' => $c['vat'], 'quo_pack_value' => $c['tax'], 'quo_pack_total' => $c['total']));
	}
	db_commit($conn);
	return $head['quo_refno'];
}

// the whole save request of the form: checks, save, message, back to the list
function fnQuoPost($conn)
{
	$send = isset($_POST['FINALIZE']);
	if (!$send && !isset($_POST['SAVE']) && !isset($_POST['UPDATE'])) {
		return;
	}
	if (!csrf_check('quotation')) {
		csrf_fail('lst_quotation.php');
	}
	$id = isset($_POST['txtHid']) ? max(0, (int)$_POST['txtHid']) : 0;
	$mode = $id == 0 ? 'new' : (isset($_POST['status']) && $_POST['status'] == 'requote' ? 'requote' : 'edit');
	try {
		if ($mode == 'new' && isset($_POST['UPDATE'])) {
			throw new SaveRefused("Quotation not found..!");
		}
		$refno = fnQuoSave($conn, $mode, $id, $send);
	} catch (Exception $e) {
		$repair = empty($_POST['sal_repair_id']) ? 0 : (int)$_POST['sal_repair_id'];
		fnSaveFail($conn, $e, 'quotation.php' . ($id > 0 ? '?quo_id=' . $id . ($mode == 'requote' ? '&status=requote' : '') : ($repair > 0 ? '?sal_repair_id=' . $repair : '')));
	}
	$_SESSION['_msg'] = "Quotation " . $refno . ($send ? " sent for approval..!" : " saved as draft..!");
	header("location:lst_quotation.php");
	die();
}

// opening the form on a quotation that cannot be edited or requoted: back to the list with the reason
function fnQuoOpen($conn)
{
	if (empty($_REQUEST['quo_id'])) {
		return;
	}
	$no = fnQuoLocked($conn->query("SELECT * FROM tbl_quotation WHERE quo_id = " . (int)$_REQUEST['quo_id'])->fetch(PDO::FETCH_OBJ), isset($_REQUEST['status']) && $_REQUEST['status'] == 'requote');
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {	// keep the reason of a save refused just now
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:lst_quotation.php");
		die();
	}
}
