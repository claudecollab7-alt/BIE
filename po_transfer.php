<?php
// 2026-12-01 new screen - PO Transfer: move the not-yet-received qty of PO lines to another existing PO of the branch
// 2026-12-09 saving sends the transfer for approval (Task Settings PO_TRANSFER V); approve / revoke on po_transfer_view.php
// 2026-12-14 now the list of PO transfers of the branch (search, status, dates); Add opens the form, po_transfer_add.php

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

$branch_id = (int)$_SESSION['_user_branch'];
$can_transfer = fnTaskCan('PO_TRANSFER', 'V', $branch_id);

$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$state = isset($_GET['state']) ? (string)$_GET['state'] : '';
if (!in_array($state, array('', 'pending', 'approved', 'draft'), true)) {
	$state = '';
}
$from = isset($_GET['from_date']) ? (string)$_GET['from_date'] : date('Y-m-d', strtotime('-6 months'));
$to = isset($_GET['to_date']) ? (string)$_GET['to_date'] : '';
foreach (array('from', 'to') as $v) {
	if ($$v !== '') {
		$d = DateTime::createFromFormat('!Y-m-d', $$v);
		$$v = $d ? $d->format('Y-m-d') : '';
	}
}

$where = "t.pt_status = 1 AND t.branch_id = ?";
$args = array($branch_id);
if ($state == 'approved') {
	$where .= " AND t.approve_status = 1";
} elseif ($state == 'pending') {
	$where .= " AND t.approve_status <> 1 AND t.verify_status = 1";
} elseif ($state == 'draft') {
	$where .= " AND t.approve_status <> 1 AND t.verify_status <> 1";
}
if ($from !== '') {
	$where .= " AND t.pt_date >= ?";
	$args[] = $from;
}
if ($to !== '') {
	$where .= " AND t.pt_date <= ?";
	$args[] = $to;
}
if ($q !== '') {
	$where .= " AND (t.pt_refno LIKE ? OR f.po_refno LIKE ? OR o.po_refno LIKE ? OR fs.supp_name LIKE ? OR ts.supp_name LIKE ?)";
	for ($i = 0; $i < 5; $i++) {
		$args[] = '%' . $q . '%';
	}
}

