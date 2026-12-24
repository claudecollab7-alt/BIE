<?php
// Item master, Item Price, Branch of an item, Item Group, Customer, Supplier and the Proforma of a quotation
require 'lib.php';

$admin = new Browser('admin@bie.com');
$pu = new Browser('purchase');
$sales = new Browser('sales');
function told($html, $text)
{
	return strpos($html, $text) !== false;
}
function row($sql)
{
	global $db;
	return $db->query($sql)->fetch(PDO::FETCH_OBJ);
}
$hsn = val("SELECT hsn_id FROM mst_hsn WHERE hsn_status = 1 AND igst = 18 LIMIT 1");

echo "Item\n";
$item = array('branch_id' => 'all', 'item_type' => 2, 'item_principal' => val("SELECT MIN(principal_id) FROM mst_principal WHERE principal_status = 1"), 'item_division' => val("SELECT MIN(division_id) FROM mst_division WHERE division_status = 1"),
	'item_desciption' => 'test hose 5" pipe', 'item_purchase_code' => 'TST-P1', 'item_code' => 'TST-S1', 'item_category' => val("SELECT MIN(category_id) FROM mst_category WHERE category_status = 1"), 'item_uom' => 1, 'multi_uom_id' => array(2),
	'item_hsn' => $hsn, 'item_price' => '1000', 'item_discount' => '10', 'item_min_discount' => '2', 'item_max_discount' => '5', 'item_cost_price' => '1', 'margin_percent' => '1', 'item_selling_price' => '1080',
	'item_min_qty' => '5', 'item_order_min_qty' => '500', 'item_max_qty' => '1000', 'current_supp_id' => '', 'item_brand_make' => '', 'item_color' => '', 'item_group_id' => '');
$add = function ($u, $x = array(), $id = 0) use ($item) {
	$p = 'mst_item_details.php' . ($id ? "?item_id=$id" : '');
	return $u->post($p, $x + array($id ? 'UPDATE' : 'SAVE' => 1) + $item + $u->form($p));
};
$n = function () { return (int)val("SELECT COUNT(*) FROM tbl_item_details"); };
$n0 = $n();
foreach (array(array('item_type' => ''), array('item_code' => ' '), array('item_uom' => ''), array('item_hsn' => ''), array('item_price' => '10a'), array('item_selling_price' => '-5'), array('item_discount' => '150'), array('item_min_discount' => '9')) as $bad) {
	$add($admin, $bad);
}
check('missing or wrong values refused', $n() == $n0, $n() - $n0);
$add($admin);
$id = val("SELECT MAX(item_id) FROM tbl_item_details");
$i = row("SELECT * FROM tbl_item_details d JOIN tbl_item_stock s USING (item_id) WHERE item_id = $id");
check('saved, cost and margin worked out by the server', $n() == $n0 + 1 && $i->item_cost_price == 900 && $i->margin_percent == 20 && $i->kl_item_selling_price == 1080, "$i->item_cost_price $i->margin_percent");
check('a quantity above 127 is kept', $i->ho_item_order_min_qty == 500 && $i->ho_item_max_qty == 1000, $i->ho_item_order_min_qty);
check('same codes again refused', told($add($admin), 'already there') && $n() == $n0 + 1);
$f = $admin->form("mst_item_details.php?item_id=$id");
$edit = array('UPDATE' => 1, 'branch_id' => 1, 'txtHid' => $id) + $item;
$admin->post("mst_item_details.php?item_id=$id", array('item_desciption' => 'changed 5"') + $edit + $f);
$i = row("SELECT * FROM tbl_item_details WHERE item_id = $id");
check('edit saved with the quote and the branch', $i->item_desciption == 'CHANGED 5"' && $i->branch_id == '1' && $i->item_price == 1000, "$i->item_desciption $i->branch_id");
$again = $admin->form("mst_item_details.php?item_id=$id");
$again['edit_stamp'] = $f['edit_stamp'];
check('an old form is refused', told($admin->post("mst_item_details.php?item_id=$id", array('item_desciption' => 'OLD') + $edit + $again), 'was changed by') && val("SELECT item_desciption FROM tbl_item_details WHERE item_id = $id") == 'CHANGED 5"');
$add($pu, array('txtHid' => $id, 'item_desciption' => 'HACK'), $id);
check('edit without the Item right refused', val("SELECT item_desciption FROM tbl_item_details WHERE item_id = $id") == 'CHANGED 5"');

