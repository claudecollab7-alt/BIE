<?php
// 2026-12-09 PO Transfer rules and moves, used by po_transfer.php (save / send for approval) and po_transfer_view.php
//            (approve - checked again, then applied). Moved here from po_transfer.php of 2026-12-01.
// Rules: only qty not yet received moves (ordered less accepted in saved GRNs), less what other transfers waiting for
// approval ask for; target supplier must supply the item or have it on the PO already (same unit); rejected POs and
// POs with a draft GRN are refused; price / discount given are the target line's (whole line).
// 2026-12-17 POs closed by PO Close are refused (inc/common/po_close.php).
// Old POs (2023-24) keep the rate in cost_price with item_price 0 - that rate is used for them.

// status text of a PO for the dropdowns / headers
function fnPtStatus($po_status, $grn_status)
{
	$s = array(0 => 'Draft', 1 => 'In Verification', 2 => 'Verification Rejected', 3 => 'In Approval', 4 => 'Approval Rejected', 5 => 'Approved');
	$g = array(0 => 'no GRN', 1 => 'part received', 2 => 'received');
	return (isset($s[$po_status]) ? $s[$po_status] : '') . ', ' . (isset($g[$grn_status]) ? $g[$grn_status] : '');
}

// lines of a PO with item details; received (accepted in saved GRNs) is shared out over the item's lines in order,
// so each line knows what of it is still pending; less what transfers waiting for approval hold (not $exclude_pt)
function fnPtLines($conn, $po_id, $exclude_pt = 0)
{
	$st = $conn->prepare("SELECT d.*, i.item_purchase_code, i.item_desciption, i.supp_id AS item_supp_ids, i.current_supp_id
						  FROM tbl_purchase_order_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
						  WHERE d.po_id = :p ORDER BY d.details_id");
	$st->execute(array(':p' => (int)$po_id));
	$lines = $st->fetchAll(PDO::FETCH_OBJ);
	$acc = array();
	$st = $conn->prepare("SELECT gd.grn_item_id, SUM(gd.grn_accepted_qty) AS q FROM tbl_grn g JOIN tbl_grn_details gd ON gd.grn_id = g.grn_id
						  WHERE g.po_id = :p AND g.grn_status = 2 AND g.grn_cancel_status <> 1 GROUP BY gd.grn_item_id");
	$st->execute(array(':p' => (int)$po_id));
	foreach ($st->fetchAll(PDO::FETCH_OBJ) as $r) {
		$acc[$r->grn_item_id] = (float)$r->q;
	}
	$held = fnPtHeld($conn, $po_id, $exclude_pt);
	foreach ($lines as $l) {
		$left = isset($acc[$l->item_id]) ? $acc[$l->item_id] : 0;
		$l->received = round(min((float)$l->po_qty, max($left, 0)), 3);
		$l->pending = round((float)$l->po_qty - $l->received, 3);
		$l->held = isset($held[$l->details_id]) ? $held[$l->details_id] : 0;
		$l->can_move = round(max($l->pending - $l->held, 0), 3);
		$acc[$l->item_id] = $left - $l->received;
	}
	return $lines;
}

// qty of each line of a PO asked for by transfers waiting for approval: details_id => qty
function fnPtHeld($conn, $po_id, $exclude_pt = 0)
{
	$held = array();
	try {
		$st = $conn->prepare("SELECT d.from_details_id, SUM(d.move_qty) AS q FROM tbl_po_transfer_details d JOIN tbl_po_transfer t ON t.pt_id = d.pt_id
							  WHERE t.from_po_id = :p AND t.pt_status = 1 AND t.verify_status = 1 AND t.approve_status = 0 AND t.pt_id <> :x
							  GROUP BY d.from_details_id");
		$st->execute(array(':p' => (int)$po_id, ':x' => (int)$exclude_pt));
		foreach ($st->fetchAll(PDO::FETCH_OBJ) as $r) {
			$held[$r->from_details_id] = round((float)$r->q, 3);
		}
	} catch (Exception $e) {
		// approval columns not there yet (db/post_upload_091226_debit_note_po_transfer_approval.sql not run)
	}
	return $held;
}

// does the supplier supply the item (item master supplier list or current supplier)
function fnPtSupplies($line, $supp_id)
{
	$ids = array_map('trim', explode(',', (string)$line->item_supp_ids));
	return in_array((string)(int)$supp_id, $ids, true) || (int)$line->current_supp_id == (int)$supp_id;
}

// price and discount a line really has: old POs (2023-24) kept the rate in cost_price with item_price 0
function fnPtPrice($l)
{
	return ((float)$l->item_price > 0) ? array((float)$l->item_price, (float)$l->discount_per) : array((float)$l->cost_price, 0.0);
}

// values of a line for qty / price / discount; tax and the GST split are scaled from the template line, so each PO
// keeps the way its lines were stored (PO Prepare lines keep tax inside the net value, direct PO lines store it)
function fnPtValues($tpl, $qty, $price, $disc)
{
	$cost = round($price * (1 - $disc / 100), 2);
	$pv = round($qty * $cost, 2);
	$net = round($pv * (1 + (float)$tpl->vat / 100), 2);
	$ratio = ((float)$tpl->po_value > 0) ? $pv / (float)$tpl->po_value : null;
	$scale = function ($v) use ($ratio, $net, $pv) {
		return $ratio !== null ? round((float)$v * $ratio, 2) : ((float)$v != 0 ? round($net - $pv, 2) : 0);
	};
	return array(
		':po_qty' => $qty, ':item_price' => $price, ':discount_per' => $disc, ':cost_price' => $cost,
		':discount_val' => ((float)$tpl->discount_val != 0 ? round(($price - $cost) * $qty, 2) : 0),
		':cgst_val' => $scale($tpl->cgst_val), ':sgst_val' => $scale($tpl->sgst_val), ':igst_val' => $scale($tpl->igst_val),
		':po_value' => $pv, ':tax_value' => $scale($tpl->tax_value), ':net_value' => $net
	);
}

// PO value = its lines' net values; GRN status from what is still pending (no lines left = nothing pending)
function fnPtPoTotals($conn, $po_id)
{
	$value = (float)$conn->query("SELECT IFNULL(SUM(net_value), 0) FROM tbl_purchase_order_details WHERE po_id = " . (int)$po_id)->fetchColumn();
	$lines = fnPtLines($conn, $po_id);
	$has_grn = (int)$conn->query("SELECT COUNT(*) FROM tbl_grn WHERE po_id = " . (int)$po_id . " AND grn_status = 2 AND grn_cancel_status <> 1")->fetchColumn();
	$pend = 0;
	foreach ($lines as $l) {
		$pend += $l->pending;
	}
	$grn_status = count($lines) == 0 ? 2 : ($has_grn == 0 ? 0 : ($pend > 0 ? 1 : 2));
	$conn->prepare("UPDATE tbl_purchase_order SET po_value = :v, grn_status = :g WHERE po_id = :p")
		->execute(array(':v' => round($value, 2), ':g' => $grn_status, ':p' => (int)$po_id));
	return round($value, 2);
}

// both POs locked (in id order) and checked; returns array(from, to)
function fnPtLockPos($conn, $from_id, $to_id)
{
	$from_id = (int)$from_id;
	$to_id = (int)$to_id;
	$st = $conn->query("SELECT * FROM tbl_purchase_order WHERE po_id IN (" . $from_id . ", " . $to_id . ") ORDER BY po_id FOR UPDATE");
	$pos = array();
	foreach ($st->fetchAll(PDO::FETCH_OBJ) as $p) {
		$pos[$p->po_id] = $p;
	}
	if ($from_id == $to_id || !isset($pos[$from_id]) || !isset($pos[$to_id])) {
		throw new Exception("Select two different POs..!");
	}
	$from = $pos[$from_id];
	$to = $pos[$to_id];
	if ($from->branch_id != $to->branch_id) {
		throw new Exception("Both POs must be of the same branch..!");
	}
	if (in_array((int)$from->po_status, array(2, 4)) || in_array((int)$to->po_status, array(2, 4))) {
		throw new Exception("A rejected PO cannot be part of a transfer..!");
	}
	// 2026-12-17 a PO closed by PO Close takes no transfer
	foreach (array($from, $to) as $p) {
		if (!empty($p->po_closed_status)) {
			throw new Exception("PO " . $p->po_refno . " is closed (PO Close) - it cannot be part of a transfer..!");
		}
	}
	$draft = $conn->query("SELECT GROUP_CONCAT(grn_ref_code) FROM tbl_grn WHERE po_id IN (" . $from_id . ", " . $to_id . ") AND grn_status < 2 AND grn_cancel_status <> 1")->fetchColumn();
	if ($draft) {
		throw new Exception("Draft GRN " . $draft . " is open on these POs - save or cancel it first..!");
	}
	return array($from, $to);
}

// the lines asked for, checked against the POs as they are now: $asked = list of array(details_id, qty, price, disc)
// as typed; returns the moves (line, qty, price, disc). $exclude_pt: the transfer being saved again / approved.
function fnPtCheck($conn, $from, $to, $asked, $exclude_pt = 0)
{
	$src = array();
	foreach (fnPtLines($conn, $from->po_id, $exclude_pt) as $l) {
		$src[$l->details_id] = $l;
	}
	$tgt_by_item = array();
	foreach (fnPtLines($conn, $to->po_id) as $l) {
		if (!isset($tgt_by_item[$l->item_id])) {
			$tgt_by_item[$l->item_id] = $l;
		}
	}
	$moves = array();
	$item_price = array();
	foreach ($asked as $a) {
		list($did, $qty_in, $price_in, $disc_in) = array((int)$a[0], trim((string)$a[1]), trim((string)$a[2]), trim((string)$a[3]));
		if ($qty_in === '' || (float)$qty_in == 0) {
			continue;
		}
		if (!isset($src[$did])) {
			throw new Exception("A line is no longer on " . $from->po_refno . " - make the transfer again..!");
		}
		$l = $src[$did];
		$code = $l->item_purchase_code;
		if (!preg_match('/^\d+(\.\d{1,3})?$/', $qty_in)) {
			throw new Exception($code . ": transfer qty must be a number above 0 (up to 3 decimals)..!");
		}
		$qty = round((float)$qty_in, 3);
		if ($qty > $l->can_move) {
			throw new Exception($code . ": only " . fnQty($l->can_move) . " can be moved (" . fnQty($l->received) . " received"
				. ($l->held > 0 ? ", " . fnQty($l->held) . " asked for by another transfer waiting for approval" : "") . ")..!");
		}
		if (!preg_match('/^\d+(\.\d{1,2})?$/', $price_in) || (float)$price_in <= 0) {
			throw new Exception($code . ": price must be above 0 (up to 2 decimals)..!");
		}
		if (!preg_match('/^\d+(\.\d{1,2})?$/', $disc_in) || (float)$disc_in >= 100) {
			throw new Exception($code . ": discount must be from 0 to 99.99 %..!");
		}
		$price = round((float)$price_in, 2);
		$disc = round((float)$disc_in, 2);
		$t = isset($tgt_by_item[$l->item_id]) ? $tgt_by_item[$l->item_id] : null;
		if ($t === null && !fnPtSupplies($l, $to->supp_id)) {
			throw new Exception($code . " is not an item of the supplier of " . $to->po_refno . " - add the supplier to the item first..!");
		}
		if ($t !== null && strtoupper(trim($t->po_unit)) != strtoupper(trim($l->po_unit))) {
			throw new Exception($code . " is on " . $to->po_refno . " in " . $t->po_unit . ", here in " . $l->po_unit . " - units differ..!");
		}
		if (isset($item_price[$l->item_id]) && $item_price[$l->item_id] != $price . '/' . $disc) {
			throw new Exception($code . " is on two lines - give both the same price and discount..!");
		}
		$item_price[$l->item_id] = $price . '/' . $disc;
		$moves[] = array('line' => $l, 'qty' => $qty, 'price' => $price, 'disc' => $disc);
	}
	if (count($moves) == 0) {
		throw new Exception("Enter the qty to transfer on at least one line..!");
	}
	return $moves;
}

// applies checked moves to both POs; returns array(log rows, from value before, after, to value before, after)
function fnPtApply($conn, $from, $to, $moves)
{
	$tgt_by_item = array();
	foreach (fnPtLines($conn, $to->po_id) as $l) {
		if (!isset($tgt_by_item[$l->item_id])) {
			$tgt_by_item[$l->item_id] = $l;
		}
	}
	$from_before = round((float)$from->po_value, 2);
	$to_before = round((float)$to->po_value, 2);
	$upd = $conn->prepare("UPDATE tbl_purchase_order_details SET po_qty = :po_qty, item_price = :item_price, discount_per = :discount_per,
							cost_price = :cost_price, discount_val = :discount_val, cgst_val = :cgst_val, sgst_val = :sgst_val, igst_val = :igst_val,
							po_value = :po_value, tax_value = :tax_value, net_value = :net_value WHERE details_id = :id");
	$ins = $conn->prepare("INSERT INTO tbl_purchase_order_details (po_id, po_prepare_id, item_id, po_qty, po_unit, item_price, cost_price, discount_per,
							discount_val, vat, cgst_per, cgst_val, sgst_per, sgst_val, igst_per, igst_val, po_value, tax_value, net_value)
							VALUES (:po_id, :po_prepare_id, :item_id, :po_qty, :po_unit, :item_price, :cost_price, :discount_per, :discount_val,
							:vat, :cgst_per, :cgst_val, :sgst_per, :sgst_val, :igst_per, :igst_val, :po_value, :tax_value, :net_value)");
	$log = array();
	foreach ($moves as $m) {
		$l = $m['line'];
		// source line: less the moved qty at its own price; a line moved out completely is removed
		$src_after = round((float)$l->po_qty - $m['qty'], 3);
		if ($src_after <= 0) {
			$conn->prepare("DELETE FROM tbl_purchase_order_details WHERE details_id = :id")->execute(array(':id' => $l->details_id));
		} else {
			list($sp, $sd) = fnPtPrice($l);
			$upd->execute(fnPtValues($l, $src_after, $sp, $sd) + array(':id' => $l->details_id));
		}
		// target line: the item's line takes the qty and the price / discount given; else a new line
		$t = isset($tgt_by_item[$l->item_id]) ? $tgt_by_item[$l->item_id] : null;
		if ($t !== null) {
			$to_before_qty = round((float)$t->po_qty, 3);
			$to_after_qty = round($to_before_qty + $m['qty'], 3);
			list($old_price, $old_disc) = fnPtPrice($t);
			$vals = fnPtValues($t, $to_after_qty, $m['price'], $m['disc']);
			$upd->execute($vals + array(':id' => $t->details_id));
			$to_did = $t->details_id;
			foreach ($vals as $k2 => $v2) {	// a second line of the same item adds on
				$prop = substr($k2, 1);
				$t->$prop = $v2;
			}
		} else {
			$to_before_qty = 0;
			$to_after_qty = $m['qty'];
			list($old_price, $old_disc) = fnPtPrice($l);
			$ins->execute(array(':po_id' => $to->po_id, ':po_prepare_id' => (int)$l->po_prepare_id, ':item_id' => $l->item_id, ':po_unit' => $l->po_unit,
				':vat' => $l->vat, ':cgst_per' => $l->cgst_per, ':sgst_per' => $l->sgst_per, ':igst_per' => $l->igst_per)
				+ fnPtValues($l, $m['qty'], $m['price'], $m['disc']));
			$to_did = (int)$conn->lastInsertId();
			$nl = $conn->query("SELECT * FROM tbl_purchase_order_details WHERE details_id = " . $to_did)->fetch(PDO::FETCH_OBJ);
			$tgt_by_item[$l->item_id] = $nl;
		}
		$log[] = array('item_id' => $l->item_id, 'po_unit' => $l->po_unit, 'move_qty' => $m['qty'], 'from_details_id' => $l->details_id,
			'from_qty_before' => (float)$l->po_qty, 'from_qty_after' => max($src_after, 0), 'to_details_id' => $to_did,
			'to_qty_before' => $to_before_qty, 'to_qty_after' => $to_after_qty, 'old_price' => $old_price, 'old_discount' => $old_disc,
			'new_price' => $m['price'], 'new_discount' => $m['disc']);
	}
	$from_after = fnPtPoTotals($conn, $from->po_id);
	$to_after = fnPtPoTotals($conn, $to->po_id);
	return array($log, $from_before, $from_after, $to_before, $to_after);
}

// one transfer with its PO numbers and suppliers
function fnPtGet($conn, $pt_id, $for_update = false)
{
	$st = $conn->prepare("SELECT t.*, f.po_refno AS from_refno, o.po_refno AS to_refno, fs.supp_name AS from_supp, ts.supp_name AS to_supp
						  FROM tbl_po_transfer t LEFT JOIN tbl_purchase_order f ON f.po_id = t.from_po_id LEFT JOIN tbl_purchase_order o ON o.po_id = t.to_po_id
						  LEFT JOIN mst_supplier_new fs ON fs.supp_id = t.from_supp_id LEFT JOIN mst_supplier_new ts ON ts.supp_id = t.to_supp_id
						  WHERE t.pt_id = :id AND t.pt_status = 1" . ($for_update ? " FOR UPDATE" : ""));
	$st->execute(array(':id' => (int)$pt_id));
	$t = $st->fetch(PDO::FETCH_OBJ);
	return $t ? $t : null;
}

// state of a transfer in words
function fnPtState($t)
{
	if ($t->approve_status == 1) {
		return array('approved', '<span class="badge badge-success">Approved</span>');
	}
	if ($t->verify_status == 1) {
		return array('pending', '<span class="badge badge-info">Waiting for approval</span>');
	}
	return array('draft', '<span class="badge badge-secondary">Draft (revoked)</span>');
}

// approve: checked again against the POs as they are now, then applied; before / after kept on the lines
function fnPtApprove($conn, $pt_id)
{
	$t = fnPtGet($conn, $pt_id, true);
	if (!$t) {
		throw new Exception("PO transfer not found..!");
	}
	if ($t->approve_status == 1) {
		throw new Exception("This transfer is already approved..!");
	}
	if ($t->verify_status != 1) {
		throw new Exception("This transfer is a draft - it is to be sent for approval first..!");
	}
	list($from, $to) = fnPtLockPos($conn, $t->from_po_id, $t->to_po_id);
	$st = $conn->prepare("SELECT * FROM tbl_po_transfer_details WHERE pt_id = :p ORDER BY ptd_id");
	$st->execute(array(':p' => (int)$pt_id));
	$rows = $st->fetchAll(PDO::FETCH_OBJ);
	$asked = array();
	foreach ($rows as $r) {
		$asked[] = array($r->from_details_id, fnQty($r->move_qty), number_format($r->req_price, 2, '.', ''), number_format($r->req_discount, 2, '.', ''));
	}
	$moves = fnPtCheck($conn, $from, $to, $asked, $pt_id);
	list($log, $fb, $fa, $tb, $ta) = fnPtApply($conn, $from, $to, $moves);
	$conn->prepare("DELETE FROM tbl_po_transfer_details WHERE pt_id = :p")->execute(array(':p' => (int)$pt_id));
	fnPtSaveLines($conn, $pt_id, $log);
	$conn->prepare("UPDATE tbl_po_transfer SET approve_status = 1, approve_by = :u, approve_dtm = :d, from_value_before = :fb, from_value_after = :fa,
					to_value_before = :tb, to_value_after = :ta, from_supp_id = :fs, to_supp_id = :ts WHERE pt_id = :p")
		->execute(array(':u' => (int)$_SESSION['_user_id'], ':d' => date('Y-m-d H:i:s'), ':fb' => $fb, ':fa' => $fa, ':tb' => $tb, ':ta' => $ta,
			':fs' => $from->supp_id, ':ts' => $to->supp_id, ':p' => (int)$pt_id));
	return $t->pt_refno;
}

// transfer lines: a request (qty, price, discount asked for) or, once approved, with the lines' before / after
function fnPtSaveLines($conn, $pt_id, $rows)
{
	$det = $conn->prepare("INSERT INTO tbl_po_transfer_details (pt_id, item_id, po_unit, move_qty, req_price, req_discount, from_details_id, from_qty_before,
							from_qty_after, to_details_id, to_qty_before, to_qty_after, old_price, old_discount, new_price, new_discount, created_by)
							VALUES (:pt, :i, :u, :q, :rp, :rd, :fd, :fb, :fa, :td, :tb, :ta, :op, :od, :np, :nd, :by)");
	foreach ($rows as $g) {
		$det->execute(array(':pt' => (int)$pt_id, ':i' => $g['item_id'], ':u' => $g['po_unit'], ':q' => $g['move_qty'], ':rp' => $g['new_price'], ':rd' => $g['new_discount'],
			':fd' => $g['from_details_id'], ':fb' => isset($g['from_qty_before']) ? $g['from_qty_before'] : 0, ':fa' => isset($g['from_qty_after']) ? $g['from_qty_after'] : 0,
			':td' => isset($g['to_details_id']) ? $g['to_details_id'] : 0, ':tb' => isset($g['to_qty_before']) ? $g['to_qty_before'] : 0,
			':ta' => isset($g['to_qty_after']) ? $g['to_qty_after'] : 0, ':op' => isset($g['old_price']) ? $g['old_price'] : 0,
			':od' => isset($g['old_discount']) ? $g['old_discount'] : 0, ':np' => $g['new_price'], ':nd' => $g['new_discount'], ':by' => (int)$_SESSION['_user_id']));
	}
}
