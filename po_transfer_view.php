<?php
// 2026-12-09 new - one PO transfer: approve (Task Settings PO_TRANSFER A - checked again, then applied to both POs),
//            revoke (R - waiting for approval -> draft), edit / delete a draft or a transfer not approved yet (V)
// 2026-12-14 "Edit and Send Again" opens the form po_transfer_add.php; Back goes to the list po_transfer.php

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/po_transfer.php");

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$pt_id = isset($_REQUEST['pt_id']) ? (int)$_REQUEST['pt_id'] : 0;

if (isset($_POST['APPROVE']) || isset($_POST['DELETE'])) {
	if (!csrf_check('po_transfer_view')) {
		csrf_fail('po_transfer_view.php?pt_id=' . $pt_id);
	}
	try {
		fnSaveLock($conn, 'po');	// 2026-12-25 one PO save at a time (PO, transfer, close)
		db_begin($conn);
		$t = fnPtGet($conn, $pt_id, true);
		if (!$t) {
			throw new Exception("PO transfer not found..!");
		}
		if (isset($_POST['APPROVE'])) {
			if (!fnTaskCan('PO_TRANSFER', 'A', $t->branch_id)) {
				throw new Exception("You are not allowed to approve PO transfers..!");
			}
			$refno = fnPtApprove($conn, $pt_id);
			$_SESSION['_msg'] = "PO Transfer " . $refno . " approved - both POs are updated..!";
		} else {
			if (!fnTaskCan('PO_TRANSFER', 'V', $t->branch_id)) {
				throw new Exception("You are not allowed to delete PO transfers..!");
			}
			if ($t->approve_status == 1) {
				throw new Exception("An approved transfer cannot be deleted - make a PO transfer back instead..!");
			}
			$conn->prepare("UPDATE tbl_po_transfer SET pt_status = 0 WHERE pt_id = :p")->execute(array(':p' => $pt_id));
			$_SESSION['_msg'] = "PO Transfer " . $t->pt_refno . " deleted - nothing was changed on the POs..!";
			db_commit($conn);
			header("location:po_transfer.php");
			die();
		}
		db_commit($conn);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'po_transfer_view.php?pt_id=' . $pt_id);	// 2026-12-25 a refusal is in the error log too
	}
	header("location:po_transfer_view.php?pt_id=" . $pt_id);
	die();
}