$rows = array();
$lines = array();
$db_err = false;
try {
	$st = $conn->prepare("SELECT t.*, f.po_refno AS from_refno, o.po_refno AS to_refno, fs.supp_name AS from_supp, ts.supp_name AS to_supp, u.usr_name
						  FROM tbl_po_transfer t LEFT JOIN tbl_purchase_order f ON f.po_id = t.from_po_id
						  LEFT JOIN tbl_purchase_order o ON o.po_id = t.to_po_id
						  LEFT JOIN mst_supplier_new fs ON fs.supp_id = t.from_supp_id LEFT JOIN mst_supplier_new ts ON ts.supp_id = t.to_supp_id
						  LEFT JOIN tbl_user u ON u.usr_id = t.created_by
						  WHERE " . $where . " ORDER BY t.pt_id DESC LIMIT 500");
	$st->execute($args);
	$rows = $st->fetchAll(PDO::FETCH_OBJ);
	if (count($rows) > 0) {
		$ids = implode(',', array_map(function ($r) { return (int)$r->pt_id; }, $rows));
		$dq = $conn->query("SELECT d.*, i.item_purchase_code FROM tbl_po_transfer_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
							WHERE d.pt_id IN (" . $ids . ") ORDER BY d.pt_id, d.ptd_id");
		foreach ($dq->fetchAll(PDO::FETCH_OBJ) as $d) {
			$lines[$d->pt_id][] = $d;
		}
	}
} catch (Exception $e) {
	$db_err = true;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - PO Transfer List</title>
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
							<a href="#" class="breadcrumb-item"> Purchase</a>
							<span class="breadcrumb-item active">PO Transfer List</span>
						</div>
					</div>
				</div>
			</div>

			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">List of PO Transfers - This Branch</h6>
						<div class="header-elements">
							<div class="list-icons">
								<a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a>
								<?php if ($can_transfer) { ?>
									<a class="list-icons-item" href="po_transfer_add.php" data-popup="tooltip" title="New PO Transfer"><i class="icon-plus-circle2 mr-2"></i></a>
								<?php } ?>
							</div>
						</div>
					</div>
					<div class="card-body pt-2">
						<form method="get" action="po_transfer.php">
							<div class="form-group row pl-2 mb-0">
								<div class="col-md-4">
									<div class="form-group">
										<label>Search</label>
										<input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Transfer No. / PO No. / Supplier Name">
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label>Status</label>
										<select name="state" class="form-control">
											<?php foreach (array('' => '-- All --', 'pending' => 'Waiting for approval', 'approved' => 'Approved', 'draft' => 'Draft (revoked)') as $k => $v) {
												echo '<option value="' . $k . '"' . ($k === $state ? ' selected' : '') . '>' . $v . '</option>';
											} ?>
										</select>
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label>From Date</label>
										<input type="date" name="from_date" class="form-control" value="<?php echo htmlspecialchars($from); ?>">
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label>To Date</label>
										<input type="date" name="to_date" class="form-control" value="<?php echo htmlspecialchars($to); ?>">
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label class="d-block">&nbsp;</label>
										<button type="submit" class="btn btn-custom">Show</button>
										<?php if ($can_transfer) { ?>
											<a href="po_transfer_add.php" class="btn btn-custom ml-1"><i class="icon-plus2 mr-1"></i> Add</a>
										<?php } ?>
									</div>
								</div>
							</div>
						</form>
						<hr class="mt-0 mb-1">
						<div class="table-responsive">
							<table class="table table-xs table-hover table-bordered mt-0">
								<thead>
									<tr class="bg-table-header">
										<th>#</th><th>Transfer No.</th><th>Date</th><th>From PO</th><th>To PO</th><th>Items</th>
										<th class="text-right">From value</th><th class="text-right">To value</th><th>Notes</th><th>Status</th><th>By</th><th class="text-center">Actions</th>
									</tr>
								</thead>
								<tbody>
								<?php
								if ($db_err) {
									echo '<tr><td colspan="12" class="text-center text-danger">Run db/post_upload_011226_po_transfer.sql and db/post_upload_091226_debit_note_po_transfer_approval.sql first</td></tr>';
								}
								$n = 1;
								foreach ($rows as $t) {
									list($st_key, $st_badge) = fnPtState($t);
									$items = array();
									foreach (isset($lines[$t->pt_id]) ? $lines[$t->pt_id] : array() as $d) {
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
									$act = '<a href="po_transfer_view.php?pt_id=' . (int)$t->pt_id . '" data-popup="tooltip" title="View"><i class="icon-eye bg-edit mr-2"></i></a>';
									if ($st_key == 'draft' && $can_transfer) {
										$act .= '<a href="po_transfer_add.php?pt_id=' . (int)$t->pt_id . '" data-popup="tooltip" title="Edit and Send Again"><i class="icon-pencil5 bg-edit mr-2"></i></a>';
									}
									echo '<tr><td>' . $n++ . '</td>
										<td><a href="po_transfer_view.php?pt_id=' . (int)$t->pt_id . '">' . htmlspecialchars($t->pt_refno) . '</a></td>
										<td class="text-nowrap">' . date('d-m-Y', strtotime($t->pt_date)) . '</td>
										<td><a href="po_print.php?po_id=' . (int)$t->from_po_id . '">' . htmlspecialchars($t->from_refno) . '</a><br><small class="text-muted">' . htmlspecialchars($t->from_supp) . '</small></td>
										<td><a href="po_print.php?po_id=' . (int)$t->to_po_id . '">' . htmlspecialchars($t->to_refno) . '</a><br><small class="text-muted">' . htmlspecialchars($t->to_supp) . '</small></td>
										<td>' . implode('<br>', $items) . '</td>
										<td class="text-right text-nowrap">' . ($vals ? number_format($t->from_value_before, 2) . ' &rarr; ' . number_format($t->from_value_after, 2) : '') . '</td>
										<td class="text-right text-nowrap">' . ($vals ? number_format($t->to_value_before, 2) . ' &rarr; ' . number_format($t->to_value_after, 2) : '') . '</td>
										<td>' . htmlspecialchars($t->pt_notes) . '</td><td>' . $st_badge . '</td>
										<td>' . htmlspecialchars($t->usr_name) . '<br><small class="text-muted">' . date('d-M-y h:i a', strtotime($t->created_dtm)) . '</small></td>
										<td class="text-center text-nowrap">' . $act . '</td></tr>';
								}
								if (!$db_err && count($rows) == 0) {
									echo '<tr><td colspan="12" class="text-center">No PO transfers for this search</td></tr>';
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