echo "Item price\n";
$db->exec("UPDATE tbl_item_stock SET ho_stock = 80, kl_stock = 7 WHERE item_id = $id");
$price = function ($u, $bid, $x = array()) use ($id, $hsn) {
	$p = "mst_itemprice_history.php?item_id=$id";
	return $u->post($p, $x + array('SAVE1' => 1, 'item_id' => $id, 'branch_id' => $bid, 'branch_new_price' => '2000', 'branch_new_discount' => '10', 'branch_new_selling_price' => '2160', 'branch_new_cost_price' => '1', 'margin_percent' => '1',
		'branch_new_min_discount' => '1', 'branch_new_max_discount' => '6', 'branch_new_msq' => '1', 'branch_new_maq' => '300', 'branch_new_moq' => '10', 'branch_stock_field' => '7', 'new_item_hsn' => $hsn) + $u->form($p));
};
$h = function () use ($id) { return (int)val("SELECT COUNT(*) FROM tbl_itemprice_history WHERE item_id = $id"); };
$price($admin, 2);
$s = row("SELECT * FROM tbl_item_stock WHERE item_id = $id");
check('Kerala price saved, Head Office price and both stocks not touched', $s->kl_item_cost_price == 1800 && $s->kl_item_margin == 20 && $s->ho_item_price == 1000 && $s->ho_stock == 80 && $s->kl_stock == 7, "$s->kl_item_cost_price $s->ho_stock $s->kl_stock");
$s = row("SELECT * FROM tbl_itemprice_history WHERE item_id = $id ORDER BY auto_id DESC LIMIT 1");
check('history has old and new', $s->branch_id == 2 && $s->kl_new_price == 2000 && $s->kl_old_price == 1000 && $s->ho_new_price == 0, "$s->kl_new_price $s->kl_old_price");
$n1 = $h();
$price($admin, 2);
check('the same values again: no history row', $h() == $n1);
$price($admin, 1);
check('Head Office price also in the item master', val("SELECT item_selling_price FROM tbl_item_details WHERE item_id = $id") == 2160);
$n1 = $h();
foreach (array(array('branch_new_price' => ''), array('branch_new_price' => 'abc'), array('branch_new_selling_price' => '-1'), array('branch_new_discount' => '101', 'branch_new_price' => '5'), array('branch_new_min_discount' => '9')) as $bad) {
	$price($admin, 1, $bad);
}
$price($admin, 9);
$price($pu, 1, array('branch_new_price' => '1'));
check('wrong values, unknown branch, user without the right: refused', $h() == $n1 && val("SELECT ho_item_price FROM tbl_item_stock WHERE item_id = $id") == 2000);
$price($admin, 1, array('new_item_uom' => 2, 'branch_new_price' => '2100'));
check('main unit kept once there is stock', val("SELECT item_uom FROM tbl_item_details WHERE item_id = $id") == 1 && val("SELECT ho_item_price FROM tbl_item_stock WHERE item_id = $id") == 2100);
$p = "branch_wise_item_update.php?item_id=$id";
$admin->post($p, array('UPDATE' => 1, 'txtHid' => $id, 'branch_id' => array(1, 2)) + $admin->form($p));
$b = val("SELECT branch_id FROM tbl_item_details WHERE item_id = $id");
$f = array('UPDATE' => 1, 'txtHid' => $id) + $admin->form($p);
unset($f['branch_id'], $f['branch_id[]']);
$html = $admin->post($p, $f);
check('branches of the item saved; none at all refused', $b == '1,2' && told($html, 'at least one Branch') && val("SELECT branch_id FROM tbl_item_details WHERE item_id = $id") == '1,2', $b);

