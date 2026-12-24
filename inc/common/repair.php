<?php
// 2026-12-25 Repair Indent (repair_indent_add.php): one line, the rows of the table, the save

// an item as the repair indent takes it: selling price, unit and GST of the item master
function fnRepairItem($conn, $item_id)
{
	$q = $conn->prepare("SELECT i.item_id, CONCAT(i.item_desciption, ' - ', i.item_code) AS name, i.item_status, i.item_selling_price AS price, IFNULL(u.uom_code, '') AS unit, IFNULL(h.igst, 0) AS vat
						 FROM tbl_item_details i LEFT JOIN mst_uom u ON u.uom_id = i.item_uom AND u.uom_status = 1 LEFT JOIN mst_hsn h ON h.hsn_id = i.item_hsn AND h.hsn_status = 1 WHERE i.item_id = ?");
	$q->execute(array((int)$item_id));
	$r = $q->fetch(PDO::FETCH_OBJ);
	return $r ? $r : null;
}

// a line with its amounts, as saved in tbl_sales_repair_details
function fnRepairLine($item_id, $qty, $unit, $price, $vat)
{
	$value = round((float)$price * (int)$qty, 2);
	$tax = round($value * (float)$vat / 100, 2);
	return array('repair_item_id' => (int)$item_id, 'repair_qty' => (int)$qty, 'repair_unit' => $unit, 'repair_tax' => (float)$vat, 'repair_selling_price' => (float)$price,
		'repair_value' => $value, 'repair_tax_val' => $tax, 'repair_net_val' => round($value + $tax, 2));
}

// a table row of the form; only the item and the qty are posted, the rest is worked out again on save
function fnRepairRow($name, $l)
{
	$l = (object)$l;
	$id = (int)$l->repair_item_id;
	return '<tr id="RI_' . $id . '">
		<td>' . htmlspecialchars((string)$name) . '<input type="hidden" name="temp_repair_item_id[]" value="' . $id . '" /><input type="hidden" name="temp_repair_qty[]" value="' . (int)$l->repair_qty . '" /></td>
		<td class="text-right">' . (int)$l->repair_qty . '</td>
		<td class="text-center">' . htmlspecialchars($l->repair_unit) . '</td>
		<td class="text-right">' . number_format($l->repair_selling_price, 2, '.', '') . '</td>
		<td class="text-right">' . number_format($l->repair_value, 2, '.', '') . '</td>
		<td class="text-right">' . (float)$l->repair_tax . ' %</td>
		<td class="text-right">' . number_format($l->repair_net_val, 2, '.', '') . '</td>
		<td class="text-center"><a href="javascript:remove_item(' . $id . ');" title="Remove"><i class="icon-bin bg-delete mr-2"></i></a></td>
	</tr>';
}

// one repair indent, null when not there
function fnRepairGet($conn, $id)
{
	$q = $conn->prepare("SELECT * FROM tbl_sales_repair WHERE sal_repair_status = 1 AND sal_repair_id = ?");
	$q->execute(array((int)$id));
	$r = $q->fetch(PDO::FETCH_OBJ);
	return $r ? $r : null;
}

// why it cannot be changed; '' = it can
function fnRepairLocked($r)
{
	if (!$r) {
		return "Repair indent not found..!";
	}
	if ($r->sal_repair_verify_status == 1) {
		return "This repair indent is sent for approval - it cannot be changed. Revoke it first..!";
	}
	if ((int)$r->company_id != (int)$_SESSION['_user_branch'] && !fnTaskCan('SALES_REPAIR', 'V', $r->company_id) && !fnTaskCan('SALES_REPAIR', 'A', $r->company_id)) {
		return "This repair indent is of another branch..!";
	}
	return '';
}

// whole numbers only: the qty column holds no decimals
function fnRepairQty($v)
{
	$v = trim((string)$v);
	return preg_match('/^\d{1,6}$/', $v) ? (int)$v : 0;
}

function fnRepairSave($conn, $id)
{
	fnSaveLock($conn, 'repair_indent');
	db_begin($conn);
	$r = null;
	if ($id > 0) {
		$r = fnRepairGet($conn, $id);
		$no = fnRepairLocked($r);
		if ($no != '') {
			throw new SaveRefused("Not saved - " . lcfirst($no));
		}
		fnEditStampCheck($conn, 'REPAIR', $id);
	}
	$t = strtotime(isset($_POST['sal_repair_date']) ? $_POST['sal_repair_date'] : '');
	$date = $t ? date('Y-m-d', $t) : '';
	if ($date < '2020-01-01' || $date > date('Y-m-d')) {
		throw new SaveRefused("Not saved - enter the Repair Date, not after today..!");
	}
	$supp = isset($_POST['supp_id']) ? (int)$_POST['supp_id'] : 0;
	if (db_value($conn, "SELECT COUNT(*) FROM mst_supplier_new WHERE supp_type = 'C' AND supp_id = ?", array($supp)) == 0) {
		throw new SaveRefused("Not saved - select the Customer..!");
	}
	$inv = isset($_POST['inv_id']) ? (int)$_POST['inv_id'] : 0;
	$so = 0;
	if ($inv > 0) {
		$so = db_value($conn, "SELECT so_id FROM tbl_invoice WHERE inv_status = 1 AND inv_id = ? AND supp_id = ?", array($inv, $supp));
		if ($so === false || $so === null || $so === '') {
			throw new SaveRefused("Not saved - the Invoice is not of this customer..!");
		}
	}
	// lines: item and qty from the form; a line already saved keeps its price
	$old = array();
	if ($r) {
		foreach ($conn->query("SELECT * FROM tbl_sales_repair_details WHERE sal_repair_id = " . (int)$id)->fetchAll(PDO::FETCH_OBJ) as $d) {
			$old[$d->repair_item_id] = $d;
		}
	}
	$items = isset($_POST['temp_repair_item_id']) ? (array)$_POST['temp_repair_item_id'] : array();
	$qtys = isset($_POST['temp_repair_qty']) ? (array)$_POST['temp_repair_qty'] : array();
	$lines = array();
	$total = 0;
	foreach ($items as $n => $item_id) {
		$item_id = (int)$item_id;
		$i = fnRepairItem($conn, $item_id);
		$was = isset($old[$item_id]) ? $old[$item_id] : null;
		if (!$i || (!$was && $i->item_status != 1)) {
			throw new SaveRefused("Not saved - pick the Item from the list..!");
		}
		$qty = fnRepairQty(isset($qtys[$n]) ? $qtys[$n] : '');
		if ($qty <= 0) {
			throw new SaveRefused("Not saved - " . $i->name . ": the Qty must be a whole number above 0..!");
		}
		if (isset($lines[$item_id])) {
			throw new SaveRefused("Not saved - " . $i->name . " is added twice..!");
		}
		$lines[$item_id] = $was ? fnRepairLine($item_id, $qty, $was->repair_unit, $was->repair_selling_price, $was->repair_tax) : fnRepairLine($item_id, $qty, $i->unit, $i->price, $i->vat);
		$total += $lines[$item_id]['repair_net_val'];
	}
	if (count($lines) == 0) {
		throw new SaveRefused("Not saved - add the Repair Indent Details..!");
	}
	$head = array($date, (int)$so, $inv, $supp, round($total, 2), $_SESSION['_user_id'], date('Y-m-d H:i:s'));
	if ($r) {
		$slno = $r->sal_repair_slno;
		$head[] = $id;
		$conn->prepare("UPDATE tbl_sales_repair SET sal_repair_date = ?, so_id = ?, inv_id = ?, supp_id = ?, sal_repair_value = ?, modify_by = ?, modify_date_time = ? WHERE sal_repair_id = ?")->execute($head);
		$conn->prepare("DELETE FROM tbl_sales_repair_details WHERE sal_repair_id = ?")->execute(array($id));
	} else {
		$branch = (int)$_SESSION['_user_branch'];
		$slno = db_value($conn, "SELECT IFNULL(MAX(sal_repair_slno), 0) + 1 FROM tbl_sales_repair WHERE company_id = ?", array($branch));
		$head[] = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
		$head[] = $slno;
		$head[] = $branch;
		$conn->prepare("INSERT INTO tbl_sales_repair (sal_repair_date, so_id, inv_id, supp_id, sal_repair_value, modify_by, modify_date_time, sal_repair_finyr, sal_repair_slno, company_id)
						VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($head);
		$id = (int)$conn->lastInsertId();
	}
	$st = $conn->prepare("INSERT INTO tbl_sales_repair_details (sal_repair_id, spare_item_id, repair_item_id, repair_qty, repair_unit, repair_tax, repair_selling_price, repair_value, repair_tax_val, repair_net_val, repair_remarks)
						  VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?, ?, '')");
	foreach ($lines as $l) {
		$st->execute(array_merge(array($id), array_values($l)));
	}
	db_commit($conn);
	return leadingZeros($slno, 3);
}
