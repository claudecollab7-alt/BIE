<?php
// 2026-12-25 Proforma from a quotation (quo_proforma.php): the customer, items and amounts are copied from the quotation itself,
// not from the page. Returns the new pro_id; runs inside the caller's transaction
function fnProformaSave($conn)
{
	fnSaveLock($conn, 'proforma');
	$quo_id = isset($_POST['quo_id']) ? (int)$_POST['quo_id'] : 0;
	$q = $conn->query("SELECT * FROM tbl_quotation WHERE quo_status = 1 AND quo_id = " . $quo_id)->fetch(PDO::FETCH_OBJ);
	if (!$q || $q->bie_branch_id != $_SESSION['_user_branch']) {
		throw new SaveRefused('This quotation is not there or belongs to another branch..!');
	}
	if ($q->quo_approve_status != 1) {
		throw new SaveRefused('The quotation ' . $q->quo_refno . ' is not approved yet, a proforma cannot be made from it..!');
	}
	$has = $conn->query("SELECT pro_refno FROM tbl_proforma WHERE quo_id = " . $quo_id . " LIMIT 1")->fetchColumn();
	if ($has !== false) {
		throw new SaveRefused('The proforma ' . $has . ' is already made from this quotation..!');
	}
	if (empty($_POST['pro_trans_charge'])) {
		throw new SaveRefused('Transport Charges Type is needed..!');
	}
	$to = isset($_POST['branch_id']) ? (int)$_POST['branch_id'] : 0;	// delivery branch of the customer
	if ($to > 0 && $conn->query("SELECT COUNT(*) FROM mst_customer_branch WHERE branch_id = " . $to . " AND supp_id = " . (int)$q->supp_id)->fetchColumn() == 0) {
		throw new SaveRefused('The delivery branch is not a branch of this customer..!');
	}
	$branch_id = (int)$_SESSION['_user_branch'];
	$finyr = $conn->query("SELECT finyr FROM mst_finyear WHERE finyr_active = 1")->fetchColumn();
	$slno = (int)$conn->query("SELECT MAX(pro_slno) FROM tbl_proforma WHERE branch_id = " . $branch_id . " AND pro_finyr = '" . $finyr . "'")->fetchColumn() + 1;
	$refno = 'PI/' . leadingZeros($slno, 4) . '/BIE/' . $conn->query("SELECT branch_code FROM mst_branch WHERE branch_id = " . $branch_id)->fetchColumn() . '/' . $finyr;
	$txt = function ($k, $len) {
		return isset($_POST[$k]) ? mb_substr(trim($_POST[$k]), 0, $len) : '';
	};
	$conn->prepare("INSERT INTO tbl_proforma (pro_finyr, pro_slno, pro_refno, pro_date, supp_id, cus_branch_id, quo_id, pro_mode_of_trans, pro_vechicle_no, pro_trans_charge, pro_tot_value, pro_bal_value,
		pro_remarks, invoice_type, modify_by, modify_date_time, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Q', ?, NOW(), ?)")
		->execute(array($finyr, $slno, $refno, date('Y-m-d'), $q->supp_id, $to, $quo_id, $txt('pro_mode_of_trans', 100), $txt('pro_vechicle_no', 75), (int)$_POST['pro_trans_charge'],
			$q->quo_value, $q->quo_value, $txt('pro_remarks', 250), (int)$_SESSION['_user_id'], $branch_id));
	$id = (int)$conn->lastInsertId();
	$conn->exec("INSERT INTO tbl_proforma_details (pro_id, item_id, pro_qty, pro_unit, unit_price, pro_discount, pro_discount_amt, vat, pro_value, tax_value, net_value)
		SELECT $id, item_id, quo_qty, quo_unit, selling_price, quo_discount, quo_discount_amt, vat, quo_value, tax_value, net_value FROM tbl_quotation_details WHERE quo_id = $quo_id ORDER BY details_id");
	$conn->exec("INSERT INTO tbl_proforma_pack_details (pro_id, pro_pack_decp, pro_pack_percent, pro_pack_text, pro_pack_taxable_val, gst_id, pro_pack_vat, pro_pack_value, pro_pack_total)
		SELECT $id, quo_pack_decp, quo_pack_percent, quo_pack_text, quo_pack_taxable_val, gst_id, quo_pack_vat, quo_pack_value, quo_pack_total FROM tbl_quo_pack_details WHERE quo_id = $quo_id ORDER BY 1");
	return $id;
}
