<?php
// 2026-12-10 new - letterhead templates and letters (same flow as Benzear): menu-right check, picture upload, CKEditor
//            setup, A4 print layout where the letterhead picture / header / footer repeat on every page

define('LH_IMG_DIR', 'img/letterheads/');

function fnLhH($v)
{
	return htmlspecialchars((string)$v, ENT_QUOTES);
}

// same rule as the sidebar: admins see every menu, other users need the menu in their User Rights
function fnLhCanUse($menu_url)
{
	if (isset($_SESSION['_user_type']) && $_SESSION['_user_type'] == 'A') {
		return true;
	}
	$conn = new dbconnect();
	$st = $conn->prepare("SELECT COUNT(*) FROM tbl_user_rights r JOIN mst_sub_menu s ON s.sm_id = r.sm_id WHERE r.usr_id = ? AND s.sm_url = ?");
	$st->execute(array((int)$_SESSION['_user_id'], $menu_url));
	return $st->fetchColumn() > 0;
}

function fnLhGuard($menu_url)
{
	if (!fnLhCanUse($menu_url)) {
		$_SESSION['_msg_err'] = "You do not have the right to open this page..!";
		header("location:home.php");
		die();
	}
}

function fnLhPost($k, $default = '')
{
	return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $default;
}

function fnLhMm($v, $min, $max, $default)
{
	$v = trim((string)$v);
	if ($v === '' || !is_numeric($v)) {
		return $default;
	}
	return max($min, min($max, round((float)$v, 1)));
}

// a post larger than post_max_size arrives empty - the picture was too big
function fnLhPostTooLarge()
{
	return empty($_POST) && isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 0;
}

// saves an uploaded letterhead picture (JPG or PNG, A4 portrait is best): the file name, '' when none, throws on a bad file
function fnLhSaveImage($field)
{
	if (empty($_FILES[$field]) || $_FILES[$field]['error'] == UPLOAD_ERR_NO_FILE) {
		return '';
	}
	$f = $_FILES[$field];
	if ($f['error'] != UPLOAD_ERR_OK) {
		throw new Exception("The picture did not upload (error " . (int)$f['error'] . "). It may be too large..!");
	}
	if ($f['size'] > 8 * 1024 * 1024) {
		throw new Exception("The picture is larger than 8 MB..!");
	}
	$info = @getimagesize($f['tmp_name']);
	$ext = $info ? ($info[2] == IMAGETYPE_JPEG ? 'jpg' : ($info[2] == IMAGETYPE_PNG ? 'png' : '')) : '';
	if ($ext === '') {
		throw new Exception("The letterhead picture must be a JPG or PNG image..!");
	}
	$dir = dirname(__FILE__) . '/../../' . LH_IMG_DIR;
	if (!is_dir($dir)) {
		@mkdir($dir, 0775, true);
	}
	$name = 'lh_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
	if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
		throw new Exception("Could not save the picture in " . LH_IMG_DIR . " - please check the folder is writable..!");
	}
	return $name;
}

