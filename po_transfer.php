<?php
// 2026-12-01 new screen - PO Transfer: move the not-yet-received qty of PO lines to another existing PO of the branch
//            (any stage except rejected), target price / discount can be set; PO approvers only; logged in tbl_po_transfer
//            old POs (2023-24) keep the rate in cost_price with price 0 - that rate is used for them

ob_start();
session_start();

require_once("inc/common/userclass.php");

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$branch_id = (int)$_SESSION['_user_branch'];
$can_transfer = fnTaskCan('PURCHASE_ORDER', 'A', $branch_id);

// status text of a PO for the dropdowns / headers
function fnPtStatus($po_status, $grn_status)
{
	$s = array(0 => 'Draft', 1 => 'In Verification', 2 => 'Verification Rejected', 3 => 'In Approval', 4 => 'Approval Rejected', 5 => 'Approved');
	$g = array(0 => 'no GRN', 1 => 'part received', 2 => 'received');
	return (isset($s[$po_status]) ? $s[$po_status] : '') . ', ' . (isset($g[$grn_status]) ? $g[$grn_status] : '');
}

// lines of a PO with item details; received (accepted in saved GRNs) is shared out over the item's lines in order,
// so each line knows what of it is still pending and can move
function fnPtLines($conn, $po_id)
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
	foreach ($lines as $l) {
		$left = isset($acc[$l->item_id]) ? $acc[$l->item_id] : 0;
		$l->received = round(min((float)$l->po_qty, max($left, 0)), 3);
		$l->pending = round((float)$l->po_qty - $l->received, 3);
		$acc[$l->item_id] = $left - $l->received;
	}
	return $lines;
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

