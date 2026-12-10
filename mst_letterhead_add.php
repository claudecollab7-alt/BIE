<?php
// 2026-12-10 new - Letterhead Template create / edit: A4 picture, header and footer in CKEditor, margins, text size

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

$lh_id = (int)(isset($_REQUEST['lh_id']) ? $_REQUEST['lh_id'] : 0);
$t = $lh_id > 0 ? fnLhGet($conn, $lh_id) : false;
if ($lh_id > 0 && !$t) {
	$_SESSION['_msg_err'] = "Template not found..!";
	header("location:mst_letterhead.php");
	die();
}
$self = "mst_letterhead_add.php" . ($lh_id ? "?lh_id=" . $lh_id : "");

if (fnLhPostTooLarge()) {
	$_SESSION['_msg_err'] = "The picture is too large to upload..!";
	header("location:" . $self);
	die();
}
if (isset($_POST['SAVE'])) {
	if (!csrf_check('mst_letterhead')) {
		csrf_fail($self);
	}
	try {
		$name = fnLhPost('lh_name');
		$code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', fnLhPost('lh_code')));
		if ($name === '') {
			throw new Exception("Please enter the template name..!");
		}
		$dup = $conn->prepare("SELECT COUNT(*) FROM mst_letterhead WHERE lh_name = ? AND lh_id <> ?");
		$dup->execute(array($name, $lh_id));
		if ($dup->fetchColumn() > 0) {
			throw new Exception("A template named " . $name . " already exists..!");
		}
		$img = $t ? $t->lh_bg_image : '';
		if (!empty($_POST['remove_image'])) {
			$img = '';
		}
		$new = fnLhSaveImage('lh_bg_file');
		if ($new !== '') {
			$img = $new;
		}
		$data = array(
			':name' => $name,
			':code' => substr($code, 0, 10),
			':img' => $img,
			':head' => isset($_POST['lh_header']) ? (string)$_POST['lh_header'] : '',
			':foot' => isset($_POST['lh_footer']) ? (string)$_POST['lh_footer'] : '',
			':top' => fnLhMm(fnLhPost('lh_margin_top'), 0, 150, 40),
			':bot' => fnLhMm(fnLhPost('lh_margin_bottom'), 0, 150, 25),
			':left' => fnLhMm(fnLhPost('lh_margin_left'), 0, 60, 20),
			':right' => fnLhMm(fnLhPost('lh_margin_right'), 0, 60, 20),
			':pt' => fnLhMm(fnLhPost('lh_font_size'), 7, 20, 11),
			':status' => fnLhPost('lh_status') == '2' ? 2 : 1,
		);
		if ($data[':top'] + $data[':bot'] > 250) {
			throw new Exception("Top and bottom margins leave no room for the letter..!");
		}
		if ($t) {
			$data[':id'] = $lh_id;
			$conn->prepare("UPDATE mst_letterhead SET lh_name = :name, lh_code = :code, lh_bg_image = :img, lh_header = :head, lh_footer = :foot,
				lh_margin_top = :top, lh_margin_bottom = :bot, lh_margin_left = :left, lh_margin_right = :right, lh_font_size = :pt, lh_status = :status
				WHERE lh_id = :id")->execute($data);
			$_SESSION['_msg'] = "Template " . $name . " updated..!";
		} else {
			$data[':by'] = (int)$_SESSION['_user_id'];
			$conn->prepare("INSERT INTO mst_letterhead (lh_name, lh_code, lh_bg_image, lh_header, lh_footer, lh_margin_top, lh_margin_bottom, lh_margin_left,
				lh_margin_right, lh_font_size, lh_status, created_by) VALUES (:name, :code, :img, :head, :foot, :top, :bot, :left, :right, :pt, :status, :by)")
				->execute($data);
			$lh_id = (int)$conn->lastInsertId();
			$_SESSION['_msg'] = "Template " . $name . " saved..!";
		}
		header("location:" . (fnLhPost('after') == 'preview' ? "mst_letterhead_add.php?lh_id=" . $lh_id . "&preview=1" : "mst_letterhead.php"));
		die();
	} catch (Exception $e) {
		if (substr($e->getMessage(), -3) !== '..!') {
			fnLogError($e);
		}
		$_SESSION['_msg_err'] = str_replace("'", "", $e->getMessage());
		header("location:" . $self);
		die();
	}
}

if (!$t) {
	$t = (object)array('lh_id' => 0, 'lh_name' => '', 'lh_code' => '', 'lh_bg_image' => '', 'lh_header' => '', 'lh_footer' => '',
		'lh_margin_top' => 40, 'lh_margin_bottom' => 25, 'lh_margin_left' => 20, 'lh_margin_right' => 20, 'lh_font_size' => 11, 'lh_status' => 1);
}
$body_mm = 210 - (float)$t->lh_margin_left - (float)$t->lh_margin_right;
$finyr = (string)$dbconn->GetSingleReconrd("mst_finyear", "finyr", "finyr_active", 1);
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Letterhead Template</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
	<?php fnLhEditorJs(); ?>
	<style>
		.lh-current img { width: 150px; border: 1px solid #ccc; box-shadow: 0 0 4px rgba(0,0,0,.2); }
		.mm-input { max-width: 90px; text-align: right; }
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
							<a href="mst_letterhead.php" class="breadcrumb-item"> Letterhead Templates</a>
							<span class="breadcrumb-item active"><?php echo $t->lh_id ? 'Edit' : 'New'; ?> Template</span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<form name="thisForm" method="post" action="mst_letterhead_add.php" enctype="multipart/form-data">
					<?php csrf_fields('mst_letterhead'); ?>
					<input type="hidden" name="lh_id" value="<?php echo (int)$t->lh_id; ?>">
					<input type="hidden" name="after" value="">
					<div class="card">
						<div class="card-header bg-pgheader text-white header-elements-inline">
							<h6 class="card-title">Letterhead Template<?php echo $t->lh_id ? ' - ' . fnLhH($t->lh_name) : ''; ?></h6>
							<div class="header-elements">
								<div class="list-icons">
									<?php if ($t->lh_id) { ?><a class="list-icons-item" href="letter_print.php?lh_id=<?php echo (int)$t->lh_id; ?>" target="_blank" data-popup="tooltip" title="Preview"><i class="icon-eye mr-2"></i></a><?php } ?>
									<a class="list-icons-item" href="mst_letterhead.php" data-popup="tooltip" title="List of Templates"><i class="icon-list mr-2"></i></a>
								</div>
							</div>
						</div>
						<div class="card-body">
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">Template Name <span class="text-mandatory">*</span></label>
								<div class="col-lg-4"><input type="text" class="form-control" name="lh_name" id="lh_name" maxlength="100" value="<?php echo fnLhH($t->lh_name); ?>"></div>
								<label class="col-lg-1 col-form-label">Ref Code</label>
								<div class="col-lg-2">
									<input type="text" class="form-control" name="lh_code" maxlength="10" value="<?php echo fnLhH($t->lh_code); ?>" placeholder="e.g. BIE">
									<span class="form-text text-muted">Letters: LTR/0001/<?php echo $t->lh_code !== '' ? fnLhH($t->lh_code) : 'CODE'; ?>/<?php echo fnLhH($finyr); ?></span>
								</div>
								<label class="col-lg-1 col-form-label">Status</label>
								<div class="col-lg-2">
									<select name="lh_status" class="form-control">
										<option value="1"<?php echo $t->lh_status == 1 ? ' selected' : ''; ?>>Active</option>
										<option value="2"<?php echo $t->lh_status == 2 ? ' selected' : ''; ?>>Inactive</option>
									</select>
								</div>
							</div>

							<legend class="font-weight-semibold"><i class="icon-image2 mr-2"></i>Letterhead Picture</legend>
							<div class="form-group row">
								<label class="col-lg-2 col-form-label">Upload Picture</label>
								<div class="col-lg-4">
									<input type="file" class="form-control" name="lh_bg_file" accept="image/jpeg,image/png">
									<span class="form-text text-muted">The whole A4 page as a JPG or PNG (portrait, about 1654 x 2339 pixels for a good print). It prints behind the letter on every page. Leave empty if you make the header and footer below instead.</span>
								</div>
								<div class="col-lg-6">
									<?php if ($t->lh_bg_image !== '') { ?>
										<div class="lh-current">
											<a href="<?php echo fnLhH(LH_IMG_DIR . $t->lh_bg_image); ?>" target="_blank"><img src="<?php echo fnLhH(LH_IMG_DIR . $t->lh_bg_image); ?>" alt=""></a><br>
											<label class="mt-1"><input type="checkbox" name="remove_image" value="1"> Remove this picture</label>
										</div>
									<?php } else { ?>
										<span class="text-muted">No picture</span>
									<?php } ?>
								</div>
							</div>

							<legend class="font-weight-semibold"><i class="icon-move-alt1 mr-2"></i>Page Margins (mm) <small class="text-muted">- the letter text stays inside these</small></legend>
							<div class="form-group row">
								<label class="col-lg-1 col-form-label">Top</label>
								<div class="col-lg-2"><input type="text" class="form-control mm-input" name="lh_margin_top" id="lh_margin_top" maxlength="5" onkeypress="return isNumberKey_With_Dot(event)" value="<?php echo (float)$t->lh_margin_top; ?>"></div>
								<label class="col-lg-1 col-form-label">Bottom</label>
								<div class="col-lg-2"><input type="text" class="form-control mm-input" name="lh_margin_bottom" id="lh_margin_bottom" maxlength="5" onkeypress="return isNumberKey_With_Dot(event)" value="<?php echo (float)$t->lh_margin_bottom; ?>"></div>
								<label class="col-lg-1 col-form-label">Left</label>
								<div class="col-lg-2"><input type="text" class="form-control mm-input" name="lh_margin_left" id="lh_margin_left" maxlength="5" onkeypress="return isNumberKey_With_Dot(event)" value="<?php echo (float)$t->lh_margin_left; ?>"></div>
								<label class="col-lg-1 col-form-label">Right</label>
								<div class="col-lg-2"><input type="text" class="form-control mm-input" name="lh_margin_right" id="lh_margin_right" maxlength="5" onkeypress="return isNumberKey_With_Dot(event)" value="<?php echo (float)$t->lh_margin_right; ?>"></div>
							</div>
							<div class="form-group row">
								<label class="col-lg-1 col-form-label">Text Size (pt)</label>
								<div class="col-lg-2"><input type="text" class="form-control mm-input" name="lh_font_size" maxlength="4" onkeypress="return isNumberKey_With_Dot(event)" value="<?php echo (float)$t->lh_font_size; ?>"></div>
								<div class="col-lg-9 col-form-label text-muted">Text width on an A4 page: <b id="body_width"><?php echo number_format($body_mm, 1); ?></b> mm. The header prints inside the top margin and the footer inside the bottom margin.</div>
							</div>

							<legend class="font-weight-semibold"><i class="icon-arrow-up7 mr-2"></i>Header (optional)</legend>
							<textarea name="lh_header" id="lh_header"><?php echo fnLhH($t->lh_header); ?></textarea>
							<?php fnLhEditor('lh_header', '120px', $body_mm, $t->lh_font_size); ?>

							<legend class="font-weight-semibold mt-3"><i class="icon-arrow-down7 mr-2"></i>Footer (optional)</legend>
							<textarea name="lh_footer" id="lh_footer"><?php echo fnLhH($t->lh_footer); ?></textarea>
							<?php fnLhEditor('lh_footer', '80px', $body_mm, $t->lh_font_size); ?>
						</div>
						<div class="card-footer text-center">
							<button type="submit" class="btn btn-custom mr-2" name="SAVE" value="1" onclick="return fnValidate('');"><?php echo $t->lh_id ? 'UPDATE' : 'SAVE'; ?></button>
							<button type="submit" class="btn btn-success mr-2" name="SAVE" value="1" onclick="return fnValidate('preview');"><?php echo $t->lh_id ? 'UPDATE' : 'SAVE'; ?> &amp; PREVIEW</button>
							<input class="btn btn-light" type="button" value="Cancel" onclick="location.href='mst_letterhead.php';">
						</div>
					</div>
				</form>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>
<script type="text/javascript">
	$(function() {
		<?php if (!empty($_GET['preview']) && $t->lh_id) { echo "window.open('letter_print.php?lh_id=" . (int)$t->lh_id . "', '_blank');"; } ?>
		$('.mm-input').on('change', function() {
			var w = 210 - (parseFloat($('#lh_margin_left').val()) || 0) - (parseFloat($('#lh_margin_right').val()) || 0);
			$('#body_width').text(w.toFixed(1));
			for (var k in CKEDITOR.instances) {
				fnLhBodyStyle(CKEDITOR.instances[k], w, parseFloat($('input[name=lh_font_size]').val()) || 11);
			}
		});
	});

	function fnValidate(after) {
		if ($.trim($('#lh_name').val()) === '') {
			alert('Please enter the template name..!');
			$('#lh_name').focus();
			return false;
		}
		for (var k in CKEDITOR.instances) {
			CKEDITOR.instances[k].updateElement();
		}
		document.thisForm.after.value = after || '';
		return true;
	}
</script>

</html>
