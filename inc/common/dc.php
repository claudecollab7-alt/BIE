<?php
// 2026-12-24 rules and the save of the delivery challan (dc_add.php). Refusals are SaveRefused (inc/common/save_guard.php).
// Item and stock are read with fnInvoiceItem (inc/common/invoice.php). The stock goes down when the DC is invoiced

// may the user change this DC now: '' or the reason
function fnDcLocked($dc)
{
	if (!$dc || $dc->dc_status != 1) {
		return "DC not found..!";
	}
	if ($dc->branch_id != $_SESSION['_user_branch']) {
		return $dc->dc_refno . " is of another branch - it cannot be changed..!";
	}
	if ($dc->dc_inv_status == 1) {
		return $dc->dc_refno . " is invoiced - it cannot be changed..!";
	}
	if ($dc->dc_verify_status == 1 && $dc->dc_approve_status != 2) {
		return $dc->dc_refno . ($dc->dc_approve_status == 1 ? " is approved" : " is waiting for approval") . " - it cannot be changed..!";
	}
	return '';
}

// may a new DC be made from this sales order now: '' or the reason
function fnDcSoRefused($conn, $so)
{
	if (!$so) {
		return "Sales order not found..!";
	}
	if ($so->bie_branch_id != $_SESSION['_user_branch']) {
		return "Sales order " . $so->so_refno . " is of another branch - its DC is made there..!";
	}
	if ($so->so_cancel_status == 1) {
		return "Sales order " . $so->so_refno . " is cancelled..!";
	}
	if (!($so->so_status == 5 && $so->so_approve_status == 1) && !($so->so_approve_status == 3 && $so->pay_status == 4)) {
		return "Sales order " . $so->so_refno . " is not approved - no DC can be made..!";
	}
	$open = db_value($conn, "SELECT dc_refno FROM tbl_dc WHERE so_id = :s AND dc_status = 1 AND dc_approve_status <> 1 ORDER BY dc_id LIMIT 1", array(':s' => (int)$so->so_id));
	if ($open != '') {
		return $open . " of this sales order is not approved yet - finish that DC first..!";
	}
	foreach (fnDcLines($conn, $so->so_id, 0) as $l) {
		if ($l->so_qty - $l->done > 0.0005) {
			return '';
		}
	}
	return "Sales order " . $so->so_refno . " is despatched in full..!";
}

