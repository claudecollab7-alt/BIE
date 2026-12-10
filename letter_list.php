<?php
// 2026-12-10 new - Letters list (Masters): filter by letterhead and date, edit, print, delete

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/letterhead.php");

isAdmin();
fnLhGuard('letter_list.php');

$conn   = new dbconnect();
$dbconn = new dbhandler();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

if (isset($_POST['DELETE'])) {
	if (!csrf_check_ajax()) {
		$_SESSION['_msg_err'] = "Your session has expired. Please try again..!";
	} else {
		$conn->prepare("UPDATE tbl_letter SET letter_status = 0 WHERE letter_id = ?")->execute(array((int)$_POST['letter_id']));
		$_SESSION['_msg'] = "Letter deleted..!";
	}
	header("location:letter_list.php");
	die();
}

$lh_id = (int)(isset($_GET['lh_id']) ? $_GET['lh_id'] : 0);
$from = isset($_GET['from_date']) ? (string)$_GET['from_date'] : date('Y-m-d', strtotime('-1 year'));
$to = isset($_GET['to_date']) ? (string)$_GET['to_date'] : '';
foreach (array('from', 'to') as $v) {
	if ($$v !== '') {
		$d = DateTime::createFromFormat('!Y-m-d', $$v);
		$$v = $d ? $d->format('Y-m-d') : '';
	}
}
$where = "l.letter_status = 1";
$args = array();
if ($lh_id > 0) {
	$where .= " AND l.lh_id = ?";
	$args[] = $lh_id;
}
if ($from !== '') {
	$where .= " AND IFNULL(l.letter_date, DATE(l.created_dtm)) >= ?";
	$args[] = $from;
}
if ($to !== '') {
	$where .= " AND IFNULL(l.letter_date, DATE(l.created_dtm)) <= ?";
	$args[] = $to;
}
$rows = $tpls = array();
try {
	$st = $conn->prepare("SELECT l.letter_id, l.letter_refno, l.letter_date, l.letter_to, l.letter_subject, l.created_dtm, t.lh_name, u.usr_name
						  FROM tbl_letter l LEFT JOIN mst_letterhead t ON t.lh_id = l.lh_id LEFT JOIN tbl_user u ON u.usr_id = l.created_by
						  WHERE " . $where . " ORDER BY l.letter_id DESC");
	$st->execute($args);
	$rows = $st->fetchAll(PDO::FETCH_OBJ);
	$tpls = $conn->query("SELECT lh_id, lh_name, lh_status FROM mst_letterhead ORDER BY lh_status, lh_name")->fetchAll(PDO::FETCH_OBJ);
} catch (Exception $e) {
	$_SESSION['_msg_err'] = "Run db/post_upload_101226_letterhead.sql first..!";
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Letters</title>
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
							<a href="#" class="breadcrumb-item"> Masters</a>
							<span class="breadcrumb-item active">Letters</span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">Letters</h6>
						<div class="header-elements">
							<div class="list-icons">
								<a class="list-icons-item" href="letter_add.php" data-popup="tooltip" title="New Letter"><i class="icon-plus-circle2 mr-2"></i></a>
								<?php if (fnLhCanUse('mst_letterhead.php')) { ?><a class="list-icons-item" href="mst_letterhead.php" data-popup="tooltip" title="Letterhead Templates"><i class="icon-image2 mr-2"></i></a><?php } ?>
							</div>
						</div>
					</div>
					<div class="card-body">
						<form method="get" class="form-inline mb-3">
							<label class="mr-2">Letterhead</label>
							<select name="lh_id" class="form-control mr-3">
								<option value="0">All</option>
								<?php foreach ($tpls as $r) {
									echo '<option value="' . (int)$r->lh_id . '"' . ($r->lh_id == $lh_id ? ' selected' : '') . '>' . fnLhH($r->lh_name) . ($r->lh_status != 1 ? ' (inactive)' : '') . '</option>';
								} ?>
							</select>
							<label class="mr-2">From</label><input type="date" name="from_date" class="form-control mr-3" value="<?php echo fnLhH($from); ?>">
							<label class="mr-2">To</label><input type="date" name="to_date" class="form-control mr-3" value="<?php echo fnLhH($to); ?>">
							<button type="submit" class="btn btn-custom">Show</button>
						</form>
						<form method="post" id="delForm" action="letter_list.php">
							<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
							<input type="hidden" name="letter_id" id="del_id" value="">
							<input type="hidden" name="DELETE" value="1">
						</form>
						<div class="table-responsive">
							<table class="table table-xs table-hover table-bordered">
								<thead>
									<tr class="bg-table-header"><th>#</th><th>Ref No.</th><th>Date</th><th>Letterhead</th><th>To</th><th>Subject</th><th>Created By</th><th class="text-center">Actions</th></tr>
								</thead>
								<tbody>
								<?php $n = 1;
								foreach ($rows as $r) {
									$to_first = trim(strtok((string)$r->letter_to, "\n"));
									echo '<tr><td>' . $n++ . '</td><td>' . fnLhH($r->letter_refno) . '</td><td>' . ($r->letter_date ? date('d-m-Y', strtotime($r->letter_date)) : '') . '</td>
										<td>' . fnLhH($r->lh_name) . '</td><td>' . fnLhH($to_first) . '</td><td>' . fnLhH($r->letter_subject) . '</td>
										<td>' . fnLhH($r->usr_name) . '<br><small class="text-muted">' . ($r->created_dtm ? date('d-m-Y', strtotime($r->created_dtm)) : '') . '</small></td>
										<td class="text-center text-nowrap">
											<a href="letter_print.php?id=' . (int)$r->letter_id . '" target="_blank" data-popup="tooltip" title="Print"><i class="icon-printer bg-edit mr-2"></i></a>
											<a href="letter_add.php?id=' . (int)$r->letter_id . '" data-popup="tooltip" title="Edit"><i class="icon-pencil5 bg-edit mr-2"></i></a>
											<a href="javascript:;" class="lt-del" data-id="' . (int)$r->letter_id . '" data-ref="' . fnLhH($r->letter_refno) . '" data-popup="tooltip" title="Delete"><i class="icon-bin bg-delete mr-2"></i></a>
										</td></tr>';
								}
								if (count($rows) == 0) {
									echo '<tr><td colspan="8" class="text-center">No letters in this period</td></tr>';
								} ?>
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
<script type="text/javascript">
	$(document).on('click', '.lt-del', function() {
		if (!confirm('Delete letter ' + $(this).data('ref') + '?')) {
			return;
		}
		$('#del_id').val($(this).data('id'));
		$('#delForm').submit();
	});
</script>

</html>
