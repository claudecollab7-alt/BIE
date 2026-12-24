<?php
// 2026-12-17 new - one PO close: approve (Task Settings PO_CLOSE A - checked again, then the PO is closed), revoke
//            (R - waiting for approval -> draft), edit / delete a close not approved yet (V). An approved close is final.

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/po_close.php");

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

$pc_id = isset($_REQUEST['pc_id']) ? (int)$_REQUEST['pc_id'] : 0;

if (isset($_POST['APPROVE']) || isset($_POST['DELETE'])) {
	if (!csrf_check('po_close_view')) {
		csrf_fail('po_close_view.php?pc_id=' . $pc_id);
	}
	try {
		fnSaveLock($conn, 'po');	// 2026-12-25 one PO save at a time (PO, transfer, close)
		db_begin($conn);
		$c = fnPcGet($conn, $pc_id, true);
		if (!$c) {
			throw new Exception("PO close not found..!");
		}
		if (isset($_POST['APPROVE'])) {
			if (!fnTaskCan('PO_CLOSE', 'A', $c->branch_id)) {
				throw new Exception("You are not allowed to approve PO closes..!");
			}
			list($refno, $pts) = fnPcApprove($conn, $pc_id);
			$_SESSION['_msg'] = "PO Close " . $refno . " approved - PO " . $c->po_refno . " is closed and reads Completed"
				. ($pts > 0 ? "; " . $pts . " PO transfer(s) waiting for approval went back to draft" : "") . "..!";
		} else {
			if (!fnTaskCan('PO_CLOSE', 'V', $c->branch_id)) {
				throw new Exception("You are not allowed to delete PO closes..!");
			}
			if ($c->approve_status == 1) {
				throw new Exception("An approved close cannot be deleted - the PO stays closed..!");
			}
			$conn->prepare("UPDATE tbl_po_close SET pc_status = 0 WHERE pc_id = :p")->execute(array(':p' => $pc_id));
			db_commit($conn);
			$_SESSION['_msg'] = "PO Close " . $c->pc_refno . " deleted - nothing was changed on the PO..!";
			header("location:po_close.php");
			die();
		}
		db_commit($conn);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'po_close_view.php?pc_id=' . $pc_id);	// 2026-12-25 a refusal is in the error log too
	}
	header("location:po_close_view.php?pc_id=" . $pc_id);
	die();
}

