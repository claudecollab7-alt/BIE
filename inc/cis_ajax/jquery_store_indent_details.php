<?php
// 2026-12-24 the row comes from fnIndentRow, as on the saved indent; stock and MOQ of the indent's own branch
session_start();

require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/access.php");
require_once("../common/db_txn.php");
require_once("../common/indent.php");

$conn = new dbconnect();
$dbconn = new dbhandler();

$row = '';
if (isset($_POST['mode'], $_POST['item_id']) && $_POST['mode'] == 'save') {
	$item = fnIndentItem($conn, (int)$_POST['item_id'], fnIndentBranch($conn, isset($_POST['si_id']) ? $_POST['si_id'] : 0));
	if ($item) {
		$unit = (int)$_POST['si_unit'] > 0 ? (int)$_POST['si_unit'] : (int)$item->item_uom;
		$row = fnIndentRow($item, $_POST['si_qty'], $unit, $dbconn->GetSingleReconrd("mst_uom", "uom_name", "uom_id", $unit), $item->moq, $item->stock);
	}
}
while (ob_get_level() > 0) {
	ob_end_clean();
}
echo $row;
