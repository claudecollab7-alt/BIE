<?php
// 2026-12-24 Purchase Order rules, checked on the server at every save: direct_purchase_order.php (new / edit / send for approval)
// and po_prepare_print.php (Generate PO). Refusals are SaveRefused (inc/common/save_guard.php)

// next PO number of the financial year - one series for all branches, as Generate PO always did
function fnPoNextNo($conn, $finyr)
{
	return 1 + (int)db_value($conn, "SELECT MAX(po_slno) FROM tbl_purchase_order WHERE po_finyr = :f", array(':f' => $finyr));
}

// number, year and reference of a new PO of this branch
function fnPoNewRef($conn, $branch_id)
{
	$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
	$no = fnPoNextNo($conn, $finyr);
	$code = db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$branch_id));
	return array('finyr' => $finyr, 'slno' => $no, 'refno' => 'PO/' . leadingZeros($no, 4) . '/BIE/' . $code . '/' . $finyr);
}

// may the user change this PO now: '' or the reason
function fnPoLocked($conn, $po)
{
	if (!$po) {
		return "PO not found..!";
	}
	if (!fnTaskCan('PURCHASE_ORDER', 'C', $po->branch_id)) {
		return "You are not allowed to change PO " . $po->po_refno . "..!";
	}
	if ($po->po_status == 3) {
		return "PO " . $po->po_refno . " is waiting for approval - it cannot be changed..!";
	}
	if ($po->po_status == 5 || $po->po_approve_status == 1) {
		return "PO " . $po->po_refno . " is approved - it cannot be changed. The approver can revoke it first..!";
	}
	if ((int)db_value($conn, "SELECT COUNT(*) FROM tbl_grn WHERE po_id = :p AND grn_cancel_status <> 1", array(':p' => (int)$po->po_id)) > 0) {
		return "A GRN is made on PO " . $po->po_refno . " - it cannot be changed..!";
	}
	return '';
}

