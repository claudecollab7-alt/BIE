<?php
// The three invoice forms (mng_invoice.php direct, quo_invoice.php from a quotation, dc_invoice.php from a DC), prints and list
require 'lib.php';

define('TODAY', date('Y-m-d'));

function lastId()
{
	return (int)val("SELECT MAX(inv_id) FROM tbl_invoice");
}

function inv($id, $f)
{
	return val("SELECT $f FROM tbl_invoice WHERE inv_id = ?", array($id));
}

function line($id, $item, $f)
{
	return val("SELECT $f FROM tbl_invoice_details WHERE inv_id = ? AND item_id = ?", array($id, $item));
}

function stock($item, $col = 'ho_stock')
{
	return (float)val("SELECT $col FROM tbl_item_stock WHERE item_id = ?", array($item));
}

function setStock($item, $qty, $col = 'ho_stock')
{
	val("UPDATE tbl_item_stock SET $col = ? WHERE item_id = ?", array($qty, $item));
}

function price($item)
{
	return (float)val("SELECT ho_item_selling_price FROM tbl_item_stock WHERE item_id = ?", array($item));
}

// the direct form filled in: rows of array(item, qty, discount, price seen on the page)
function direct($f, $rows, $set = array())
{
	foreach (array('temp_item_id', 'temp_qty', 'temp_unit', 'temp_unit_price', 'temp_discount_per', 'temp_discount_val', 'temp_inv_price', 'temp_vat', 'temp_vat_val', 'temp_cgst', 'temp_cgst_val', 'temp_sgst', 'temp_sgst_val', 'temp_net_amt') as $n) {
		$f[$n] = array();
	}
	$net = 0;
	foreach ($rows as $r) {
		$p = isset($r[3]) ? $r[3] : price($r[0]);
		$gross = $p * (float)$r[1];
		$v = round($gross * (1 - (isset($r[2]) ? (float)$r[2] : 0) / 100), 2);
		$f['temp_item_id'][] = $r[0];
		$f['temp_qty'][] = $r[1];
		$f['temp_unit'][] = 'NOS';
		$f['temp_unit_price'][] = $p;
		$f['temp_discount_per'][] = isset($r[2]) ? $r[2] : '';
		$f['temp_discount_val'][] = $v;
		$f['temp_inv_price'][] = $v;
		$f['temp_vat'][] = 18;
		$f['temp_vat_val'][] = round($gross * 0.18, 2);	// as the page sent it: before the discount
		$f['temp_cgst'][] = $f['temp_sgst'][] = 9;
		$f['temp_cgst_val'][] = $f['temp_sgst_val'][] = round($gross * 0.09, 2);
		$f['temp_net_amt'][] = round($v * 1.18, 2);
		$net += round($v * 1.18, 2);
	}
	return $set + array('supp_id' => CUSTOMER, 'inv_tot_value' => $net, 'inv_mode_of_trans' => 'Road', 'inv_vechicle_no' => 'TN 1', 'inv_trans_charge' => '0', 'pay_id' => 7, 'pay_chq_dt' => TODAY, 'cred_remark' => 'test') + $f;
}

function draft($u, $rows, $set = array())
{
	$max = lastId();
	$u->post('mng_invoice.php', direct($u->form('mng_invoice.php'), $rows, $set) + array('Draft' => 'Draft'));
	return lastId() > $max ? lastId() : 0;
}

function finalize($u, $id, $rows, $set = array())
{
	return $u->post("mng_invoice.php?inv_id=$id", direct($u->form("mng_invoice.php?inv_id=$id"), $rows, $set) + array('FINALIZE' => 'Save Invoice'));
}

// the quotation / DC form filled in
function filled($f, $set = array())
{
	return $set + array('inv_mode_of_trans' => 'Road', 'inv_vechicle_no' => 'TN 1', 'inv_trans_charge' => '0', 'pay_id' => 7, 'pay_chq_dt' => TODAY, 'credit_remarks' => 'test') + $f;
}


