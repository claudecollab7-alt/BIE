<?php
// Service Call (register, complete, approve, report) and Repair Indent
require 'lib.php';

define('TODAY', date('Y-m-d'));
$tomorrow = date('Y-m-d', time() + 86400);
$admin = new Browser('admin@bie.com');
$pu = new Browser('purchase');
$st = new Browser('stores');
$cust = $db->query("SELECT * FROM mst_supplier_new WHERE supp_type = 'C' AND supp_status = 1 AND state_id > 0 AND supp_id IN (SELECT supp_id FROM tbl_invoice WHERE inv_status = 1) LIMIT 1");
$cust = $cust->fetch(PDO::FETCH_OBJ);
function told($html, $text)
{
	return strpos($html, $text) !== false;
}

echo "Service call\n";
$call = function ($u, $x = array(), $id = 0) use ($cust) {
	$p = 'service_call_register.php' . ($id ? "?sc_id=$id" : '');
	return $u->post($p, $x + array($id ? 'UPDATE' : 'SAVE' => 1) + ($id ? array() : array('state_id' => 1, 'supp_id' => $cust->supp_id, 'customer_name' => 'Cust "A"', 'contact_person' => 'Mr X', 'mobile_no' => '9876543210',
		'enq_add1' => 'Street', 'nature_of_complaint' => "Can't start", 'service_charge_type' => 4, 'complaints' => array('n0123456789' => array('desc' => 'No power'), 'n0123456780' => array('desc' => 'Noise')))) + $u->form($p));
};
$n = function () { return (int)val("SELECT COUNT(*) FROM tbl_service_call_register"); };
$n0 = $n();
foreach (array(array('sc_date' => $tomorrow), array('sc_date' => 'xx'), array('customer_name' => ' '), array('mobile_no' => '12'), array('service_charge_type' => 9), array('received_amount' => '-5'), array('complaints' => array()), array('supp_id' => 999999)) as $bad) {
	$call($pu, $bad);
}
check('wrong date, no name, short mobile, wrong amount, no complaint: refused', $n() == $n0, $n() - $n0);
$html = $call($pu, array('received_amount' => '500'));
$sc = val("SELECT MAX(sc_id) FROM tbl_service_call_register");
check('saved with 2 complaints and a BIE number', $n() == $n0 + 1 && val("SELECT COUNT(*) FROM tbl_sc_complaints WHERE sc_id = $sc") == 2 && strpos(val("SELECT sc_no FROM tbl_service_call_register WHERE sc_id = $sc"), 'BIE-') === 0);
$x = array('state_id' => 1, 'supp_id' => 0, 'customer_name' => 'New person', 'contact_person' => 'Y', 'mobile_no' => '9000011111', 'enq_add1' => 'S', 'nature_of_complaint' => 'n', 'service_charge_type' => 4, 'SAVE' => 1,
	'complaints' => array('n0123456789' => array('desc' => 'One')));
Browser::together(array($pu->handle('service_call_register.php', $x + $pu->form('service_call_register.php')), $st->handle('service_call_register.php', $x + $st->form('service_call_register.php'))));
check('two users at once: two numbers, the new customer made once', val("SELECT COUNT(DISTINCT sc_no) FROM tbl_service_call_register WHERE customer_name = 'New person'") == 2 && val("SELECT COUNT(*) FROM mst_supplier_new WHERE supp_name = 'New person'") == 1);
$cid = $db->query("SELECT complaint_id FROM tbl_sc_complaints WHERE sc_id = $sc ORDER BY complaint_id")->fetchAll(PDO::FETCH_COLUMN);
$f1 = $pu->form("service_call_register.php?sc_id=$sc");
$keep = array('state_id' => 1, 'supp_id' => $cust->supp_id, 'complaints' => array("d$cid[0]" => array('keep' => 1), "d$cid[1]" => array('keep' => 1)));
$st->post("service_call_register.php?sc_id=$sc", array('UPDATE' => 1, 'contact_person' => 'Changed') + $keep + $st->form("service_call_register.php?sc_id=$sc"));
check('edit saved', val("SELECT contact_person FROM tbl_service_call_register WHERE sc_id = $sc") == 'Changed');
check('the other user with the old form is refused', told($pu->post("service_call_register.php?sc_id=$sc", array('UPDATE' => 1, 'contact_person' => 'Old') + $keep + $f1), 'was changed by') && val("SELECT contact_person FROM tbl_service_call_register WHERE sc_id = $sc") == 'Changed');
$done = function ($u, $c, $x) use ($sc) {
	$p = "service_call_complete.php?sc_id=$sc&complaint_id=$c";
	return $u->post($p, $x + array('SAVE' => 1) + $u->form($p));
};
$done($pu, $cid[0], array('solving_date' => $tomorrow));
$done($pu, $cid[0], array('solving_date' => '2026-01-01'));
$done($pu, $cid[0], array('action_taken' => 2, 'service_engineer_id' => 0));
$done($pu, $cid[0], array('total_received_amount' => 'x'));
check('wrong solving date, no engineer, wrong amount refused', val("SELECT complaint_status FROM tbl_sc_complaints WHERE complaint_id = $cid[0]") == 0);
$eng = val("SELECT emp_id FROM mst_employee WHERE rec_del_status = 1 AND emp_type = 1 LIMIT 1");
$sp = val("SELECT item_id FROM tbl_item_details WHERE item_status = 1 AND item_dept_sales = 1 AND item_type = 5 LIMIT 1");
$done($pu, $cid[0], array('action_taken' => 2, 'service_engineer_id' => $eng, 'total_received_amount' => '100', 'spares' => array('n0123456789' => array('item_id' => $sp, 'qty' => '2'))));
check('on-site visit with a spare part saved, call still pending', val("SELECT complaint_status FROM tbl_sc_complaints WHERE complaint_id = $cid[0]") == 1 && val("SELECT sc_qty FROM tbl_sc_complaint_details WHERE complaint_id = $cid[0]") == 2
	&& val("SELECT sc_status FROM tbl_service_call_register WHERE sc_id = $sc") == 1);
