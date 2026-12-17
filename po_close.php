<?php
// 2026-12-17 new screen - PO Close list: the closes of the branch (search, status, dates); Add opens po_close_add.php,
//            View opens po_close_view.php (approve / revoke / delete). Rules in inc/common/po_close.php.

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/po_close.php");

isAdmin();

$conn   = new dbconnect();
$dbconn = new dbhandler();

$branch_id = (int)$_SESSION['_user_branch'];
$can_close = fnTaskCan('PO_CLOSE', 'V', $branch_id);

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

$where = "c.pc_status = 1 AND c.branch_id = ?";
$args = array($branch_id);
if ($state == 'approved') {
	$where .= " AND c.approve_status = 1";
} elseif ($state == 'pending') {
	$where .= " AND c.approve_status <> 1 AND c.verify_status = 1";
} elseif ($state == 'draft') {
	$where .= " AND c.approve_status <> 1 AND c.verify_status <> 1";
}
if ($from !== '') {
	$where .= " AND c.pc_date >= ?";
	$args[] = $from;
}
if ($to !== '') {
	$where .= " AND c.pc_date <= ?";
	$args[] = $to;
}
if ($q !== '') {
	$where .= " AND (c.pc_refno LIKE ? OR p.po_refno LIKE ? OR s.supp_name LIKE ? OR c.pc_reason LIKE ?)";
	for ($i = 0; $i < 4; $i++) {
		$args[] = '%' . $q . '%';
	}
}

$rows = array();
$db_err = false;
try {
	$st = $conn->prepare("SELECT c.*, p.po_refno, p.po_date, s.supp_name, u.usr_name,
							(SELECT COUNT(*) FROM tbl_po_close_details d WHERE d.pc_id = c.pc_id AND d.closed_qty > 0) AS open_lines,
							(SELECT COUNT(*) FROM tbl_po_close_details d WHERE d.pc_id = c.pc_id) AS line_count
						  FROM tbl_po_close c LEFT JOIN tbl_purchase_order p ON p.po_id = c.po_id
						  LEFT JOIN mst_supplier_new s ON s.supp_id = c.supp_id LEFT JOIN tbl_user u ON u.usr_id = c.created_by
						  WHERE " . $where . " ORDER BY c.pc_id DESC LIMIT 500");
	$st->execute($args);
	$rows = $st->fetchAll(PDO::FETCH_OBJ);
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
	<title><?php echo PAGE_TITLE; ?> - PO Close List</title>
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
							<span class="breadcrumb-item active">PO Close List</span>
						</div>
					</div>
				</div>
			</div>

			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">List of PO Closes - This Branch</h6>
						<div class="header-elements">
							<div class="list-icons">
								<a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a>
								<?php if ($can_close) { ?>
									<a class="list-icons-item" href="po_close_add.php" data-popup="tooltip" title="New PO Close"><i class="icon-plus-circle2 mr-2"></i></a>
								<?php } ?>
							</div>
						</div>
					</div>
					<div class="card-body pt-2">
						<form method="get" action="po_close.php">
							<div class="form-group row pl-2 mb-0">
								<div class="col-md-4">
									<div class="form-group">
										<label>Search</label>
										<input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Close No. / PO No. / Supplier Name / Reason">
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label>Status</label>
										<select name="state" class="form-control">
											<?php foreach (array('' => '-- All --', 'pending' => 'Waiting for approval', 'approved' => 'Approved - PO closed', 'draft' => 'Draft (revoked)') as $k => $v) {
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
										<?php if ($can_close) { ?>
											<a href="po_close_add.php" class="btn btn-custom ml-1"><i class="icon-plus2 mr-1"></i> Add</a>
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
										<th>#</th><th>Close No.</th><th>Date</th><th>PO</th><th class="text-center">Items closed</th>
										<th class="text-right">PO value</th><th class="text-right">Value not received</th><th>Reason</th><th>Status</th><th>By</th><th class="text-center">Actions</th>
									</tr>
								</thead>
								<tbody>
								<?php
								if ($db_err) {
									echo '<tr><td colspan="11" class="text-center text-danger">Run db/post_upload_171226_po_close.sql first</td></tr>';
								}
								$n = 1;
								foreach ($rows as $c) {
									list($st_key, $st_badge) = fnPcState($c);
									$act = '<a href="po_close_view.php?pc_id=' . (int)$c->pc_id . '" data-popup="tooltip" title="View"><i class="icon-eye bg-edit mr-2"></i></a>';
									if ($st_key == 'draft' && $can_close) {
										$act .= '<a href="po_close_add.php?pc_id=' . (int)$c->pc_id . '" data-popup="tooltip" title="Edit and Send Again"><i class="icon-pencil5 bg-edit mr-2"></i></a>';
									}
									echo '<tr><td>' . $n++ . '</td>
										<td><a href="po_close_view.php?pc_id=' . (int)$c->pc_id . '">' . htmlspecialchars($c->pc_refno) . '</a></td>
										<td class="text-nowrap">' . date('d-m-Y', strtotime($c->pc_date)) . '</td>
										<td><a href="po_print.php?po_id=' . (int)$c->po_id . '">' . htmlspecialchars($c->po_refno) . '</a><br><small class="text-muted">' . htmlspecialchars($c->supp_name) . '</small></td>
										<td class="text-center">' . (int)$c->open_lines . ' of ' . (int)$c->line_count . '</td>
										<td class="text-right">' . number_format((float)$c->po_value, 2) . '</td>
										<td class="text-right">' . number_format((float)$c->open_value, 2) . '</td>
										<td>' . htmlspecialchars($c->pc_reason) . '</td><td>' . $st_badge . '</td>
										<td>' . htmlspecialchars($c->usr_name) . '<br><small class="text-muted">' . ($c->created_dtm ? date('d-M-y h:i a', strtotime($c->created_dtm)) : '') . '</small></td>
										<td class="text-center text-nowrap">' . $act . '</td></tr>';
								}
								if (!$db_err && count($rows) == 0) {
									echo '<tr><td colspan="11" class="text-center">No PO closes for this search</td></tr>';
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
