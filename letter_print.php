<?php
// 2026-12-10 new - prints a letter on its letterhead (A4, picture / header / footer on every page); ?lh_id= previews a template

ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/letterhead.php");

isAdmin();

$conn = new dbconnect();

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);

if ($id > 0) {
	fnLhGuard('letter_list.php');
	$st = $conn->prepare("SELECT * FROM tbl_letter WHERE letter_id = ? AND letter_status = 1");
	$st->execute(array($id));
	$letter = $st->fetch(PDO::FETCH_OBJ);
	$t = $letter ? fnLhGet($conn, $letter->lh_id) : false;
} else {
	if (!fnLhCanUse('mst_letterhead.php') && !fnLhCanUse('letter_list.php')) {
		fnLhGuard('mst_letterhead.php');
	}
	$t = fnLhGet($conn, isset($_GET['lh_id']) ? $_GET['lh_id'] : 0);
	$sample = '<p>Dear Sir,</p><p>This is a preview of the <b>' . ($t ? fnLhH($t->lh_name) : '') . '</b> letterhead. The letter text is placed inside the margins set on the template, '
		. 'and the letterhead picture, header and footer repeat on every page when a letter runs past one page.</p>'
		. str_repeat('<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.</p>', 3)
		. '<p>Thanking you,</p><p>Yours faithfully,<br><br><br><b>Authorised Signatory</b></p>';
	$letter = (object)array('letter_refno' => 'LTR/0001/' . ($t && $t->lh_code !== '' ? $t->lh_code . '/' : '') . 'SAMPLE', 'show_refno' => 1, 'letter_date' => date('Y-m-d'),
		'letter_to' => "The Manager,\nABC Industries Pvt. Ltd.,\nCoimbatore - 641 001.", 'letter_subject' => 'Sample letter', 'letter_content' => $sample);
}
if (!$t || !$letter) {
	$_SESSION['_msg_err'] = "Letter or template not found..!";
	header("location:" . ($id > 0 ? "letter_list.php" : "mst_letterhead.php"));
	die();
}
$title = $id > 0 ? $letter->letter_refno : $t->lh_name . ' - Preview';
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
	<title><?php echo fnLhH($title); ?></title>
	<style>
		<?php echo fnLhPrintCss($t); ?>
	</style>
	<script type="text/javascript">
		<?php if (!empty($_GET['auto'])) { ?>
		window.onload = function() { setTimeout(function() { window.print(); }, 300); };
		<?php } ?>
	</script>
</head>

<body>
	<div class="lh-tools">
		<button type="button" class="btn btn-info" onclick="window.print();">PRINT</button>
		<?php if ($id > 0) { ?><a class="btn" href="letter_add.php?id=<?php echo $id; ?>">Edit Letter</a> <a class="btn" href="letter_list.php">Letters</a>
		<?php } else { ?><a class="btn" href="mst_letterhead_add.php?lh_id=<?php echo (int)$t->lh_id; ?>">Edit Template</a> <a class="btn" href="mst_letterhead.php">Templates</a><?php } ?>
		<span style="margin-left:12px; color:#777;">In the print window choose paper A4, margins None and scale 100%.</span>
	</div>
	<?php echo fnLhPrintHtml($t, $letter); ?>
</body>

</html>