$done($pu, $cid[1], array('action_taken' => 1));
check('all complaints done: call completed', val("SELECT sc_status FROM tbl_service_call_register WHERE sc_id = $sc") == 2);
$tok = $admin->form('mst_uom.php', 'uomForm');
$ptok = $pu->form("service_call_register.php");
check('approve before sending refused', $admin->status('inc/cis_ajax/jquery_sc_approval_status.php', array('id' => $sc, 'mode' => 'approve', 'csrf_token' => $tok['csrf_token'])) == 409);
check('user without the task cannot send', $pu->status('inc/cis_ajax/jquery_sc_approval_status.php', array('id' => $sc, 'mode' => 'verify', 'csrf_token' => $ptok['csrf_token'])) == 403);
$admin->post('inc/cis_ajax/jquery_sc_approval_status.php', array('id' => $sc, 'mode' => 'verify', 'csrf_token' => $tok['csrf_token']));
$call($pu, array('contact_person' => 'Late') + $keep, $sc);
check('no change after sending', val("SELECT contact_person FROM tbl_service_call_register WHERE sc_id = $sc") == 'Changed');
$admin->post('inc/cis_ajax/jquery_sc_approval_status.php', array('id' => $sc, 'mode' => 'approve', 'csrf_token' => $tok['csrf_token']));
check('approved', val("SELECT sc_status FROM tbl_service_call_register WHERE sc_id = $sc") == 3);
$no = val("SELECT sc_no FROM tbl_service_call_register WHERE sc_id = $sc");
check('report search finds it by number and by complaint', told($admin->get('service_call_rept.php?keyword=' . urlencode($no)), 'No power') && told($admin->get('service_call_rept.php?keyword=Noise'), $no));
foreach (array("service_call_print.php?sc_id=$sc", "service_call_complaint_print.php?complaint_id=$cid[0]", "service_call_complete_list.php?sc_id=$sc", 'service_call_list.php') as $p) {
	check("$p opens", told($pu->get($p), $no));
}

