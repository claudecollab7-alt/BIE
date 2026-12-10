<?php
// 2026-12-10 new - Letterhead Templates list (Masters): preview, edit, make active / inactive

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/letterhead.php");

isAdmin();
fnLhGuard('mst_letterhead.php');

$conn   = new dbconnect();
$dbconn = new dbhandler();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

if (isset($_POST['STATUS'])) {
	if (!csrf_check_ajax()) {
		$_SESSION['_msg_err'] = "Your session has expired. Please try again..!";
	} else {
		$to = (int)$_POST['STATUS'] == 1 ? 1 : 2;
		$conn->prepare("UPDATE mst_letterhead SET lh_status = ? WHERE lh_id = ?")->execute(array($to, (int)$_POST['lh_id']));
		$_SESSION['_msg'] = $to == 1 ? "Template made active..!" : "Template made inactive - it is no longer offered for new letters..!";
	}
	header("location:mst_letterhead.php");
	die();
}

$rows = array();
try {
	$rows = $conn->query("SELECT l.*, (SELECT COUNT(*) FROM tbl_letter t WHERE t.lh_id = l.lh_id AND t.letter_status = 1) AS letters
						  FROM mst_letterhead l ORDER BY l.lh_status, l.lh_name")->fetchAll(PDO::FETCH_OBJ);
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
	<title><?php echo PAGE_TITLE; ?> - Letterhead Templates</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
	<style>.lh-thumb { width: 60px; border: 1px solid #ccc; }</style>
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
							<span class="breadcrumb-item active">Letterhead Templates</span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">Letterhead Templates</h6>
						<div class="header-elements">
							<div class="list-icons">
								<a class="list-icons-item" href="mst_letterhead_add.php" data-popup="tooltip" title="New Template"><i class="icon-plus-circle2 mr-2"></i></a>
								<a class="list-icons-item" href="letter_list.php" data-popup="tooltip" title="Letters"><i class="icon-files-empty mr-2"></i></a>
							</div>
						</div>
					</div>
					<div class="card-body pt-0 table-responsive">
						<form method="post" id="statusForm" action="mst_letterhead.php">
							<input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
							<input type="hidden" name="lh_id" id="st_lh_id" value="">
							<input type="hidden" name="STATUS" id="st_to" value="">
						</form>
						<table class="table table-xs table-hover table-bordered">
							<thead>
								<tr class="bg-table-header">
									<th>#</th><th>Letterhead</th><th>Template Name</th><th>Ref No. Code</th><th>Margins mm (T / B / L / R)</th><th class="text-right">Letters</th><th>Status</th><th class="text-center">Actions</th>
								</tr>
							</thead>
							<tbody>
							<?php $n = 1;
							foreach ($rows as $r) {
								$img = $r->lh_bg_image !== '' ? '<a href="' . fnLhH(LH_IMG_DIR . $r->lh_bg_image) . '" target="_blank"><img class="lh-thumb" src="' . fnLhH(LH_IMG_DIR . $r->lh_bg_image) . '" alt=""></a>' : '<span class="text-muted">No picture</span>';
								$st = $r->lh_status == 1 ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>';
								echo '<tr><td>' . $n++ . '</td><td>' . $img . '</td><td>' . fnLhH($r->lh_name) . '</td><td>' . fnLhH($r->lh_code) . '</td>
									<td>' . (float)$r->lh_margin_top . ' / ' . (float)$r->lh_margin_bottom . ' / ' . (float)$r->lh_margin_left . ' / ' . (float)$r->lh_margin_right . '</td>
									<td class="text-right">' . (int)$r->letters . '</td><td>' . $st . '</td>
									<td class="text-center text-nowrap">
										<a href="letter_print.php?lh_id=' . (int)$r->lh_id . '" target="_blank" data-popup="tooltip" title="Preview"><i class="icon-eye bg-edit mr-2"></i></a>
										<a href="mst_letterhead_add.php?lh_id=' . (int)$r->lh_id . '" data-popup="tooltip" title="Edit"><i class="icon-pencil5 bg-edit mr-2"></i></a>'
										. ($r->lh_status == 1 ? '<a href="letter_add.php?lh_id=' . (int)$r->lh_id . '" data-popup="tooltip" title="New letter on it"><i class="icon-file-plus bg-edit mr-2"></i></a>' : '') . '
										<a href="javascript:;" class="lh-status" data-id="' . (int)$r->lh_id . '" data-to="' . ($r->lh_status == 1 ? 2 : 1) . '" data-popup="tooltip" title="' . ($r->lh_status == 1 ? 'Make inactive' : 'Make active') . '"><i class="' . ($r->lh_status == 1 ? 'icon-blocked' : 'icon-checkmark3') . ' bg-edit mr-2"></i></a>
									</td></tr>';
							}
							if (count($rows) == 0) {
								echo '<tr><td colspan="8" class="text-center">No templates yet...</td></tr>';
							} ?>
							</tbody>
						</table>
						<p class="text-muted mt-2 mb-0">An inactive template is not offered for new letters; letters already written on it still print.</p>
					</div>
				</div>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>
<script type="text/javascript">
	$(document).on('click', '.lh-status', function() {
		var to = $(this).data('to');
		if (!confirm(to == 2 ? 'Make this template inactive? It is no longer offered for new letters.' : 'Make this template active?')) {
			return;
		}
		$('#st_lh_id').val($(this).data('id'));
		$('#st_to').val(to);
		$('#statusForm').submit();
	});
</script>

</html>