$hsn = val("SELECT hsn_id FROM mst_hsn WHERE igst = 18 AND hsn_status = 1 LIMIT 1");
$uom = val("SELECT uom_id FROM mst_uom WHERE uom_code = 'NOS' LIMIT 1");
$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN tbl_item_stock s ON s.item_id = i.item_id JOIN mst_hsn h ON h.hsn_id = i.item_hsn WHERE i.item_status = 1 AND i.item_type = 2 AND h.igst = 18 AND h.hsn_status = 1
	AND i.item_uom = $uom AND FIND_IN_SET(1, i.branch_id) AND FIND_IN_SET(2, i.branch_id) AND s.ho_item_selling_price > 100 GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b, $c) = $items;
$db->exec("UPDATE tbl_item_stock SET ho_stock = 100, kl_stock = 100, ho_item_min_discount = 5, ho_item_max_discount = 20 WHERE item_id IN ($a, $b, $c)");
define('CUSTOMER', val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'C' AND supp_status = 1 AND discount_apply = 0 ORDER BY supp_id LIMIT 1"));
$any = val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'C' AND supp_status = 1 AND discount_apply = 1 LIMIT 1");
$u = new Browser('accounts');
$kl = new Browser('kerala@bie.com');
$admin = new Browser('admin@bie.com');
$page = 'mng_invoice.php';

echo "Direct invoice\n";
$id = draft($u, array(array($a, 2, 10), array($b, 1.5)));
$pa = price($a);
$pb = price($b);
$va = round($pa * 2 * 0.9, 2);
$net = round($va + round($va * 0.18, 2) + round($pb * 1.5, 2) + round(round($pb * 1.5, 2) * 0.18, 2), 2);
check('draft saved', $id > 0 && line($id, $a, 'inv_qty') == 2 && line($id, $b, 'inv_qty') == 1.5);
check('number and branch', inv($id, 'inv_refno') === 'INV/' . str_pad(inv($id, 'inv_slno'), 4, '0', STR_PAD_LEFT) . '/BIE/HO/' . inv($id, 'inv_finyr') && inv($id, 'branch_id') == 1 && inv($id, 'inv_date') == TODAY, inv($id, 'inv_refno'));
check('GST is on the amount after discount', abs(line($id, $a, 'tax_value') - $va * 0.18) < 0.01 && abs(line($id, $a, 'cgst_val') - $va * 0.09) < 0.01 && abs(line($id, $a, 'igst_val') - $va * 0.18) < 0.01, line($id, $a, 'tax_value'));
check('total to the rupee, as printed', inv($id, 'inv_tot_value') == round($net) && inv($id, 'inv_bal_value') == round($net), array(inv($id, 'inv_tot_value'), $net));
check('a draft does not reduce the stock', stock($a) == 100);

$bad = function ($name, $rows, $set = array(), $who = null) use ($u, $page) {
	$who = $who ? $who : $u;
	$max = lastId();
	$r = $who->post($page, direct($who->form($page), $rows, $set) + array('Draft' => 'Draft'));
	check($name, lastId() == $max && strpos($r, 'alert-danger') !== false && strpos($r, 'alert-success\'') === false, lastId() - $max);
};
$bad('no items refused', array());
$bad('zero qty refused', array(array($a, 0)));
$bad('minus qty refused', array(array($a, -3)));
$bad('text as qty refused', array(array($a, 'abc')));
$bad('same item twice refused', array(array($a, 1), array($a, 1)));
$bad('a changed price refused', array(array($a, 1, '', 1)));
$bad('unknown item refused', array(array(99999999, 1, '', 5)));
$bad('discount above the limit refused', array(array($a, 1, 50)));
$bad('discount below the limit refused', array(array($a, 1, 2)));
$bad('minus discount refused', array(array($a, 1, -10)));
$bad('discount above 100 refused, admin too', array(array($a, 1, 120)), array(), $admin);
$bad('no customer refused', array(array($a, 1)), array('supp_id' => ''));
$bad('a supplier as customer refused', array(array($a, 1)), array('supp_id' => val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'S' LIMIT 1")));
$bad('branch of another customer refused', array(array($a, 1)), array('branch_id' => val("SELECT branch_id FROM mst_customer_branch WHERE supp_id <> ? LIMIT 1", array(CUSTOMER))));
$bad('no pay mode refused', array(array($a, 1)), array('pay_id' => ''));
$bad('cheque without number refused', array(array($a, 1)), array('pay_id' => 2, 'pay_chq_no' => ''));
$bad('no vehicle refused', array(array($a, 1)), array('inv_vechicle_no' => ''));
$bad('future DC date refused', array(array($a, 1)), array('inv_dc_date' => date('Y-m-d', strtotime('+2 days'))));
$bad('cash without the notes refused', array(array($a, 1)), array('pay_id' => 1));
$cash = $db->query("SELECT cash_id, cash_name FROM mst_cash_details WHERE cash_status = 1 ORDER BY cash_name + 0 DESC LIMIT 1")->fetch(PDO::FETCH_OBJ);
$notes = ceil($pa * 1.18 / $cash->cash_name);
$x = draft($u, array(array($a, 1)), array('pay_id' => 1, 'temp_cash_id' => array($cash->cash_id), 'temp_cash_name' => array(1), 'temp_cash_count' => array($notes), 'temp_total' => array(1)));
check('cash that covers the invoice accepted, its total worked out', $x > 0 && val("SELECT den_total FROM tbl_invoice_denomination_details WHERE inv_id = ?", array($x)) == $notes * $cash->cash_name);
check('any discount for a flagged customer', draft($u, array(array($a, 1, 50)), array('supp_id' => $any)) > 0);
check('any discount by the admin', draft($admin, array(array($a, 1, 50))) > 0);
$r = $u->post($page, direct($u->form($page), array(array($a, 1)), array('inv_date' => '2024-01-01')) + array('Draft' => 'Draft'));
check('the date is today, not the one posted', inv(lastId(), 'inv_date') == TODAY, inv(lastId(), 'inv_date'));

$max = lastId();
$h = array();
foreach (array('accounts', 'accounts', 'stores', 'sales') as $n) {
	$w = new Browser($n);
	$h[] = $w->handle($page, direct($w->form($page), array(array($a, 1))) + array('Draft' => 'Draft'));
}
Browser::together($h);
check('four drafts at the same moment get four numbers', val("SELECT COUNT(*) FROM tbl_invoice WHERE inv_id > ?", array($max)) == 4 && val("SELECT COUNT(DISTINCT inv_slno) FROM tbl_invoice WHERE inv_id > ?", array($max)) == 4);
$f = direct($u->form($page), array(array($a, 1))) + array('Draft' => 'Draft');
$max = lastId();
Browser::together(array($u->handle($page, $f), $u->handle($page, $f)));
check('double click makes one invoice', lastId() == $max + 1, lastId() - $max);

echo "Save Invoice, stock and edit lock\n";
$open = $u->form("$page?inv_id=$id");
$other = new Browser('sales');
$other->post("$page?inv_id=$id", direct($other->form("$page?inv_id=$id"), array(array($a, 3, 10))) + array('UPDATE' => 'UPDATE'));
check('draft changed by a second user', line($id, $a, 'inv_qty') == 3 && line($id, $b, 'inv_qty') === false);
$r = $u->post("$page?inv_id=$id", direct($open, array(array($a, 9))) + array('UPDATE' => 'UPDATE'));
check('the first user, with the old page, is refused with a name', line($id, $a, 'inv_qty') == 3 && strpos($r, 'was changed by') !== false);
$r = finalize($u, $id, array(array($a, 101, 10)));
check('more than the stock refused', inv($id, 'inv_status') == 0 && stock($a) == 100 && strpos($r, 'not enough stock') !== false);
$again = direct($u->form("$page?inv_id=$id"), array(array($a, 4, 10), array($b, 1))) + array('FINALIZE' => 'Save Invoice');
$again2 = direct($other->form("$page?inv_id=$id"), array(array($a, 4, 10), array($b, 1))) + array('FINALIZE' => 'Save Invoice');
Browser::together(array($u->handle("$page?inv_id=$id", $again), $other->handle("$page?inv_id=$id", $again2)));
check('two users save at once: stock reduced once', inv($id, 'inv_status') == 1 && stock($a) == 96 && stock($b) == 99, array(stock($a), stock($b)));
$was = inv($id, 'inv_tot_value');
$u->post("$page?inv_id=$id", array('inv_id' => $id) + $again);
$new = $u->form($page);	// a fresh token, the old invoice id
$u->post($page, array('txtHid' => $id, 'csrf_token' => $new['csrf_token'], 'FINALIZE' => '1') + direct($new, array(array($a, 5))));
$new = $u->form($page);
$u->post($page, array('txtHid' => $id, 'csrf_token' => $new['csrf_token'], 'UPDATE' => '1') + direct($new, array(array($a, 7))));
check('a saved invoice cannot be saved or changed again', stock($a) == 96 && line($id, $a, 'inv_qty') == 4 && inv($id, 'inv_tot_value') == $was, array(stock($a), line($id, $a, 'inv_qty')));
$r = $u->get("$page?inv_id=$id");
check('its form does not open', strpos($r, 'cannot be changed') !== false && strpos($r, 'name="FINALIZE"') === false);
$x = draft($u, array(array($c, 2)));
$r = $kl->get("$page?inv_id=$x");
$f = $kl->form($page);
$kl->post($page, array('txtHid' => $x, 'FINALIZE' => '1') + direct($f, array(array($c, 2))));
check('another branch cannot save it', inv($x, 'inv_status') == 0 && stock($c, 'kl_stock') == 100 && strpos($r, 'another branch') !== false);
val("UPDATE tbl_item_stock SET ho_item_selling_price = ho_item_selling_price + 10 WHERE item_id = ?", array($c));
$old = price($c) - 10;
finalize($u, $x, array(array($c, 2, '', $old)));
check('a draft keeps the price of its day', inv($x, 'inv_status') == 1 && line($x, $c, 'unit_price') == $old);

echo "From a quotation\n";
$q = $db->query("SELECT q.quo_id, q.supp_id, q.quo_value FROM tbl_quotation q JOIN tbl_quotation_details d ON d.quo_id = q.quo_id JOIN tbl_item_details i ON i.item_id = d.item_id JOIN tbl_quo_pack_details p ON p.quo_id = q.quo_id
	WHERE q.quo_approve_status = 1 AND q.inv_gen_status = 0 AND q.so_gen_status = 0 AND q.rec_del_status = 0 AND q.bie_branch_id = 2 AND p.quo_pack_percent = 2 AND p.quo_pack_taxable_val >= 1000 GROUP BY q.quo_id
	HAVING COUNT(DISTINCT d.item_id) > 1 AND SUM(i.item_type = 8) = 0 ORDER BY q.quo_id DESC LIMIT 2")->fetchAll(PDO::FETCH_OBJ);
$qi = $db->query("SELECT item_id, SUM(quo_qty) FROM tbl_quotation_details WHERE quo_id = " . $q[0]->quo_id . " GROUP BY item_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$db->exec("UPDATE tbl_item_stock s JOIN tbl_quotation_details d ON d.item_id = s.item_id SET s.kl_stock = 500, s.ho_stock = 500 WHERE d.quo_id IN (" . $q[0]->quo_id . ", " . $q[1]->quo_id . ")");
$qp = 'quo_invoice.php';
$first = key($qi);
setStock($first, 0, 'kl_stock');
check('no draft while any item has no stock', preg_match('/name="SAVE" value="Draft" disabled/', $kl->get("$qp?quo_id=" . $q[0]->quo_id)) == 1);
setStock($first, 500, 'kl_stock');
$f = filled($kl->form("$qp?quo_id=" . $q[0]->quo_id));
$max = lastId();
$cheat = $f;
$cheat['temp_selling_price'] = $cheat['temp_net_amt'] = $cheat['temp_quo_price'] = array_fill(0, count($f['temp_item_id']), 1);
$cheat['temp_qty'] = array_fill(0, count($f['temp_item_id']), 1);
$cheat['inv_tot_value'] = 5;
$kl->post($qp, $cheat + array('SAVE' => 'Draft'));
$id = lastId();
check('draft made', $id == $max + 1 && inv($id, 'invoice_type') == 'Q' && inv($id, 'branch_id') == 2 && val("SELECT quo_inv_id FROM tbl_quotation WHERE quo_id = ?", array($q[0]->quo_id)) == $id);
check('prices, quantities and total are those of the quotation, not the posted ones', abs(inv($id, 'inv_tot_value') - $q[0]->quo_value) <= 1 && val("SELECT SUM(inv_qty) FROM tbl_invoice_details WHERE inv_id = ?", array($id)) == array_sum($qi), array(inv($id, 'inv_tot_value'), $q[0]->quo_value));
check('GST kept on each line', val("SELECT COUNT(*) FROM tbl_invoice_details WHERE inv_id = ? AND (tax_value <> igst_val OR ABS(tax_value - inv_value * vat / 100) > 0.01 OR ABS(cgst_val + sgst_val - tax_value) > 0.011)", array($id)) == 0);
check('a charge of 1000 or more keeps its amount', val("SELECT COUNT(*) FROM tbl_invoice_pack_details p JOIN tbl_quo_pack_details k ON k.quo_id = ? AND k.quo_pack_decp = p.inv_pack_decp WHERE p.inv_id = ? AND p.inv_pack_text <> k.quo_pack_text", array($q[0]->quo_id, $id)) == 0
	&& val("SELECT COUNT(*) FROM tbl_invoice_pack_details WHERE inv_id = ?", array($id)) > 0);
$t = $kl->form("$qp?quo_id=" . $q[1]->quo_id);
$kl->post($qp, array('quo_id' => $q[0]->quo_id) + filled($t) + array('SAVE' => 'Draft'));
check('a quotation is invoiced once', lastId() == $id);
$x = new Browser('accounts');
$r = $x->get("$qp?quo_id=" . $q[1]->quo_id);
$ho = val("SELECT quo_id FROM tbl_quotation WHERE quo_approve_status = 1 AND inv_gen_status = 0 AND so_gen_status = 0 AND rec_del_status = 0 AND bie_branch_id = 1 ORDER BY quo_id DESC LIMIT 1");
$r2 = $x->post($qp, array('quo_id' => $q[1]->quo_id, 'supp_id' => $q[1]->supp_id) + filled($x->form("$qp?quo_id=$ho")) + array('SAVE' => 'Draft'));
check('another branch cannot invoice it', lastId() == $id && strpos($r, 'another branch') !== false && strpos($r2, 'another branch') !== false);
$wait = val("SELECT quo_id FROM tbl_quotation WHERE quo_approve_status = 0 AND inv_gen_status = 0 AND bie_branch_id = 2 AND rec_del_status = 0 LIMIT 1");
$t = $kl->form("$qp?quo_id=" . $q[1]->quo_id);
$r = $kl->post($qp, array('quo_id' => $wait, 'supp_id' => val("SELECT supp_id FROM tbl_quotation WHERE quo_id = ?", array($wait))) + filled($t) + array('SAVE' => 'Draft'));
check('a quotation not approved is refused', lastId() == $id && strpos($r, 'not approved') !== false);
$e = "$qp?inv_id=$id";
$kl->post($qp, filled($kl->form($e), array('supp_id' => CUSTOMER)) + array('UPDATE' => 'Update'));
check('another customer refused', inv($id, 'supp_id') == $q[0]->supp_id);
setStock($first, $qi[$first] - 1, 'kl_stock');
$r = $kl->post($qp, filled($kl->form($e)) + array('FINALIZE' => 'Save Invoice'));
check('not enough stock refused', inv($id, 'inv_status') == 0 && strpos($r, 'not enough stock') !== false);
setStock($first, 500, 'kl_stock');
$f = filled($kl->form($e)) + array('FINALIZE' => 'Save Invoice');
$k2 = new Browser('kerala@bie.com');
$f2 = filled($k2->form($e)) + array('FINALIZE' => 'Save Invoice');
Browser::together(array($kl->handle($qp, $f), $k2->handle($qp, $f2)));
check('saved twice at once: Kerala stock reduced once', inv($id, 'inv_status') == 1 && stock($first, 'kl_stock') == 500 - $qi[$first] && stock($first) == 500, stock($first, 'kl_stock'));
check('its form does not open again', strpos($kl->get($e), 'cannot be changed') !== false);
$p = $kl->get("quo_invoice_print.php?inv_id=$id");
check('the print gives the saved total', strpos($p, '>' . number_format(inv($id, 'inv_tot_value'), 2) . '<') !== false);

echo "From a DC\n";
$d = $db->query("SELECT d.dc_id, d.supp_id, d.so_id FROM tbl_dc d WHERE d.dc_inv_status = 1 AND d.branch_id = 1 AND d.dc_approve_status = 1 AND (SELECT COUNT(*) FROM tbl_dc_details x WHERE x.dc_id = d.dc_id) > 1
	AND NOT EXISTS (SELECT 1 FROM tbl_dc_details x JOIN tbl_item_details i ON i.item_id = x.dc_item_id WHERE x.dc_id = d.dc_id AND i.item_type = 8) ORDER BY d.dc_id DESC LIMIT 2")->fetchAll(PDO::FETCH_OBJ);
$db->exec("UPDATE tbl_dc SET dc_inv_status = 0, dc_inv_id = 0 WHERE dc_id IN (" . $d[0]->dc_id . ", " . $d[1]->dc_id . ")");
$di = $db->query("SELECT dc_item_id, dc_dispatch_qty FROM tbl_dc_details WHERE dc_dispatch_qty > 0 AND dc_id = " . $d[0]->dc_id)->fetchAll(PDO::FETCH_KEY_PAIR);
$dp = 'dc_invoice.php';
$cb = val("SELECT branch_id FROM mst_customer_branch WHERE supp_id = ? LIMIT 1", array($d[0]->supp_id));
if (!$cb) {
	$db->exec("INSERT INTO mst_customer_branch (supp_id, branch_name, branch_status) VALUES (" . $d[0]->supp_id . ", 'TEST', 1)");
	$cb = $db->lastInsertId();
}
$db->exec("UPDATE tbl_dc SET cus_branch_id = $cb WHERE dc_id = " . $d[0]->dc_id);
$pack = array('pack_id' => array(4, 7), 'quo_pack_per_fa' => array(1, 2), 'quo_pack_per_fa_value' => array(3, 1750), 'quo_pack_gst_id' => array(998540, 998540), 'quo_pack_gst_per' => array(18, 18),
	'quo_pack_taxable_val' => array(1, 1), 'quo_pack_gst_amt' => array(1, 1), 'quo_pack_total' => array(2, 2));
$max = lastId();
$f = filled($u->form("$dp?dc_id=" . $d[0]->dc_id), $pack);
check('the customer branch of the DC is on the form', $f['branch_id'] == $cb, $f['branch_id']);
$f['temp_selling_price'] = $f['temp_quo_price'] = $f['temp_net_amt'] = array_fill(0, count($f['temp_item_id']), 1);
$u->post($dp, $f + array('SAVE' => 'Draft'));
$id = lastId();
$so = 0;
foreach ($di as $i => $n) {
	$s = $db->query("SELECT * FROM tbl_sales_order_details WHERE so_id = " . $d[0]->so_id . " AND item_id = $i")->fetch(PDO::FETCH_OBJ);
	$so += round($n * $s->so_selling_price * (1 - $s->so_discount / 100), 2);
}
$lines = (float)val("SELECT SUM(inv_value) FROM tbl_invoice_details WHERE inv_id = ?", array($id));
check('draft made with the prices of the sales order', $id == $max + 1 && abs($lines - $so) < 0.05, array($lines, $so));
check('charges worked out on the server', abs(val("SELECT inv_pack_total FROM tbl_invoice_pack_details WHERE inv_id = ? AND inv_pack_decp = 4", array($id)) - round($lines * 0.03, 2) * 1.18) < 0.02
	&& val("SELECT inv_pack_total FROM tbl_invoice_pack_details WHERE inv_id = ? AND inv_pack_decp = 7", array($id)) == 2065);
check('total = lines + charges, to the rupee', inv($id, 'inv_tot_value') == round(val("SELECT SUM(net_value) FROM tbl_invoice_details WHERE inv_id = ?", array($id)) + val("SELECT SUM(inv_pack_total) FROM tbl_invoice_pack_details WHERE inv_id = ?", array($id))));
check('customer branch kept', inv($id, 'cus_branch_id') == $cb);
$e = "$dp?inv_id=$id";
$u->post($dp, filled($u->form($e)) + array('UPDATE' => 'Update'));
check('saving the draft again changes nothing', val("SELECT inv_pack_text FROM tbl_invoice_pack_details WHERE inv_id = ? AND inv_pack_decp = 7", array($id)) == 1750 && val("SELECT COUNT(*) FROM tbl_invoice_pack_details WHERE inv_id = ?", array($id)) == 2
	&& abs(val("SELECT SUM(inv_value) FROM tbl_invoice_details WHERE inv_id = ?", array($id)) - $lines) < 0.01);
$f = filled($u->form($e), array('pack_id' => array(4, 4)) + $pack);
$r = $u->post($dp, $f + array('UPDATE' => 'Update'));
check('the same charge twice refused', strpos($r, 'added twice') !== false);
$f = filled($u->form($e));
foreach (array_keys($pack) as $k) {
	unset($f[$k]);
}
$u->post($dp, $f + array('UPDATE' => 'Update'));
check('the last charge can be removed', val("SELECT COUNT(*) FROM tbl_invoice_pack_details WHERE inv_id = ?", array($id)) == 0 && inv($id, 'inv_tot_value') == round(val("SELECT SUM(net_value) FROM tbl_invoice_details WHERE inv_id = ?", array($id))));
$u->post($dp, array('dc_id' => $d[0]->dc_id) + filled($u->form("$dp?dc_id=" . $d[1]->dc_id)) + array('SAVE' => 'Draft'));
check('a DC is invoiced once', lastId() == $id);
$first = key($di);
$before = stock($first);
$f = filled($u->form($e)) + array('FINALIZE' => 'Save Invoice');
$f2 = filled($other->form($e)) + array('FINALIZE' => 'Save Invoice');
Browser::together(array($u->handle($dp, $f), $other->handle($dp, $f2)));
check('saved twice at once: stock reduced once', inv($id, 'inv_status') == 1 && stock($first) == $before - $di[$first], array($before, stock($first)));
$t = $u->form("$dp?dc_id=" . $d[1]->dc_id);
$u->post($dp, array('txtHid' => $id, 'supp_id' => $d[0]->supp_id) + filled($t) + array('FINALIZE' => '1'));
check('a saved one cannot be saved again', stock($first) == $before - $di[$first]);

echo "Print and list\n";

$id = draft($u, array(array($a, 1, 10)), array('inv_dc_date' => ''));
$p = $u->get("invoice_print.php?inv_id=$id");
val("UPDATE mst_hsn SET igst = 28, cgst = 14, sgst = 14 WHERE hsn_id = (SELECT item_hsn FROM tbl_item_details WHERE item_id = ?)", array($a));
$p2 = $u->get("invoice_print.php?inv_id=$id");
val("UPDATE mst_hsn SET igst = 18, cgst = 9, sgst = 9 WHERE hsn_id = (SELECT item_hsn FROM tbl_item_details WHERE item_id = ?)", array($a));
$total = '>' . number_format(inv($id, 'inv_tot_value'), 2) . '<';
check('the print gives the saved total', strpos($p, $total) !== false);
check('and still does when the GST rate changes later', strpos($p2, $total) !== false);
check('no false date for a blank DC date', !preg_match('/>(01-01-1970|30-11--0001)</', $p));
$list = function ($set) use ($u) {
	return json_decode($u->post('inc/datatable/ajaxInvoiceList.php', $set + array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'inv_id')), 'search' => array('value' => ''))), true);
};
$l = $list(array('searchByInv' => 1));
check('list: Credit Invoice filter', $l['iTotalDisplayRecords'] == val("SELECT COUNT(*) FROM tbl_invoice WHERE pay_id = 7"), $l['iTotalDisplayRecords']);
$l = $list(array('searchByInv' => 0));
check('list: Cash Invoice filter', $l['iTotalDisplayRecords'] == val("SELECT COUNT(*) FROM tbl_invoice WHERE pay_id NOT IN (0, 7)"), $l['iTotalDisplayRecords']);
$l = $list(array('start' => 10));
check('list: row numbers go on over the pages', $l['aaData'][0]['inv_slno'] == 11);
$r = $admin->get('daily_check.php?from_date=2026-01-01');
check('daily check: stock reduced twice is listed', strpos($r, 'Invoice and stock not the same quantity') !== false && strpos($r, 'INV/0101/BIE/HO/2627') !== false);

finish();