echo "Repair indent\n";
$items = $db->query("SELECT item_id, item_selling_price FROM tbl_item_details WHERE item_status = 1 AND item_dept_sales = 1 AND item_selling_price > 0 LIMIT 2")->fetchAll(PDO::FETCH_KEY_PAIR);
list($a, $b) = array_keys($items);
$gst = (float)val("SELECT h.igst FROM tbl_item_details i JOIN mst_hsn h ON h.hsn_id = i.item_hsn WHERE i.item_id = $a");
$inv = val("SELECT inv_id FROM tbl_invoice WHERE inv_status = 1 AND supp_id = $cust->supp_id LIMIT 1");
$rn = function () { return (int)val("SELECT COUNT(*) FROM tbl_sales_repair"); };
$rep = function ($u, $x) use ($cust, $a) {
	return $u->post('repair_indent_add.php', $x + array('SAVE' => 'Save', 'supp_id' => $cust->supp_id, 'inv_id' => '', 'temp_repair_item_id' => array($a), 'temp_repair_qty' => array(2)) + $u->form('repair_indent_add.php'));
};
$r0 = $rn();
$rep($pu, array('sal_repair_date' => $tomorrow));
$rep($pu, array('supp_id' => 0));
$rep($pu, array('temp_repair_qty' => array('1.5')));
$rep($pu, array('temp_repair_qty' => array(-1)));
$rep($pu, array('temp_repair_item_id' => array()));
$rep($pu, array('temp_repair_item_id' => array($a, $a), 'temp_repair_qty' => array(1, 1)));
$rep($pu, array('inv_id' => val("SELECT inv_id FROM tbl_invoice WHERE inv_status = 1 AND supp_id <> $cust->supp_id LIMIT 1")));
check('wrong date, no customer, wrong qty, no item, item twice, invoice of another customer: refused', $rn() == $r0, $rn() - $r0);
$html = $rep($pu, array('inv_id' => $inv, 'temp_repair_selling_price' => array(1), 'temp_repair_net_val' => array(1)));
$id = val("SELECT MAX(sal_repair_id) FROM tbl_sales_repair");
$net = round($items[$a] * 2 * (1 + $gst / 100), 2);
check('saved with the price of the item master, not the posted one', $rn() == $r0 + 1 && abs(val("SELECT sal_repair_value FROM tbl_sales_repair WHERE sal_repair_id = $id") - $net) < 0.02, val("SELECT sal_repair_value FROM tbl_sales_repair WHERE sal_repair_id = $id"));
$y = array('SAVE' => 'Save', 'supp_id' => $cust->supp_id, 'inv_id' => '', 'temp_repair_item_id' => array($a), 'temp_repair_qty' => array(1));
Browser::together(array($pu->handle('repair_indent_add.php', $y + $pu->form('repair_indent_add.php')), $st->handle('repair_indent_add.php', $y + $st->form('repair_indent_add.php'))));
check('two users at once get two numbers', val("SELECT COUNT(DISTINCT sal_repair_slno) FROM tbl_sales_repair WHERE sal_repair_id > $id") == 2);
$ptok = $pu->form('repair_indent_add.php');
$row = $pu->post('inc/cis_ajax/jquery_sales_repair_details.php', array('repair_item_id' => $b, 'repair_qty' => 3, 'csrf_token' => $ptok['csrf_token']));
check('the added row carries its own item for Remove', told($row, "id=\"RI_$b\"") && told($row, "remove_item($b)"));
check('row with qty 0 refused', told($pu->post('inc/cis_ajax/jquery_sales_repair_details.php', array('repair_item_id' => $b, 'repair_qty' => 0, 'csrf_token' => $ptok['csrf_token'])), 'ERR:'));
$old = $st->form("repair_indent_add.php?sal_repair_id=$id");
$pu->post('repair_indent_add.php', array('UPDATE' => 'UPDATE', 'temp_repair_item_id' => array($a, $b), 'temp_repair_qty' => array(1, 3), 'supp_id' => $cust->supp_id, 'inv_id' => $inv) + $pu->form("repair_indent_add.php?sal_repair_id=$id"));
check('edit: two lines, branch and number kept', val("SELECT COUNT(*) FROM tbl_sales_repair_details WHERE sal_repair_id = $id") == 2 && val("SELECT company_id FROM tbl_sales_repair WHERE sal_repair_id = $id") == 1);
check('old form of another user refused', told($st->post('repair_indent_add.php', array('UPDATE' => 'UPDATE', 'supp_id' => $cust->supp_id) + $old), 'was changed by'));
$kl = new Browser('kerala@bie.com');
check('another branch cannot open it for edit', told($kl->get("repair_indent_add.php?sal_repair_id=$id"), 'another branch'));
$admin->post('inc/cis_ajax/jquery_sales_repair_status.php', array('id' => $id, 'mode' => 'verify', 'csrf_token' => $tok['csrf_token']));
check('no edit after sending', told($pu->get("repair_indent_add.php?sal_repair_id=$id"), 'sent for approval'));
$admin->post('inc/cis_ajax/jquery_sales_repair_status.php', array('id' => $id, 'mode' => 'approve', 'csrf_token' => $tok['csrf_token']));
check('approved, quotation can be made from it', val("SELECT sal_repair_approve_status FROM tbl_sales_repair WHERE sal_repair_id = $id") == 1 && told($admin->get("quotation.php?sal_repair_id=$id"), "name='thisForm'"));
check('print opens; without a record a message', told($pu->get("sales_repair_print.php?sal_repair_id=$id"), 'Repair No.') && told($pu->get('sales_repair_print.php'), 'not found'));
$list = $pu->post('inc/datatable/ajaxIndentList.php', array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 1, 'dir' => 'desc')), 'columns' => array(array('data' => 'x'), array('data' => 'sal_repair_slno')), 'search' => array('value' => ''), 'searchByCode' => date('d-m-Y')));
check('list search by date as shown', told($list, 'quotation.php?sal_repair_id=' . $id));

finish();
