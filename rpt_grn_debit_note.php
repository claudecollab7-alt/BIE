<?php
// 2026-12-09 new - GRN Payment Debit Note report: every debit note of the branch for a period, with its state

ob_start();
session_start();

require_once("inc/common/userclass.php");

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$from = isset($_GET['from_date']) && $_GET['from_date'] != '' ? $_GET['from_date'] : date('Y-m-01');
$to = isset($_GET['to_date']) && $_GET['to_date'] != '' ? $_GET['to_date'] : date('Y-m-d');
$state = isset($_GET['state']) ? (string)$_GET['state'] : '';
foreach (array('from', 'to') as $v) {
	$d = DateTime::createFromFormat('!Y-m-d', $$v);
	$$v = $d ? $d->format('Y-m-d') : date('Y-m-d');
}
// the branch, or every branch for a viewer of GRN payments
$all_branches = fnTaskCan('GRN_PAYMENT', 'W') || fnTaskCan('GRN_DN', 'A');
$where = "d.gdn_status = 1 AND d.gdn_date BETWEEN :f AND :t" . ($all_branches ? "" : " AND d.branch_id = " . (int)$_SESSION['_user_branch']);
if ($state == 'draft') {
	$where .= " AND d.gdn_verify_status = 0";
} elseif ($state == 'pending') {
	$where .= " AND d.gdn_verify_status = 1 AND d.gdn_approve_status = 0";
} elseif ($state == 'approved') {
	$where .= " AND d.gdn_approve_status = 1";
}
$rows = array();
try {
	$st = $conn->prepare("SELECT d.*, g.grn_ref_code, g.grn_refno AS bill_no, s.supp_name, b.branch_name, uv.usr_name AS sent_by, ua.usr_name AS approved_by
						  FROM tbl_grn_debit_note d LEFT JOIN tbl_grn g ON g.grn_id = d.grn_id LEFT JOIN mst_supplier_new s ON s.supp_id = d.supp_id
						  LEFT JOIN mst_branch b ON b.branch_id = d.branch_id LEFT JOIN tbl_user uv ON uv.usr_id = d.gdn_verify_by
						  LEFT JOIN tbl_user ua ON ua.usr_id = d.gdn_approve_by
						  WHERE " . $where . " ORDER BY d.gdn_date, d.gdn_id");
	$st->execute(array(':f' => $from, ':t' => $to));
	$rows = $st->fetchAll(PDO::FETCH_OBJ);
} catch (Exception $e) {
	$_SESSION['_msg_err'] = "Run db/post_upload_091226_debit_note_po_transfer_approval.sql first..!";
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - GRN Debit Note Report</title>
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
							<a href="#" class="breadcrumb-item"> Report</a>
							<span class="breadcrumb-item active">GRN Debit Note Report</span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">GRN Payment Debit Notes</h6>
					</div>
					<div class="card-body">
						<form method="get" class="form-inline mb-3 d-print-none">
							<label class="mr-2">From</label><input type="date" name="from_date" class="form-control mr-3" value="<?php echo $from; ?>">
							<label class="mr-2">To</label><input type="date" name="to_date" class="form-control mr-3" value="<?php echo $to; ?>">
							<select name="state" class="form-control mr-3">
								<?php foreach (array('' => 'All', 'approved' => 'Approved', 'pending' => 'Waiting for approval', 'draft' => 'Draft (revoked)') as $k => $v) {
									echo '<option value="' . $k . '"' . ($k == $state ? ' selected' : '') . '>' . $v . '</option>';
								} ?>
							</select>
							<button type="submit" class="btn btn-custom">Report</button>
						</form>
						<div class="table-responsive">
							<table class="table table-xs table-bordered table-hover">
								<thead>
									<tr class="bg-table-header">
										<th>#</th><th>Debit Note No.</th><th>Date</th><th>GRN No.</th><th>Supplier / Bill No.</th><?php echo $all_branches ? '<th>Branch</th>' : ''; ?>
										<th class="text-right">Bill</th><th class="text-right">Paid</th><th class="text-right">Closed</th><th>Remarks</th><th>Status</th><th>Sent</th><th>Approved</th>
									</tr>
								</thead>
								<tbody>
								<?php
								$n = 1;
								$tot = 0;
								foreach ($rows as $r) {
									if ($r->gdn_approve_status == 1) {
										$badge = '<span class="badge" style="background:#ff9800;color:#fff;">Approved</span>';
										$tot += $r->gdn_amount;
									} elseif ($r->gdn_verify_status == 1) {
										$badge = '<span class="badge badge-info">Waiting</span>';
									} else {
										$badge = '<span class="badge badge-secondary">Draft</span>';
									}
									echo '<tr><td>' . $n++ . '</td><td>' . htmlspecialchars($r->gdn_refno) . '</td><td>' . date('d-m-Y', strtotime($r->gdn_date)) . '</td>
										<td><a href="grn_pay_receipt.php?grn_id=' . (int)$r->grn_id . '">' . htmlspecialchars($r->grn_ref_code) . '</a></td>
										<td>' . htmlspecialchars($r->supp_name) . '<br><small>' . htmlspecialchars($r->bill_no) . '</small></td>'
										. ($all_branches ? '<td>' . htmlspecialchars($r->branch_name) . '</td>' : '') . '
										<td class="text-right">' . number_format($r->bill_amount, 2) . '</td><td class="text-right">' . number_format($r->paid_amount, 2) . '</td>
										<td class="text-right font-weight-bold">' . number_format($r->gdn_amount, 2) . '</td><td>' . htmlspecialchars($r->gdn_remarks) . '</td><td>' . $badge . '</td>
										<td>' . ($r->gdn_verify_dtm ? htmlspecialchars($r->sent_by) . '<br><small>' . date('d-m-Y', strtotime($r->gdn_verify_dtm)) . '</small>' : '') . '</td>
										<td>' . ($r->gdn_approve_dtm ? htmlspecialchars($r->approved_by) . '<br><small>' . date('d-m-Y', strtotime($r->gdn_approve_dtm)) . '</small>' : '') . '</td></tr>';
								}
								if (count($rows) == 0) {
									echo '<tr><td colspan="13" class="text-center">No debit notes in this period</td></tr>';
								} else {
									echo '<tr class="font-weight-bold"><td colspan="' . ($all_branches ? 8 : 7) . '" class="text-right">Total closed (approved)</td><td class="text-right">' . number_format($tot, 2) . '</td><td colspan="4"></td></tr>';
								}
								?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

</html>