if (isset($_POST['TRANSFER'])) {
	if (!csrf_check('po_transfer')) {
		csrf_fail('po_transfer.php');
	}
	$from_id = (int)$_POST['from_po_id'];
	$to_id = (int)$_POST['to_po_id'];
	$back = "po_transfer.php?from=" . $from_id . "&to=" . $to_id;
	try {
		db_begin($conn);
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
		if (!fnTaskCan('PURCHASE_ORDER', 'A', $from->branch_id)) {
			throw new Exception("You are not allowed to transfer PO items - PO approvers only..!");
		}
		if (in_array((int)$from->po_status, array(2, 4)) || in_array((int)$to->po_status, array(2, 4))) {
			throw new Exception("A rejected PO cannot be part of a transfer..!");
		}
		$draft = $conn->query("SELECT GROUP_CONCAT(grn_ref_code) FROM tbl_grn WHERE po_id IN (" . $from_id . ", " . $to_id . ") AND grn_status < 2 AND grn_cancel_status <> 1")->fetchColumn();
		if ($draft) {
			throw new Exception("Draft GRN " . $draft . " is open on these POs - save or cancel it first..!");
		}
		$notes = trim((string)$_POST['pt_notes']);
		if ($notes == '') {
			throw new Exception("Please enter the transfer notes..!");
		}
		if (strlen($notes) > 500) {
			$notes = substr($notes, 0, 500);
		}

		$src = array();
		foreach (fnPtLines($conn, $from_id) as $l) {
			$src[$l->details_id] = $l;
		}
		$tgt_by_item = array();
		foreach (fnPtLines($conn, $to_id) as $l) {
			if (!isset($tgt_by_item[$l->item_id])) {
				$tgt_by_item[$l->item_id] = $l;
			}
		}

		// the lines to move, checked against the PO as it is now
		$moves = array();
		$item_price = array();
		$ids = isset($_POST['details_id']) && is_array($_POST['details_id']) ? $_POST['details_id'] : array();
		foreach ($ids as $k => $did) {
			$qty_in = trim((string)$_POST['move_qty'][$k]);
			if ($qty_in === '' || (float)$qty_in == 0) {
				continue;
			}
			$did = (int)$did;
			if (!isset($src[$did])) {
				throw new Exception("A line is no longer on " . $from->po_refno . " - reload the page..!");
			}
			$l = $src[$did];
			$code = $l->item_purchase_code;
			if (!preg_match('/^\d+(\.\d{1,3})?$/', $qty_in)) {
				throw new Exception($code . ": transfer qty must be a number above 0 (up to 3 decimals)..!");
			}
			$qty = round((float)$qty_in, 3);
			if ($qty > $l->pending) {
				throw new Exception($code . ": only " . fnQty($l->pending) . " can be moved (" . fnQty($l->received) . " already received)..!");
			}
			$price_in = trim((string)$_POST['new_price'][$k]);
			$disc_in = trim((string)$_POST['new_disc'][$k]);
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
				$upd->execute(fnPtValues($t, $to_after_qty, $m['price'], $m['disc']) + array(':id' => $t->details_id));
				$to_did = $t->details_id;
				$t->po_qty = $to_after_qty;	// a second line of the same item adds on
				foreach (fnPtValues($t, $to_after_qty, $m['price'], $m['disc']) as $k2 => $v2) {
					$prop = substr($k2, 1);
					$t->$prop = $v2;
				}
			} else {
				$to_before_qty = 0;
				$to_after_qty = $m['qty'];
				list($old_price, $old_disc) = fnPtPrice($l);
				$ins->execute(array(':po_id' => $to_id, ':po_prepare_id' => (int)$l->po_prepare_id, ':item_id' => $l->item_id, ':po_unit' => $l->po_unit,
					':vat' => $l->vat, ':cgst_per' => $l->cgst_per, ':sgst_per' => $l->sgst_per, ':igst_per' => $l->igst_per)
					+ fnPtValues($l, $m['qty'], $m['price'], $m['disc']));
				$to_did = (int)$conn->lastInsertId();
				$nl = $conn->query("SELECT * FROM tbl_purchase_order_details WHERE details_id = " . $to_did)->fetch(PDO::FETCH_OBJ);
				$nl->item_supp_ids = $l->item_supp_ids;
				$nl->current_supp_id = $l->current_supp_id;
				$tgt_by_item[$l->item_id] = $nl;
			}
			$log[] = array($l->item_id, $l->po_unit, $m['qty'], $l->details_id, (float)$l->po_qty, max($src_after, 0), $to_did, $to_before_qty, $to_after_qty,
				$old_price, $old_disc, $m['price'], $m['disc']);
		}
		$from_after = fnPtPoTotals($conn, $from_id);
		$to_after = fnPtPoTotals($conn, $to_id);

		$finyr = $dbconn->GetSingleReconrd("mst_finyear", "finyr", "finyr_active", 1);
		$slno = (int)$conn->query("SELECT IFNULL(MAX(pt_slno), 0) FROM tbl_po_transfer WHERE branch_id = " . (int)$from->branch_id . " AND pt_finyr = " . $conn->quote($finyr))->fetchColumn() + 1;
		$bcode = $dbconn->GetSingleReconrd("mst_branch", "branch_code", "branch_id", $from->branch_id);
		$refno = 'PT/' . leadingZeros($slno, 4) . '/BIE/' . $bcode . '/' . $finyr;
		$conn->prepare("INSERT INTO tbl_po_transfer (pt_refno, pt_slno, pt_finyr, pt_date, branch_id, from_po_id, to_po_id, from_supp_id, to_supp_id,
						from_value_before, from_value_after, to_value_before, to_value_after, pt_notes, pt_status, created_by)
						VALUES (:r, :s, :f, :d, :b, :fp, :tp, :fs, :ts, :fvb, :fva, :tvb, :tva, :n, 1, :u)")
			->execute(array(':r' => $refno, ':s' => $slno, ':f' => $finyr, ':d' => date('Y-m-d'), ':b' => $from->branch_id, ':fp' => $from_id, ':tp' => $to_id,
				':fs' => $from->supp_id, ':ts' => $to->supp_id, ':fvb' => $from_before, ':fva' => $from_after, ':tvb' => $to_before, ':tva' => $to_after,
				':n' => $notes, ':u' => $_SESSION['_user_id']));
		$pt_id = (int)$conn->lastInsertId();
		$det = $conn->prepare("INSERT INTO tbl_po_transfer_details (pt_id, item_id, po_unit, move_qty, from_details_id, from_qty_before, from_qty_after,
								to_details_id, to_qty_before, to_qty_after, old_price, old_discount, new_price, new_discount, created_by)
								VALUES (:pt, :i, :u, :q, :fd, :fb, :fa, :td, :tb, :ta, :op, :od, :np, :nd, :by)");
		foreach ($log as $g) {
			$det->execute(array(':pt' => $pt_id, ':i' => $g[0], ':u' => $g[1], ':q' => $g[2], ':fd' => $g[3], ':fb' => $g[4], ':fa' => $g[5],
				':td' => $g[6], ':tb' => $g[7], ':ta' => $g[8], ':op' => $g[9], ':od' => $g[10], ':np' => $g[11], ':nd' => $g[12], ':by' => $_SESSION['_user_id']));
		}
		db_commit($conn);
		$_SESSION['_msg'] = "PO Transfer " . $refno . " done - " . count($log) . " line(s) moved to " . $to->po_refno . "..!";
		header("location:po_transfer.php");
		die();
	} catch (Exception $e) {
		db_rollback($conn);
		if (substr($e->getMessage(), -3) !== '..!') {	// a refusal is not an error
			fnLogError($e);
		}
		$_SESSION['_msg_err'] = str_replace("'", "", $e->getMessage());
	}
	header("location:" . $back);
	die();
}

