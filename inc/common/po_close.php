<?php
// 2026-12-17 PO Close rules, used by po_close.php (list), po_close_add.php (send for approval), po_close_view.php (approve,
//            delete) and the PO screens that show a closed PO. Same flow as Benzear's PO Close (agreed with Pravin 17-12-2026):
// - only approved POs with qty still to come are offered - with no GRN yet or partly received (one screen for close / cancel;
//   a PO not approved yet keeps its own reject / revoke).
// - Task Settings PO_CLOSE: V sends the close for approval, nothing changes on the PO until an A user approves it;
//   R takes a close waiting for approval back to draft. An approved close is final - no reopen.
// - on approval the PO reads Completed with a small orange "Closed" badge; no new GRN can be made on it (a draft GRN already
//   entered can still be finished); PO transfers from / to it waiting for approval go back to draft.
// - the PO qty and value are not changed; tbl_po_close_details keeps each line's ordered / received / open qty when closed.

require_once(__DIR__ . "/po_transfer.php");	// fnPtLines - received and pending per PO line

// the orange badge shown under Completed on a closed PO
function fnPcBadge($title = '')
{
	return "<span class='badge' style='background:#ff9800;color:#fff;font-size:70%;'" . ($title != '' ? " title='" . htmlspecialchars($title, ENT_QUOTES) . "'" : "")
		. ">Closed</span>";
}

// is the PO closed by an approved PO Close (false when the column is not there yet)
function fnPcIsClosed($po)
{
	return $po && !empty($po->po_closed_status);
}

// one PO with its supplier, locked when $for_update - null when not found
function fnPcPo($conn, $po_id, $for_update = false)
{
	$st = $conn->prepare("SELECT p.*, s.supp_name FROM tbl_purchase_order p LEFT JOIN mst_supplier_new s ON s.supp_id = p.supp_id WHERE p.po_id = :p"
		. ($for_update ? " FOR UPDATE" : ""));
	$st->execute(array(':p' => (int)$po_id));
	$p = $st->fetch(PDO::FETCH_OBJ);
	return $p ? $p : null;
}

// a close of this PO not approved yet (draft or waiting) - null when none; $exclude: the close being edited / approved
function fnPcWaiting($conn, $po_id, $exclude = 0)
{
	$st = $conn->prepare("SELECT * FROM tbl_po_close WHERE pc_status = 1 AND approve_status = 0 AND po_id = :p AND pc_id <> :x ORDER BY pc_id LIMIT 1");
	$st->execute(array(':p' => (int)$po_id, ':x' => (int)$exclude));
	$c = $st->fetch(PDO::FETCH_OBJ);
	return $c ? $c : null;
}

