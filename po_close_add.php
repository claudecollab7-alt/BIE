<?php
// 2026-12-17 new screen - PO Close: pick an approved PO that still has qty to come, see its items and their status, enter the
//            reason and send the close for approval (Task Settings PO_CLOSE V). Nothing changes on the PO until it is approved
//            on po_close_view.php. A draft (revoked back) opens here with ?pc_id= to be corrected and sent again.
//            Rules in inc/common/po_close.php.

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/po_close.php");

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

$branch_id = (int)$_SESSION['_user_branch'];
if (!fnTaskCan('PO_CLOSE', 'V', $branch_id)) {
	$_SESSION['_msg_err'] = "Closing a PO needs Task Settings: PO Close - Verifier for this branch..!";
	header("location:po_close.php");
	die();
}

if (isset($_POST['CLOSE_PO'])) {
	if (!csrf_check('po_close')) {
		csrf_fail('po_close_add.php');
	}
	$po_id = (int)$_POST['po_id'];
	$edit_id = isset($_POST['pc_id']) ? (int)$_POST['pc_id'] : 0;
	$back = "po_close_add.php?" . ($edit_id > 0 ? "pc_id=" . $edit_id : "po_id=" . $po_id);
	try {
		db_begin($conn);
		if ($edit_id > 0) {
			$c = fnPcGet($conn, $edit_id, true);
			if (!$c || $c->verify_status == 1 || $c->approve_status == 1) {
				throw new Exception("Only a draft close can be changed..!");
			}
			$po_id = (int)$c->po_id;
		}
		$reason = trim((string)$_POST['pc_reason']);
		if (strlen($reason) < 3) {
			throw new Exception("Please enter the reason for closing this PO..!");
		}
		$data = fnPcLoad($conn, $po_id, true, $edit_id);
		$po = $data['po'];
		if (!fnTaskCan('PO_CLOSE', 'V', $po->branch_id)) {
			throw new Exception("You are not allowed to close POs of this branch (Task Settings: PO Close)..!");
		}
		$now = date('Y-m-d H:i:s');
		$uid = (int)$_SESSION['_user_id'];
		$steps = fnPcStepsText($data['steps']);
		if ($edit_id > 0) {
			$pc_id = $edit_id;
			$refno = $c->pc_refno;
			$conn->prepare("UPDATE tbl_po_close SET pc_date = :d, pc_reason = :r, po_value = :v, open_value = :o, pending_steps = :s,
							verify_status = 1, verify_by = :u, verify_dtm = :t WHERE pc_id = :id")
				->execute(array(':d' => date('Y-m-d'), ':r' => substr($reason, 0, 500), ':v' => (float)$po->po_value, ':o' => $data['open_value'],
					':s' => $steps, ':u' => $uid, ':t' => $now, ':id' => $pc_id));
		} else {
			$finyr = $dbconn->GetSingleReconrd("mst_finyear", "finyr", "finyr_active", 1);
			$slno = (int)$conn->query("SELECT IFNULL(MAX(pc_slno), 0) FROM tbl_po_close WHERE branch_id = " . (int)$po->branch_id . " AND pc_finyr = " . $conn->quote($finyr) . " FOR UPDATE")->fetchColumn() + 1;
			$refno = 'POC/' . leadingZeros($slno, 4) . '/BIE/' . $dbconn->GetSingleReconrd("mst_branch", "branch_code", "branch_id", $po->branch_id) . '/' . $finyr;
			$conn->prepare("INSERT INTO tbl_po_close (pc_refno, pc_slno, pc_finyr, pc_date, branch_id, po_id, supp_id, pc_reason, po_value, open_value, pending_steps,
							pc_status, verify_status, verify_by, verify_dtm, created_by)
							VALUES (:r, :s, :f, :d, :b, :p, :sp, :rs, :v, :o, :st, 1, 1, :u, :t, :u2)")
				->execute(array(':r' => $refno, ':s' => $slno, ':f' => $finyr, ':d' => date('Y-m-d'), ':b' => (int)$po->branch_id, ':p' => (int)$po->po_id,
					':sp' => (int)$po->supp_id, ':rs' => substr($reason, 0, 500), ':v' => (float)$po->po_value, ':o' => $data['open_value'], ':st' => $steps,
					':u' => $uid, ':t' => $now, ':u2' => $uid));
			$pc_id = (int)$conn->lastInsertId();
		}
		fnPcSaveLines($conn, $pc_id, $data['rows']);
		db_commit($conn);
		$_SESSION['_msg'] = "PO Close " . $refno . " sent for approval - PO " . $po->po_refno . " is closed once it is approved..!";
		header("location:po_close_view.php?pc_id=" . $pc_id);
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
$po_id = isset($_GET['po_id']) ? (int)$_GET['po_id'] : 0;
$edit = null;
if (isset($_GET['pc_id'])) {
	$edit = fnPcGet($conn, (int)$_GET['pc_id']);
	if (!$edit || $edit->verify_status == 1 || $edit->approve_status == 1 || $edit->branch_id != $branch_id) {
		$_SESSION['_msg_err'] = "Only a draft close of this branch can be changed..!";
		header("location:po_close.php");
		die();
	}
	$po_id = (int)$edit->po_id;
}
$edit_pc = $edit ? (int)$edit->pc_id : 0;
$pos = array();
$data = null;
$problem = '';
try {
	$pos = fnPcOpenPos($conn, $branch_id);
	if ($po_id > 0) {
		$data = fnPcLoad($conn, $po_id, false, $edit_pc);
		if ($data['po']->branch_id != $branch_id) {
			$data = null;
			$problem = "That PO is of another branch..!";
		}
	}
} catch (Exception $e) {
	$problem = $e->getMessage();
	if (strpos($problem, 'po_closed_status') !== false || strpos($problem, 'tbl_po_close') !== false) {
		$problem = "Run db/post_upload_171226_po_close.sql first..!";
	}
}
$po = $data ? $data['po'] : null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - <?php echo $edit ? 'Edit' : 'New'; ?> PO Close</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
	<style>
		.pc-table td, .pc-table th { vertical-align: middle; }
		.pc-open { color: #c62828; font-weight: bold; }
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
							<a href="po_close.php" class="breadcrumb-item"> PO Close</a>
							<span class="breadcrumb-item active"><?php echo $edit ? 'Edit' : 'New'; ?></span>
						</div>
					</div>
				</div>
			</div>

			<div class="content pt-0">
				<form name="pcForm" id="pcForm" method="POST" action="po_close_add.php" onSubmit="return fnValidate();">
					<?php csrf_fields('po_close'); ?>
					<input type="hidden" name="po_id" value="<?php echo $po ? (int)$po->po_id : 0; ?>">
					<input type="hidden" name="pc_id" value="<?php echo $edit_pc; ?>">
					<div class="card">
						<div class="card-header bg-pgheader text-white header-elements-inline">
							<h6 class="card-title"><?php echo $edit ? 'PO Close ' . htmlspecialchars($edit->pc_refno) . ' - draft, correct and send again' : 'New PO Close'; ?></h6>
							<div class="header-elements">
								<div class="list-icons">
									<a class="list-icons-item" href="po_close.php" data-popup="tooltip" title="PO Close List"><i class="icon-list mr-2"></i></a>
								</div>
							</div>
						</div>
						<div class="card-body">
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">Pending PO <span class="text-mandatory">*</span></label>
								<div class="col-lg-4">
									<select id="po_sel" class="form-control select-search" <?php echo $edit ? 'disabled' : ''; ?>>
										<option value="">Select the PO to close</option>
										<?php
										if ($po && !isset($pos[$po->po_id])) {	// the draft's PO
											echo '<option value="' . (int)$po->po_id . '" selected>' . htmlspecialchars($po->po_refno . ' - ' . $po->supp_name) . '</option>';
										}
										foreach ($pos as $p) {
											$txt = $p->po_refno . ' - ' . $p->supp_name . ' (' . ((int)$p->grn_status == 0 ? 'nothing received' : 'part received') . ($p->waiting ? ', close ' . $p->waiting . ' open' : '') . ')';
											echo '<option value="' . (int)$p->po_id . '"' . ($p->po_id == $po_id ? ' selected' : '') . '>' . htmlspecialchars($txt) . '</option>';
										} ?>
									</select>
									<small class="text-muted">Approved POs of this branch with qty still to come.</small>
								</div>
								<label class="col-lg-2 col-form-label">Supplier</label>
								<div class="col-lg-4">
									<input type="text" class="form-control bg-light" readonly tabindex="-1" value="<?php echo $po ? htmlspecialchars($po->supp_name) : ''; ?>">
								</div>
							</div>
							<?php if ($po) { ?>
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">PO Date</label>
								<div class="col-lg-4"><input type="text" class="form-control bg-light" readonly tabindex="-1" value="<?php echo date('d-m-Y', strtotime($po->po_date)); ?>"></div>
								<label class="col-lg-2 col-form-label">PO Value</label>
								<div class="col-lg-4"><input type="text" class="form-control bg-light" readonly tabindex="-1" value="<?php echo number_format((float)$po->po_value, 2); ?>"></div>
							</div>
							<?php } ?>
							<?php if ($problem != '') { echo '<div class="alert alert-danger py-2">' . htmlspecialchars($problem) . '</div>'; } ?>

							<?php if ($data) { ?>
							<legend class="font-weight-semibold mt-3"><i class="icon-list-unordered mr-2"></i><?php echo htmlspecialchars($po->po_refno); ?> - items and their status</legend>
							<div class="table-responsive">
								<table class="table table-xs table-bordered pc-table">
									<thead>
										<tr class="bg-table-header">
											<th>#</th><th>Item</th><th class="text-center">Unit</th><th class="text-right">Ordered</th><th class="text-right">Received</th>
											<th class="text-right">Pending (to be closed)</th><th class="text-right">Pending Value</th><th>Status</th>
										</tr>
									</thead>
									<tbody>
									<?php $n = 1;
									$badge = array('Pending' => 'bg-warning', 'Partial' => 'bg-grey', 'Received' => 'bg-success');
									foreach ($data['rows'] as $r) {
										echo '<tr><td>' . $n++ . '</td><td>' . htmlspecialchars($r['code'] . ' ~ ' . $r['name']) . '</td>
											<td class="text-center">' . htmlspecialchars($r['unit']) . '</td>
											<td class="text-right">' . fnQty($r['po_qty']) . '</td><td class="text-right">' . fnQty($r['received']) . '</td>
											<td class="text-right' . ($r['open'] > 0 ? ' pc-open' : '') . '">' . fnQty($r['open']) . '</td>
											<td class="text-right">' . ($r['open'] > 0 ? number_format($r['open_value'], 2) : '') . '</td>
											<td><span class="badge ' . $badge[$r['status']] . '">' . $r['status'] . '</span></td></tr>';
									} ?>
									</tbody>
									<tfoot>
										<tr><td colspan="6" class="text-right">Value not received</td><td class="text-right font-weight-bold"><?php echo number_format($data['open_value'], 2); ?></td><td></td></tr>
									</tfoot>
								</table>
							</div>

							<?php if ($data['steps']) { ?>
							<div class="alert alert-warning py-2 mt-3 mb-0">
								<b>Please note before closing:</b>
								<ul class="mb-0 pl-3">
									<?php foreach ($data['steps'] as $s) { echo '<li>' . htmlspecialchars($s[0]) . ' <i>' . htmlspecialchars($s[1]) . '</i></li>'; } ?>
								</ul>
							</div>
							<?php } ?>

							<div class="form-group row mt-3">
								<label class="col-lg-2 col-form-label">Reason <span class="text-mandatory">*</span></label>
								<div class="col-lg-10">
									<textarea class="form-control" name="pc_reason" id="pc_reason" rows="2" maxlength="500" placeholder="Why is this PO no longer needed? (mandatory)"><?php echo $edit ? htmlspecialchars($edit->pc_reason) : ''; ?></textarea>
								</div>
							</div>
							<p class="text-muted mb-0">Once approved the PO reads <span class="badge bg-success">Completed</span> <?php echo fnPcBadge(); ?>, no new GRN can be made on it and it cannot be reopened. The PO qty and value are not changed.</p>
							<?php } ?>
						</div>
						<?php if ($data) { ?>
						<div class="card-footer text-center">
							<input class="btn btn-custom" type="submit" name="CLOSE_PO" value="Send for Approval">
							<input class="btn btn-light" type="button" value="Cancel" onclick="window.location.href='<?php echo $edit ? 'po_close_view.php?pc_id=' . $edit_pc : 'po_close.php'; ?>'">
						</div>
						<?php } ?>
					</div>
				</form>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

<script type="text/javascript">
	var wasSubmitted = false;

	function fnValidate() {
		if (wasSubmitted) {
			return false;
		}
		if ($.trim($('#pc_reason').val()).length < 3) {
			alert('Please enter the reason for closing this PO..!');
			$('#pc_reason').focus();
			return false;
		}
		if (!confirm('Send the close of <?php echo $po ? addslashes($po->po_refno) : ''; ?> for approval?\n\nOnce approved the PO is closed for good - pending qty will not come.')) {
			return false;
		}
		wasSubmitted = true;
		return true;
	}

	$(function() {
		$('#po_sel').on('change', function() {
			if ($(this).val() != '') { window.location.href = 'po_close_add.php?po_id=' + $(this).val(); }
		});
	});
</script>

</html>