$c = null;
try {
	$c = fnPcGet($conn, $pc_id);
} catch (Exception $e) {
	$c = null;
}
if (!$c) {
	$_SESSION['_msg_err'] = "PO close not found..!";
	header("location:po_close.php");
	die();
}
list($state, $badge) = fnPcState($c);
$st = $conn->prepare("SELECT d.*, i.item_purchase_code, i.item_desciption FROM tbl_po_close_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
					  WHERE d.pc_id = :p ORDER BY d.pcd_id");
$st->execute(array(':p' => $pc_id));
$lines = $st->fetchAll(PDO::FETCH_OBJ);

// waiting / draft: the PO as it is now, with the check approving runs
$now = null;
$problem = '';
if ($state != 'approved') {
	try {
		$now = fnPcLoad($conn, $c->po_id, false, $pc_id);
	} catch (Exception $e) {
		$problem = $e->getMessage();
	}
}
$can_approve = $state == 'pending' && fnTaskCan('PO_CLOSE', 'A', $c->branch_id);
$can_v = fnTaskCan('PO_CLOSE', 'V', $c->branch_id);
$user = function ($id) use ($dbconn) {
	return htmlspecialchars((string)$dbconn->GetSingleReconrd("tbl_user", "usr_name", "usr_id", (int)$id));
};
$sbadge = array('Pending' => 'bg-warning', 'Partial' => 'bg-grey', 'Received' => 'bg-success');
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - PO Close <?php echo htmlspecialchars($c->pc_refno); ?></title>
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
							<a href="po_close.php" class="breadcrumb-item"> PO Close</a>
							<span class="breadcrumb-item active"><?php echo htmlspecialchars($c->pc_refno); ?></span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">PO Close <?php echo htmlspecialchars($c->pc_refno); ?></h6>
						<span><?php echo $badge; ?></span>
					</div>
					<div class="card-body">
						<table class="table table-xs table-bordered mb-3">
							<tr><td width="15%">PO</td><td><a href="po_print.php?po_id=<?php echo (int)$c->po_id; ?>"><?php echo htmlspecialchars($c->po_refno); ?></a> - <?php echo htmlspecialchars($c->supp_name); ?>
									<?php echo $state == 'approved' ? ' &nbsp;<span class="badge bg-success">Completed</span> ' . fnPcBadge() : ''; ?></td>
								<td width="15%">PO Value / Not received</td><td><?php echo number_format((float)$c->po_value, 2) . ' / <b>' . number_format((float)$c->open_value, 2) . '</b>'; ?></td></tr>
							<tr><td>Reason</td><td colspan="3"><?php echo nl2br(htmlspecialchars($c->pc_reason)); ?></td></tr>
							<?php if ($c->pending_steps != '') { ?>
							<tr><td>Open on the PO when sent</td><td colspan="3"><small><?php echo nl2br(htmlspecialchars($c->pending_steps)); ?></small></td></tr>
							<?php } ?>
							<tr><td>Sent</td><td><?php echo $c->verify_dtm ? $user($c->verify_by) . ' on ' . date('d-m-Y h:i a', strtotime($c->verify_dtm)) : '-'; ?></td>
								<td>Approved</td><td><?php echo $c->approve_dtm ? $user($c->approve_by) . ' on ' . date('d-m-Y h:i a', strtotime($c->approve_dtm)) : '-'; ?></td></tr>
						</table>
						<?php echo fnRevokeNote($conn, 'POC_V', $c->pc_id); ?>

						<div class="table-responsive">
							<table class="table table-xs table-bordered">
								<thead><tr class="bg-table-header"><th>#</th><th>Item</th><th class="text-center">Unit</th><th class="text-right">Ordered</th>
									<th class="text-right">Received</th><th class="text-right"><?php echo $state == 'approved' ? 'Closed (not received)' : 'Pending (to be closed)'; ?></th>
									<th class="text-right">Pending Value</th><th>Status <?php echo $state == 'approved' ? 'when closed' : 'now'; ?></th></tr></thead>
								<tbody>
								<?php $n = 1;
								// waiting / draft: the PO as it is now; approved: as it was when closed
								$show = array();
								if ($state != 'approved' && $now) {
									foreach ($now['rows'] as $r) {
										$show[] = array($r['code'], $r['name'], $r['unit'], $r['po_qty'], $r['received'], $r['open'], $r['open_value'], $r['status']);
									}
								} else {
									foreach ($lines as $d) {
										$show[] = array($d->item_purchase_code, $d->item_desciption, $d->po_unit, $d->po_qty, $d->received_qty, $d->closed_qty, $d->closed_value, $d->line_status);
									}
								}
								foreach ($show as $r) {
									echo '<tr><td>' . $n++ . '</td><td>' . htmlspecialchars($r[0] . ' ~ ' . $r[1]) . '</td><td class="text-center">' . htmlspecialchars($r[2]) . '</td>
										<td class="text-right">' . fnQty($r[3]) . '</td><td class="text-right">' . fnQty($r[4]) . '</td>
										<td class="text-right' . ($r[5] > 0 ? ' text-danger font-weight-bold' : '') . '">' . fnQty($r[5]) . '</td>
										<td class="text-right">' . ($r[5] > 0 ? number_format($r[6], 2) : '') . '</td>
										<td><span class="badge ' . (isset($sbadge[$r[7]]) ? $sbadge[$r[7]] : 'bg-grey') . '">' . htmlspecialchars($r[7]) . '</span></td></tr>';
								} ?>
								</tbody>
							</table>
						</div>
						<?php if ($state != 'approved' && $now && $now['steps']) { ?>
							<div class="alert alert-warning py-2">
								<b>Open on the PO now:</b>
								<ul class="mb-0 pl-3"><?php foreach ($now['steps'] as $s) { echo '<li>' . htmlspecialchars($s[0]) . ' <i>' . htmlspecialchars($s[1]) . '</i></li>'; } ?></ul>
							</div>
						<?php } ?>
						<?php if ($problem != '') { ?>
							<div class="alert alert-danger py-2">It cannot be approved as it is now: <?php echo htmlspecialchars($problem); ?> Delete this close.</div>
						<?php } ?>
					</div>
					<div class="card-footer text-center">
						<form method="post" action="po_close_view.php" class="d-inline">
							<?php csrf_fields('po_close_view'); ?>
							<input type="hidden" name="pc_id" value="<?php echo $pc_id; ?>">
							<?php if ($can_approve && $problem == '') { ?>
								<input type="submit" name="APPROVE" class="btn btn-success mr-2" value="Approve - Close the PO" onclick="return confirm('Approve <?php echo addslashes($c->pc_refno); ?>? PO <?php echo addslashes($c->po_refno); ?> will be closed for good - no new GRN can be made on it.');">
							<?php } ?>
							<?php if ($state == 'draft' && $can_v && $problem == '') { ?>
								<a href="po_close_add.php?pc_id=<?php echo $pc_id; ?>" class="btn btn-primary mr-2">Edit and Send Again</a>
							<?php } ?>
							<?php if ($state != 'approved' && $can_v) { ?>
								<input type="submit" name="DELETE" class="btn btn-light mr-2" value="Delete" onclick="return confirm('Delete this close? Nothing was changed on the PO.');">
							<?php } ?>
						</form>
						<?php if ($state == 'pending') { echo fnRevokeButton('POC_V', $pc_id, $c->branch_id, 'Revoke to Draft'); } ?>
						<a href="po_close.php" class="btn btn-light">Back</a>
					</div>
				</div>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

</html>
