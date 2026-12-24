<?php
// 2026-12-24 rules and saves of the Store Indent (store_indent_add.php): draft, update, send to purchase

// Head Office staff (Task Settings STORE_INDENT W) work on every branch, the others on their own
function fnIndentBranchOk($branch_id)
{
	return $branch_id == $_SESSION['_user_branch'] || fnTaskCan('STORE_INDENT', 'W', $branch_id);
}

// may the user change this indent now: '' or the reason
function fnIndentLocked($si)
{
	if (!$si || $si->si_status != 1) {
		return "Store Indent not found..!";
	}
	if (!fnIndentBranchOk($si->branch_id)) {
		return "Store Indent " . $si->si_refno . " is of another branch - it cannot be changed..!";
	}
	if ($si->send_purchase_status == 1) {
		return "Store Indent " . $si->si_refno . " is sent to purchase - it cannot be changed..!";
	}
	return '';
}

// branch of the indent on the page: the indent's own, for a new one the user's
function fnIndentBranch($conn, $si_id)
{
	$b = (int)$si_id > 0 ? (int)db_value($conn, "SELECT branch_id FROM tbl_store_indent WHERE si_id = :s", array(':s' => (int)$si_id)) : 0;
	return $b > 0 && fnIndentBranchOk($b) ? $b : (int)$_SESSION['_user_branch'];
}

