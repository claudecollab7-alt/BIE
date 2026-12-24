<?php
// 2026-12-24 rules and saves of the three invoice forms: mng_invoice.php (direct, type I), quo_invoice.php (from a quotation, Q)
// and dc_invoice.php (from a DC, D). Refusals are SaveRefused (inc/common/save_guard.php)

// may the user change this invoice on the form of this type now: '' or the reason
function fnInvoiceLocked($inv, $type)
{
	if (!$inv || $inv->invoice_type != $type) {
		return "Invoice not found..!";
	}
	if ($inv->branch_id != $_SESSION['_user_branch']) {
		return "Invoice " . $inv->inv_refno . " is of another branch - it cannot be changed..!";
	}
	if ($inv->inv_status == 1) {
		return "Invoice " . $inv->inv_refno . " is saved and its stock is reduced - it cannot be changed..!";
	}
	return '';
}

// the quotation (Q) or DC (D) to invoice: array(record, '' or why it cannot be invoiced)
function fnInvoiceSource($conn, $type, $id)
{
	if ($type == 'Q') {
		$s = $conn->query("SELECT quo_id AS id, quo_refno AS refno, supp_id, branch_id AS cus_branch_id, bie_branch_id AS branch_id, quo_value, inv_gen_status AS invoiced, so_gen_status,
						   quo_approve_status AS approved, rec_del_status AS deleted, 0 AS so_id FROM tbl_quotation WHERE quo_id = " . (int)$id)->fetch(PDO::FETCH_OBJ);
		$name = 'Quotation';
	} else {
		$s = $conn->query("SELECT dc_id AS id, dc_refno AS refno, dc_date, supp_id, cus_branch_id, branch_id, so_id, dc_inv_status AS invoiced, 0 AS so_gen_status, dc_approve_status AS approved, 0 AS deleted
						   FROM tbl_dc WHERE dc_id = " . (int)$id)->fetch(PDO::FETCH_OBJ);
		$name = 'DC';
	}
	$no = '';
	if (!$s || $s->deleted == 1) {
		$no = $name . " not found..!";
	} elseif ($s->branch_id != $_SESSION['_user_branch']) {
		$no = $name . " " . $s->refno . " is of another branch - it cannot be invoiced here..!";
	} elseif ($s->approved != 1) {
		$no = $name . " " . $s->refno . " is not approved - it cannot be invoiced..!";
	} elseif ($s->invoiced == 1) {
		$no = $name . " " . $s->refno . " is invoiced already..!";
	} elseif ($s->so_gen_status == 1) {
		$no = $name . " " . $s->refno . " has a sales order - make the invoice from its DC..!";
	}
	return array($s, $no);
}

// lines of a new invoice from a quotation or a DC (qty dispatched, price and discount of its sales order)
function fnInvoiceSourceLines($conn, $type, $s)
{
	$sql = $type == 'Q'
		? "SELECT item_id, quo_qty AS qty, quo_unit AS unit, selling_price AS price, quo_discount AS disc, vat FROM tbl_quotation_details WHERE quo_id = " . (int)$s->id . " ORDER BY details_id"
		: "SELECT d.dc_item_id AS item_id, d.dc_dispatch_qty AS qty, d.dc_unit AS unit, o.so_selling_price AS price, o.so_discount AS disc, o.so_vat AS vat FROM tbl_dc_details d
		   LEFT JOIN tbl_sales_order_details o ON o.so_details_id = (SELECT MIN(x.so_details_id) FROM tbl_sales_order_details x WHERE x.so_id = " . (int)$s->so_id . " AND x.item_id = d.dc_item_id)
		   WHERE d.dc_dispatch_qty > 0 AND d.dc_id = " . (int)$s->id . " ORDER BY d.dc_details_id";
	$lines = array();
	foreach ($conn->query($sql)->fetchAll(PDO::FETCH_OBJ) as $r) {
		$lines[] = fnInvoiceLine($r->item_id, $r->qty, $r->unit, $r->price, $r->disc, $r->vat);
	}
	return $lines;
}

// one line with its amounts. The GST is on the amount after the discount
function fnInvoiceLine($item_id, $qty, $unit, $price, $disc, $vat)
{
	$value = round((float)$price * (float)$qty * (100 - (float)$disc) / 100, 2);
	$tax = round($value * (float)$vat / 100, 2);
	$half = round($tax / 2, 2);
	return array('item_id' => (int)$item_id, 'inv_qty' => $qty, 'inv_unit' => $unit, 'unit_price' => $price, 'inv_discount' => (float)$disc, 'inv_discount_amt' => $value, 'vat' => (float)$vat,
		'cgst_per' => $vat / 2, 'cgst_val' => $half, 'sgst_per' => $vat / 2, 'sgst_val' => $half, 'igst_per' => (float)$vat, 'igst_val' => $tax,
		'inv_value' => $value, 'tax_value' => $tax, 'net_value' => round($value + $tax, 2));
}

// an item as the direct invoice sells it in this branch: price, unit, GST, stock
function fnInvoiceItem($conn, $item_id, $branch_id)
{
	$b = $conn->query("SELECT branch_stock_field, branch_item_selling_price FROM mst_branch WHERE branch_id = " . (int)$branch_id)->fetch(PDO::FETCH_OBJ);
	return $conn->query("SELECT i.item_id, i.item_purchase_code AS code, i.item_type, i.item_status = 1 AND FIND_IN_SET(" . (int)$branch_id . ", i.branch_id) > 0 AS on_sale, u.uom_code AS unit, IFNULL(h.igst, 0) AS vat,
						 IFNULL(s.`" . $b->branch_item_selling_price . "`, 0) AS price, IFNULL(s.`" . $b->branch_stock_field . "`, 0) AS stock
						 FROM tbl_item_details i LEFT JOIN mst_uom u ON u.uom_id = i.item_uom AND u.uom_status = 1 LEFT JOIN mst_hsn h ON h.hsn_id = i.item_hsn AND h.hsn_status = 1
						 LEFT JOIN tbl_item_stock s ON s.stock_id = (SELECT MIN(x.stock_id) FROM tbl_item_stock x WHERE x.item_id = i.item_id) WHERE i.item_id = " . (int)$item_id)->fetch(PDO::FETCH_OBJ);
}

// the lines posted by the direct form. The price seen by the user must be the one already on the invoice or today's price
function fnInvoicePostedLines($conn, $inv, $branch_id, $supp_id)
{
	$saved = array();
	if ($inv) {
		foreach ($conn->query("SELECT * FROM tbl_invoice_details WHERE inv_id = " . (int)$inv->inv_id . " ORDER BY details_id")->fetchAll(PDO::FETCH_OBJ) as $d) {
			$saved[$d->item_id] = $d;
		}
	}
	$lines = array();
	$check_ids = array();
	$check_disc = array();
	for ($x = 0; $x < fnRowCount('temp_item_id'); $x++) {
		$i = (int)$_REQUEST['temp_item_id'][$x];
		$old = isset($saved[$i]) ? $saved[$i] : false;
		$now = fnInvoiceItem($conn, $i, $branch_id);
		if (!$now || (!$old && !$now->on_sale)) {
			throw new SaveRefused("Invoice not saved - " . ($now ? $now->code . " is not an item of this branch" : "an item was not found") . ". Remove the line..!");
		}
		if (isset($lines[$i])) {
			throw new SaveRefused("Invoice not saved - " . $now->code . " is on the invoice twice. Remove one line..!");
		}
		$qty = fnTypedQty($_REQUEST['temp_qty'][$x]);
		if ($qty <= 0) {
			throw new SaveRefused("Invoice not saved - check the quantity of " . $now->code . "..!");
		}
		$price = (float)$_REQUEST['temp_unit_price'][$x];
		$disc = trim((string)$_REQUEST['temp_discount_per'][$x]);
		if ($disc !== '' && (!is_numeric($disc) || $disc < 0 || $disc > 100)) {
			throw new SaveRefused("Invoice not saved - check the discount of " . $now->code . "..!");
		}
		$disc = round((float)$disc, 2);
		if ($old && abs($price - $old->unit_price) < 0.005 && trim($_REQUEST['temp_unit'][$x]) == trim($old->inv_unit)) {
			$lines[$i] = fnInvoiceLine($i, $qty, $old->inv_unit, $old->unit_price, $disc, $old->vat);
		} elseif (abs($price - $now->price) < 0.005) {
			$lines[$i] = fnInvoiceLine($i, $qty, $now->unit, $now->price, $disc, $now->vat);
		} else {
			throw new SaveRefused("Invoice not saved - the price of " . $now->code . " is now " . number_format((float)$now->price, 2) . ". Remove the line and add it again..!");
		}
		if ($lines[$i]['unit_price'] <= 0) {
			throw new SaveRefused("Invoice not saved - " . $now->code . " has no selling price..!");
		}
		// a discount saved before for the same customer stays allowed when the limit of the item is changed later
		if (!($old && $inv->supp_id == $supp_id && (float)$old->inv_discount == $disc)) {
			$check_ids[] = $i;
			$check_disc[] = $disc;
		}
	}
	if (count($lines) == 0) {
		throw new SaveRefused("Invoice not saved - add at least one item..!");
	}
	$errors = fnQdErrors($conn, $supp_id, $branch_id, $check_ids, $check_disc);
	if (count($errors) > 0) {
		throw new SaveRefused("Invoice not saved - discount: " . implode(', ', $errors) . "..!");
	}
	return array_values($lines);
}

// one charge (packing, freight, ...): a percent of the item amount or a fixed amount, with its GST
function fnCharge($id, $type, $text, $hsn, $vat, $item_total)
{
	$taxable = $type == 1 ? round($item_total * (float)$text / 100, 2) : round((float)$text, 2);
	$tax = round($taxable * (float)$vat / 100, 2);
	return array('id' => $id, 'type' => $type, 'text' => $text, 'taxable' => $taxable, 'hsn' => $hsn, 'vat' => $vat, 'tax' => $tax, 'total' => round($taxable + $tax, 2));
}

// the charges posted by the quotation and the DC invoice form. $doc: the name for the messages
function fnPostedCharges($conn, $item_total, $doc)
{
	$out = array();
	for ($x = 0; $x < fnRowCount('pack_id'); $x++) {
		$id = (int)$_REQUEST['pack_id'][$x];
		if ($id == 0 && (float)$_REQUEST['quo_pack_total'][$x] == 0) {	// blank rows of quotations before October 2026
			continue;
		}
		$name = db_value($conn, "SELECT quo_pack_decp FROM mst_quo_details WHERE quo_id = :i", array(':i' => $id));
		$type = (int)$_REQUEST['quo_pack_per_fa'][$x];
		$text = trim(str_replace(array(',', '%', '- FA'), '', (string)$_REQUEST['quo_pack_per_fa_value'][$x]));
		$hsn = (string)$_REQUEST['quo_pack_gst_id'][$x];
		$vat = $_REQUEST['quo_pack_gst_per'][$x];
		if ($name == '' || isset($out[$id])) {
			throw new SaveRefused($doc . " not saved - " . ($name == '' ? "a charge was not found" : $name . " is added twice") . ". Remove it..!");
		}
		if (!in_array($type, array(1, 2), true) || !is_numeric($text) || $text <= 0 || ($type == 1 && $text > 100)) {
			throw new SaveRefused($doc . " not saved - check the amount of " . $name . "..!");
		}
		if (!is_numeric($vat) || db_value($conn, "SELECT COUNT(*) FROM mst_hsn WHERE hsn_code = :h AND igst = :v", array(':h' => $hsn, ':v' => $vat)) == 0) {
			throw new SaveRefused($doc . " not saved - select the HSN of " . $name . " again..!");
		}
		$out[$id] = fnCharge($id, $type, $text, $hsn, $vat, $item_total);
	}
	return array_values($out);
}

// pay mode and its details, only those of the chosen mode. $total: the invoice value
function fnInvoicePayment($conn, $total)
{
	$pay = (int)$_REQUEST['pay_id'];
	if (db_value($conn, "SELECT COUNT(*) FROM mst_pay_method WHERE pay_id = :p AND pay_status = 1", array(':p' => $pay)) == 0) {
		throw new SaveRefused("Invoice not saved - select the Payment Mode..!");
	}
	$needs = array(2 => array('pay_chq_no', 'Cheque No'), 3 => array('pay_cardno', 'Card No'), 4 => array('pay_refno', 'Reference No'), 5 => array('pay_refno', 'Reference No'),
		6 => array('pay_refno', 'Reference No'), 7 => array('credit_remarks', 'Credit Remarks'));
	$out = array('pay_id' => $pay, 'pay_chq_dt' => null, 'pay_refno' => '', 'pay_chq_no' => '', 'pay_cardno' => '', 'credit_remarks' => '');
	if (isset($needs[$pay])) {
		$date = (string)$_REQUEST['pay_chq_dt'];
		$d = DateTime::createFromFormat('!Y-m-d', $date);
		if (!$d || $d->format('Y-m-d') !== $date) {
			throw new SaveRefused("Invoice not saved - enter the date of the payment..!");
		}
		list($field, $name) = $needs[$pay];
		$posted = $field == 'credit_remarks' && isset($_REQUEST['cred_remark']) ? $_REQUEST['cred_remark'] : $_REQUEST[$field];	// the direct form calls it cred_remark
		if (trim((string)$posted) == '') {
			throw new SaveRefused("Invoice not saved - enter the " . $name . "..!");
		}
		$out['pay_chq_dt'] = $date;
		$out[$field] = trim($posted);
	}
	// notes and coins, for cash only
	$cash = array();
	$sum = 0;
	for ($x = 0; $pay == 1 && $x < fnRowCount('temp_cash_id'); $x++) {
		$id = (int)$_REQUEST['temp_cash_id'][$x];
		$name = db_value($conn, "SELECT cash_name FROM mst_cash_details WHERE cash_id = :c", array(':c' => $id));
		$count = $_REQUEST['temp_cash_count'][$x];
		if (!is_numeric($name) || !is_numeric($count) || $count <= 0 || $count != floor($count) || isset($cash[$id])) {
			throw new SaveRefused("Invoice not saved - check the Cash Denomination..!");
		}
		$cash[$id] = array($id, $name, $count, $name * $count);
		$sum += $name * $count;
	}
	if ($pay == 1 && $sum < $total) {
		throw new SaveRefused("Invoice not saved - the cash is " . number_format($sum, 2) . ", the invoice is " . number_format($total, 2) . "..!");
	}
	return array($out, $cash);
}

// items of the lines with less stock than the invoice needs: "CODE (stock 2, invoice 5)", or ''. Labour (type 8) has no stock
function fnInvoiceShort($conn, $lines, $branch_id)
{
	$need = array();
	foreach ($lines as $l) {
		$need[$l['item_id']] = (isset($need[$l['item_id']]) ? $need[$l['item_id']] : 0) + $l['inv_qty'];
	}
	$short = array();
	foreach ($need as $i => $q) {
		$it = fnInvoiceItem($conn, $i, $branch_id);
		if ($it && $it->item_type != 8 && round($q - $it->stock, 3) > 0) {
			$short[] = $it->code . ' (stock ' . fnQty($it->stock) . ', invoice ' . fnQty($q) . ')';
		}
	}
	return implode(', ', $short);
}

// next number of the branch in the financial year
function fnInvoiceNewRef($conn, $branch_id)
{
	$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
	$no = 1 + (int)db_value($conn, "SELECT MAX(inv_slno) FROM tbl_invoice WHERE branch_id = :b AND inv_finyr = :f", array(':b' => (int)$branch_id, ':f' => $finyr));
	$code = db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$branch_id));
	return array('inv_finyr' => $finyr, 'inv_slno' => $no, 'inv_refno' => 'INV/' . leadingZeros($no, 4) . '/BIE/' . $code . '/' . $finyr);
}

function fnInvoiceInsert($conn, $table, $row)
{
	$conn->prepare("INSERT INTO " . $table . " (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
	return $conn->lastInsertId();
}

// Draft, Update and Save Invoice of the three forms. $source_id: the quotation / DC of a new invoice. Returns the invoice number.
// Only $final reduces the stock, and after it the invoice is locked, so the stock goes down once
function fnInvoiceSave($conn, $type, $inv_id, $source_id, $final)
{
	fnSaveLock($conn, 'invoice');
	db_begin($conn);
	$inv = false;
	$src = false;
	if ($inv_id > 0) {
		$inv = $conn->query("SELECT * FROM tbl_invoice WHERE inv_id = " . (int)$inv_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		$locked = fnInvoiceLocked($inv, $type);
		if ($locked != '') {
			throw new SaveRefused($locked);
		}
		fnEditStampCheck($conn, 'INVOICE', $inv_id);
	} elseif ($type != 'I') {
		list($src, $no) = fnInvoiceSource($conn, $type, $source_id);
		if ($no != '') {
			throw new SaveRefused($no);
		}
	}
	$branch_id = $inv ? $inv->branch_id : (int)$_SESSION['_user_branch'];

	// customer: chosen on the direct form, else that of the quotation / DC
	$supp_id = (int)$_REQUEST['supp_id'];
	$own = $inv ? $inv->supp_id : ($src ? $src->supp_id : 0);
	if ($type != 'I' && $supp_id != $own) {
		throw new SaveRefused("Invoice not saved - the customer must be the one of the " . ($type == 'Q' ? 'quotation' : 'DC') . "..!");
	}
	if ($supp_id <= 0 || ($supp_id != $own && db_value($conn, "SELECT COUNT(*) FROM mst_supplier_new WHERE supp_id = :s AND supp_type = 'C' AND supp_status = 1", array(':s' => $supp_id)) == 0)) {
		throw new SaveRefused("Invoice not saved - select the customer..!");
	}
	$cus_branch = isset($_REQUEST['branch_id']) ? (int)$_REQUEST['branch_id'] : 0;
	if ($cus_branch > 0 && db_value($conn, "SELECT COUNT(*) FROM mst_customer_branch WHERE branch_id = :b AND supp_id = :s", array(':b' => $cus_branch, ':s' => $supp_id)) == 0) {
		throw new SaveRefused("Invoice not saved - select the Customer Branch again..!");
	}
	$charge = trim((string)$_REQUEST['inv_trans_charge']);
	if (trim((string)$_REQUEST['inv_mode_of_trans']) == '' || trim((string)$_REQUEST['inv_vechicle_no']) == '' || !is_numeric($charge) || $charge < 0) {
		throw new SaveRefused("Invoice not saved - enter the Mode of Transport, Vehicle No and Transport Charges..!");
	}

	// lines: typed on the direct form, else copied from the quotation / DC when the invoice is made and never changed after
	$new_lines = true;
	if ($type == 'I') {
		$lines = fnInvoicePostedLines($conn, $inv, $branch_id, $supp_id);
	} elseif ($inv) {
		$new_lines = false;
		$lines = $conn->query("SELECT * FROM tbl_invoice_details WHERE inv_id = " . (int)$inv_id . " ORDER BY details_id")->fetchAll(PDO::FETCH_ASSOC);
	} else {
		$lines = fnInvoiceSourceLines($conn, $type, $src);
	}
	$amount = $net = 0;
	foreach ($lines as $l) {
		if ((float)$l['inv_qty'] <= 0 || (float)$l['unit_price'] <= 0) {
			throw new SaveRefused("Invoice not saved - no price or quantity for " . db_value($conn, "SELECT item_code FROM tbl_item_details WHERE item_id = :i", array(':i' => $l['item_id'])) . "..!");
		}
		$amount += $l['inv_value'];
		$net += $l['net_value'];
	}
	if (count($lines) == 0) {
		throw new SaveRefused("Invoice not saved - it has no items..!");
	}

	// charges below the items: typed on the DC form, copied from the quotation, none on the direct form
	$packs = array();
	if ($type == 'D') {
		foreach (fnPostedCharges($conn, $amount, 'Invoice') as $c) {
			$packs[] = array('inv_pack_decp' => $c['id'], 'inv_pack_percent' => $c['type'], 'inv_pack_text' => $c['text'], 'inv_pack_taxable_val' => $c['taxable'], 'gst_id' => $c['hsn'],
				'inv_pack_vat' => $c['vat'], 'inv_pack_value' => $c['tax'], 'inv_pack_total' => $c['total']);
		}
	} elseif ($type == 'Q') {
		$sql = $inv ? "SELECT inv_pack_decp, inv_pack_percent, inv_pack_text, inv_pack_taxable_val, gst_id, inv_pack_vat, inv_pack_value, inv_pack_total FROM tbl_invoice_pack_details WHERE inv_id = " . (int)$inv_id . " ORDER BY pack_inv_details_id"
			: "SELECT quo_pack_decp AS inv_pack_decp, quo_pack_percent AS inv_pack_percent, quo_pack_text AS inv_pack_text, quo_pack_taxable_val AS inv_pack_taxable_val, gst_id, quo_pack_vat AS inv_pack_vat,
			   quo_pack_value AS inv_pack_value, quo_pack_total AS inv_pack_total FROM tbl_quo_pack_details WHERE quo_id = " . (int)$src->id . " ORDER BY pack_quo_details_id";
		$packs = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	}
	foreach ($packs as $p) {
		$net += $p['inv_pack_total'];
	}
	$total = round($net);	// to the rupee, as printed on the invoice

	$head = array('supp_id' => $supp_id, 'cus_branch_id' => $cus_branch, 'inv_remarks' => mb_substr((string)$_REQUEST['inv_remarks'], 0, 500), 'inv_mode_of_trans' => trim($_REQUEST['inv_mode_of_trans']),
		'inv_vechicle_no' => trim($_REQUEST['inv_vechicle_no']), 'inv_trans_charge' => $charge, 'inv_tot_value' => $total, 'inv_bal_value' => $total, 'inv_status' => $final ? 1 : 0,
		'modify_date_time' => date('Y-m-d H:i:s'), 'modify_by' => $_SESSION['_user_id']);
	$cash = array();
	if ($type != 'D') {
		list($pay, $cash) = fnInvoicePayment($conn, $total);
		$head += $pay;
	}
	if ($type == 'I') {
		$dc = (string)$_REQUEST['inv_dc_date'];
		$d = DateTime::createFromFormat('!Y-m-d', $dc);
		if ($dc !== '' && (!$d || $d->format('Y-m-d') !== $dc || $dc > date('Y-m-d'))) {
			throw new SaveRefused("Invoice not saved - check the DC Date, it cannot be later than today..!");
		}
		$head += array('inv_dc_no' => strtoupper(trim((string)$_REQUEST['inv_dc_no'])), 'inv_dc_date' => $dc === '' ? '0000-00-00' : $dc);
	}
	if ($final && $type != 'D') {	// the goods of a DC have left already
		$short = fnInvoiceShort($conn, $lines, $branch_id);
		if ($short != '') {
			throw new SaveRefused("Invoice not saved - not enough stock: " . $short . ". Enter the GRN first or correct the quantity..!");
		}
	}

	if ($inv) {
		$refno = $inv->inv_refno;
		$conn->prepare("UPDATE tbl_invoice SET " . implode(' = ?, ', array_keys($head)) . " = ? WHERE inv_id = " . (int)$inv_id)->execute(array_values($head));
	} else {
		$new = fnInvoiceNewRef($conn, $branch_id);
		$refno = $new['inv_refno'];
		$inv_id = fnInvoiceInsert($conn, 'tbl_invoice', $new + $head + array('inv_date' => date('Y-m-d'), 'branch_id' => $branch_id, 'invoice_type' => $type,
			'quo_id' => $type == 'Q' ? $src->id : 0, 'dc_id' => $type == 'D' ? $src->id : 0, 'so_id' => $type == 'D' ? $src->so_id : 0));
		if ($type == 'Q') {
			$conn->prepare("UPDATE tbl_quotation SET inv_gen_status = 1, quo_inv_id = ? WHERE quo_id = ?")->execute(array($inv_id, $src->id));
		} elseif ($type == 'D') {
			$conn->prepare("UPDATE tbl_dc SET dc_inv_status = 1, dc_inv_id = ? WHERE dc_id = ?")->execute(array($inv_id, $src->id));
		}
	}
	if ($new_lines) {
		$conn->exec("DELETE FROM tbl_invoice_details WHERE inv_id = " . (int)$inv_id);
		foreach ($lines as $l) {
			fnInvoiceInsert($conn, 'tbl_invoice_details', array('inv_id' => (int)$inv_id) + $l);
		}
	}
	if ($new_lines || $type == 'D') {
		$conn->exec("DELETE FROM tbl_invoice_pack_details WHERE inv_id = " . (int)$inv_id);
		foreach ($packs as $p) {
			fnInvoiceInsert($conn, 'tbl_invoice_pack_details', array('inv_id' => (int)$inv_id) + $p);
		}
	}
	$conn->exec("DELETE FROM tbl_invoice_denomination_details WHERE inv_id = " . (int)$inv_id);
	foreach ($cash as $c) {
		fnInvoiceInsert($conn, 'tbl_invoice_denomination_details', array('inv_id' => (int)$inv_id, 'cash_id' => $c[0], 'den_name' => $c[1], 'den_count' => $c[2], 'den_total' => $c[3]));
	}

	if ($final) {
		foreach ($lines as $l) {
			fnApplyStockMovement($conn, array('item_id' => $l['item_id'], 'branch_id' => $branch_id, 'dir' => 'O', 'qty' => $l['inv_qty'], 'trans_type' => STOCK_TRANS_INV, 'trans_id' => $inv_id,
				'item_price' => db_value($conn, "SELECT item_selling_price FROM tbl_item_details WHERE item_id = :i", array(':i' => $l['item_id'])), 'remarks' => 'Invoice'));
		}
	}
	db_commit($conn);
	return $refno;
}

// the whole save request of a form: checks, save, message, back to the list. $page: the form's own address
function fnInvoicePost($conn, $type, $page, $csrf)
{
	$new = isset($_POST['SAVE']) || isset($_POST['Draft']);
	$final = !$new && isset($_POST['FINALIZE']);
	if (!$new && !$final && !isset($_POST['UPDATE'])) {
		return;
	}
	if (!csrf_check($csrf)) {
		csrf_fail('invoice_list.php');
	}
	$inv_id = $new ? 0 : max(0, (int)$_POST['txtHid']);
	$from = $type == 'Q' ? 'quo_id' : 'dc_id';
	$source_id = $new && $type != 'I' ? (int)$_POST[$from] : 0;
	try {
		if (!$new && $inv_id == 0) {
			throw new SaveRefused("Invoice not found..!");
		}
		$refno = fnInvoiceSave($conn, $type, $inv_id, $source_id, $final);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, $page . ($inv_id > 0 ? '?inv_id=' . $inv_id : ($source_id > 0 ? '?' . $from . '=' . $source_id : '')));
	}
	$_SESSION['_msg'] = $refno . ($final ? " saved, stock reduced..!" : " saved as draft..!");
	header("location:invoice_list.php");
	die();
}

// opening a form on an invoice or a quotation / DC that cannot be edited or invoiced: back to the list with the reason
function fnInvoiceOpen($conn, $type)
{
	$id = empty($_REQUEST['inv_id']) ? 0 : (int)$_REQUEST['inv_id'];
	$from = $type == 'Q' ? 'quo_id' : 'dc_id';
	$src = $type == 'I' || empty($_REQUEST[$from]) ? 0 : (int)$_REQUEST[$from];
	$no = '';
	if ($id > 0) {
		$no = fnInvoiceLocked($conn->query("SELECT * FROM tbl_invoice WHERE inv_id = " . $id)->fetch(PDO::FETCH_OBJ), $type);
	} elseif ($type != 'I') {
		list(, $no) = fnInvoiceSource($conn, $type, $src);
	}
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {	// keep the reason of a save refused just now
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:" . ($id > 0 || $type == 'I' ? 'invoice_list.php' : ($type == 'Q' ? 'lst_quotation.php' : 'dc_list.php')));
		die();
	}
}
