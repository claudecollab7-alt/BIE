<?php
// The quotation (quotation.php): new, edit, requote, approval, item groups, print and list
require 'lib.php';

define('TODAY', date('Y-m-d'));

function lastId()
{
	return (int)val("SELECT MAX(quo_id) FROM tbl_quotation");
}

function quo($id, $f)
{
	return val("SELECT $f FROM tbl_quotation WHERE quo_id = ?", array($id));
}

function line($id, $item, $f)
{
	return val("SELECT $f FROM tbl_quotation_details WHERE quo_id = ? AND item_id = ?", array($id, $item));
}

function price($item, $col = 'ho_item_selling_price')
{
	return (float)val("SELECT $col FROM tbl_item_stock WHERE item_id = ? ORDER BY stock_id LIMIT 1", array($item));
}

// the form filled in: rows of array(item, qty, discount, price seen on the page), charges of array(id, 1 % / 2 fixed, value)
function filled($f, $rows, $charges = null, $set = array())
{
	if ($rows !== null) {
		foreach (array('temp_item_id', 'temp_qty', 'temp_unit', 'temp_selling_price', 'temp_discount_per', 'temp_discount_val', 'temp_quo_price', 'temp_vat', 'quo_pack_taxable_value', 'temp_net_amt') as $n) {
			$f[$n] = array();
		}
		$net = 0;
		foreach ($rows as $r) {
			$p = isset($r[3]) ? $r[3] : price($r[0]);
			$v = round($p * (float)$r[1] * (1 - (isset($r[2]) ? (float)$r[2] : 0) / 100), 2);
			$f['temp_item_id'][] = $r[0];
			$f['temp_qty'][] = $r[1];
			$f['temp_unit'][] = 'NOS';
			$f['temp_selling_price'][] = $p;
			$f['temp_discount_per'][] = isset($r[2]) ? $r[2] : '';
			$f['temp_discount_val'][] = $f['temp_quo_price'][] = $v;
			$f['temp_vat'][] = 18;
			$f['quo_pack_taxable_value'][] = round($p * (float)$r[1] * 0.18, 2);
			$f['temp_net_amt'][] = round($v * 1.18, 2);
			$net += round($v * 1.18, 2);
		}
		$f['txt_final_total'] = round($net);
	}
	if ($charges !== null) {
		foreach (array('pack_id', 'quo_pack_per_fa', 'quo_pack_per_fa_value', 'quo_pack_gst_id', 'quo_pack_gst_per', 'quo_pack_taxable_val', 'quo_pack_gst_amt', 'quo_pack_total') as $n) {
			unset($f[$n]);
		}
		foreach ($charges as $c) {
			$f['pack_id'][] = $c[0];
			$f['quo_pack_per_fa'][] = $c[1];
			$f['quo_pack_per_fa_value'][] = $c[2];
			$f['quo_pack_gst_id'][] = '998540';
			$f['quo_pack_gst_per'][] = 18;
			$f['quo_pack_taxable_val'][] = $c[2];
			$f['quo_pack_gst_amt'][] = 0;	// the page sent 0 when + was clicked before the GST came
			$f['quo_pack_total'][] = $c[2];
		}
	}
	return $set + array('supp_id' => empty($f['supp_id']) ? CUSTOMER : $f['supp_id'], 'tc_group' => empty($f['tc_group']) ? 2 : $f['tc_group']) + $f;
}

// a new quotation: its id, 0 when refused
function make($u, $rows, $charges = null, $set = array(), $button = 'SAVE')
{
	$max = lastId();
	$u->last = $u->post('quotation.php', filled($u->form('quotation.php'), $rows, $charges, $set) + array($button => '1'));
	return lastId() > $max ? lastId() : 0;
}

function edit($u, $id, $rows = null, $charges = null, $set = array(), $button = 'UPDATE', $mode = '')
{
	return $u->last = $u->post('quotation.php', filled($u->form("quotation.php?quo_id=$id$mode"), $rows, $charges, $set) + array($button => '1'));
}

