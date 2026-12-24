<?php
// 2026-12-25 Purchase Return (purchase_return_add.php): the rejected goods of one GRN, read from the GRN itself

// why the return cannot be opened or saved; '' = it can. $r = the return, null for a new one
function fnPrRefused($conn, $g, $r)
{
	if (!$g || $g->grn_status != 2 || $g->grn_cancel_status == 1) {
		return "GRN not found, or it is not saved yet..!";
	}
	if (!fnTaskCan('PURCHASE_RETURN', 'W') && !fnTaskCan('PURCHASE_RETURN', 'A', $g->branch_id) && (int)$g->branch_id != (int)$_SESSION['_user_branch']) {
		return "This GRN is of another branch..!";
	}
	if ($r && ($r->rtn_verify_status != 0 || $r->rtn_approve_status != 0)) {
		return "This purchase return is sent for approval already..!";
	}
	if (!$r && db_value($conn, "SELECT COUNT(*) FROM tbl_purchase_return WHERE rtn_status = 1 AND grn_id = ?", array($g->grn_id)) > 0) {
		return "A purchase return is made for this GRN already..!";
	}
	return count(fnPrLines($conn, $g->grn_id)) ? '' : "This GRN has no rejected goods..!";
}

// one return / one GRN by id, null when not there
function fnPrRow($conn, $table, $col, $id)
{
	$q = $conn->prepare("SELECT * FROM " . $table . " WHERE " . $col . " = ?" . ($table == 'tbl_purchase_return' ? " AND rtn_status = 1" : ''));
	$q->execute(array((int)$id));
	$r = $q->fetch(PDO::FETCH_OBJ);
	return $r ? $r : null;
}

// the rejected lines of the GRN
function fnPrLines($conn, $grn_id)
{
	$q = $conn->prepare("SELECT d.grn_item_id, d.grn_unit, d.po_qty, d.grn_recived_qty, d.grn_rejected_qty, i.item_code, i.item_desciption
						 FROM tbl_grn_details d LEFT JOIN tbl_item_details i ON i.item_id = d.grn_item_id
						 WHERE d.grn_id = ? AND d.grn_rejected_qty > 0 ORDER BY d.grn_details_id");
	$q->execute(array((int)$grn_id));
	return $q->fetchAll(PDO::FETCH_OBJ);
}

// saves the draft; $send = also send it for approval. Returns the return no.
function fnPrSave($conn, $rtn_id, $grn_id, $send)
{
	fnSaveLock($conn, 'purchase_return');
	db_begin($conn);
	$r = null;
	if ($rtn_id > 0) {
		$r = fnPrRow($conn, 'tbl_purchase_return', 'rtn_id', $rtn_id);
		if (!$r) {
			throw new SaveRefused("Not saved - purchase return not found..!");
		}
		$grn_id = $r->grn_id;
	}
	$g = fnPrRow($conn, 'tbl_grn', 'grn_id', $grn_id);
	$no = fnPrRefused($conn, $g, $r);
	if ($no != '') {
		throw new SaveRefused("Not saved - " . lcfirst($no));
	}
	if ($r) {
		fnEditStampCheck($conn, 'PURCHASE_RETURN', $rtn_id);
	}
	$t = strtotime((string)$_POST['rtn_date']);
	$date = $t ? date('Y-m-d', $t) : '';
	if ($date == '' || $date > date('Y-m-d') || $date < $g->grn_date) {
		throw new SaveRefused("Not saved - the Return Date must be from the GRN date " . date('d-m-Y', strtotime($g->grn_date)) . " to today..!");
	}
	$rem = trim((string)$_POST['common_remarks']);
	$now = date('Y-m-d H:i:s');
	$head = array(':d' => $date, ':rem' => $rem, ':v' => $send ? 1 : 0, ':vb' => $send ? $_SESSION['_user_id'] : 0, ':vd' => $send ? $now : '0000-00-00 00:00:00',
		':m' => $now, ':u' => $_SESSION['_user_id']);
	if ($r) {
		$head[':id'] = $rtn_id;
		$conn->prepare("UPDATE tbl_purchase_return SET rtn_date = :d, common_remarks = :rem, rtn_verify_status = :v, rtn_verify_by = :vb, rtn_verify_date_time = :vd,
						modify_date_time = :m, modify_by = :u WHERE rtn_id = :id")->execute($head);
		$conn->prepare("DELETE FROM tbl_purchase_return_details WHERE rtn_id = ?")->execute(array($rtn_id));
		$refno = $r->rtn_refno;
	} else {
		$finyr = db_value($conn, "SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
		$slno = db_value($conn, "SELECT IFNULL(MAX(rtn_slno), 0) + 1 FROM tbl_purchase_return WHERE branch_id = ?", array($g->branch_id));
		$refno = 'PR/' . leadingZeros($slno, 4) . '/BIE/' . db_value($conn, "SELECT branch_code FROM mst_branch WHERE branch_id = ?", array($g->branch_id)) . '/' . $finyr;
		$head += array(':f' => $finyr, ':b' => $g->branch_id, ':n' => $slno, ':no' => $refno, ':s' => $g->supp_id, ':g' => $g->grn_id, ':po' => $g->po_id,
			':dc' => $g->party_dc_no, ':bd' => $g->party_bill_date);
		$conn->prepare("INSERT INTO tbl_purchase_return (rtn_finyr, branch_id, rtn_slno, rtn_refno, rtn_date, supp_id, grn_id, po_id, party_dc_no, party_bill_date,
						common_remarks, rtn_verify_status, rtn_verify_by, rtn_verify_date_time, modify_date_time, modify_by)
						VALUES (:f, :b, :n, :no, :d, :s, :g, :po, :dc, :bd, :rem, :v, :vb, :vd, :m, :u)")->execute($head);
		$rtn_id = $conn->lastInsertId();
	}
	$st = $conn->prepare("INSERT INTO tbl_purchase_return_details (rtn_id, rtn_item_id, rtn_unit, po_qty, cus_dc_qty, rtn_rejected_qty) VALUES (?, ?, ?, ?, ?, ?)");
	foreach (fnPrLines($conn, $grn_id) as $l) {
		$st->execute(array($rtn_id, $l->grn_item_id, $l->grn_unit, $l->po_qty, $l->grn_recived_qty, $l->grn_rejected_qty));
	}
	$conn->prepare("UPDATE tbl_grn SET rtn_submit_status = 1 WHERE grn_id = ?")->execute(array($grn_id));
	db_commit($conn);
	return $refno;
}
