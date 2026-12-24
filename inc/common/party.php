<?php
// 2026-12-25 Customer and Supplier forms (mst_customer_new.php, mst_supplier_new.php): checks before the save, the branches of a customer

// '' when it can be saved, else the message. $type C or S, $id 0 for a new one
function fnPartyError($conn, $type, $p, $id)
{
	$v = function ($k) use ($p) {
		return isset($p[$k]) && !is_array($p[$k]) ? trim($p[$k]) : '';
	};
	$need = array('supp_name' => 'Business Name', 'supp_contact_person1' => 'Contact Person1', 'supp_mobile1' => 'Mobile No. 1', 'supp_gst' => 'GST', 'supp_pan' => 'PAN',
		'supp_add1' => 'Address', 'state_id' => 'State', 'district_id' => 'District', 'city_id' => 'City', 'supp_pincode' => 'Pincode', 'ledger_name' => 'Ledger Name', 'group_id' => 'Under Group');
	if ($type == 'C') {
		$need += array('delivery_add1' => 'Delivery Address', 'delivery_state_id' => 'Delivery State', 'delivery_district_id' => 'Delivery District',
			'delivery_city_id' => 'Delivery City', 'delivery_pincode' => 'Delivery Pincode');
	}
	foreach ($need as $k => $name) {
		if (($v($k) === '' || $v($k) === '0') && !(($k == 'supp_gst' || $k == 'supp_pan') && $v('urp_check') == '1')) {
			return $name . ' is needed..!';
		}
	}
	if ($v('open_bal') !== '' && !is_numeric($v('open_bal'))) {
		return 'Opening Balance - numbers only..!';
	}
	$old = $id > 0 ? $conn->query("SELECT supp_type, supp_status FROM mst_supplier_new WHERE supp_id = " . (int)$id)->fetch(PDO::FETCH_OBJ) : null;
	if ($id > 0 && (!$old || $old->supp_status != 1 || $old->supp_type != $type)) {
		return 'This ' . ($type == 'C' ? 'customer' : 'supplier') . ' is deleted, it cannot be changed..!';
	}
	if ($id == 0) {	// the same one typed in twice: name, GST and address the same (suppliers are kept per branch)
		$st = $conn->prepare("SELECT supp_code FROM mst_supplier_new WHERE supp_status = 1 AND supp_type = ? AND supp_name = ? AND supp_gst = ? AND supp_add1 = ? AND supp_pincode = ?"
			. ($type == 'S' ? " AND company_branch_id = " . (int)$_SESSION['_user_branch'] : "") . " LIMIT 1");
		$st->execute(array($type, $v('supp_name'), $v('urp_check') == '1' ? 'URP' : $v('supp_gst'), $v('supp_add1'), $v('supp_pincode')));
		$code = $st->fetchColumn();
		if ($code !== false) {
			return $v('supp_name') . ' is already there with this GST and address (' . $code . ')..!';
		}
	}
	return '';
}

// the branch rows of the customer form. A branch keeps its number: quotations, DC and invoices point to it (before, every save of
// the customer deleted and made them again, and old documents lost their delivery address)
function fnCustomerBranches($conn, $supp_id)
{
	$has = $conn->query("SELECT branch_id, branch_name FROM mst_customer_branch WHERE supp_id = " . (int)$supp_id)->fetchAll(PDO::FETCH_KEY_PAIR);
	$cols = array('branch_name' => 'br_name', 'prefix' => 'br_prefix', 'branch_contact_person' => 'br_contact_person', 'branch_contact_no' => 'br_contact_no', 'branch_add1' => 'br_add1',
		'branch_add2' => 'br_add2', 'state_id' => 'br_state_id', 'district_id' => 'br_district_id', 'city_id' => 'br_city_id', 'branch_pincode' => 'br_pincode');
	for ($n = 0; $n < fnRowCount('br_name'); $n++) {
		if (trim($_POST['br_name'][$n]) == '') {
			continue;
		}
		$p = array();
		foreach ($cols as $c => $f) {
			$p[] = isset($_POST[$f][$n]) ? trim($_POST[$f][$n]) : '';
		}
		$bid = isset($_POST['br_id'][$n]) ? (int)$_POST['br_id'][$n] : 0;
		if (isset($has[$bid])) {
			$conn->prepare("UPDATE mst_customer_branch SET " . implode(' = ?, ', array_keys($cols)) . " = ? WHERE branch_id = " . $bid)->execute($p);
			unset($has[$bid]);
		} else {
			$conn->prepare("INSERT INTO mst_customer_branch (" . implode(', ', array_keys($cols)) . ", supp_id) VALUES (" . str_repeat('?, ', count($cols)) . (int)$supp_id . ")")->execute($p);
		}
	}
	foreach ($has as $bid => $name) {	// taken out of the list
		$used = $conn->query("SELECT (SELECT COUNT(*) FROM tbl_quotation WHERE branch_id = $bid) + (SELECT COUNT(*) FROM tbl_dc WHERE cus_branch_id = $bid)
			+ (SELECT COUNT(*) FROM tbl_invoice WHERE cus_branch_id = $bid) + (SELECT COUNT(*) FROM tbl_proforma WHERE cus_branch_id = $bid) + (SELECT COUNT(*) FROM tbl_sales_order WHERE branch_id = $bid)")->fetchColumn();
		if ($used > 0) {
			throw new SaveRefused('The branch ' . $name . ' is used in ' . $used . ' document(s), it cannot be removed..!');
		}
		$conn->exec("DELETE FROM mst_customer_branch WHERE branch_id = " . $bid);
	}
}