echo "Item group\n";
$group = function ($x, $gid = 0) use ($admin, $id) {
	$p = 'mst_item_grouping.php' . ($gid ? "?group_id=$gid" : '');
	return $admin->post($p, $x + array($gid ? 'UPDATE' : 'SAVE' => 1, 'item_group_name' => 'TEST GROUP', 'item_group_code' => 'tg', 'uom_id' => 1, 'item_group_index' => 1, 'item_group_remarks' => 'r', 'ig_item_id' => array($id), 'ig_qty' => array(2), 'ig_position' => array(1)) + $admin->form($p));
};
$g0 = (int)val("SELECT COUNT(*) FROM tbl_item_group");
$group(array('ig_item_id' => array()));
$group(array('item_group_name' => ''));
check('no name or no item: refused', val("SELECT COUNT(*) FROM tbl_item_group") == $g0);
$group(array());
$gid = val("SELECT MAX(item_group_id) FROM tbl_item_group");
check('saved; the same name again refused', val("SELECT COUNT(*) FROM tbl_item_group") == $g0 + 1 && told($group(array()), 'already exists') && val("SELECT COUNT(*) FROM tbl_item_group") == $g0 + 1);
$group(array('txtHid' => $gid, 'ig_qty' => array(9)), $gid);
check('edit saved', val("SELECT item_qty FROM tbl_item_group_details WHERE item_group_id = $gid") == 9);

echo "Customer\n";
$c = array('supp_name' => 'Test "Cust"', 'supp_contact_person1' => 'A', 'supp_mobile1' => '9876543210', 'supp_gst' => '33AAAAA0000A1Z5', 'supp_pan' => 'AAAAA0000A', 'supp_add1' => 'Street 1', 'state_id' => 1, 'district_id' => 1, 'city_id' => 1,
	'supp_pincode' => '641001', 'delivery_add1' => 'D', 'delivery_state_id' => 1, 'delivery_district_id' => 1, 'delivery_city_id' => 1, 'delivery_pincode' => '641001', 'delivery_gst' => '33AAAAA0000A1Z5', 'delivery_pan' => 'AAAAA0000A',
	'ledger_name' => 'Test Cust', 'group_id' => val("SELECT MIN(group_id) FROM mst_accounts_group WHERE group_status = 1"), 'supp_account_type' => '', 'open_bal' => '10', 'open_bal_type' => 'DR');
$br = function ($ids, $names) {
	$n = count($names);
	return array('br_id' => $ids, 'br_name' => $names, 'br_prefix' => array_fill(0, $n, 'Mr.'), 'br_contact_person' => array_fill(0, $n, 'P'), 'br_contact_no' => array_fill(0, $n, '9'), 'br_add1' => array_fill(0, $n, 'x'), 'br_add2' => array_fill(0, $n, 'y'),
		'br_state_id' => array_fill(0, $n, 1), 'br_district_id' => array_fill(0, $n, 1), 'br_city_id' => array_fill(0, $n, 1), 'br_pincode' => array_fill(0, $n, '641001'));
};
$party = function ($page, $x, $sid = 0) use ($admin, $c) {
	$p = $page . ($sid ? "?supp_id=$sid" : '');
	return $admin->post($p, $x + array($sid ? 'UPDATE' : 'SAVE' => 1) + $c + $admin->form($p));
};
$n = function () { return (int)val("SELECT COUNT(*) FROM mst_supplier_new"); };
$n0 = $n();
$l0 = val("SELECT COUNT(*) FROM mst_ledger");
foreach (array(array('supp_name' => ''), array('supp_gst' => ''), array('city_id' => ''), array('group_id' => ''), array('open_bal' => 'abc'), array('delivery_add1' => '')) as $bad) {
	$party('mst_customer_new.php', $bad);
}
check('missing values refused, no ledger left behind', $n() == $n0 && val("SELECT COUNT(*) FROM mst_ledger") == $l0);
$party('mst_customer_new.php', $br(array(0, 0), array('North', 'South')));
$cid = val("SELECT MAX(supp_id) FROM mst_supplier_new");
$bids = $db->query("SELECT branch_id FROM mst_customer_branch WHERE supp_id = $cid ORDER BY branch_id")->fetchAll(PDO::FETCH_COLUMN);
check('customer saved with 2 branches', $n() == $n0 + 1 && count($bids) == 2);
check('the same customer again refused', told($party('mst_customer_new.php', array()), 'already there') && $n() == $n0 + 1);
$party('mst_customer_new.php', array('txtHid' => $cid, 'ledger_id' => 1, 'supp_contact_person1' => 'New') + $br(array($bids[0], $bids[1], 0), array('North 2', 'South', 'East')), $cid);
$after = $db->query("SELECT branch_id, branch_name FROM mst_customer_branch WHERE supp_id = $cid ORDER BY branch_id")->fetchAll(PDO::FETCH_KEY_PAIR);
check('edit keeps the number of a branch', count($after) == 3 && isset($after[$bids[0]]) && $after[$bids[0]] == 'North 2' && $after[$bids[1]] == 'South', json_encode($after));
check('a posted ledger number is not used', val("SELECT ledger_name FROM mst_ledger WHERE ledger_id = 1") != 'Test Cust');
$db->exec("UPDATE tbl_quotation SET branch_id = $bids[1] ORDER BY quo_id DESC LIMIT 1");
$html = $party('mst_customer_new.php', array('txtHid' => $cid) + $br(array($bids[0]), array('North 2')), $cid);
check('a branch used in a quotation cannot be taken out', told($html, 'South is used in 1') && val("SELECT COUNT(*) FROM mst_customer_branch WHERE supp_id = $cid") == 3);