$t = null;
try {
	$t = fnPtGet($conn, $pt_id);
} catch (Exception $e) {
	$t = null;
}
if (!$t) {
	$_SESSION['_msg_err'] = "PO transfer not found..!";
	header("location:po_transfer.php");
	die();
}
list($state, $badge) = fnPtState($t);
$st = $conn->prepare("SELECT d.*, i.item_purchase_code, i.item_desciption FROM tbl_po_transfer_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
					  WHERE d.pt_id = :p ORDER BY d.ptd_id");
$st->execute(array(':p' => $pt_id));
$lines = $st->fetchAll(PDO::FETCH_OBJ);

// waiting / draft: the POs as they are now, to see what approving would do
$src_now = $tgt_now = array();
$problem = '';
if ($state != 'approved') {
	foreach (fnPtLines($conn, $t->from_po_id, $pt_id) as $l) {
		$src_now[$l->details_id] = $l;
	}
	foreach (fnPtLines($conn, $t->to_po_id) as $l) {
		if (!isset($tgt_now[$l->item_id])) {
			$tgt_now[$l->item_id] = $l;
		}
	}
	// the same check approving runs, on a transaction that is rolled back
	try {
		db_begin($conn);
		list($pf, $pt) = fnPtLockPos($conn, $t->from_po_id, $t->to_po_id);
		$asked = array();
		foreach ($lines as $r) {
			$asked[] = array($r->from_details_id, fnQty($r->move_qty), number_format($r->req_price, 2, '.', ''), number_format($r->req_discount, 2, '.', ''));
		}
		fnPtCheck($conn, $pf, $pt, $asked, $pt_id);
	} catch (Exception $e) {
		$problem = $e->getMessage();
	}
	db_rollback($conn);
}
$can_approve = $state == 'pending' && fnTaskCan('PO_TRANSFER', 'A', $t->branch_id);
$can_v = fnTaskCan('PO_TRANSFER', 'V', $t->branch_id);
$user = function ($id) use ($dbconn) {
	return htmlspecialchars((string)$dbconn->GetSingleReconrd("tbl_user", "usr_name", "usr_id", (int)$id));
};
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - PO Transfer <?php echo htmlspecialchars($t->pt_refno); ?></title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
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
							<a href="po_transfer.php" class="breadcrumb-item"> PO Transfer</a>
							<span class="breadcrumb-item active"><?php echo htmlspecialchars($t->pt_refno); ?></span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">PO Transfer <?php echo htmlspecialchars($t->pt_refno); ?></h6>
						<span><?php echo $badge; ?></span>
					</div>
					<div class="card-body">
						<table class="table table-xs table-bordered mb-3">
							<tr><td width="15%">From PO</td><td><a href="po_print.php?po_id=<?php echo (int)$t->from_po_id; ?>"><?php echo htmlspecialchars($t->from_refno); ?></a> - <?php echo htmlspecialchars($t->from_supp); ?></td>
								<td width="15%">To PO</td><td><a href="po_print.php?po_id=<?php echo (int)$t->to_po_id; ?>"><?php echo htmlspecialchars($t->to_refno); ?></a> - <?php echo htmlspecialchars($t->to_supp); ?></td></tr>
							<tr><td>Notes</td><td colspan="3"><?php echo htmlspecialchars($t->pt_notes); ?></td></tr>
							<tr><td>Sent</td><td><?php echo $t->verify_dtm ? $user($t->verify_by) . ' on ' . date('d-m-Y h:i a', strtotime($t->verify_dtm)) : '-'; ?></td>
								<td>Approved</td><td><?php echo $t->approve_dtm ? $user($t->approve_by) . ' on ' . date('d-m-Y h:i a', strtotime($t->approve_dtm)) : '-'; ?></td></tr>
						</table>
						<?php echo fnRevokeNote($conn, 'PT_V', $t->pt_id); ?>

						<div class="table-responsive">
						<?php if ($state == 'approved') { ?>
							<table class="table table-xs table-bordered">
								<thead><tr class="bg-table-header"><th>#</th><th>Item</th><th class="text-center">Unit</th><th class="text-right">Moved</th>
									<th class="text-right"><?php echo htmlspecialchars($t->from_refno); ?> qty</th><th class="text-right"><?php echo htmlspecialchars($t->to_refno); ?> qty</th><th class="text-right">Price / Disc on the To PO</th></tr></thead>
								<tbody>
								<?php $n = 1;
								foreach ($lines as $d) {
									echo '<tr><td>' . $n++ . '</td><td>' . htmlspecialchars($d->item_purchase_code . ' ~ ' . $d->item_desciption) . '</td><td class="text-center">' . htmlspecialchars($d->po_unit) . '</td>
										<td class="text-right font-weight-bold">' . fnQty($d->move_qty) . '</td>
										<td class="text-right">' . fnQty($d->from_qty_before) . ' &rarr; ' . fnQty($d->from_qty_after) . '</td>
										<td class="text-right">' . fnQty($d->to_qty_before) . ' &rarr; ' . fnQty($d->to_qty_after) . '</td>
										<td class="text-right">' . number_format($d->old_price, 2) . ' / ' . (float)$d->old_discount . '% &rarr; ' . number_format($d->new_price, 2) . ' / ' . (float)$d->new_discount . '%</td></tr>';
								} ?>
								</tbody>
							</table>
							<div class="text-right">Value: <?php echo htmlspecialchars($t->from_refno) . ' <b>' . number_format($t->from_value_before, 2) . ' &rarr; ' . number_format($t->from_value_after, 2) . '</b> &nbsp; '
								. htmlspecialchars($t->to_refno) . ' <b>' . number_format($t->to_value_before, 2) . ' &rarr; ' . number_format($t->to_value_after, 2) . '</b>'; ?></div>
						<?php } else { ?>
							<table class="table table-xs table-bordered">
								<thead><tr class="bg-table-header"><th>#</th><th>Item</th><th class="text-center">Unit</th><th class="text-right">Asked</th>
									<th class="text-right">On <?php echo htmlspecialchars($t->from_refno); ?> now</th><th class="text-right">Can move now</th>
									<th class="text-right">On <?php echo htmlspecialchars($t->to_refno); ?> now</th><th class="text-right">Price / Disc asked</th><th class="text-right">Value after (incl. GST)</th></tr></thead>
								<tbody>
								<?php $n = 1;
								foreach ($lines as $d) {
									$s = isset($src_now[$d->from_details_id]) ? $src_now[$d->from_details_id] : null;
									$tg = isset($tgt_now[$d->item_id]) ? $tgt_now[$d->item_id] : null;
									$ok = $s && $d->move_qty <= $s->can_move + 0.0005;
									$after_qty = ($tg ? (float)$tg->po_qty : 0) + (float)$d->move_qty;
									$vat = $s ? (float)$s->vat : ($tg ? (float)$tg->vat : 0);
									$val = round(round($after_qty * round($d->req_price * (1 - $d->req_discount / 100), 2), 2) * (1 + $vat / 100), 2);
									echo '<tr' . ($ok ? '' : ' class="table-danger"') . '><td>' . $n++ . '</td><td>' . htmlspecialchars($d->item_purchase_code . ' ~ ' . $d->item_desciption) . '</td>
										<td class="text-center">' . htmlspecialchars($d->po_unit) . '</td><td class="text-right font-weight-bold">' . fnQty($d->move_qty) . '</td>
										<td class="text-right">' . ($s ? fnQty($s->po_qty) : 'line gone') . '</td><td class="text-right">' . ($s ? fnQty($s->can_move) : '0') . '</td>
										<td class="text-right">' . ($tg ? fnQty($tg->po_qty) . ' &rarr; ' . fnQty($after_qty) : 'new line') . '</td>
										<td class="text-right">' . number_format($d->req_price, 2) . ' / ' . (float)$d->req_discount . '%' . ($tg ? '<br><small class="text-muted">now ' . implode(' / ', array_map(function ($v) { return (float)$v; }, fnPtPrice($tg))) . '%</small>' : '') . '</td>
										<td class="text-right">' . number_format($val, 2) . '</td></tr>';
								} ?>
								</tbody>
							</table>
							<?php if ($problem != '') { ?>
								<div class="alert alert-danger py-2">It cannot be approved as it is now: <?php echo htmlspecialchars($problem); ?> Revoke it to a draft and correct it.</div>
							<?php } ?>
						<?php } ?>
						</div>
					</div>
					<div class="card-footer text-center">
						<form method="post" action="po_transfer_view.php" class="d-inline">
							<?php csrf_fields('po_transfer_view'); ?>
							<input type="hidden" name="pt_id" value="<?php echo $pt_id; ?>">
							<?php if ($can_approve && $problem == '') { ?>
								<input type="submit" name="APPROVE" class="btn btn-success mr-2" value="Approve - Apply to both POs" onclick="return confirm('Approve <?php echo addslashes($t->pt_refno); ?>? The qty moves from <?php echo addslashes($t->from_refno); ?> to <?php echo addslashes($t->to_refno); ?> now.');">
							<?php } ?>
							<?php if ($state == 'draft' && $can_v) { ?>
								<a href="po_transfer_add.php?pt_id=<?php echo $pt_id; ?>" class="btn btn-primary mr-2">Edit and Send Again</a>
							<?php } ?>
							<?php if ($state != 'approved' && $can_v) { ?>
								<input type="submit" name="DELETE" class="btn btn-light mr-2" value="Delete" onclick="return confirm('Delete this transfer? Nothing was changed on the POs.');">
							<?php } ?>
						</form>
						<?php if ($state == 'pending') { echo fnRevokeButton('PT_V', $pt_id, $t->branch_id, 'Revoke to Draft'); } ?>
						<a href="po_transfer.php" class="btn btn-light">Back</a>
					</div>
				</div>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

</html>