// ---------- page ----------
$from_id = isset($_GET['from']) ? (int)$_GET['from'] : 0;
$to_id = isset($_GET['to']) ? (int)$_GET['to'] : 0;
$pos = array();
$from = $to = null;
$src_lines = $tgt_lines = array();
$blocks = array();
if ($can_transfer) {
	// POs of the branch not rejected, with what is still pending
	$st = $conn->prepare("SELECT p.po_id, p.po_refno, p.po_date, p.po_status, p.grn_status, p.po_value, p.supp_id, p.branch_id, s.supp_name,
							IFNULL((SELECT SUM(d.po_qty) FROM tbl_purchase_order_details d WHERE d.po_id = p.po_id), 0)
							- IFNULL((SELECT SUM(gd.grn_accepted_qty) FROM tbl_grn g JOIN tbl_grn_details gd ON gd.grn_id = g.grn_id
									  WHERE g.po_id = p.po_id AND g.grn_status = 2 AND g.grn_cancel_status <> 1), 0) AS pend
						  FROM tbl_purchase_order p LEFT JOIN mst_supplier_new s ON s.supp_id = p.supp_id
						  WHERE p.branch_id = :b AND p.po_status NOT IN (2, 4) ORDER BY p.po_id DESC");
	$st->execute(array(':b' => $branch_id));
	foreach ($st->fetchAll(PDO::FETCH_OBJ) as $p) {
		$pos[$p->po_id] = $p;
	}
	if ($from_id > 0 && isset($pos[$from_id])) {
		$from = $pos[$from_id];
		$src_lines = fnPtLines($conn, $from_id);
	}
	if ($from && $to_id > 0 && $to_id != $from_id && isset($pos[$to_id])) {
		$to = $pos[$to_id];
		$tgt_lines = fnPtLines($conn, $to_id);
		$draft = $conn->query("SELECT GROUP_CONCAT(grn_ref_code) FROM tbl_grn WHERE po_id IN (" . $from_id . ", " . $to_id . ") AND grn_status < 2 AND grn_cancel_status <> 1")->fetchColumn();
		if ($draft) {
			$blocks[] = "Draft GRN " . $draft . " is open on these POs - save or cancel it before transferring.";
		}
	}
}
$tgt_by_item = array();
foreach ($tgt_lines as $l) {
	if (!isset($tgt_by_item[$l->item_id])) {
		$tgt_by_item[$l->item_id] = $l;
	}
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - PO Transfer</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
	<style>
		.pt-table td, .pt-table th { vertical-align: middle; }
		.pt-table input.form-control { height: 30px; padding: 2px 6px; min-width: 70px; }
		.pt-over { background: #ffe5e5 !important; }
		.pt-new { background: #e8f7ee; }
		.pt-changed { background: #fff6dc; }
	</style>
</head>

<body>
	<?php include("inc/common/header.php") ?>
	<div class="page-content">
		<?php include("inc/common/sidebar.php") ?>
		<div class="content-wrapper">
			<div class="page-header">
				<div class="breadcrumb-line breadcrumb-line-light header-elements-md-inline">
					<div class="d-flex">
						<div class="breadcrumb">
							<a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i> Home</a>
							<a href="#" class="breadcrumb-item"> Purchase</a>
							<span class="breadcrumb-item active">PO Transfer</span>
						</div>
					</div>
				</div>
			</div>

			<div class="content pt-0">
				<?php if (!$can_transfer) { ?>
					<div class="alert alert-warning">PO Transfer is for PO approvers (Task Settings: Purchase Order - Approver) of this branch.</div>
				<?php } else { ?>
				<form name="ptForm" id="ptForm" method="POST" action="po_transfer.php" onSubmit="return fnValidate();">
					<?php csrf_fields('po_transfer'); ?>
					<input type="hidden" name="from_po_id" value="<?php echo (int)$from_id; ?>">
					<input type="hidden" name="to_po_id" value="<?php echo (int)($to ? $to_id : 0); ?>">
					<div class="card">
						<div class="card-header bg-pgheader text-white header-elements-inline">
							<h6 class="card-title">PO Transfer</h6>
						</div>
						<div class="card-body">
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">From PO <span class="text-mandatory">*</span></label>
								<div class="col-lg-4">
									<select id="from_po" class="form-control select-search">
										<option value="">Select the PO to move items from</option>
										<?php foreach ($pos as $p) {
											if ($p->pend <= 0.0005 && $p->po_id != $from_id) {
												continue;	// nothing left to move
											}
											echo '<option value="' . $p->po_id . '"' . ($p->po_id == $from_id ? ' selected' : '') . '>' . htmlspecialchars($p->po_refno . ' - ' . $p->supp_name . ' (' . fnPtStatus($p->po_status, $p->grn_status) . ')') . '</option>';
										} ?>
									</select>
								</div>
								<label class="col-lg-2 col-form-label">Supplier</label>
								<div class="col-lg-4">
									<input type="text" class="form-control bg-light" readonly tabindex="-1" value="<?php echo $from ? htmlspecialchars($from->supp_name) : ''; ?>">
								</div>
							</div>
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">To PO <span class="text-mandatory">*</span></label>
								<div class="col-lg-4">
									<select id="to_po" class="form-control select-search" <?php echo $from ? '' : 'disabled'; ?>>
										<option value="">Select the PO to move items to</option>
										<?php if ($from) {
											foreach ($pos as $p) {
												if ($p->po_id == $from_id) {
													continue;
												}
												echo '<option value="' . $p->po_id . '"' . ($p->po_id == $to_id ? ' selected' : '') . '>' . htmlspecialchars($p->po_refno . ' - ' . $p->supp_name . ' (' . fnPtStatus($p->po_status, $p->grn_status) . ')') . '</option>';
											}
										} ?>
									</select>
								</div>
								<label class="col-lg-2 col-form-label">Supplier</label>
								<div class="col-lg-4">
									<input type="text" class="form-control bg-light" readonly tabindex="-1" value="<?php echo $to ? htmlspecialchars($to->supp_name) : ''; ?>">
								</div>
							</div>
							<?php foreach ($blocks as $b) { echo '<div class="alert alert-danger py-2">' . htmlspecialchars($b) . '</div>'; } ?>

							<?php if ($from) { ?>
							<legend class="font-weight-semibold mt-3"><i class="icon-arrow-right8 mr-2"></i><?php echo htmlspecialchars($from->po_refno); ?> - items</legend>
							<div class="table-responsive">
								<table class="table table-xs table-bordered pt-table" id="src_table">
									<thead>
										<tr class="bg-table-header">
											<th>#</th><th>Item</th><th class="text-center">Unit</th><th class="text-right">Ordered</th><th class="text-right">Received</th>
											<th class="text-right">Can Move</th><th>Transfer Qty</th><th class="text-right">Left Here</th>
											<th>Price<?php echo $to ? ' on ' . htmlspecialchars($to->po_refno) : ''; ?></th><th>Disc %</th><th></th>
										</tr>
									</thead>
									<tbody>
									<?php $n = 1;
									foreach ($src_lines as $l) {
										$t = isset($tgt_by_item[$l->item_id]) ? $tgt_by_item[$l->item_id] : null;
										$why = '';
										if (!$to) {
											$why = 'Select the To PO';
										} elseif ($l->pending <= 0) {
											$why = 'Received - cannot move';
										} elseif ($t && strtoupper(trim($t->po_unit)) != strtoupper(trim($l->po_unit))) {
											$why = 'On ' . $to->po_refno . ' in ' . $t->po_unit . ' - units differ';
										} elseif (!$t && !fnPtSupplies($l, $to->supp_id)) {
											$why = 'Not an item of ' . $to->supp_name;
										}
										// suggested: the target line's price / discount; the source line's when the target has none (old POs kept 0)
										list($sp, $sd) = fnPtPrice($l);
										list($price, $disc) = ($t && max(fnPtPrice($t)) > 0) ? fnPtPrice($t) : array($sp, $sd);
										$off = ($why != '' || count($blocks) > 0) ? ' disabled' : '';
										echo '<tr class="src_row" data-item="' . $l->item_id . '" data-pend="' . $l->pending . '" data-qty="' . $l->po_qty . '" data-vat="' . (float)$l->vat . '"
												data-price="' . $sp . '" data-disc="' . $sd . '" data-net="' . (float)$l->net_value . '">
											<td>' . $n++ . '<input type="hidden" name="details_id[]" value="' . $l->details_id . '"' . $off . '></td>
											<td class="item_name">' . htmlspecialchars($l->item_purchase_code . ' ~ ' . $l->item_desciption) . '</td>
											<td class="text-center">' . htmlspecialchars($l->po_unit) . '</td>
											<td class="text-right">' . fnQty($l->po_qty) . '</td>
											<td class="text-right">' . fnQty($l->received) . '</td>
											<td class="text-right font-weight-bold">' . fnQty($l->pending) . '</td>
											<td><input type="text" name="move_qty[]" class="form-control move_qty" maxlength="10" autocomplete="off" onkeypress="return isNumberKey_With_Dot(event)"' . $off . '></td>
											<td class="text-right left_qty">' . fnQty($l->po_qty) . '</td>
											<td><input type="text" name="new_price[]" class="form-control new_price" maxlength="12" value="' . number_format((float)$price, 2, '.', '') . '" onkeypress="return isNumberKey_With_Dot(event)"' . $off . '></td>
											<td><input type="text" name="new_disc[]" class="form-control new_disc" maxlength="5" value="' . number_format((float)$disc, 2, '.', '') . '" onkeypress="return isNumberKey_With_Dot(event)"' . $off . '></td>
											<td class="small text-muted">' . htmlspecialchars($why) . '</td>
										</tr>';
									}
									if (count($src_lines) == 0) {
										echo '<tr><td colspan="11" class="text-center">No lines on this PO</td></tr>';
									} ?>
									</tbody>
								</table>
							</div>
							<div class="text-right mt-1">Value of <?php echo htmlspecialchars($from->po_refno); ?>: <b><?php echo number_format($from->po_value, 2); ?></b> &rarr; <b id="from_after"><?php echo number_format($from->po_value, 2); ?></b></div>
							<?php } ?>

							<?php if ($to) { ?>
							<legend class="font-weight-semibold mt-3"><i class="icon-arrow-left8 mr-2"></i><?php echo htmlspecialchars($to->po_refno); ?> - after the transfer</legend>
							<div class="table-responsive">
								<table class="table table-xs table-bordered pt-table" id="tgt_table">
									<thead>
										<tr class="bg-table-header">
											<th>#</th><th>Item</th><th class="text-center">Unit</th><th class="text-right">Now</th><th class="text-right">+ Moved</th>
											<th class="text-right">After</th><th class="text-right">Price</th><th class="text-right">Disc %</th><th class="text-right">Value incl. GST</th>
										</tr>
									</thead>
									<tbody>
									<?php $n = 1;
									foreach ($tgt_lines as $l) {
										list($tp, $td) = fnPtPrice($l);
										echo '<tr class="tgt_row" data-item="' . $l->item_id . '" data-now="' . (float)$l->po_qty . '" data-vat="' . (float)$l->vat . '"
												data-price="' . $tp . '" data-disc="' . $td . '" data-net="' . (float)$l->net_value . '" data-first="' . ($tgt_by_item[$l->item_id]->details_id == $l->details_id ? 1 : 0) . '">
											<td>' . $n++ . '</td><td>' . htmlspecialchars($l->item_purchase_code . ' ~ ' . $l->item_desciption) . '</td>
											<td class="text-center">' . htmlspecialchars($l->po_unit) . '</td><td class="text-right">' . fnQty($l->po_qty) . '</td>
											<td class="text-right moved"></td><td class="text-right after">' . fnQty($l->po_qty) . '</td>
											<td class="text-right price">' . number_format($tp, 2) . '</td><td class="text-right disc">' . number_format($td, 2) . '</td>
											<td class="text-right value">' . number_format((float)$l->net_value, 2) . '</td>
										</tr>';
									}
									// items not on the target yet: shown once a qty is entered
									$shown = array();
									foreach ($src_lines as $l) {
										if (isset($tgt_by_item[$l->item_id]) || isset($shown[$l->item_id])) {
											continue;
										}
										$shown[$l->item_id] = 1;
										echo '<tr class="tgt_row pt-new" style="display:none" data-item="' . $l->item_id . '" data-now="0" data-vat="' . (float)$l->vat . '" data-net="0" data-first="1">
											<td>new</td><td>' . htmlspecialchars($l->item_purchase_code . ' ~ ' . $l->item_desciption) . '</td>
											<td class="text-center">' . htmlspecialchars($l->po_unit) . '</td><td class="text-right">0</td>
											<td class="text-right moved"></td><td class="text-right after"></td><td class="text-right price"></td><td class="text-right disc"></td><td class="text-right value"></td>
										</tr>';
									} ?>
									</tbody>
								</table>
							</div>
							<div class="text-right mt-1">Value of <?php echo htmlspecialchars($to->po_refno); ?>: <b><?php echo number_format($to->po_value, 2); ?></b> &rarr; <b id="to_after"><?php echo number_format($to->po_value, 2); ?></b></div>

							<div class="form-group row mt-3">
								<label class="col-lg-2 col-form-label">Notes <span class="text-mandatory">*</span></label>
								<div class="col-lg-10">
									<textarea class="form-control" name="pt_notes" id="pt_notes" rows="2" maxlength="500" placeholder="Why are these items moved? (mandatory)"></textarea>
								</div>
							</div>
							<?php } ?>
						</div>
						<?php if ($to) { ?>
						<div class="card-footer text-center">
							<input class="btn btn-custom" type="submit" name="TRANSFER" value="Transfer" <?php echo count($blocks) > 0 ? 'disabled' : ''; ?>>
							<input class="btn btn-light" type="button" value="Cancel" onclick="window.location.href='po_transfer.php'">
						</div>
						<?php } ?>
					</div>
				</form>
				<?php } ?>

				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">Recent PO Transfers - This Branch</h6>
					</div>
					<div class="card-body pt-0 table-responsive">
						<table class="table table-xs table-hover table-bordered">
							<thead>
								<tr class="bg-table-header">
									<th>Ref No</th><th>Date</th><th>From PO</th><th>To PO</th><th>Items moved</th><th class="text-right">From value</th><th class="text-right">To value</th><th>Notes</th><th>By</th>
								</tr>
							</thead>
							<tbody>
							<?php
							$rs = null;
							try {
								$rs = $conn->query("SELECT t.*, f.po_refno AS from_refno, o.po_refno AS to_refno, u.usr_name
													FROM tbl_po_transfer t LEFT JOIN tbl_purchase_order f ON f.po_id = t.from_po_id
													LEFT JOIN tbl_purchase_order o ON o.po_id = t.to_po_id LEFT JOIN tbl_user u ON u.usr_id = t.created_by
													WHERE t.pt_status = 1 AND t.branch_id = " . $branch_id . " ORDER BY t.pt_id DESC LIMIT 50");
							} catch (Exception $e) {
								echo '<tr><td colspan="9" class="text-center text-danger">Run db/post_upload_011226_po_transfer.sql first</td></tr>';
							}
							if ($rs && $rs->rowCount() > 0) {
								$dq = $conn->prepare("SELECT d.*, i.item_purchase_code FROM tbl_po_transfer_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id WHERE d.pt_id = :p ORDER BY d.ptd_id");
								while ($t = $rs->fetch(PDO::FETCH_OBJ)) {
									$dq->execute(array(':p' => $t->pt_id));
									$items = array();
									foreach ($dq->fetchAll(PDO::FETCH_OBJ) as $d) {
										$pr = ($d->old_price != $d->new_price || $d->old_discount != $d->new_discount)
											? ' <small>(price ' . number_format($d->old_price, 2) . '/' . (float)$d->old_discount . '% &rarr; ' . number_format($d->new_price, 2) . '/' . (float)$d->new_discount . '%)</small>' : '';
										$items[] = htmlspecialchars($d->item_purchase_code) . ' x ' . fnQty($d->move_qty) . ' ' . htmlspecialchars($d->po_unit) . $pr;
									}
									echo '<tr><td>' . htmlspecialchars($t->pt_refno) . '</td><td>' . date('d-m-Y', strtotime($t->pt_date)) . '</td>
										<td><a href="po_print.php?po_id=' . $t->from_po_id . '">' . htmlspecialchars($t->from_refno) . '</a></td>
										<td><a href="po_print.php?po_id=' . $t->to_po_id . '">' . htmlspecialchars($t->to_refno) . '</a></td>
										<td>' . implode('<br>', $items) . '</td>
										<td class="text-right">' . number_format($t->from_value_before, 2) . ' &rarr; ' . number_format($t->from_value_after, 2) . '</td>
										<td class="text-right">' . number_format($t->to_value_before, 2) . ' &rarr; ' . number_format($t->to_value_after, 2) . '</td>
										<td>' . htmlspecialchars($t->pt_notes) . '</td>
										<td>' . htmlspecialchars($t->usr_name) . '<br><small class="text-muted">' . date('d-M-y h:i a', strtotime($t->created_dtm)) . '</small></td></tr>';
								}
							} elseif ($rs) {
								echo '<tr><td colspan="9" class="text-center">No transfers yet...</td></tr>';
							}
							?>
							</tbody>
						</table>
					</div>
				</div>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

<script type="text/javascript">
	var wasSubmitted = false;
	var r2 = function(v) { return Math.round((parseFloat(v) || 0) * 100) / 100; };
	var r3 = function(v) { return Math.round((parseFloat(v) || 0) * 1000) / 1000; };
	var lineValue = function(qty, price, disc, vat) {
		var cost = r2(price * (1 - disc / 100));
		return r2(r2(qty * cost) * (1 + vat / 100));
	};
	var fmt = function(v) { return (parseFloat(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
	var qfmt = function(v) { return String(r3(v)); };

	// recalculates both tables from what is typed
	function fnCalc() {
		var moved = {}, price = {}, disc = {}, fromTotal = 0;
		$('#src_table .src_row').each(function() {
			var row = $(this), q = r3(row.find('.move_qty').val()), pend = parseFloat(row.data('pend')), item = row.data('item');
			var left = r3(parseFloat(row.data('qty')) - q);
			row.find('.left_qty').text(qfmt(left));
			row.toggleClass('pt-over', q > pend + 0.0005);
			if (q <= 0) {
				fromTotal += parseFloat(row.data('net')) || 0;	// untouched line keeps its value
			} else if (left > 0) {
				fromTotal += lineValue(left, parseFloat(row.data('price')), parseFloat(row.data('disc')), parseFloat(row.data('vat')));
			}
			if (q > 0) {
				moved[item] = r3((moved[item] || 0) + q);
				price[item] = parseFloat(row.find('.new_price').val()) || 0;
				disc[item] = parseFloat(row.find('.new_disc').val()) || 0;
			}
		});
		$('#from_after').text(fmt(fromTotal));
		var toTotal = 0;
		$('#tgt_table .tgt_row').each(function() {
			var row = $(this), item = row.data('item'), now = parseFloat(row.data('now')), m = (row.data('first') == 1 && moved[item]) ? moved[item] : 0;
			var p = m > 0 ? price[item] : parseFloat(row.data('price')), d = m > 0 ? disc[item] : parseFloat(row.data('disc'));
			var after = r3(now + m), v = m > 0 ? lineValue(after, p, d, parseFloat(row.data('vat'))) : (parseFloat(row.data('net')) || 0);
			if (row.hasClass('pt-new')) {
				row.toggle(m > 0);
			}
			row.toggleClass('pt-changed', m > 0 && !row.hasClass('pt-new'));
			row.find('.moved').text(m > 0 ? '+' + qfmt(m) : '');
			row.find('.after').text(qfmt(after));
			row.find('.price').text(fmt(p));
			row.find('.disc').text(r2(d).toFixed(2));
			row.find('.value').text(fmt(v));
			if (after > 0) {
				toTotal += v;
			}
		});
		$('#to_after').text(fmt(toTotal));
	}

	function fnValidate() {
		if (wasSubmitted) {
			return false;
		}
		var n = 0, bad = '';
		$('#src_table .src_row').each(function() {
			var row = $(this), raw = $.trim(row.find('.move_qty').val());
			if (raw === '' || parseFloat(raw) == 0) {
				return;
			}
			var name = $.trim(row.find('.item_name').text()), q = parseFloat(raw), pr = $.trim(row.find('.new_price').val()), d = $.trim(row.find('.new_disc').val());
			if (!/^\d+(\.\d{1,3})?$/.test(raw)) { bad = name + ': transfer qty must be a number above 0'; return false; }
			if (q > parseFloat(row.data('pend')) + 0.0005) { bad = name + ': only ' + row.data('pend') + ' can be moved'; return false; }
			if (!/^\d+(\.\d{1,2})?$/.test(pr) || parseFloat(pr) <= 0) { bad = name + ': price must be above 0'; return false; }
			if (!/^\d+(\.\d{1,2})?$/.test(d) || parseFloat(d) >= 100) { bad = name + ': discount must be 0 to 99.99 %'; return false; }
			n++;
		});
		if (bad) { alert(bad); return false; }
		if (n == 0) { alert('Enter the qty to transfer on at least one line..!'); return false; }
		if ($.trim($('#pt_notes').val()) == '') { alert('Please enter the transfer notes..!'); $('#pt_notes').focus(); return false; }
		if (!confirm('Transfer ' + n + ' line(s)?\n\n<?php echo $from ? addslashes($from->po_refno) : ''; ?>: ' + $('#from_after').text() + '\n<?php echo $to ? addslashes($to->po_refno) : ''; ?>: ' + $('#to_after').text())) {
			return false;
		}
		wasSubmitted = true;
		return true;
	}

	$(function() {
		$('#from_po').on('change', function() {
			if ($(this).val() != '') { window.location.href = 'po_transfer.php?from=' + $(this).val(); }
		});
		$('#to_po').on('change', function() {
			if ($(this).val() != '') { window.location.href = 'po_transfer.php?from=<?php echo (int)$from_id; ?>&to=' + $(this).val(); }
		});
		$(document).on('input change', '.move_qty, .new_price, .new_disc', fnCalc);
		fnCalc();
	});
</script>

</html>