// approved, unclosed POs of the branch with qty still to come, newest first - po_id => row (with pend, and waiting = a close not approved yet)
function fnPcOpenPos($conn, $branch_id)
{
	$st = $conn->prepare("SELECT p.po_id, p.po_refno, p.po_date, p.po_value, p.grn_status, s.supp_name,
							IFNULL((SELECT SUM(d.po_qty) FROM tbl_purchase_order_details d WHERE d.po_id = p.po_id), 0)
							- IFNULL((SELECT SUM(gd.grn_accepted_qty) FROM tbl_grn g JOIN tbl_grn_details gd ON gd.grn_id = g.grn_id
									  WHERE g.po_id = p.po_id AND g.grn_status = 2 AND g.grn_cancel_status <> 1), 0) AS pend,
							(SELECT MIN(c.pc_refno) FROM tbl_po_close c WHERE c.po_id = p.po_id AND c.pc_status = 1 AND c.approve_status = 0) AS waiting
						  FROM tbl_purchase_order p LEFT JOIN mst_supplier_new s ON s.supp_id = p.supp_id
						  WHERE p.branch_id = :b AND p.po_status = 5 AND p.po_approve_status = 1 AND p.po_closed_status = 0
						  ORDER BY p.po_id DESC");
	$st->execute(array(':b' => (int)$branch_id));
	$out = array();
	foreach ($st->fetchAll(PDO::FETCH_OBJ) as $p) {
		if ((float)$p->pend > 0.0005) {
			$out[$p->po_id] = $p;
		}
	}
	return $out;
}

// steps still open on the PO, shown before saving and kept on the close - each array(text, what the close does with it)
function fnPcSteps($conn, $po_id, $any_received)
{
	$steps = array();
	if (!$any_received) {
		$steps[] = array("Nothing has been received on this PO yet.", "It will still read Completed (Closed) - in effect the PO is cancelled.");
	}
	$r = $conn->query("SELECT GROUP_CONCAT(COALESCE(NULLIF(grn_ref_code, ''), grn_id) SEPARATOR ', ') FROM tbl_grn
					   WHERE po_id = " . (int)$po_id . " AND grn_status < 2 AND grn_cancel_status <> 1")->fetchColumn();
	if ($r) {
		$steps[] = array("GRN in draft: " . $r . ".", "It stays and can still be finished - those goods have come.");
	}
	$r = $conn->query("SELECT GROUP_CONCAT(pt_refno SEPARATOR ', ') FROM tbl_po_transfer WHERE pt_status = 1 AND verify_status = 1 AND approve_status = 0
					   AND (from_po_id = " . (int)$po_id . " OR to_po_id = " . (int)$po_id . ")")->fetchColumn();
	if ($r) {
		$steps[] = array("PO Transfer waiting for approval: " . $r . ".", "It goes back to draft when the close is approved.");
	}
	return $steps;
}

// everything the form shows for one PO - also the check run on save and on approve. Throws when the PO cannot be closed.
function fnPcLoad($conn, $po_id, $for_update = false, $exclude = 0)
{
	$po = fnPcPo($conn, $po_id, $for_update);
	if (!$po) {
		throw new Exception("The PO is not found..!");
	}
	if (fnPcIsClosed($po)) {
		throw new Exception("PO " . $po->po_refno . " is already closed..!");
	}
	if ((int)$po->po_status != 5 || (int)$po->po_approve_status != 1) {
		throw new Exception("PO " . $po->po_refno . " is not approved - a PO not approved yet can be rejected instead..!");
	}
	$w = fnPcWaiting($conn, $po->po_id, $exclude);
	if ($w) {
		throw new Exception("PO " . $po->po_refno . " already has a close " . $w->pc_refno . ($w->verify_status ? " waiting for approval" : " in draft - open it from the PO Close list") . "..!");
	}
	$rows = array();
	$open_total = $open_value = 0;
	$any_received = false;
	foreach (fnPtLines($conn, $po->po_id) as $l) {
		$open = round(max(0, $l->pending), 3);
		$rec = (float)$l->received;
		$st = $rec <= 0.0005 ? 'Pending' : ($open > 0 ? 'Partial' : 'Received');
		$any_received = $any_received || $rec > 0.0005;
		$val = (float)$l->po_qty > 0 ? round((float)$l->net_value * $open / (float)$l->po_qty, 2) : 0;
		list($price) = fnPtPrice($l);
		$open_total += $open;
		$open_value += $val;
		$rows[] = array('details_id' => (int)$l->details_id, 'item_id' => (int)$l->item_id, 'code' => $l->item_purchase_code, 'name' => $l->item_desciption,
			'unit' => $l->po_unit, 'price' => $price, 'po_qty' => (float)$l->po_qty, 'received' => $rec, 'open' => $open, 'open_value' => $val, 'status' => $st);
	}
	if ($open_total <= 0.0005) {
		throw new Exception("PO " . $po->po_refno . " has nothing left to come - it is completed already..!");
	}
	return array('po' => $po, 'rows' => $rows, 'open_value' => round($open_value, 2), 'steps' => fnPcSteps($conn, $po->po_id, $any_received));
}

// one close with its PO and supplier, locked when $for_update - null when not found / deleted
function fnPcGet($conn, $pc_id, $for_update = false)
{
	$st = $conn->prepare("SELECT c.*, p.po_refno, p.po_date, s.supp_name FROM tbl_po_close c LEFT JOIN tbl_purchase_order p ON p.po_id = c.po_id
						  LEFT JOIN mst_supplier_new s ON s.supp_id = c.supp_id WHERE c.pc_id = :id AND c.pc_status = 1" . ($for_update ? " FOR UPDATE" : ""));
	$st->execute(array(':id' => (int)$pc_id));
	$c = $st->fetch(PDO::FETCH_OBJ);
	return $c ? $c : null;
}

// state of a close in words
function fnPcState($c)
{
	if ($c->approve_status == 1) {
		return array('approved', '<span class="badge badge-success">Approved - PO closed</span>');
	}
	if ($c->verify_status == 1) {
		return array('pending', '<span class="badge badge-info">Waiting for approval</span>');
	}
	return array('draft', '<span class="badge badge-secondary">Draft (revoked)</span>');
}

// the close's lines: the PO lines as they are now
function fnPcSaveLines($conn, $pc_id, $rows)
{
	$conn->prepare("DELETE FROM tbl_po_close_details WHERE pc_id = :id")->execute(array(':id' => (int)$pc_id));
	$ins = $conn->prepare("INSERT INTO tbl_po_close_details (pc_id, details_id, item_id, po_unit, unit_price, po_qty, received_qty, closed_qty, closed_value, line_status, created_by)
						   VALUES (:pc, :d, :i, :u, :p, :q, :r, :o, :v, :s, :by)");
	foreach ($rows as $r) {
		$ins->execute(array(':pc' => (int)$pc_id, ':d' => $r['details_id'], ':i' => $r['item_id'], ':u' => (string)$r['unit'], ':p' => $r['price'], ':q' => $r['po_qty'],
			':r' => $r['received'], ':o' => $r['open'], ':v' => $r['open_value'], ':s' => $r['status'], ':by' => (int)$_SESSION['_user_id']));
	}
}

// the steps as text, kept on the close
function fnPcStepsText($steps)
{
	$t = array();
	foreach ($steps as $s) {
		$t[] = $s[0];
	}
	return substr(implode("\n", $t), 0, 1000);
}

// approve: checked again against the PO as it is now, lines written as they are now, the PO marked closed
function fnPcApprove($conn, $pc_id)
{
	$c = fnPcGet($conn, $pc_id, true);
	if (!$c) {
		throw new Exception("PO close not found..!");
	}
	if ($c->approve_status == 1) {
		throw new Exception("This close is already approved..!");
	}
	if ($c->verify_status != 1) {
		throw new Exception("This close is a draft - it is to be sent for approval first..!");
	}
	$data = fnPcLoad($conn, $c->po_id, true, $pc_id);
	$po = $data['po'];
	fnPcSaveLines($conn, $pc_id, $data['rows']);
	$now = date('Y-m-d H:i:s');
	$uid = (int)$_SESSION['_user_id'];

	// PO transfers from / to this PO waiting for approval - back to draft, kept in the revoke log
	$res = $conn->query("SELECT pt_id, pt_refno, from_po_id, to_po_id, verify_status, verify_by, verify_dtm, branch_id FROM tbl_po_transfer
						 WHERE pt_status = 1 AND verify_status = 1 AND approve_status = 0 AND (from_po_id = " . (int)$po->po_id . " OR to_po_id = " . (int)$po->po_id . ") FOR UPDATE")->fetchAll(PDO::FETCH_ASSOC);
	foreach ($res as $t) {
		$conn->prepare("UPDATE tbl_po_transfer SET verify_status = 0, verify_by = 0, verify_dtm = NULL WHERE pt_id = :id")->execute(array(':id' => (int)$t['pt_id']));
		$conn->prepare("INSERT INTO tbl_revoke_log (revoke_doc, task_code, doc_id, doc_ref, branch_id, old_values, revoke_reason, revoked_by, revoked_dtm)
						VALUES ('PT_V', 'PO_TRANSFER', :id, :ref, :b, :old, :reason, :by, :dtm)")
			->execute(array(':id' => (int)$t['pt_id'], ':ref' => $t['pt_refno'], ':b' => (int)$t['branch_id'], ':old' => json_encode($t),
				':reason' => 'PO ' . $po->po_refno . ' closed by ' . $c->pc_refno, ':by' => $uid, ':dtm' => $now));
	}

	$conn->prepare("UPDATE tbl_purchase_order SET po_closed_status = 1, po_close_id = :c WHERE po_id = :p")->execute(array(':c' => (int)$pc_id, ':p' => (int)$po->po_id));
	$conn->prepare("UPDATE tbl_po_close SET po_value = :v, open_value = :o, approve_status = 1, approve_by = :by, approve_dtm = :dtm WHERE pc_id = :id")
		->execute(array(':v' => (float)$po->po_value, ':o' => $data['open_value'], ':by' => $uid, ':dtm' => $now, ':id' => (int)$pc_id));
	return array($c->pc_refno, count($res));
}

// approved closes by PO id - po_id => array(refno, reason, date), for the PO list / report / print
function fnPcClosedInfo($conn, $po_ids)
{
	$ids = array_filter(array_map('intval', (array)$po_ids));
	$out = array();
	if (!$ids) {
		return $out;
	}
	try {
		$res = $conn->query("SELECT po_id, pc_id, pc_refno, pc_reason, approve_dtm FROM tbl_po_close WHERE pc_status = 1 AND approve_status = 1
							 AND po_id IN (" . implode(',', $ids) . ")");
		foreach ($res->fetchAll(PDO::FETCH_OBJ) as $r) {
			$out[(int)$r->po_id] = $r;
		}
	} catch (Exception $e) {
		// db/post_upload_171226_po_close.sql not run yet
	}
	return $out;
}
