<?php
// 2026-12-01 new screen - PO Transfer: move the not-yet-received qty of PO lines to another existing PO of the branch
//            (any stage except rejected), target price / discount can be set; PO approvers only; logged in tbl_po_transfer
//            old POs (2023-24) keep the rate in cost_price with price 0 - that rate is used for them
// 2026-12-09 saving sends the transfer for approval (Task Settings PO_TRANSFER V); nothing changes on the POs until it is
//            approved on po_transfer_view.php; a draft (revoked back) opens here with ?pt_id= to be corrected and sent again

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/po_transfer.php");	// 2026-12-09 rules and moves

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$branch_id = (int)$_SESSION['_user_branch'];
// 2026-12-09 Task Settings PO Transfer (PO_TRANSFER): V saves / sends for approval; approve and revoke on po_transfer_view.php
$can_transfer = fnTaskCan('PO_TRANSFER', 'V', $branch_id);

if (isset($_POST['TRANSFER'])) {
	if (!csrf_check('po_transfer')) {
		csrf_fail('po_transfer.php');
	}
	$from_id = (int)$_POST['from_po_id'];
	$to_id = (int)$_POST['to_po_id'];
	$edit_id = isset($_POST['pt_id']) ? (int)$_POST['pt_id'] : 0;
	$back = "po_transfer.php?" . ($edit_id > 0 ? "pt_id=" . $edit_id : "from=" . $from_id . "&to=" . $to_id);
	try {
		db_begin($conn);
		if ($edit_id > 0) {
			// a draft (revoked back) - corrected and sent again with its number, same POs
			$t = fnPtGet($conn, $edit_id, true);
			if (!$t || $t->verify_status == 1 || $t->approve_status == 1) {
				throw new Exception("Only a draft transfer can be changed..!");
			}
			$from_id = (int)$t->from_po_id;
			$to_id = (int)$t->to_po_id;
		}
		list($from, $to) = fnPtLockPos($conn, $from_id, $to_id);
		if (!fnTaskCan('PO_TRANSFER', 'V', $from->branch_id)) {
			throw new Exception("You are not allowed to send PO transfers (Task Settings: PO Transfer)..!");
		}
		$notes = trim((string)$_POST['pt_notes']);
		if ($notes == '') {
			throw new Exception("Please enter the transfer notes..!");
		}
		$asked = array();
		$ids = isset($_POST['details_id']) && is_array($_POST['details_id']) ? $_POST['details_id'] : array();
		foreach ($ids as $k => $did) {
			$asked[] = array($did, $_POST['move_qty'][$k], $_POST['new_price'][$k], $_POST['new_disc'][$k]);
		}
		// checked now against the POs and the transfers waiting for approval; nothing on the POs changes until approved
		$moves = fnPtCheck($conn, $from, $to, $asked, $edit_id);
		$now = date('Y-m-d H:i:s');
		if ($edit_id > 0) {
			$pt_id = $edit_id;
			$refno = $t->pt_refno;
			$conn->prepare("UPDATE tbl_po_transfer SET pt_notes = :n, pt_date = :d, verify_status = 1, verify_by = :u, verify_dtm = :t WHERE pt_id = :p")
				->execute(array(':n' => substr($notes, 0, 500), ':d' => date('Y-m-d'), ':u' => (int)$_SESSION['_user_id'], ':t' => $now, ':p' => $pt_id));
			$conn->prepare("DELETE FROM tbl_po_transfer_details WHERE pt_id = :p")->execute(array(':p' => $pt_id));
		} else {
			$finyr = $dbconn->GetSingleReconrd("mst_finyear", "finyr", "finyr_active", 1);
			$slno = (int)$conn->query("SELECT IFNULL(MAX(pt_slno), 0) FROM tbl_po_transfer WHERE branch_id = " . (int)$from->branch_id . " AND pt_finyr = " . $conn->quote($finyr))->fetchColumn() + 1;
			$refno = 'PT/' . leadingZeros($slno, 4) . '/BIE/' . $dbconn->GetSingleReconrd("mst_branch", "branch_code", "branch_id", $from->branch_id) . '/' . $finyr;
			$conn->prepare("INSERT INTO tbl_po_transfer (pt_refno, pt_slno, pt_finyr, pt_date, branch_id, from_po_id, to_po_id, from_supp_id, to_supp_id,
							from_value_before, to_value_before, pt_notes, pt_status, verify_status, verify_by, verify_dtm, created_by)
							VALUES (:r, :s, :f, :d, :b, :fp, :tp, :fs, :ts, :fvb, :tvb, :n, 1, 1, :u, :t, :u2)")
				->execute(array(':r' => $refno, ':s' => $slno, ':f' => $finyr, ':d' => date('Y-m-d'), ':b' => $from->branch_id, ':fp' => $from->po_id, ':tp' => $to->po_id,
					':fs' => $from->supp_id, ':ts' => $to->supp_id, ':fvb' => $from->po_value, ':tvb' => $to->po_value, ':n' => substr($notes, 0, 500),
					':u' => (int)$_SESSION['_user_id'], ':t' => $now, ':u2' => (int)$_SESSION['_user_id']));
			$pt_id = (int)$conn->lastInsertId();
		}
		$rows = array();
		foreach ($moves as $m) {
			$rows[] = array('item_id' => $m['line']->item_id, 'po_unit' => $m['line']->po_unit, 'move_qty' => $m['qty'], 'from_details_id' => $m['line']->details_id,
				'from_qty_before' => (float)$m['line']->po_qty, 'new_price' => $m['price'], 'new_discount' => $m['disc']);
		}
		fnPtSaveLines($conn, $pt_id, $rows);
		db_commit($conn);
		$_SESSION['_msg'] = "PO Transfer " . $refno . " sent for approval - " . count($rows) . " line(s); the POs change once it is approved..!";
		header("location:po_transfer_view.php?pt_id=" . $pt_id);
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
// 2026-12-09 a draft (revoked back) opened to be corrected and sent again
$edit = null;
$req = array();
if (isset($_GET['pt_id'])) {
	$edit = fnPtGet($conn, (int)$_GET['pt_id']);
	if (!$edit || $edit->verify_status == 1 || $edit->approve_status == 1 || $edit->branch_id != $branch_id) {
		$_SESSION['_msg_err'] = "Only a draft transfer of this branch can be changed..!";
		header("location:po_transfer.php");
		die();
	}
	$from_id = (int)$edit->from_po_id;
	$to_id = (int)$edit->to_po_id;
	$st = $conn->prepare("SELECT from_details_id, move_qty, req_price, req_discount FROM tbl_po_transfer_details WHERE pt_id = :p");
	$st->execute(array(':p' => (int)$edit->pt_id));
	foreach ($st->fetchAll(PDO::FETCH_OBJ) as $r) {
		$req[$r->from_details_id] = $r;
	}
}
$edit_pt = $edit ? (int)$edit->pt_id : 0;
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
		$src_lines = fnPtLines($conn, $from_id, $edit_pt);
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
					<div class="alert alert-warning">Sending a PO transfer needs Task Settings: PO Transfer - Verifier for this branch. Transfers to approve are listed below.</div>
				<?php } else { ?>
				<form name="ptForm" id="ptForm" method="POST" action="po_transfer.php" onSubmit="return fnValidate();">
					<?php csrf_fields('po_transfer'); ?>
					<input type="hidden" name="from_po_id" value="<?php echo (int)$from_id; ?>">
					<input type="hidden" name="to_po_id" value="<?php echo (int)($to ? $to_id : 0); ?>">
					<input type="hidden" name="pt_id" value="<?php echo $edit_pt; ?>">
					<div class="card">
						<div class="card-header bg-pgheader text-white header-elements-inline">
							<h6 class="card-title">PO Transfer<?php echo $edit ? ' ' . htmlspecialchars($edit->pt_refno) . ' - draft, correct and send again' : ''; ?></h6>
						</div>
						<div class="card-body">
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">From PO <span class="text-mandatory">*</span></label>
								<div class="col-lg-4">
									<select id="from_po" class="form-control select-search" <?php echo $edit ? 'disabled' : ''; ?>>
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
									<select id="to_po" class="form-control select-search" <?php echo ($from && !$edit) ? '' : 'disabled'; ?>>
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
										} elseif ($l->can_move <= 0) {
											$why = $l->pending <= 0 ? 'Received - cannot move' : 'Asked for by a transfer waiting for approval';
										} elseif ($t && strtoupper(trim($t->po_unit)) != strtoupper(trim($l->po_unit))) {
											$why = 'On ' . $to->po_refno . ' in ' . $t->po_unit . ' - units differ';
										} elseif (!$t && !fnPtSupplies($l, $to->supp_id)) {
											$why = 'Not an item of ' . $to->supp_name;
										}
										// suggested: the target line's price / discount; the source line's when the target has none (old POs kept 0)
										list($sp, $sd) = fnPtPrice($l);
										list($price, $disc) = ($t && max(fnPtPrice($t)) > 0) ? fnPtPrice($t) : array($sp, $sd);
										$off = ($why != '' || count($blocks) > 0) ? ' disabled' : '';
										$r0 = isset($req[$l->details_id]) ? $req[$l->details_id] : null;	// the draft's request
										if ($r0) {
											list($price, $disc) = array($r0->req_price, $r0->req_discount);
										}
										if ($why == '' && $l->held > 0) {
											$why = fnQty($l->held) . ' asked for by a transfer waiting for approval';
										}
										echo '<tr class="src_row" data-item="' . $l->item_id . '" data-pend="' . $l->can_move . '" data-qty="' . $l->po_qty . '" data-vat="' . (float)$l->vat . '"
												data-price="' . $sp . '" data-disc="' . $sd . '" data-net="' . (float)$l->net_value . '">
											<td>' . $n++ . '<input type="hidden" name="details_id[]" value="' . $l->details_id . '"' . $off . '></td>
											<td class="item_name">' . htmlspecialchars($l->item_purchase_code . ' ~ ' . $l->item_desciption) . '</td>
											<td class="text-center">' . htmlspecialchars($l->po_unit) . '</td>
											<td class="text-right">' . fnQty($l->po_qty) . '</td>
											<td class="text-right">' . fnQty($l->received) . '</td>
											<td class="text-right font-weight-bold">' . fnQty($l->can_move) . '</td>
											<td><input type="text" name="move_qty[]" class="form-control move_qty" maxlength="10" autocomplete="off" value="' . ($r0 ? fnQty($r0->move_qty) : '') . '" onkeypress="return isNumberKey_With_Dot(event)"' . $off . '></td>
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
									<textarea class="form-control" name="pt_notes" id="pt_notes" rows="2" maxlength="500" placeholder="Why are these items moved? (mandatory)"><?php echo $edit ? htmlspecialchars($edit->pt_notes) : ''; ?></textarea>
								</div>
							</div>
							<?php } ?>
						</div>
						<?php if ($to) { ?>
						<div class="card-footer text-center">
							<input class="btn btn-custom" type="submit" name="TRANSFER" value="Send for Approval" <?php echo count($blocks) > 0 ? 'disabled' : ''; ?>>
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
									<th>Ref No</th><th>Date</th><th>From PO</th><th>To PO</th><th>Items</th><th class="text-right">From value</th><th class="text-right">To value</th><th>Notes</th><th>Status</th><th>By</th>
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
								echo '<tr><td colspan="10" class="text-center text-danger">Run db/post_upload_011226_po_transfer.sql and db/post_upload_091226_debit_note_po_transfer_approval.sql first</td></tr>';
							}
							if ($rs && $rs->rowCount() > 0) {
								$dq = $conn->prepare("SELECT d.*, i.item_purchase_code FROM tbl_po_transfer_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id WHERE d.pt_id = :p ORDER BY d.ptd_id");
								while ($t = $rs->fetch(PDO::FETCH_OBJ)) {
									$dq->execute(array(':p' => $t->pt_id));
									$items = array();
									list($st_key, $st_badge) = fnPtState($t);
									foreach ($dq->fetchAll(PDO::FETCH_OBJ) as $d) {
										if ($st_key != 'approved') {	// a request: what is asked for
											$items[] = htmlspecialchars($d->item_purchase_code) . ' x ' . fnQty($d->move_qty) . ' ' . htmlspecialchars($d->po_unit)
												. ' <small>@ ' . number_format($d->req_price, 2) . '/' . (float)$d->req_discount . '%</small>';
											continue;
										}
										$pr = ($d->old_price != $d->new_price || $d->old_discount != $d->new_discount)
											? ' <small>(price ' . number_format($d->old_price, 2) . '/' . (float)$d->old_discount . '% &rarr; ' . number_format($d->new_price, 2) . '/' . (float)$d->new_discount . '%)</small>' : '';
										$items[] = htmlspecialchars($d->item_purchase_code) . ' x ' . fnQty($d->move_qty) . ' ' . htmlspecialchars($d->po_unit) . $pr;
									}
									$vals = $st_key == 'approved';
									echo '<tr><td><a href="po_transfer_view.php?pt_id=' . $t->pt_id . '">' . htmlspecialchars($t->pt_refno) . '</a></td><td>' . date('d-m-Y', strtotime($t->pt_date)) . '</td>
										<td><a href="po_print.php?po_id=' . $t->from_po_id . '">' . htmlspecialchars($t->from_refno) . '</a></td>
										<td><a href="po_print.php?po_id=' . $t->to_po_id . '">' . htmlspecialchars($t->to_refno) . '</a></td>
										<td>' . implode('<br>', $items) . '</td>
										<td class="text-right">' . ($vals ? number_format($t->from_value_before, 2) . ' &rarr; ' . number_format($t->from_value_after, 2) : '') . '</td>
										<td class="text-right">' . ($vals ? number_format($t->to_value_before, 2) . ' &rarr; ' . number_format($t->to_value_after, 2) : '') . '</td>
										<td>' . htmlspecialchars($t->pt_notes) . '</td><td>' . $st_badge . '</td>
										<td>' . htmlspecialchars($t->usr_name) . '<br><small class="text-muted">' . date('d-M-y h:i a', strtotime($t->created_dtm)) . '</small></td></tr>';
								}
							} elseif ($rs) {
								echo '<tr><td colspan="10" class="text-center">No transfers yet...</td></tr>';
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
		if (!confirm('Send this transfer of ' + n + ' line(s) for approval? The POs change once it is approved.\n\n<?php echo $from ? addslashes($from->po_refno) : ''; ?>: ' + $('#from_after').text() + '\n<?php echo $to ? addslashes($to->po_refno) : ''; ?>: ' + $('#to_after').text())) {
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