function approve($id, $as = 1)
{
	val("UPDATE tbl_quotation SET quo_verify_status = 1, quo_approve_status = ? WHERE quo_id = ?", array($as, $id));
}

$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN tbl_item_stock s ON s.item_id = i.item_id JOIN mst_hsn h ON h.hsn_id = i.item_hsn JOIN mst_uom m ON m.uom_id = i.item_uom WHERE i.item_status = 1 AND i.item_type = 2 AND h.igst = 18
	AND m.uom_name = 'NOS' AND FIND_IN_SET(1, i.branch_id) AND FIND_IN_SET(2, i.branch_id) AND s.ho_item_selling_price > 100 GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b, $c) = $items;
$db->exec("UPDATE tbl_item_stock SET ho_item_min_discount = 5, ho_item_max_discount = 20, kl_item_selling_price = ho_item_selling_price + 11 WHERE item_id IN ($a, $b, $c)");
define('CUSTOMER', val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'C' AND supp_status = 1 AND discount_apply = 0 AND supp_mobile1 <> '' ORDER BY supp_id LIMIT 1"));
$other_cus = val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'C' AND supp_status = 1 AND discount_apply = 0 AND supp_id > " . CUSTOMER . " ORDER BY supp_id LIMIT 1");
$u = new Browser('sales');
$u2 = new Browser('stores');
$kl = new Browser('kerala@bie.com');
$admin = new Browser('admin@bie.com');
$pa = price($a);
$pb = price($b);
$finyr = val("SELECT finyr FROM mst_finyear WHERE finyr_active = 1");

echo "New quotation\n";
$next = 1 + val("SELECT MAX(quo_slno) FROM tbl_quotation WHERE quo_finyr = ?", array($finyr));
$id = make($u, array(array($a, 2, 10), array($b, 1.5)), array(array(4, 1, 3), array(7, 2, '1750')));
$va = round($pa * 2 * 0.9, 2);
$vb = round($pb * 1.5, 2);
check('saved as draft', $id > 0 && quo($id, 'quo_verify_status') == 0 && quo($id, 'quo_approve_status') == 0);
check('number: next of the year, branch and customer', quo($id, 'quo_refno') === str_pad($next, 3, '0', STR_PAD_LEFT) . '/BIE/HO/' . val("SELECT supp_code FROM mst_supplier_new WHERE supp_id = ?", array(CUSTOMER)) . "/Q/$finyr", quo($id, 'quo_refno'));
check('part quantity kept', line($id, $b, 'quo_qty') == 1.5, line($id, $b, 'quo_qty'));
check('GST is on the amount after discount', abs(line($id, $a, 'tax_value') - $va * 0.18) < 0.01, line($id, $a, 'tax_value'));
$pk = function ($id, $pack, $f) {
	return val("SELECT $f FROM tbl_quo_pack_details WHERE quo_id = ? AND quo_pack_decp = ?", array($id, $pack));
};
check('charge in percent is of the item amount', abs($pk($id, 4, 'quo_pack_taxable_val') - ($va + $vb) * 0.03) < 0.011);
check('GST of a fixed charge is worked out', $pk($id, 7, 'quo_pack_value') == 315 && $pk($id, 7, 'quo_pack_total') == 2065, $pk($id, 7, 'quo_pack_value'));
$sum = val("SELECT SUM(net_value) FROM tbl_quotation_details WHERE quo_id = ?", array($id)) + val("SELECT SUM(quo_pack_total) FROM tbl_quo_pack_details WHERE quo_id = ?", array($id));
check('total = lines + charges, to the rupee', quo($id, 'quo_value') == round($sum), array(quo($id, 'quo_value'), $sum));
$new = make($u, array(array($a, 1)), array(), array(), 'FINALIZE');
check('Send for Approval at once', $new > 0 && quo($new, 'quo_verify_status') == 1 && quo($new, 'quo_verify_by') == 3 && quo($new, 'created_by') == 3);

$bad = function ($name, $say, $rows, $charges = null, $set = array(), $who = null) use ($u) {
	$who = $who ? $who : $u;
	$x = make($who, $rows, $charges, $set);
	check($name, $x == 0 && stripos($who->last, $say) !== false, $x ? 'saved' : 'other message');
};
$bad('changed price refused', 'is now', array(array($a, 1, '', 1)));
$bad('zero quantity refused', 'check the quantity', array(array($a, 0)));
$bad('minus quantity refused', 'check the quantity', array(array($a, 2), array($b, -1)));
$bad('discount above the maximum refused', 'discount not allowed', array(array($a, 1, 50)));
$bad('minus discount refused', 'check the discount', array(array($a, 1, -10)));
$bad('the same item twice refused', 'on it twice', array(array($a, 1), array($a, 2)));
$bad('no items refused', 'at least one item', array());
$bad('unknown item refused', 'not found', array(array(99999999, 1, '', 10)));
$bad('no customer refused', 'select the customer', array(array($a, 1)), null, array('supp_id' => 0));
$bad('a supplier in place of the customer refused', 'select the customer', array(array($a, 1)), null, array('supp_id' => val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'S' LIMIT 1")));
$bad('branch of another customer refused', 'another customer', array(array($a, 1)), null, array('select_branch_id' => val("SELECT branch_id FROM mst_customer_branch WHERE supp_id <> ? LIMIT 1", array(CUSTOMER))));
$bad('date in the future refused', 'Quotation Date', array(array($a, 1)), null, array('quo_date' => date('Y-m-d', strtotime('+3 days'))));
$bad('no terms refused', 'Terms', array(array($a, 1)), null, array('tc_group' => 0));
$bad('charge of 200 percent refused', 'check the amount', array(array($a, 1)), array(array(4, 1, 200)));
$bad('minus charge refused', 'check the amount', array(array($a, 1)), array(array(7, 2, -500)));
$bad('the same charge twice refused', 'added twice', array(array($a, 1)), array(array(7, 2, 500), array(7, 2, 500)));
check('admin can give any discount', make($admin, array(array($a, 1, 50))) > 0);
$x = make($kl, array(array($a, 1, '', $pa + 11)));
check('Kerala: own price and number', $x > 0 && line($x, $a, 'selling_price') == $pa + 11 && strpos(quo($x, 'quo_refno'), '/KL/') && quo($x, 'bie_branch_id') == 2, quo($x, 'quo_refno'));
$free = val("SELECT i.item_id FROM tbl_item_details i JOIN tbl_item_stock s ON s.item_id = i.item_id WHERE i.item_status = 1 AND i.item_type = 6 LIMIT 1");
$x = make($u, array(array($free, 1, '', 777)));
check('an item without a fixed price takes the typed one', $x > 0 && line($x, $free, 'selling_price') == 777);

echo "Edit\n";
val("UPDATE tbl_quotation SET quo_date = '2026-11-20' WHERE quo_id = ?", array($id));
$ref = quo($id, 'quo_refno');
$by = quo($id, 'created_by');
edit($u, $id);
check('saving it again changes nothing', quo($id, 'quo_date') == '2026-11-20' && quo($id, 'quo_refno') === $ref && quo($id, 'quo_value') == round($sum) && $pk($id, 7, 'quo_pack_text') == 1750
	&& val("SELECT COUNT(*) FROM tbl_quotation_details WHERE quo_id = ?", array($id)) == 2, array(quo($id, 'quo_date'), quo($id, 'quo_refno'), quo($id, 'quo_value'), $pk($id, 7, 'quo_pack_text')));
$old = $pa;
val("UPDATE tbl_item_stock SET ho_item_selling_price = ho_item_selling_price + 5 WHERE item_id = ?", array($a));
edit($u, $id, array(array($a, 3, 10, $old)));
check('a later price change does not stop the edit', line($id, $a, 'quo_qty') == 3 && line($id, $a, 'selling_price') == $old && !line($id, $b, 'quo_qty'));
val("UPDATE tbl_item_stock SET ho_item_selling_price = ho_item_selling_price - 5 WHERE item_id = ?", array($a));
edit($u, $id, array(array($a, 3, 10, 1)));
check('changed price refused', line($id, $a, 'selling_price') == $old);
edit($u, $id, null, array());
check('the last charge can be removed', val("SELECT COUNT(*) FROM tbl_quo_pack_details WHERE quo_id = ?", array($id)) == 0);
edit($u, $id, null, null, array('supp_id' => $other_cus, 'select_branch_id' => 0));
check('another customer: the number follows', quo($id, 'supp_id') == $other_cus && strpos(quo($id, 'quo_refno'), '/' . val("SELECT supp_code FROM mst_supplier_new WHERE supp_id = ?", array($other_cus)) . '/') > 0, quo($id, 'quo_refno'));
$f1 = filled($u->form("quotation.php?quo_id=$id"), array(array($a, 4, '', $old)));
$f2 = filled($u2->form("quotation.php?quo_id=$id"), array(array($a, 9, '', $old)));
$u->post('quotation.php', $f1 + array('UPDATE' => '1'));
$r = $u2->post('quotation.php', $f2 + array('UPDATE' => '1'));
check('two users: the second save is refused with a message', line($id, $a, 'quo_qty') == 4 && strpos($r, 'after you opened it') !== false, line($id, $a, 'quo_qty'));
$f = $kl->form("quotation.php?quo_id=$id");
check('another branch cannot open it', empty($f['quo_date']));
$v = quo($id, 'quo_value');
$kl->post('quotation.php', array('txtHid' => $id, 'supp_id' => $other_cus) + filled($kl->form('quotation.php'), array(array($a, 1, '', $pa + 11))) + array('UPDATE' => '1'));
check('nor save it', quo($id, 'quo_value') == $v && strpos(quo($id, 'quo_refno'), '/HO/') > 0);

$hand = function ($id, $button, $set = array()) use ($u, $a, $old) {	// a save sent by hand, with a fresh form of a new quotation
	return $u->post('quotation.php', $set + array('txtHid' => $id) + filled($u->form('quotation.php'), array(array($a, 7, '', $old))) + array($button => '1'));
};
edit($u, $id, null, null, array(), 'FINALIZE');
check('sent for approval, created by is kept', quo($id, 'quo_verify_status') == 1 && quo($id, 'created_by') == $by);
$r = $hand($id, 'UPDATE');
check('locked while waiting for approval', line($id, $a, 'quo_qty') == 4 && strpos($r, 'waiting for approval') !== false);
$g = $u->form("quotation.php?quo_id=$new");
$token = isset($g['csrf_token']) ? $g['csrf_token'] : (preg_match('/content="([0-9a-f]{64})"/', $u->get('lst_quotation.php'), $m) ? $m[1] : '');
$u->status('inc/cis_ajax/jquery_quo_approval.php', array('id' => $id, 'task' => 'QUO_APP', 'remarks' => 'ok', 'csrf_token' => $token));
check('approved', quo($id, 'quo_approve_status') == 1 && quo($id, 'quo_approve_id') == 3);
$r = $hand($id, 'UPDATE');
check('locked after approval', line($id, $a, 'quo_qty') == 4 && quo($id, 'quo_approve_status') == 1 && strpos($r, 'is approved') !== false);
$hand($id, 'FINALIZE');
check('also for Send for Approval', quo($id, 'quo_approve_status') == 1);
approve($new, 2);
edit($u, $new, array(array($a, 6, '', $old)));
check('a rejected one can be edited, back to draft', line($new, $a, 'quo_qty') == 6 && quo($new, 'quo_verify_status') == 0 && quo($new, 'quo_approve_status') == 0);

echo "Requote\n";
$max = lastId();
edit($u, $id, array(array($a, 8, '', $old)), null, array(), 'SAVE', '&status=requote');
$q1 = lastId();
check('requote is version A of the same number', $q1 == $max + 1 && quo($q1, 'quo_refno') === str_replace('/BIE/', '-A/BIE/', quo($id, 'quo_refno')) && quo($q1, 'prev_quo_id') == $id && quo($q1, 'quo_date') == TODAY, quo($q1, 'quo_refno'));
check('the approved one is not touched', line($id, $a, 'quo_qty') == 4 && quo($id, 'quo_approve_status') == 1);
edit($u, $id, array(array($a, 9, '', $old)), null, array(), 'FINALIZE', '&status=requote');
$q2 = lastId();
check('the next one is B, also when sent for approval at once', $q2 == $q1 + 1 && quo($q2, 'quo_version') == 2 && quo($q2, 'prev_quo_id') == $id && quo($q2, 'quo_verify_status') == 1, quo($q2, 'quo_refno'));
edit($u, $q1);
check('editing A after B keeps it A', quo($q1, 'quo_version') == 1 && strpos(quo($q1, 'quo_refno'), '-A/') > 0, quo($q1, 'quo_refno'));
$last = lastId();
$f1 = filled($u->form("quotation.php?quo_id=$id&status=requote"), null) + array('SAVE' => '1');
$f2 = filled($u2->form("quotation.php?quo_id=$id&status=requote"), null) + array('SAVE' => '1');
Browser::together(array($u->handle('quotation.php', $f1), $u2->handle('quotation.php', $f2)));
check('two requotes at once get two numbers', val("SELECT COUNT(DISTINCT quo_refno) FROM tbl_quotation WHERE quo_id > ?", array($last)) == 2);
$last = lastId();
$hand($q1, 'SAVE', array('status' => 'requote'));
check('a draft cannot be requoted', lastId() == $last);
$oy = val("SELECT quo_id FROM tbl_quotation q WHERE quo_finyr = '2526' AND quo_version = 0 AND quo_approve_status = 1 AND inv_gen_status = 0 AND bie_branch_id = 1 AND quo_slno > 100
	AND NOT EXISTS (SELECT 1 FROM tbl_quotation_details d WHERE d.quo_id = q.quo_id AND d.quo_discount > 0) AND NOT EXISTS (SELECT 1 FROM tbl_quo_pack_details p WHERE p.quo_id = q.quo_id AND p.quo_pack_vat <> 18)
	AND NOT EXISTS (SELECT 1 FROM tbl_quotation_details d WHERE d.quo_id = q.quo_id GROUP BY d.item_id HAVING COUNT(*) > 1) ORDER BY quo_slno DESC LIMIT 1");
$n1 = val("SELECT MAX(quo_slno) FROM tbl_quotation WHERE quo_finyr = ?", array($finyr));
edit($u, $oy, null, null, array(), 'SAVE', '&status=requote');
$x = lastId();
check('requote of last year keeps its year and does not move the next number', $x > $last && quo($x, 'quo_finyr') == '2526' && quo($x, 'quo_slno') == quo($oy, 'quo_slno') && val("SELECT MAX(quo_slno) FROM tbl_quotation WHERE quo_finyr = ?", array($finyr)) == $n1, quo($x, 'quo_refno'));
$inv = val("SELECT MAX(quo_id) FROM tbl_quotation WHERE inv_gen_status = 1 AND bie_branch_id = 1");
$last = lastId();
$r = $hand($inv, 'SAVE', array('status' => 'requote'));
check('an invoiced one cannot be requoted', lastId() == $last && strpos($r, 'is invoiced') !== false);
$f1 = filled($u->form('quotation.php'), array(array($a, 1, '', $old))) + array('SAVE' => '1');
$f2 = filled($u2->form('quotation.php'), array(array($a, 1, '', $old))) + array('SAVE' => '1');
Browser::together(array($u->handle('quotation.php', $f1), $u2->handle('quotation.php', $f2)));
check('two new ones at once get two numbers', lastId() == $last + 2 && quo($last + 1, 'quo_refno') !== quo($last + 2, 'quo_refno'));

echo "Item group\n";
$db->exec("INSERT INTO tbl_item_group (item_group_code, item_group_name, status) VALUES ('TEST', 'TEST', 1)");
$g = $db->lastInsertId();
$db->exec("INSERT INTO tbl_item_group_details (item_group_id, item_id, item_qty, item_position) VALUES ($g, $a, 2, 1), ($g, $b, 1, 2)");
$db->exec("UPDATE tbl_item_details SET item_selling_price = 1 WHERE item_id = $a");
$r = $u->post('inc/cis_ajax/jquery_quotation_details.php', array('mode' => 'save', 'group_id' => $g, 'quo_set' => 3, 'supp_id' => CUSTOMER));
check('group rows: price of the branch', strpos($r, 'name="temp_selling_price[]" value="' . number_format($old, 2, '.', '') . '"') !== false);
check('group rows: quantity and GST of all sets', strpos($r, 'name="temp_qty[]" value="6"') !== false && strpos($r, 'name="temp_net_amt[]" value="' . number_format(round($old * 6, 2) + round($old * 6 * 0.18, 2), 2, '.', '') . '"') !== false);

echo "Print and list\n";
$x = make($u, array(array($a, 1, 12.5, $old)), array(array(7, 2, 1000)));
$p = $u->get("print_quotation.php?quo_id=$x");
val("UPDATE mst_hsn SET igst = 28, cgst = 14, sgst = 14 WHERE hsn_id = (SELECT item_hsn FROM tbl_item_details WHERE item_id = ?)", array($a));
$p2 = $u->get("print_quotation.php?quo_id=$x");
val("UPDATE mst_hsn SET igst = 18, cgst = 9, sgst = 9 WHERE hsn_id = (SELECT item_hsn FROM tbl_item_details WHERE item_id = ?)", array($a));
$total = number_format(quo($x, 'quo_value'), 2) . '</b>';
check('the print gives the saved total', strpos($p, $total) !== false, $total);
check('and still does when the GST rate changes later', strpos($p2, $total) !== false);
check('discount of 12.5 is printed as 12.5', strpos($p, '12.5 %') !== false);
check('terms left blank are not printed', strpos($p, '>WARRANTY<') === false);
check('Kerala cannot print a Head Office quotation', strpos($kl->get("print_quotation.php?quo_id=$x"), 'GRAND TOTAL') === false);
check('Head Office can print a Kerala one', strpos($u->get("print_quotation.php?quo_id=" . val("SELECT MAX(quo_id) FROM tbl_quotation WHERE bie_branch_id = 2")), 'GRAND TOTAL') !== false);
$list = function ($set) use ($u) {
	return json_decode($u->post('inc/datatable/ajaxQuotationlist.php', $set + array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'quo_id')), 'search' => array('value' => ''))), true);
};
$l = $list(array('start' => 10));
check('list: row numbers go on over the pages', $l['aaData'][0]['sno'] == 11, $l['aaData'][0]['sno']);
$l = $list(array('searchByCode' => '20-11-2026'));
check('list: search by the date as shown', $l['iTotalDisplayRecords'] == 1, $l['iTotalDisplayRecords']);
$l = $list(array('searchByYear' => $finyr, 'length' => 100));
$refs = array();
foreach ($l['aaData'] as $row) {
	$refs[] = $row['quo_refno'];
}
check('list: a requote of last year is in the year it was made', count(preg_grep('/\/2526$/', $refs)) > 0);
$l = $list(array('searchByBranch' => 2));
check('list: no edit link on the quotation of another branch', strpos($l['aaData'][0]['action'], 'href="quotation.php') === false);

finish();