// price of an item for a PO of this branch, from the item's first stock row as on every screen
function fnPoItemPrice($conn, $item_id, $branch_id)
{
	$item = $conn->query("SELECT i.item_purchase_code, u.uom_code, IFNULL(h.igst, 0) AS igst FROM tbl_item_details i LEFT JOIN mst_uom u ON u.uom_id = i.item_uom
						  LEFT JOIN mst_hsn h ON h.hsn_id = i.item_hsn AND h.hsn_status = 1 WHERE i.item_id = " . (int)$item_id)->fetch(PDO::FETCH_OBJ);
	if (!$item) {
		return false;
	}
	$b = $conn->query("SELECT branch_item_price, branch_item_discount, branch_item_cost_price FROM mst_branch WHERE branch_id = " . (int)$branch_id)->fetch(PDO::FETCH_OBJ);
	$s = $conn->query("SELECT * FROM tbl_item_stock WHERE item_id = " . (int)$item_id . " ORDER BY stock_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
	$v = function ($f) use ($s) {
		return $s && isset($s[$f]) ? $s[$f] : 0;
	};
	return (object)array('code' => $item->item_purchase_code, 'unit' => $item->uom_code, 'vat' => $item->igst,
		'item_price' => $v($b->branch_item_price), 'discount' => $v($b->branch_item_discount), 'cost' => $v($b->branch_item_cost_price));
}

// the amounts of one line
function fnPoAmounts($qty, $cost, $vat)
{
	$amount = round((float)$cost * (float)$qty, 2);
	$tax = round($amount * (float)$vat / 100, 2);
	$half = round($tax / 2, 2);
	return array(':po_value' => $amount, ':cgst_per' => $vat / 2, ':cgst_val' => $half, ':sgst_per' => $vat / 2, ':sgst_val' => $half,
		':igst_per' => $vat, ':igst_val' => $tax, ':tax_value' => $tax, ':net_value' => round($amount + $tax, 2));
}

function fnPoAddLine($conn, $po_id, $line)
{
	$line[':po_id'] = $po_id;
	$cols = array_map(function ($k) { return substr($k, 1); }, array_keys($line));
	$conn->prepare("INSERT INTO tbl_purchase_order_details (" . implode(', ', $cols) . ") VALUES (" . implode(', ', array_keys($line)) . ")")->execute($line);
	return $line[':net_value'];
}

// the posted lines. Item, qty and the price seen by the user come from the page; the price must be the one already on the PO or
// today's price of the item, and every amount is worked out here
function fnPoPostedLines($conn, $po, $branch_id, $send)
{
	$saved = array();
	if ($po) {
		foreach ($conn->query("SELECT * FROM tbl_purchase_order_details WHERE po_id = " . (int)$po->po_id . " ORDER BY details_id")->fetchAll(PDO::FETCH_OBJ) as $d) {
			$saved[$d->item_id][] = $d;
		}
	}
	$lines = array();
	$seen = array();
	$no_price = array();
	for ($x = 0; $x < fnRowCount('temp_item_id'); $x++) {
		$i = (int)$_REQUEST['temp_item_id'][$x];
		$now = fnPoItemPrice($conn, $i, $branch_id);
		if (!$now) {
			throw new SaveRefused("PO not saved - an item was not found. Remove the line and add it again..!");
		}
		$n = isset($seen[$i]) ? $seen[$i] : 0;
		$seen[$i] = $n + 1;
		$old = isset($saved[$i][$n]) ? $saved[$i][$n] : false;
		if ($n > 0 && !$old) {
			throw new SaveRefused("PO not saved - " . $now->code . " is on the PO twice. Remove one line..!");
		}
		$qty = fnTypedQty($_REQUEST['temp_qty'][$x]);
		if ($qty <= 0) {
			throw new SaveRefused("PO not saved - check the quantity of " . $now->code . "..!");
		}
		$price = (float)$_REQUEST['temp_cost_price'][$x];
		$unit = trim($_REQUEST['temp_unit'][$x]);
		if ($old && abs($price - $old->cost_price) < 0.005 && $unit == trim($old->po_unit)) {
			$l = array(':po_unit' => $old->po_unit, ':item_price' => $old->item_price, ':cost_price' => $old->cost_price, ':discount_per' => $old->discount_per, ':vat' => $old->vat, ':po_prepare_id' => $old->po_prepare_id);
		} elseif (abs($price - $now->cost) < 0.005) {
			$l = array(':po_unit' => $now->unit, ':item_price' => $now->item_price, ':cost_price' => $now->cost, ':discount_per' => $now->discount, ':vat' => $now->vat, ':po_prepare_id' => $po ? $po->po_prepare_id : 0);
		} else {
			throw new SaveRefused("PO not saved - the price of " . $now->code . " is now " . number_format((float)$now->cost, 2) . ". Remove the line and add it again..!");
		}
		if ((float)$l[':cost_price'] <= 0) {
			$no_price[] = $now->code;
		}
		$lines[] = $l + array(':item_id' => $i, ':po_qty' => $qty, ':discount_val' => 0) + fnPoAmounts($qty, $l[':cost_price'], $l[':vat']);
	}
	if (count($lines) == 0) {
		throw new SaveRefused("PO not saved - add at least one item..!");
	}
	if ($send && count($no_price) > 0) {
		throw new SaveRefused("PO not sent - no price for " . implode(', ', $no_price) . ". Set it on the Item Price screen, then remove the line and add it again..!");
	}
	return $lines;
}

// Draft, UPDATE and Send for Approval of the PO form. Returns the PO number
function fnPoSave($conn, $po_id, $send)
{
	fnSaveLock($conn, 'po');
	db_begin($conn);
	$po = false;
	if ($po_id > 0) {
		$po = $conn->query("SELECT * FROM tbl_purchase_order WHERE po_id = " . (int)$po_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		$locked = fnPoLocked($conn, $po);
		if ($locked != '') {
			throw new SaveRefused($locked);
		}
		fnEditStampCheck($conn, 'PO', $po_id);
	}
	$branch_id = $po ? $po->branch_id : (int)$_SESSION['_user_branch'];

	$supp_id = (int)$_REQUEST['supp_id'];
	if (!($po && $po->supp_id == $supp_id && $supp_id > 0)
		&& (int)db_value($conn, "SELECT COUNT(*) FROM mst_supplier_new WHERE supp_id = :s AND supp_type = 'S' AND supp_status = 1 AND supp_approve_status = 1", array(':s' => $supp_id)) == 0) {
		throw new SaveRefused("PO not saved - select an approved supplier..!");
	}
	$d = DateTime::createFromFormat('!Y-m-d', (string)$_REQUEST['po_date']);
	if (!$d || $d->format('Y-m-d') !== $_REQUEST['po_date'] || $_REQUEST['po_date'] > date('Y-m-d')) {
		throw new SaveRefused("PO not saved - enter the PO date, not later than today..!");
	}
	$lines = fnPoPostedLines($conn, $po, $branch_id, $send);

	$now = date('Y-m-d H:i:s');
	$head = array(':po_date' => $_REQUEST['po_date'], ':supp_id' => $supp_id, ':po_remarks' => $_REQUEST['po_remarks'], ':po_approve_id' => fnTaskDefaultUser('PURCHASE_ORDER', 'A', $branch_id),
		':modify_date_time' => $now, ':modify_by' => $_SESSION['_user_id'], ':po_status' => $send ? 3 : 0, ':po_approve_sent_dtm' => $send ? $now : null);
	if ($po) {
		$refno = $po->po_refno;
		$conn->prepare("UPDATE tbl_purchase_order SET po_date = :po_date, supp_id = :supp_id, po_remarks = :po_remarks, po_approve_id = :po_approve_id, modify_date_time = :modify_date_time, modify_by = :modify_by,
			po_status = :po_status, po_approve_sent_dtm = :po_approve_sent_dtm, po_approve_status = 0, po_approve_by = 0, po_approve_remarks = '' WHERE po_id = " . (int)$po_id)->execute($head);
		$conn->exec("DELETE FROM tbl_purchase_order_details WHERE po_id = " . (int)$po_id);
		$conn->exec("DELETE FROM tbl_po_print_details WHERE po_id = " . (int)$po_id);
	} else {
		$new = fnPoNewRef($conn, $branch_id);
		$refno = $new['refno'];
		$conn->prepare("INSERT INTO tbl_purchase_order (po_finyr, po_slno, po_refno, po_type, branch_id, po_date, supp_id, po_remarks, po_approve_id, modify_date_time, modify_by, po_status, po_approve_sent_dtm)
			VALUES (:po_finyr, :po_slno, :po_refno, 'D', :branch_id, :po_date, :supp_id, :po_remarks, :po_approve_id, :modify_date_time, :modify_by, :po_status, :po_approve_sent_dtm)")
			->execute($head + array(':po_finyr' => $new['finyr'], ':po_slno' => $new['slno'], ':po_refno' => $refno, ':branch_id' => $branch_id));
		$po_id = $conn->lastInsertId();
	}
	$total = 0;
	foreach ($lines as $l) {
		$total += fnPoAddLine($conn, $po_id, $l);
	}
	$conn->prepare("UPDATE tbl_purchase_order SET po_value = ? WHERE po_id = ?")->execute(array($total, (int)$po_id));

	// lines printed below the items: delivery, payment, ...
	$pr = $conn->prepare("INSERT INTO tbl_po_print_details (po_id, pr_id, pr_name, pr_desc, pr_sort) SELECT ?, pr_id, pr_name, ?, pr_sort FROM mst_po_print WHERE pr_id = ?");
	for ($x = 0; $x < fnRowCount('temp_pr_id'); $x++) {
		$pr->execute(array((int)$po_id, $_REQUEST['temp_pr_desc'][$x], (int)$_REQUEST['temp_pr_id'][$x]));
	}
	db_commit($conn);
	return $refno;
}

// Generate PO: one draft PO for each supplier of the lines sent to admin and not ordered yet. Returns the PO numbers
function fnPoGenerate($conn, $dbconn, $prep_id)
{
	fnSaveLock($conn, 'po');
	db_begin($conn);
	$prep = $conn->query("SELECT p.*, s.branch_id, b.branch_name FROM tbl_po_prepare p JOIN tbl_store_indent s ON s.si_id = p.si_id JOIN mst_branch b ON b.branch_id = s.branch_id
						  WHERE p.po_prepare_id = " . (int)$prep_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
	if (!$prep) {
		throw new SaveRefused("PO not generated - the PO Prepare was not found..!");
	}
	if (!fnTaskCan('PURCHASE_ORDER', 'C', $prep->branch_id)) {
		throw new SaveRefused("You are not allowed to generate a PO..!");
	}
	if ($prep->branch_id != $_SESSION['_user_branch']) {
		throw new SaveRefused("This indent is for " . $prep->branch_name . " - select that branch at the top of the page, then generate the PO..!");
	}
	if ($prep->send_to_admin_status != 1) {
		throw new SaveRefused("PO not generated - this PO Prepare is not sent to admin yet..!");
	}
	$open = $conn->query("SELECT d.*, i.item_code, i.item_uom, u.uom_code AS main_code FROM tbl_po_prepare_dets d JOIN tbl_item_details i ON i.item_id = d.item_id LEFT JOIN mst_uom u ON u.uom_id = i.item_uom
						  WHERE d.po_prepare_id = " . (int)$prep_id . " AND d.gen_po_status = 0 AND d.item_prepare_status = 3 AND d.si_qty > 0 ORDER BY d.supp_id, d.item_id")->fetchAll(PDO::FETCH_OBJ);
	if (count($open) == 0) {
		throw new SaveRefused("No PO to generate - every line of this PO Prepare is ordered already..!");
	}
	$over = fnPoPrepareOver($conn, $prep_id, $prep->si_id);
	if ($over != '') {
		throw new SaveRefused("PO not generated - more than the store indent: " . $over . ". Correct it in PO Prepare first..!");
	}

	$no_price = array();
	$by_supp = array();
	foreach ($open as $r) {
		if ($r->supp_id <= 0) {
			throw new SaveRefused("PO not generated - no supplier for " . $r->item_code . ". Select it in PO Prepare first..!");
		}
		$unit = (int)db_value($conn, "SELECT si_unit FROM tbl_store_indent_details WHERE si_id = :s AND item_id = :i LIMIT 1", array(':s' => $prep->si_id, ':i' => $r->item_id));
		if ((float)$r->unit_price <= 0) {	// 2026-11-11 a line with no price takes the price set since, or stops the PO
			$l = fnPoPrepareLine($conn, $dbconn, $prep->si_id, $r->item_id);
			$r->unit_price = $l['unit_price'];
			$r->item_discount = $l['item_discount'];
			if ((float)$r->unit_price <= 0) {
				$no_price[] = $r->item_code . ' (' . $l['missing'] . ')';
			}
		}
		$p = fnPoItemPrice($conn, $r->item_id, $prep->branch_id);
		$r->list_price = $p->item_price;
		$r->vat = $p->vat;
		$r->po_unit = $r->main_code;
		if ($unit > 0 && $unit != $r->item_uom) {	// indented in an extra unit: that unit and its list price
			$x = fnItemUomPrice($conn, $r->item_id, $unit, $prep->branch_id);
			$r->list_price = $x ? $x->item_price : 0;
			$r->po_unit = db_value($conn, "SELECT uom_code FROM mst_uom WHERE uom_id = :u", array(':u' => $unit));
		}
		$by_supp[$r->supp_id][] = $r;
	}
	if (count($no_price) > 0) {
		throw new SaveRefused("PO not generated - no price for: " . implode(', ', array_unique($no_price)) . ". Set it on the Item Price screen and generate again..!");
	}

	$refs = array();
	$now = date('Y-m-d H:i:s');
	$done = $conn->prepare("UPDATE tbl_po_prepare_dets SET gen_po_status = 1, unit_price = ?, price = ROUND(unit_price * si_qty, 2), net_amt = ROUND(price * (1 + gst / 100), 2) WHERE auto_id = ?");
	foreach ($by_supp as $supp_id => $rows) {
		$new = fnPoNewRef($conn, $prep->branch_id);
		$conn->prepare("INSERT INTO tbl_purchase_order (po_finyr, po_slno, po_refno, po_date, po_prepare_id, branch_id, supp_id, po_type, po_remarks, modify_date_time, modify_by, po_status)
			VALUES (?, ?, ?, ?, ?, ?, ?, 'PI-PO', 'Purchase indent based', ?, ?, 0)")
			->execute(array($new['finyr'], $new['slno'], $new['refno'], date('Y-m-d'), (int)$prep_id, $prep->branch_id, $supp_id, $now, $_SESSION['_user_id']));
		$po_id = $conn->lastInsertId();
		$total = 0;
		foreach ($rows as $r) {
			$total += fnPoAddLine($conn, $po_id, array(':po_prepare_id' => (int)$prep_id, ':item_id' => $r->item_id, ':po_qty' => $r->si_qty, ':po_unit' => $r->po_unit, ':cost_price' => $r->unit_price,
				':discount_per' => $r->item_discount, ':discount_val' => 0, ':item_price' => $r->list_price, ':vat' => $r->vat) + fnPoAmounts($r->si_qty, $r->unit_price, $r->vat));
			$done->execute(array($r->unit_price, $r->auto_id));
		}
		$conn->prepare("UPDATE tbl_purchase_order SET po_value = ? WHERE po_id = ?")->execute(array($total, $po_id));
		// other terms typed on the page
		foreach ($conn->query("SELECT auto_id FROM mst_po_settings WHERE status = 1 ORDER BY auto_id")->fetchAll(PDO::FETCH_COLUMN) as $o) {
			$k = 'po_other_' . $o . '_' . $supp_id;
			$conn->prepare("INSERT INTO tbl_purchase_order_others (po_id, po_setting_id, other_val) VALUES (?, ?, ?)")->execute(array($po_id, $o, isset($_POST[$k]) ? $_POST[$k] : ''));
		}
		$refs[] = $new['refno'];
	}
	db_commit($conn);
	return $refs;
}

// items prepared for more than their store indent qty: "CODE (12 for 10)", or ''
function fnPoPrepareOver($conn, $prep_id, $si_id)
{
	$q = $conn->prepare("SELECT i.item_code, SUM(d.si_qty) AS q, (SELECT SUM(s.si_qty) FROM tbl_store_indent_details s WHERE s.si_id = ? AND s.item_id = d.item_id) AS si
						 FROM tbl_po_prepare_dets d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id WHERE d.po_prepare_id = ? GROUP BY d.item_id HAVING ROUND(q - IFNULL(si, 0), 3) > 0");
	$q->execute(array((int)$si_id, (int)$prep_id));
	$over = array();
	foreach ($q->fetchAll(PDO::FETCH_OBJ) as $r) {
		$over[] = $r->item_code . ' (' . fnQty($r->q) . ' for ' . fnQty($r->si) . ')';
	}
	return implode(', ', $over);
}

// PO Prepare: Save (new), Draft and Send to Admin. Lines already on a PO are never touched; the posted lines replace the rest.
// Returns the PO Prepare id
function fnPoPrepareSave($conn, $dbconn, $prep_id, $si_id, $send)
{
	fnSaveLock($conn, 'po');
	db_begin($conn);
	$prep = false;
	if ($prep_id > 0) {
		$prep = $conn->query("SELECT * FROM tbl_po_prepare WHERE po_prepare_id = " . (int)$prep_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		if (!$prep) {
			throw new SaveRefused("PO Prepare not found..!");
		}
		$si_id = $prep->si_id;
	}
	$si = $conn->query("SELECT si_id, si_refno, branch_id, send_purchase_status FROM tbl_store_indent WHERE si_id = " . (int)$si_id)->fetch(PDO::FETCH_OBJ);
	if (!$si || $si->send_purchase_status != 1) {
		throw new SaveRefused("Not saved - this store indent is not sent to purchase..!");
	}
	if ($si->branch_id != $_SESSION['_user_branch'] && !fnTaskCan('PO_PREPARE', 'W')) {
		throw new SaveRefused("Not saved - this store indent belongs to another branch..!");
	}
	if ($prep) {
		if ($prep->send_to_admin_status == 1 && $prep->send_admin_status == 2) {
			throw new SaveRefused("This PO Prepare is sent to admin in full - it cannot be changed..!");
		}
		fnEditStampCheck($conn, 'PO_PREPARE', $prep_id);
	} elseif (db_value($conn, "SELECT COUNT(*) FROM tbl_po_prepare WHERE si_id = :s", array(':s' => (int)$si_id)) > 0) {
		throw new SaveRefused("Not saved - another user has prepared store indent " . $si->si_refno . " already. It is opened below..!");
	}

	$now = date('Y-m-d H:i:s');
	if ($prep) {
		$conn->prepare("UPDATE tbl_po_prepare SET po_prepare_date = ?, po_prepare_remarks = ?, modify_date_time = ?, modify_by = ?, send_to_admin_status = ? WHERE po_prepare_id = ?")
			->execute(array(date('Y-m-d'), mb_substr((string)$_REQUEST['si_remarks'], 0, 250), $now, $_SESSION['_user_id'], $send ? 1 : 0, (int)$prep_id));
		$conn->exec("DELETE FROM tbl_po_prepare_dets WHERE po_prepare_id = " . (int)$prep_id . " AND gen_po_status = 0");
	} else {
		$conn->prepare("INSERT INTO tbl_po_prepare (po_prepare_date, po_prepare_finyr, si_id, po_prepare_remarks, company_id, modify_date_time, modify_by, send_to_admin_status) VALUES (?, ?, ?, ?, 0, ?, ?, 0)")
			->execute(array(date('Y-m-d'), db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1"), (int)$si_id, mb_substr((string)$_REQUEST['si_remarks'], 0, 250), $now, $_SESSION['_user_id']));
		$prep_id = $conn->lastInsertId();
	}

	$ins = $conn->prepare("INSERT INTO tbl_po_prepare_dets (po_prepare_id, si_id, supp_id, item_id, si_qty, uom, uom_code, item_discount, unit_price, price, gst, gst_id, net_amt, item_prepare_status)
		VALUES (:po_prepare_id, :si_id, :supp_id, :item_id, :si_qty, :uom, :uom_code, :item_discount, :unit_price, :price, :gst, :gst_id, :net_amt, :item_prepare_status)");
	$used = array();
	$no_price = array();
	for ($x = 0; $x < fnRowCount('new_item_id'); $x++) {
		$i = (int)trim($_REQUEST['new_item_id'][$x]);
		$supp = (int)$_REQUEST['supp_supp_id'][$x];
		$qty = fnTypedQty($_REQUEST['pi_new_qty'][$x]);
		$code = db_value($conn, "SELECT i.item_code FROM tbl_store_indent_details s JOIN tbl_item_details i ON i.item_id = s.item_id WHERE s.si_id = :s AND s.item_id = :i LIMIT 1", array(':s' => (int)$si_id, ':i' => $i));
		if ($code === '') {
			throw new SaveRefused("Not saved - an item is not on the store indent. Open the page again..!");
		}
		if ($qty < 0) {
			throw new SaveRefused("Not saved - check the quantity of " . $code . "..!");
		}
		if ($supp > 0 && isset($used[$i . '-' . $supp])) {
			throw new SaveRefused("Not saved - " . $code . " has the same supplier twice..!");
		}
		$used[$i . '-' . $supp] = 1;
		if ($qty == 0 && $prep && db_value($conn, "SELECT COUNT(*) FROM tbl_po_prepare_dets WHERE po_prepare_id = :p AND item_id = :i AND gen_po_status = 1", array(':p' => (int)$prep_id, ':i' => $i)) > 0) {
			continue;	// nothing more to order of an item ordered in part
		}
		if ($supp > 0 && db_value($conn, "SELECT COUNT(*) FROM mst_supplier_new WHERE supp_id = :s AND supp_type = 'S'", array(':s' => $supp)) == 0) {
			throw new SaveRefused("Not saved - select the supplier of " . $code . " again..!");
		}
		if ($send && $qty > 0 && $supp <= 0) {
			throw new SaveRefused("Not sent to admin - select the supplier of " . $code . "..!");
		}
		$d = fnPoPrepareDetsData($conn, $dbconn, $si_id, $i, $qty);	// unit, price and GST from the masters
		if ($qty > 0 && (float)$d[':unit_price'] <= 0) {
			$l = fnPoPrepareLine($conn, $dbconn, $si_id, $i);
			$no_price[] = $code . ' (' . $l['missing'] . ')';
		}
		$d[':gst'] = (float)$d[':gst'];
		$ins->execute($d + array(':po_prepare_id' => (int)$prep_id, ':si_id' => (int)$si_id, ':supp_id' => $supp, ':item_id' => $i, ':si_qty' => $qty, ':item_prepare_status' => $qty > 0 ? ($send ? 3 : 2) : 1));
	}
	$over = fnPoPrepareOver($conn, $prep_id, $si_id);
	if ($over != '') {
		throw new SaveRefused("Not saved - qty more than the store indent: " . $over . "..!");
	}
	if ($send) {
		// 2026-11-11 a line to order with no price stops the send - it went into the PO at 0
		if (count($no_price) > 0) {
			throw new SaveRefused("Not sent to admin - no price for: " . implode(', ', array_unique($no_price)) . ". Set it on the Item Price screen and send again..!");
		}
		$q = array(':p' => (int)$prep_id);
		if ((float)db_value($conn, "SELECT SUM(si_qty) FROM tbl_po_prepare_dets WHERE po_prepare_id = :p AND gen_po_status = 0", $q) <= 0) {
			throw new SaveRefused("Not sent to admin - enter the quantity of at least one item..!");
		}
		$full = round((float)db_value($conn, "SELECT SUM(si_qty) FROM tbl_po_prepare_dets WHERE po_prepare_id = :p", $q) - (float)db_value($conn, "SELECT SUM(si_qty) FROM tbl_store_indent_details WHERE si_id = :s", array(':s' => (int)$si_id)), 3) == 0;
		$conn->prepare("UPDATE tbl_po_prepare SET send_admin_status = ? WHERE po_prepare_id = ?")->execute(array($full ? 2 : 1, (int)$prep_id));
	}
	db_commit($conn);
	return $prep_id;
}