// CKEditor (js/plugins/editors/ckeditor, loaded by css-js.php) with the letter toolbar.
// $body_mm: width of the printed text area, so lines wrap as on paper.
function fnLhEditor($id, $height, $body_mm = 0, $font_pt = 11)
{
	$cfg = array(
		'height' => $height,
		'extraPlugins' => 'justify,font,colorbutton,panelbutton',
		'toolbar' => array(
			array('Source', '-', 'Undo', 'Redo', '-', 'Cut', 'Copy', 'Paste', 'PasteText', 'PasteFromWord'),
			array('Bold', 'Italic', 'Underline', 'Strike', 'Subscript', 'Superscript', '-', 'RemoveFormat'),
			array('JustifyLeft', 'JustifyCenter', 'JustifyRight', 'JustifyBlock'),
			array('NumberedList', 'BulletedList', '-', 'Outdent', 'Indent', '-', 'Blockquote'),
			array('Table', 'HorizontalRule', 'SpecialChar', 'Image'),
			'/',
			array('Format', 'Font', 'FontSize'),
			array('TextColor', 'BGColor'),
			array('Maximize'),
		),
		'fontSize_sizes' => '8/8pt;9/9pt;10/10pt;11/11pt;12/12pt;13/13pt;14/14pt;16/16pt;18/18pt;20/20pt;24/24pt;28/28pt;36/36pt',
		'font_names' => 'Calibri/Calibri, Carlito, Arial, sans-serif;Arial/Arial, Helvetica, sans-serif;Times New Roman/Times New Roman, Times, serif;Verdana/Verdana, Geneva, sans-serif;Tahoma/Tahoma, Geneva, sans-serif',
		'format_tags' => 'p;h1;h2;h3;h4',
		'removePlugins' => 'elementspath',
		'resize_dir' => 'both',
		'allowedContent' => true,
	);
	echo "<script type=\"text/javascript\">\n";
	echo "(function(){ var ed = CKEDITOR.replace(" . json_encode($id) . ", " . json_encode($cfg) . ");\n";
	echo "ed.lhSize = { mm: " . (float)$body_mm . ", pt: " . (float)$font_pt . " };\n";
	// contentDom fires again after setData / Source mode, which rebuild the editing area
	echo "ed.on('contentDom', function(){ fnLhBodyStyle(ed, ed.lhSize.mm, ed.lhSize.pt); }); })();\n";
	echo "</script>\n";
}

// shared javascript for the editors - once on the page, before fnLhEditor()
function fnLhEditorJs()
{
	?>
<script type="text/javascript">
function fnLhBodyStyle(ed, mm, pt) {
	if (!ed) { return; }
	ed.lhSize = { mm: mm, pt: pt };
	if (!ed.document) { return; }
	var b = ed.document.getBody();
	b.setStyle('font-family', 'Calibri, Carlito, Arial, sans-serif');
	b.setStyle('font-size', (pt > 0 ? pt : 11) + 'pt');
	b.setStyle('line-height', '1.35');
	if (mm > 0) {
		b.setStyle('width', mm + 'mm');
		b.setStyle('margin', '12px auto');
	} else {
		b.removeStyle('width');
		b.setStyle('margin', '12px');
	}
}
</script>
	<?php
}

// a template row, or false
function fnLhGet($conn, $lh_id)
{
	$st = $conn->prepare("SELECT * FROM mst_letterhead WHERE lh_id = ?");
	$st->execute(array((int)$lh_id));
	return $st->fetch(PDO::FETCH_OBJ);
}

function fnLhBodyWidth($t)
{
	return max(50, 210 - (float)$t->lh_margin_left - (float)$t->lh_margin_right);
}