// the items of a sales order: item_id => so_qty, unit, done (qty on its other DCs)
function fnDcLines($conn, $so_id, $dc_id)
{
	$lines = array();
	foreach ($conn->query("SELECT item_id, SUM(so_qty) AS so_qty, MAX(so_unit) AS unit, 0 AS done FROM tbl_sales_order_details WHERE so_id = " . (int)$so_id . " GROUP BY item_id ORDER BY MIN(so_details_id)")->fetchAll(PDO::FETCH_OBJ) as $l) {
		$lines[$l->item_id] = $l;
	}
	foreach ($conn->query("SELECT d.dc_item_id, SUM(d.dc_dispatch_qty) AS qty FROM tbl_dc c JOIN tbl_dc_details d ON d.dc_id = c.dc_id
			WHERE c.so_id = " . (int)$so_id . " AND c.dc_status = 1 AND c.dc_id <> " . (int)$dc_id . " GROUP BY d.dc_item_id")->fetchAll(PDO::FETCH_OBJ) as $d) {
		if (isset($lines[$d->dc_item_id])) {
			$lines[$d->dc_item_id]->done = round((float)$d->qty, 3);
		}
	}
	return $lines;
}

// stock of the item that no other DC has taken (a DC takes it out of stock only when its invoice is saved)
function fnDcFree($conn, $item, $branch_id, $dc_id)
{
	return round((float)$item->stock - (float)db_value($conn, "SELECT IFNULL(SUM(d.dc_dispatch_qty), 0) FROM tbl_dc c JOIN tbl_dc_details d ON d.dc_id = c.dc_id
		WHERE d.dc_item_id = :i AND c.branch_id = :b AND c.dc_id <> :d AND c.dc_status = 1
		AND (c.dc_inv_status = 0 OR EXISTS (SELECT 1 FROM tbl_invoice v WHERE v.dc_id = c.dc_id AND v.inv_status <> 1))", array(':i' => (int)$item->item_id, ':b' => (int)$branch_id, ':d' => (int)$dc_id)), 3);
}

// rows of the form: a new DC of the sales order, or the saved DC
function fnDcFormRows($conn, $so_id, $dc_id, $branch_id)
{
	$saved = array();
	if ($dc_id > 0) {
		foreach ($conn->query("SELECT d.*, p.pack_box_no, p.pack_item_qty, p.total_qty FROM tbl_dc_details d LEFT JOIN tbl_package_box_details p ON p.dc_id = d.dc_id AND p.item_id = d.dc_item_id
				WHERE d.dc_id = " . (int)$dc_id)->fetchAll(PDO::FETCH_OBJ) as $d) {
			$saved[$d->dc_item_id] = $d;
		}
	}
	$rows = array();
	foreach (fnDcLines($conn, $so_id, $dc_id) as $i => $l) {
		$it = fnInvoiceItem($conn, $i, $branch_id);
		$l->labour = $it && $it->item_type == 8;
		$l->free = $it ? fnDcFree($conn, $it, $branch_id, $dc_id) : 0;
		$l->left = max(0, round($l->so_qty - $l->done, 3));
		$s = isset($saved[$i]) ? $saved[$i] : null;
		$l->qty = $dc_id > 0 ? ($s ? (float)$s->dc_dispatch_qty : 0) : ($l->labour || $l->free >= $l->left ? $l->left : 0);
		$l->box_id = $s ? (int)$s->box_id : 0;
		$l->boxes = $s && $s->no_of_box > 0 ? (int)$s->no_of_box : '';
		$l->remarks = $s ? $s->dc_remarks : '';
		$l->pack_no = $s ? (string)$s->pack_box_no : '';
		$l->pack_qty = $s ? (string)$s->pack_item_qty : '';
		$l->pack_total = $s && $s->pack_box_no != '' ? fnQty($s->total_qty) : '';
		$rows[$i] = $l;
	}
	return $rows;
}

// the rows posted by the form, checked against the sales order, the other DCs and the stock
function fnDcPostedRows($conn, $so_id, $dc_id, $branch_id)
{
	$lines = fnDcLines($conn, $so_id, $dc_id);
	$at = array();
	for ($x = 0; $x < fnRowCount('dc_item_id'); $x++) {
		$i = (int)$_REQUEST['dc_item_id'][$x];
		if (!isset($lines[$i]) || isset($at[$i])) {
			throw new SaveRefused("DC not saved - the items are not those of the sales order. Open it again..!");
		}
		$at[$i] = $x;
	}
	$boxes = $conn->query("SELECT box_id, box_name FROM tbl_dc_package_box WHERE box_status = 1")->fetchAll(PDO::FETCH_KEY_PAIR);
	$get = function ($f, $x) {
		return isset($_REQUEST[$f][$x]) ? trim((string)$_REQUEST[$f][$x]) : '';
	};
	$rows = array();
	$short = array();
	$total = 0;
	foreach ($lines as $i => $l) {
		$it = fnInvoiceItem($conn, $i, $branch_id);
		$code = $it ? $it->code : 'item ' . $i;
		$x = isset($at[$i]) ? $at[$i] : -1;
		$qty = $x < 0 ? 0 : fnTypedQty($get('dc_dispatch_qty', $x));
		if ($qty < 0) {
			throw new SaveRefused("DC not saved - check This DC of " . $code . "..!");
		}
		$left = round($l->so_qty - $l->done, 3);
		if ($qty > 0 && $qty > $left) {
			throw new SaveRefused("DC not saved - only " . fnQty(max(0, $left)) . " of " . $code . " is left on the sales order..!");
		}
		if ($qty > 0 && $it && $it->item_type != 8) {
			$free = fnDcFree($conn, $it, $branch_id, $dc_id);
			if ($qty > $free) {
				$short[] = $code . " (free stock " . fnQty(max(0, $free)) . ", this DC " . fnQty($qty) . ")";
			}
		}
		$box = $qty > 0 ? (int)$get('box_id', $x) : 0;
		if ($box > 0 && !isset($boxes[$box])) {
			throw new SaveRefused("DC not saved - select the Type of Box of " . $code . " again..!");
		}
		$r = (object)array('item_id' => $i, 'so_qty' => $l->so_qty, 'unit' => $l->unit, 'qty' => $qty, 'bal' => max(0, round($left - $qty, 3)), 'box_id' => $box,
			'boxes' => $box > 0 ? max(0, (int)$get('no_of_box', $x)) : 0, 'remarks' => $x < 0 ? '' : mb_substr($get('dc_remarks', $x), 0, 250), 'pack_no' => array(), 'pack_qty' => array());
		// packing: which box holds how many
		if ($box > 0 && $get('pack_box_no_csv', $x) !== '') {
			$r->pack_no = array_map('trim', explode(',', $get('pack_box_no_csv', $x)));
			$r->pack_qty = array_map('trim', explode(',', $get('pack_item_qty_csv', $x)));
			$sum = 0;
			foreach ($r->pack_qty as $q) {
				$sum += is_numeric($q) && $q >= 0 ? (float)$q : -1000000;
			}
			if (count($r->pack_no) != count($r->pack_qty) || count($r->pack_no) != $r->boxes || count(array_filter($r->pack_no, 'ctype_digit')) != $r->boxes || abs($sum - $qty) > 0.0005) {
				throw new SaveRefused("DC not saved - the packing of " . $code . " is not the same as This DC and the Box Count. Click Box and enter it again..!");
			}
		}
		$total += $qty;
		$rows[] = $r;
	}
	if ($total <= 0) {
		throw new SaveRefused("DC not saved - enter This DC for at least one item..!");
	}
	if (count($short) > 0) {
		throw new SaveRefused("DC not saved - not enough stock: " . implode(', ', $short) . ". Stock on DCs that are not invoiced yet is not free..!");
	}
	return $rows;
}

// new DC of a sales order ($id = 0) or a changed DC. $send: send for approval. Returns the DC number
function fnDcSave($conn, $id, $so_id, $send)
{
	fnSaveLock($conn, 'dc');
	db_begin($conn);
	$dc = null;
	if ($id > 0) {
		$dc = $conn->query("SELECT * FROM tbl_dc WHERE dc_id = " . (int)$id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
		$no = fnDcLocked($dc);
		if ($no == '') {
			fnEditStampCheck($conn, 'DC', $id);
			$so_id = (int)$dc->so_id;
		}
	}
	$so = $conn->query("SELECT * FROM tbl_sales_order WHERE so_id = " . (int)$so_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
	if ($id == 0) {
		$no = fnDcSoRefused($conn, $so);
	} elseif ($no == '' && (!$so || $so->so_cancel_status == 1)) {
		$no = "The sales order of this DC is cancelled..!";
	}
	if ($no != '') {
		throw new SaveRefused($no);
	}
	$date = (string)$_REQUEST['dc_date'];
	$d = DateTime::createFromFormat('!Y-m-d', $date);
	if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d') || $date < $so->so_date) {
		throw new SaveRefused("DC not saved - check the DC Date, it must be from the date of the sales order (" . date('d-m-Y', strtotime($so->so_date)) . ") up to today..!");
	}
	$branch_id = (int)$_SESSION['_user_branch'];
	$rows = fnDcPostedRows($conn, $so_id, $id, $branch_id);

	// number of boxes of each type: the different box numbers used
	$used = array(1 => array(), 2 => array(), 3 => array(), 4 => array());
	foreach ($rows as $r) {
		foreach ($r->pack_no as $n) {
			$used[$r->box_id][$n] = 1;
		}
	}
	$now = date('Y-m-d H:i:s');
	$head = array('dc_date' => $date, 'corrugated_box' => count($used[1]), 'wooden_box' => count($used[2]), 'gunny_bags' => count($used[3]), 'poly_bags' => count($used[4]),
		'dc_verify_status' => $send ? 1 : 0, 'dc_verify_by' => $send ? $_SESSION['_user_id'] : 0, 'dc_verify_date_time' => $send ? $now : '0000-00-00 00:00:00', 'dc_approve_status' => 0);
	if ($id > 0) {
		$refno = $dc->dc_refno;
		$head += array('modify_by' => $_SESSION['_user_id'], 'modify_date_time' => $now);
		$conn->prepare("UPDATE tbl_dc SET " . implode(' = ?, ', array_keys($head)) . " = ? WHERE dc_id = " . (int)$id)->execute(array_values($head));
		$conn->exec("DELETE FROM tbl_dc_details WHERE dc_id = " . (int)$id);
		$conn->exec("DELETE FROM tbl_package_box_details WHERE dc_id = " . (int)$id);
	} else {
		$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
		$slno = 1 + (int)db_value($conn, "SELECT MAX(dc_slno) FROM tbl_dc WHERE branch_id = :b AND dc_finyr = :f", array(':b' => $branch_id, ':f' => $finyr));
		$refno = 'DC/' . leadingZeros($slno, 4) . '/BIE/' . db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = :b", array(':b' => $branch_id)) . '/' . $finyr;
		$id = fnInvoiceInsert($conn, 'tbl_dc', $head + array('dc_finyr' => $finyr, 'dc_slno' => $slno, 'dc_refno' => $refno, 'so_id' => (int)$so_id, 'supp_id' => $so->supp_id, 'cus_branch_id' => $so->branch_id,
			'branch_id' => $branch_id, 'dc_status' => 1, 'created_by' => $_SESSION['_user_id'], 'created_dtm' => $now, 'modify_by' => $_SESSION['_user_id'], 'modify_date_time' => $now));
		$conn->exec("UPDATE tbl_sales_order SET dc_status = 1 WHERE so_id = " . (int)$so_id);
	}
	foreach ($rows as $r) {
		fnInvoiceInsert($conn, 'tbl_dc_details', array('dc_id' => (int)$id, 'dc_item_id' => $r->item_id, 'dc_qty' => $r->so_qty, 'dc_dispatch_qty' => $r->qty, 'bal_qty' => $r->bal, 'dc_unit' => $r->unit,
			'box_id' => $r->box_id, 'no_of_box' => $r->boxes, 'dc_remarks' => $r->remarks));
		if (count($r->pack_no) > 0) {
			fnInvoiceInsert($conn, 'tbl_package_box_details', array('so_id' => (int)$so_id, 'dc_id' => (int)$id, 'item_id' => $r->item_id, 'pack_box_no' => implode(', ', $r->pack_no),
				'pack_item_qty' => implode(', ', $r->pack_qty), 'total_qty' => $r->qty, 'box_id' => $r->box_id, 'dispatch_qty' => $r->qty));
		}
	}
	db_commit($conn);
	return $refno;
}

// the whole save request of the form: checks, save, message, back to the list
function fnDcPost($conn)
{
	$send = isset($_POST['FINALIZE']);
	if (!$send && !isset($_POST['SAVE']) && !isset($_POST['UPDATE'])) {
		return;
	}
	if (!csrf_check('dc_add')) {
		csrf_fail('dc_list.php');
	}
	$id = isset($_POST['SAVE']) || !isset($_POST['txtHid']) ? 0 : max(0, (int)$_POST['txtHid']);
	$so_id = isset($_POST['so_id']) ? (int)$_POST['so_id'] : 0;
	try {
		if ($id == 0 && !isset($_POST['SAVE'])) {
			throw new SaveRefused("DC not found..!");
		}
		$refno = fnDcSave($conn, $id, $so_id, $send);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'dc_add.php?' . ($id > 0 ? 'dc_id=' . $id : 'so_id=' . $so_id));
	}
	$_SESSION['_msg'] = $refno . ($send ? " sent for approval..!" : " saved as draft..!");
	header("location:dc_list.php");
	die();
}

// what the form shows: array(DC or null, sales order). One that cannot be changed or made goes back to the list with the reason
function fnDcOpen($conn)
{
	$dc = null;
	if (!empty($_REQUEST['dc_id'])) {
		$dc = $conn->query("SELECT * FROM tbl_dc WHERE dc_id = " . (int)$_REQUEST['dc_id'])->fetch(PDO::FETCH_OBJ);
		$no = fnDcLocked($dc);
	}
	$so = $conn->query("SELECT * FROM tbl_sales_order WHERE so_id = " . ($dc ? (int)$dc->so_id : (isset($_REQUEST['so_id']) ? (int)$_REQUEST['so_id'] : 0)))->fetch(PDO::FETCH_OBJ);
	if (empty($_REQUEST['dc_id'])) {
		$no = fnDcSoRefused($conn, $so);
	}
	if ($no != '') {
		if (empty($_SESSION['_msg_err'])) {	// keep the reason of a save refused just now
			$_SESSION['_msg_err'] = fnMsgText($no);
		}
		header("location:dc_list.php");
		die();
	}
	return array($dc, $so);
}