echo "Supplier\n";
$n0 = $n();
$party('mst_supplier_new.php', array('supp_pan' => ''));
$party('mst_supplier_new.php', array('supp_credit_days' => 30, 'supp_pay_mode' => 1));
$sid = val("SELECT MAX(supp_id) FROM mst_supplier_new");
check('saved once, a missing PAN refused', $n() == $n0 + 1 && val("SELECT supp_type FROM mst_supplier_new WHERE supp_id = $sid") == 'S');
$db->exec("UPDATE mst_supplier_new SET company_branch_id = 2, delivery_add1 = 'keep' WHERE supp_id = $sid");
$party('mst_supplier_new.php', array('txtHid' => $sid, 'supp_contact_person1' => 'Z', 'supp_credit_days' => 45), $sid);
$s = row("SELECT * FROM mst_supplier_new WHERE supp_id = $sid");
check('edit saved; branch and other values kept', $s->supp_contact_person1 == 'Z' && $s->supp_credit_days == 45 && $s->company_branch_id == 2 && $s->delivery_add1 == 'keep');

echo "Proforma\n";
$q = row("SELECT q.* FROM tbl_quotation q WHERE q.bie_branch_id = 1 AND q.quo_approve_status = 1 AND q.quo_status = 1 AND q.quo_id NOT IN (SELECT quo_id FROM tbl_proforma) AND EXISTS (SELECT 1 FROM tbl_quo_pack_details p WHERE p.quo_id = q.quo_id) ORDER BY quo_id DESC LIMIT 1");
$p = "quo_proforma.php?quo_id=$q->quo_id";
$x = array('SAVE' => 1, 'supp_id' => 1, 'pro_trans_charge' => 1, 'pro_tot_value' => '1', 'branch_id' => 0);
$sales->post($p, array('pro_trans_charge' => '') + $x + $sales->form($p));
$n0 = val("SELECT COUNT(*) FROM tbl_proforma");
$sales->post($p, $x + $sales->form($p));
$r = row("SELECT * FROM tbl_proforma ORDER BY pro_id DESC LIMIT 1");
check('made from the quotation, not from the page', $n0 == 2 && val("SELECT COUNT(*) FROM tbl_proforma") == 3 && $r->supp_id == $q->supp_id && $r->pro_tot_value == $q->quo_value, "$n0 $r->pro_tot_value $q->quo_value");
check('items and charges copied', val("SELECT SUM(net_value) FROM tbl_proforma_details WHERE pro_id = $r->pro_id") == val("SELECT SUM(net_value) FROM tbl_quotation_details WHERE quo_id = $q->quo_id")
	&& val("SELECT COUNT(*) FROM tbl_proforma_pack_details WHERE pro_id = $r->pro_id") == val("SELECT COUNT(*) FROM tbl_quo_pack_details WHERE quo_id = $q->quo_id"));
check('a second one refused', told($sales->post($p, $x + $sales->form($p)), 'already made') && val("SELECT COUNT(*) FROM tbl_proforma") == 3);
$q2 = val("SELECT quo_id FROM tbl_quotation WHERE bie_branch_id = 1 AND quo_approve_status = 0 AND quo_status = 1 ORDER BY quo_id DESC LIMIT 1");
$sales->post("quo_proforma.php?quo_id=$q2", $x + $sales->form("quo_proforma.php?quo_id=$q2"));
check('not from an unapproved quotation', val("SELECT COUNT(*) FROM tbl_proforma") == 3);
check('print opens', told($sales->get("quo_proforma_invoice_print.php?pro_id=$r->pro_id"), $r->pro_refno));

finish();