// the printed A4 sheet(s): picture, header and footer are fixed when printing, so the browser repeats them on every
// page; the empty table head / foot rows keep the text clear of them on every page
function fnLhPrintCss($t)
{
	$top = (float)$t->lh_margin_top;
	$bot = (float)$t->lh_margin_bottom;
	$left = (float)$t->lh_margin_left;
	$right = (float)$t->lh_margin_right;
	$pt = (float)$t->lh_font_size > 0 ? (float)$t->lh_font_size : 11;
	return "
@page { size: A4 portrait; margin: 0; }
html, body { margin: 0; padding: 0; background: #e5e5e5; }
body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: {$pt}pt; color: #000; line-height: 1.35;
	-webkit-print-color-adjust: exact; print-color-adjust: exact; }
.lh-page { position: relative; width: 210mm; min-height: 297mm; margin: 10px auto 30px; background: #fff; box-shadow: 0 0 8px rgba(0,0,0,.3); overflow: hidden; }
.lh-bg { position: absolute; top: 0; left: 0; width: 210mm; height: 297mm; z-index: 0; }
.lh-head { position: absolute; top: 0; left: {$left}mm; right: {$right}mm; height: {$top}mm; padding-top: 8mm; box-sizing: border-box; overflow: hidden; z-index: 1; }
.lh-foot { position: absolute; top: " . (297 - $bot) . "mm; left: {$left}mm; right: {$right}mm; height: {$bot}mm; padding-top: 3mm; box-sizing: border-box; overflow: hidden; z-index: 1; }
.lh-sheet { position: relative; z-index: 2; width: 210mm; border-collapse: collapse; }
.lh-sheet td { padding: 0 {$right}mm 0 {$left}mm; vertical-align: top; }
.lh-sheet thead td { height: {$top}mm; }
.lh-sheet tfoot td { height: {$bot}mm; }
.lh-body p { margin: 0 0 8pt 0; }
.lh-body table { border-collapse: collapse; }
.lh-body img { max-width: 100%; }
.lh-meta { width: 100%; margin-bottom: 10pt; }
.lh-meta td { padding: 0 !important; }
.lh-to { margin-bottom: 10pt; white-space: pre-line; }
.lh-sub { margin-bottom: 10pt; font-weight: bold; }
.lh-tools { text-align: center; padding: 10px; background: #f5f5f5; border-bottom: 1px solid #ccc; font-family: Arial, sans-serif; font-size: 13px; }
.lh-tools .btn { display: inline-block; margin: 0 4px; padding: 5px 14px; border: 1px solid #bbb; border-radius: 3px; background: #fff; color: #333; text-decoration: none; font-size: 13px; cursor: pointer; }
.lh-tools .btn-info { background: #2196f3; border-color: #1e88e5; color: #fff; font-weight: bold; }
@media print {
	html, body { background: #fff; }
	.lh-tools { display: none; }
	.lh-page { margin: 0; box-shadow: none; min-height: 0; overflow: visible; }
	.lh-bg, .lh-head, .lh-foot { position: fixed; }
}
";
}

// $letter: object with letter_refno, show_refno, letter_date, letter_to, letter_subject, letter_content
function fnLhPrintHtml($t, $letter)
{
	$h = '<div class="lh-page">';
	if ($t->lh_bg_image !== '' && file_exists(dirname(__FILE__) . '/../../' . LH_IMG_DIR . $t->lh_bg_image)) {
		$h .= '<img class="lh-bg" src="' . fnLhH(LH_IMG_DIR . $t->lh_bg_image) . '" alt="">';
	}
	if (trim(strip_tags((string)$t->lh_header, '<img>')) !== '') {
		$h .= '<div class="lh-head">' . $t->lh_header . '</div>';
	}
	if (trim(strip_tags((string)$t->lh_footer, '<img>')) !== '') {
		$h .= '<div class="lh-foot">' . $t->lh_footer . '</div>';
	}
	$h .= '<table class="lh-sheet"><thead><tr><td></td></tr></thead><tfoot><tr><td></td></tr></tfoot><tbody><tr><td><div class="lh-body">';

	$ref = ($letter->show_refno && $letter->letter_refno !== '') ? 'Ref: ' . fnLhH($letter->letter_refno) : '';
	$date = $letter->letter_date ? 'Date: ' . date('d-m-Y', strtotime($letter->letter_date)) : '';
	if ($ref !== '' || $date !== '') {
		$h .= '<table class="lh-meta"><tr><td style="text-align:left;">' . $ref . '</td><td style="text-align:right;">' . $date . '</td></tr></table>';
	}
	if (trim((string)$letter->letter_to) !== '') {
		$h .= '<div class="lh-to">To,' . "\n" . fnLhH(trim($letter->letter_to)) . '</div>';
	}
	if (trim((string)$letter->letter_subject) !== '') {
		$h .= '<div class="lh-sub">Sub: ' . fnLhH($letter->letter_subject) . '</div>';
	}
	$h .= (string)$letter->letter_content;
	$h .= '</div></td></tr></tbody></table></div>';
	return $h;
}

// next ref no for a template code in the active financial year (caller holds the transaction): LTR/0001/BIE/2627
function fnLhNextRef($conn, $code)
{
	$finyr = (string)$conn->query("SELECT finyr FROM mst_finyear WHERE finyr_active = 1")->fetchColumn();
	$st = $conn->prepare("SELECT IFNULL(MAX(letter_slno), 0) + 1 FROM tbl_letter WHERE letter_code = ? AND letter_finyr = ? FOR UPDATE");
	$st->execute(array($code, $finyr));
	$slno = (int)$st->fetchColumn();
	$ref = 'LTR/' . leadingZeros($slno, 4) . ($code !== '' ? '/' . $code : '') . '/' . $finyr;
	return array($finyr, $slno, $ref);
}
