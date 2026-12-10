<?php
// 2026-12-10 new - write a letter on a letterhead template (CKEditor), save and print; Print Ref No. starts unticked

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

$id = (int)(isset($_REQUEST['id']) ? $_REQUEST['id'] : 0);
$letter = false;
if ($id > 0) {
	$st = $conn->prepare("SELECT * FROM tbl_letter WHERE letter_id = ? AND letter_status = 1");
	$st->execute(array($id));
	$letter = $st->fetch(PDO::FETCH_OBJ);
	if (!$letter) {
		$_SESSION['_msg_err'] = "Letter not found..!";
		header("location:letter_list.php");
		die();
	}
}

if (isset($_POST['SAVE'])) {
	$self = "letter_add.php" . ($id ? "?id=" . $id : "");
	if (!csrf_check('letter')) {
		csrf_fail($self);
	}
	try {
		$t = fnLhGet($conn, isset($_POST['lh_id']) ? $_POST['lh_id'] : 0);
		if (!$t || ($t->lh_status != 1 && (!$letter || $letter->lh_id != $t->lh_id))) {
			throw new Exception("Please choose a letterhead..!");
		}
		$date = fnLhPost('letter_date');
		if ($date !== '') {
			$d = DateTime::createFromFormat('!Y-m-d', $date);
			if (!$d || $d->format('Y-m-d') !== $date) {
				throw new Exception("Please enter a real date..!");
			}
		}
		$content = isset($_POST['letter_content']) ? (string)$_POST['letter_content'] : '';
		if (trim(strip_tags($content, '<img><table>')) === '' && fnLhPost('letter_subject') === '') {
			throw new Exception("The letter is empty..!");
		}
		$data = array(
			':lh' => (int)$t->lh_id,
			':show' => empty($_POST['show_refno']) ? 0 : 1,
			':dt' => $date === '' ? null : $date,
			':to' => fnLhPost('letter_to'),
			':sub' => mb_substr(fnLhPost('letter_subject'), 0, 255),
			':content' => $content,
		);
		db_begin($conn);
		if ($letter) {
			$data[':id'] = $id;
			$conn->prepare("UPDATE tbl_letter SET lh_id = :lh, show_refno = :show, letter_date = :dt, letter_to = :to, letter_subject = :sub, letter_content = :content
				WHERE letter_id = :id")->execute($data);
			$ref = $letter->letter_refno;
		} else {
			list($finyr, $slno, $ref) = fnLhNextRef($conn, (string)$t->lh_code);
			$data += array(':finyr' => $finyr, ':code' => (string)$t->lh_code, ':slno' => $slno, ':ref' => $ref, ':branch' => (int)$_SESSION['_user_branch'],
				':by' => (int)$_SESSION['_user_id']);
			$conn->prepare("INSERT INTO tbl_letter (lh_id, letter_finyr, letter_code, letter_slno, letter_refno, show_refno, letter_date, letter_to, letter_subject,
				letter_content, letter_status, branch_id, created_by)
				VALUES (:lh, :finyr, :code, :slno, :ref, :show, :dt, :to, :sub, :content, 1, :branch, :by)")->execute($data);
			$id = (int)$conn->lastInsertId();
		}
		db_commit($conn);
		$_SESSION['_msg'] = "Letter " . $ref . " saved..!";
		header("location:" . (fnLhPost('after') == 'print' ? "letter_add.php?id=" . $id . "&print=1" : "letter_add.php?id=" . $id));
		die();
	} catch (Exception $e) {
		db_rollback($conn);
		if (substr($e->getMessage(), -3) !== '..!') {
			fnLogError($e);
		}
		$_SESSION['_msg_err'] = str_replace("'", "", $e->getMessage());
		header("location:" . $self);
		die();
	}
}

// templates offered: active ones, plus the letter's own if it was made inactive later
$tpls = $conn->query("SELECT lh_id, lh_name, lh_code, lh_status, lh_margin_left, lh_margin_right, lh_font_size FROM mst_letterhead
	WHERE lh_status = 1" . ($letter ? " OR lh_id = " . (int)$letter->lh_id : "") . " ORDER BY lh_name")->fetchAll(PDO::FETCH_OBJ);
$tpl_js = array();
foreach ($tpls as $r) {
	$tpl_js[$r->lh_id] = array('w' => fnLhBodyWidth($r), 'pt' => (float)$r->lh_font_size, 'code' => $r->lh_code);
}
if (!$letter) {
	$pick = (int)(isset($_GET['lh_id']) ? $_GET['lh_id'] : 0);
	if (!isset($tpl_js[$pick]) && count($tpls) == 1) {
		$pick = (int)$tpls[0]->lh_id;	// only the BIE letterhead - chosen already
	}
	$letter = (object)array('letter_id' => 0, 'lh_id' => isset($tpl_js[$pick]) ? $pick : 0, 'letter_refno' => '', 'show_refno' => 0, 'letter_date' => date('Y-m-d'),
		'letter_to' => '', 'letter_subject' => '', 'letter_content' => '');
}
$cur = isset($tpl_js[$letter->lh_id]) ? $tpl_js[$letter->lh_id] : array('w' => 170, 'pt' => 11, 'code' => '');
$finyr = (string)$dbconn->GetSingleReconrd("mst_finyear", "finyr", "finyr_active", 1);
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Letter</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
	<?php fnLhEditorJs(); ?>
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
							<a href="letter_list.php" class="breadcrumb-item"> Letters</a>
							<span class="breadcrumb-item active"><?php echo $letter->letter_id ? 'Edit' : 'New'; ?> Letter</span>
						</div>
					</div>
				</div>
			</div>
			<div class="content pt-0">
				<form name="thisForm" method="post" action="letter_add.php">
					<?php csrf_fields('letter'); ?>
					<input type="hidden" name="id" value="<?php echo (int)$letter->letter_id; ?>">
					<input type="hidden" name="after" value="">
					<div class="card">
						<div class="card-header bg-pgheader text-white header-elements-inline">
							<h6 class="card-title">Letter<?php echo $letter->letter_id ? ' - ' . fnLhH($letter->letter_refno) : ''; ?></h6>
							<div class="header-elements">
								<div class="list-icons">
									<?php if ($letter->letter_id) { ?><a class="list-icons-item" href="letter_print.php?id=<?php echo (int)$letter->letter_id; ?>" target="_blank" data-popup="tooltip" title="Print"><i class="icon-printer mr-2"></i></a><?php } ?>
									<a class="list-icons-item" href="letter_list.php" data-popup="tooltip" title="List of Letters"><i class="icon-list mr-2"></i></a>
								</div>
							</div>
						</div>
						<div class="card-body">
							<div class="form-group row">
								<label class="col-lg-1 col-form-label">Letterhead <span class="text-mandatory">*</span></label>
								<div class="col-lg-3">
									<select name="lh_id" id="lh_id" class="form-control">
										<option value="">Select Letterhead</option>
										<?php foreach ($tpls as $r) {
											echo '<option value="' . (int)$r->lh_id . '"' . ($r->lh_id == $letter->lh_id ? ' selected' : '') . '>' . fnLhH($r->lh_name) . ($r->lh_status != 1 ? ' (inactive)' : '') . '</option>';
										} ?>
									</select>
								</div>
								<label class="col-lg-1 col-form-label">Ref No.</label>
								<div class="col-lg-4">
									<div class="col-form-label"><b id="ref_preview"><?php echo $letter->letter_id ? fnLhH($letter->letter_refno) : '(given on save)'; ?></b>
										<label class="ml-3 mb-0"><input type="checkbox" name="show_refno" value="1"<?php echo $letter->show_refno ? ' checked' : ''; ?>> Print Ref No. on the letter</label></div>
								</div>
								<label class="col-lg-1 col-form-label">Date</label>
								<div class="col-lg-2">
									<input type="date" class="form-control" name="letter_date" value="<?php echo $letter->letter_date ? fnLhH($letter->letter_date) : ''; ?>">
									<span class="form-text text-muted">Leave empty to print without a date.</span>
								</div>
							</div>
							<div class="form-group row">
								<label class="col-lg-1 col-form-label">To</label>
								<div class="col-lg-5"><textarea name="letter_to" rows="4" class="form-control" placeholder="Name and address (optional)"><?php echo fnLhH($letter->letter_to); ?></textarea></div>
								<div class="col-lg-6 col-form-label text-muted">To, Subject, Ref No. and Date are optional. Anything left empty is not printed, so you can also type them in the letter below instead.</div>
							</div>
							<div class="form-group row">
								<label class="col-lg-1 col-form-label">Subject</label>
								<div class="col-lg-11"><input type="text" class="form-control" name="letter_subject" maxlength="255" value="<?php echo fnLhH($letter->letter_subject); ?>" placeholder="Optional - prints as Sub: ..."></div>
							</div>
							<legend class="font-weight-semibold"><i class="icon-file-text2 mr-2"></i>Letter</legend>
							<textarea name="letter_content" id="letter_content"><?php echo fnLhH($letter->letter_content); ?></textarea>
							<?php fnLhEditor('letter_content', '420px', $cur['w'], $cur['pt']); ?>
							<span class="form-text text-muted">The editor is as wide as the printed text, so lines break as they will on paper.</span>
						</div>
						<div class="card-footer text-center">
							<button type="submit" class="btn btn-custom mr-2" name="SAVE" value="1" onclick="return fnValidate('');"><?php echo $letter->letter_id ? 'UPDATE' : 'SAVE'; ?></button>
							<button type="submit" class="btn btn-success mr-2" name="SAVE" value="1" onclick="return fnValidate('print');"><?php echo $letter->letter_id ? 'UPDATE' : 'SAVE'; ?> &amp; PRINT</button>
							<input class="btn btn-light" type="button" value="Cancel" onclick="location.href='letter_list.php';">
						</div>
					</div>
				</form>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>
<script type="text/javascript">
	var lhTpl = <?php echo json_encode($tpl_js); ?>, lhFinyr = <?php echo json_encode($finyr); ?>, lhNew = <?php echo $letter->letter_id ? 'false' : 'true'; ?>;
	$(function() {
		<?php if (!empty($_GET['print']) && $letter->letter_id) { echo "window.open('letter_print.php?id=" . (int)$letter->letter_id . "&auto=1', '_blank');"; } ?>
		$('#lh_id').on('change', function() {
			var t = lhTpl[$(this).val()];
			if (t && CKEDITOR.instances.letter_content) {
				fnLhBodyStyle(CKEDITOR.instances.letter_content, t.w, t.pt);
			}
			if (lhNew) {
				$('#ref_preview').text(t ? 'LTR/....' + (t.code ? '/' + t.code : '') + '/' + lhFinyr + ' (given on save)' : '(given on save)');
			}
		}).trigger('change');
	});

	function fnValidate(after) {
		if (!$('#lh_id').val()) {
			alert('Please choose a letterhead..!');
			return false;
		}
		if (CKEDITOR.instances.letter_content) {
			CKEDITOR.instances.letter_content.updateElement();
		}
		document.thisForm.after.value = after || '';
		return true;
	}
</script>

</html>
