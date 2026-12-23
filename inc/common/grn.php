<?php
// 2026-12-23 GRN rules checked on the server at every save (grn_add.php) - the page alone checked them before

// a save refused by a rule: shown to the user, not written to the error log
class GrnRefused extends Exception {}

// GRNs are saved one at a time, so two saved at the same moment cannot take the same number or the same PO qty
// (the database lets go of the lock when the page ends)
function fnGrnLock($conn)
{
	if ((int)$conn->query("SELECT GET_LOCK('bie_grn_save', 15)")->fetchColumn() != 1) {
		throw new GrnRefused("Another GRN is being saved - please try again..!");
	}
}

// next GRN number of the branch in this financial year
function fnGrnNextNo($conn, $finyr, $branch_id)
{
	return 1 + (int)db_value($conn, "SELECT MAX(grn_slno) FROM tbl_grn WHERE grn_finyr = :f AND branch_id = :b", array(':f' => $finyr, ':b' => (int)$branch_id));
}

// may this user work on the GRN / PO: '' or the reason. $grn is false for a new GRN
function fnGrnAccess($po, $grn)
{
	if ($grn) {
		return ($grn->branch_id == $_SESSION['_user_branch'] || fnTaskCan('GRN', 'W')) ? '' : "This GRN belongs to another branch..!";
	}
	if (!$po) {
		return "PO not found..!";
	}
	if ($po->branch_id != $_SESSION['_user_branch'] && !fnTaskCan('PURCHASE_ORDER', 'W')) {
		return "PO " . $po->po_refno . " belongs to another branch..!";
	}
	return $po->po_approve_status == 1 ? '' : "PO " . $po->po_refno . " is not approved - no GRN can be made on it..!";
}

// supplier, dates and bill / DC number, for every button
function fnGrnCheckHead($conn)
{
	$day = function ($k) {
		$d = isset($_REQUEST[$k]) ? DateTime::createFromFormat('!Y-m-d', $_REQUEST[$k]) : false;
		return $d && $d->format('Y-m-d') === $_REQUEST[$k] ? $_REQUEST[$k] : '';
	};
	if ((int)db_value($conn, "SELECT COUNT(*) FROM mst_supplier_new WHERE supp_id = :s", array(':s' => (int)$_REQUEST['supp_id'])) == 0) {
		throw new GrnRefused("GRN not saved - select the supplier..!");
	}
	if ($day('grn_date') == '' || $day('grn_date') > date('Y-m-d')) {
		throw new GrnRefused("GRN not saved - enter the GRN date, not later than today..!");
	}
	if ($day('party_bill_date') == '' || $day('party_bill_date') > date('Y-m-d')) {
		throw new GrnRefused("GRN not saved - enter the party bill date, not later than today..!");
	}
	if (trim($_REQUEST['grn_refno']) == '' && trim($_REQUEST['party_dc_no']) == '') {
		throw new GrnRefused("GRN not saved - enter the party DC number or the party bill number..!");
	}
}

// the posted lines against the PO. Only received and rejected qty are taken from the page; accepted, pending, PO qty and
// unit are worked out here and put back in the posted lists
// (a draft opened again showed its whole PO qty as pending, so the PO stayed Partial after everything was received)
function fnGrnCheckLines($conn, $po_id, $grn_id)
{
	$po = array();
	foreach ($conn->query("SELECT item_id, po_qty, po_unit FROM tbl_purchase_order_details WHERE po_id = " . (int)$po_id . " ORDER BY details_id")->fetchAll(PDO::FETCH_OBJ) as $r) {
		$po[$r->item_id][] = $r;
	}
	$used = fnGrnReceived($conn, $po_id, $grn_id);	// accepted before, then with this GRN
	$num = function ($v) {
		$v = trim((string)$v);
		return $v === '' ? 0 : (is_numeric($v) ? round((float)$v, 3) : -1);
	};
	$rows = array();
	$seen = array();
	$received = 0;
	for ($x = 0; $x < fnRowCount('temp_item_id'); $x++) {
		$i = (int)$_REQUEST['temp_item_id'][$x];
		$n = isset($seen[$i]) ? $seen[$i] : 0;
		if (!isset($po[$i][$n])) {
			throw new GrnRefused("GRN not saved - an item is not on the PO any more. Open the GRN again..!");
		}
		$seen[$i] = $n + 1;
		$rec = $num($_REQUEST['grn_recived_qty'][$x]);
		$rej = $num($_REQUEST['grn_rejected_qty'][$x]);
		if ($rec < 0 || $rej < 0 || $rej > $rec) {
			$code = db_value($conn, "SELECT item_purchase_code FROM tbl_item_details WHERE item_id = :i", array(':i' => $i));
			throw new GrnRefused("GRN not saved - check the received and rejected qty of " . $code . "..!");
		}
		$rows[$x] = array($i, $po[$i][$n], $rec, $rej);
		$used[$i] = (isset($used[$i]) ? $used[$i] : 0) + $rec - $rej;
		$received += $rec;
	}
	if ($received <= 0) {
		throw new GrnRefused("GRN not saved - enter the received qty of at least one item..!");
	}
	foreach ($rows as $x => $r) {
		list($i, $line, $rec, $rej) = $r;
		$take = min($used[$i], (float)$line->po_qty);	// an item on two PO lines fills the first line first
		$used[$i] -= $take;
		$_REQUEST['temp_item_id'][$x] = $i;
		$_REQUEST['order_qty'][$x] = $line->po_qty;
		$_REQUEST['grn_unit'][$x] = $line->po_unit;
		$_REQUEST['grn_recived_qty'][$x] = $rec;
		$_REQUEST['grn_rejected_qty'][$x] = $rej;
		$_REQUEST['grn_accepted_qty'][$x] = round($rec - $rej, 3);
		$_REQUEST['grn_pending_qty'][$x] = round($line->po_qty - $take, 3);
	}
}

// qty accepted per item in the PO's saved GRNs, leaving out one GRN
function fnGrnReceived($conn, $po_id, $grn_id = 0)
{
	$q = $conn->prepare("SELECT d.grn_item_id, SUM(d.grn_accepted_qty) FROM tbl_grn_details d JOIN tbl_grn g ON g.grn_id = d.grn_id
						 WHERE g.po_id = :p AND g.grn_status = 2 AND g.grn_id <> :g GROUP BY d.grn_item_id");
	$q->execute(array(':p' => (int)$po_id, ':g' => (int)$grn_id));
	return array_map('floatval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
}

// PO Completed (2) when every item is received in full, else Partial (1) - from the saved GRNs
function fnGrnSetPoStatus($conn, $po_id)
{
	$got = fnGrnReceived($conn, $po_id);
	$status = 2;
	foreach ($conn->query("SELECT item_id, SUM(po_qty) AS q FROM tbl_purchase_order_details WHERE po_id = " . (int)$po_id . " GROUP BY item_id")->fetchAll(PDO::FETCH_OBJ) as $r) {
		if (round($r->q - (isset($got[$r->item_id]) ? $got[$r->item_id] : 0), 3) > 0) {
			$status = 1;
		}
	}
	$conn->prepare("UPDATE tbl_purchase_order SET grn_status = :s WHERE po_id = :p")->execute(array(':s' => $status, ':p' => (int)$po_id));
}