// item code, main unit, stock and MOQ of an item in this branch
function fnIndentItem($conn, $item_id, $branch_id)
{
	$item = $conn->query("SELECT item_id, item_purchase_code AS item_code, item_desciption, item_uom, item_status FROM tbl_item_details WHERE item_id = " . (int)$item_id)->fetch(PDO::FETCH_OBJ);
	if (!$item) {
		return false;
	}
	$b = $conn->query("SELECT branch_stock_field, branch_item_maq FROM mst_branch WHERE branch_id = " . (int)$branch_id)->fetch(PDO::FETCH_OBJ);
	$s = $conn->query("SELECT * FROM tbl_item_stock WHERE item_id = " . (int)$item_id . " ORDER BY stock_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
	$item->stock = $s && isset($s[$b->branch_stock_field]) ? $s[$b->branch_stock_field] : 0;
	$item->moq = $s && isset($s[$b->branch_item_maq]) ? $s[$b->branch_item_maq] : 0;
	return $item;
}

// the posted lines: item, qty and unit come from the page, stock and MOQ are read here
function fnIndentPostedLines($conn, $si_id, $branch_id)
{
	$saved = array();
	if ($si_id > 0) {
		foreach ($conn->query("SELECT * FROM tbl_store_indent_details WHERE si_id = " . (int)$si_id)->fetchAll(PDO::FETCH_OBJ) as $d) {
			$saved[$d->item_id] = $d;
		}
	}
	$lines = array();
	for ($x = 0; $x < fnRowCount('temp_item_id'); $x++) {
		$i = (int)$_REQUEST['temp_item_id'][$x];
		$item = fnIndentItem($conn, $i, $branch_id);
		$old = isset($saved[$i]) ? $saved[$i] : false;
		if (!$item || ($item->item_status != 1 && !$old)) {
			throw new SaveRefused("Not saved - an item was not found. Remove the line and add it again..!");
		}
		if (isset($lines[$i])) {
			throw new SaveRefused("Not saved - " . $item->item_code . " is on the indent twice. Remove one line..!");
		}
		$qty = fnTypedQty($_REQUEST['temp_si_qty'][$x]);
		if ($qty <= 0 || $qty > 9999999) {
			throw new SaveRefused("Not saved - check the quantity of " . $item->item_code . "..!");
		}
		$unit = (int)$_REQUEST['temp_si_unit'][$x] > 0 ? (int)$_REQUEST['temp_si_unit'][$x] : (int)$item->item_uom;	// blank = main unit
		$same_unit = $old && $unit == ((int)$old->si_unit > 0 ? (int)$old->si_unit : (int)$item->item_uom);
		if ($unit != $item->item_uom && !$same_unit && !isset(fnItemExtraUoms($conn, $i)[$unit])) {
			throw new SaveRefused("Not saved - check the unit of " . $item->item_code . ". Remove the line and add it again..!");
		}
		// the MOQ is in the main unit; a line saved before keeps the MOQ and stock of that day
		$same = $same_unit && (float)$old->si_qty == $qty;
		if (!$same && $unit == $item->item_uom && $qty < (float)$item->moq) {
			throw new SaveRefused("Not saved - the MOQ of " . $item->item_code . " is " . (float)$item->moq . "..!");
		}
		$lines[$i] = array($i, $qty, $same ? $old->item_moq : $item->moq, $item->item_uom, $unit, $same ? $old->curr_stock : $item->stock);
	}
	if (count($lines) == 0) {
		throw new SaveRefused("Not saved - add at least one item..!");
	}
	return $lines;
}

// SAVE, UPDATE and Send to Purchase. Returns the indent number
function fnIndentSave($conn, $si_id, $send)
{
	fnSaveLock($conn, 'store_indent');
	db_begin($conn);
	$si = false;
	if ($si_id > 0) {
		$si = $conn->query("SELECT * FROM tbl_store_indent WHERE si_id = " . (int)$si_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		$locked = fnIndentLocked($si);
		if ($locked != '') {
			throw new SaveRefused($locked);
		}
		fnEditStampCheck($conn, 'STORE_INDENT', $si_id);
	}
	$branch_id = $si ? $si->branch_id : (int)$_SESSION['_user_branch'];
	$d = DateTime::createFromFormat('!Y-m-d', (string)$_REQUEST['si_date']);
	if (!$d || $d->format('Y-m-d') !== $_REQUEST['si_date'] || $_REQUEST['si_date'] > date('Y-m-d')) {
		throw new SaveRefused("Not saved - enter the Indent Date, not later than today..!");
	}
	$lines = fnIndentPostedLines($conn, $si_id, $branch_id);

	$now = date('Y-m-d H:i:s');
	$head = array(':si_date' => $_REQUEST['si_date'], ':si_remarks' => mb_substr((string)$_REQUEST['si_remarks'], 0, 500), ':si_approve_id' => (int)fnTaskDefaultUser('STORE_INDENT', 'A', $branch_id),
		':modify_date_time' => $now, ':modify_by' => $_SESSION['_user_id']);
	if ($si) {
		$refno = $si->si_refno;
		$conn->prepare("UPDATE tbl_store_indent SET si_date = :si_date, si_remarks = :si_remarks, si_approve_id = :si_approve_id, modify_date_time = :modify_date_time, modify_by = :modify_by WHERE si_id = " . (int)$si_id)->execute($head);
		$conn->exec("DELETE FROM tbl_store_indent_details WHERE si_id = " . (int)$si_id);
	} else {
		$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
		$no = 1 + (int)db_value($conn, "SELECT MAX(si_slno) FROM tbl_store_indent WHERE branch_id = :b AND si_finyr = :f", array(':b' => $branch_id, ':f' => $finyr));
		$refno = 'SI/' . leadingZeros($no, 4) . '/BIE/' . db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = :b", array(':b' => $branch_id)) . '/' . $finyr;
		$conn->prepare("INSERT INTO tbl_store_indent (si_finyr, si_slno, si_refno, branch_id, si_status, si_date, si_remarks, si_approve_id, modify_date_time, modify_by)
			VALUES (:si_finyr, :si_slno, :si_refno, :branch_id, 1, :si_date, :si_remarks, :si_approve_id, :modify_date_time, :modify_by)")
			->execute($head + array(':si_finyr' => $finyr, ':si_slno' => $no, ':si_refno' => $refno, ':branch_id' => $branch_id));
		$si_id = $conn->lastInsertId();
	}
	$st = $conn->prepare("INSERT INTO tbl_store_indent_details (si_id, item_id, si_qty, item_moq, item_uom, si_unit, curr_stock) VALUES (?, ?, ?, ?, ?, ?, ?)");
	foreach ($lines as $l) {
		$st->execute(array_merge(array((int)$si_id), $l));
	}
	if ($send) {
		$conn->prepare("UPDATE tbl_store_indent SET send_purchase_status = 1, send_purchase_by = ?, send_purchase_dt = ? WHERE si_id = ?")->execute(array($_SESSION['_user_id'], $now, (int)$si_id));
	}
	db_commit($conn);
	return $refno;
}

// one row of the item table, for a saved line and for an item just added
function fnIndentRow($item, $qty, $unit_id, $unit_name, $moq, $stock)
{
	$e = function ($v) { return htmlspecialchars((string)$v); };
	$id = (int)$item->item_id;
	return '<tr id="item' . $id . '">
		<td>' . $e($item->item_code) . '<input type="hidden" class="temp_item_id" name="temp_item_id[]" value="' . $id . '" /></td>
		<td>' . $e($item->item_desciption) . '</td>
		<td>' . $e($stock) . '</td>
		<td class="text-center">' . $e($unit_name) . '<input type="hidden" class="temp_si_unit" name="temp_si_unit[]" value="' . (int)$unit_id . '" /></td>
		<td>' . $e($moq) . '</td>
		<td class="text-center">' . $e($qty) . '<input type="hidden" class="temp_si_qty" name="temp_si_qty[]" value="' . $e($qty) . '" /></td>
		<td class="text-center"><a href="javascript:remove_item_si_details(' . $id . ');" title="Remove"><i class="icon-bin bg-delete mr-2"></i></a></td>
	</tr>';
}
