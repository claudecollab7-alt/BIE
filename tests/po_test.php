<?php
// PO Prepare (po_prepare.php), Generate PO (po_prepare_print.php), Purchase Order form (direct_purchase_order.php)
require 'lib.php';

define('TODAY', date('Y-m-d'));

// a submitted store indent: item => qty
function makeIndent($branch, $lines)
{
	global $db;
	$db->exec("INSERT INTO tbl_store_indent (si_slno, si_finyr, si_refno, si_date, branch_id, send_purchase_status, si_status) VALUES (9999, '2627', 'SI/TEST/" . uniqid() . "', CURDATE(), $branch, 1, 1)");
	$si = $db->lastInsertId();
	foreach ($lines as $item => $qty) {
		$db->exec("INSERT INTO tbl_store_indent_details (si_id, item_id, si_qty) VALUES ($si, $item, $qty)");
	}
	return $si;
}

// the PO Prepare form filled in: rows of array(item, supplier, qty)
function prep($f, $rows)
{
	$f['supp_supp_id'] = $f['new_item_id'] = $f['pi_new_qty'] = array();
	foreach ($rows as $r) {
		$f['new_item_id'][] = $r[0];
		$f['supp_supp_id'][] = $r[1];
		$f['pi_new_qty'][] = $r[2];
	}
	return $f;
}

function prepId($si)
{
	return (int)val("SELECT MAX(po_prepare_id) FROM tbl_po_prepare WHERE si_id = ?", array($si));
}

function prepQty($id, $item)
{
	return (float)val("SELECT SUM(si_qty) FROM tbl_po_prepare_dets WHERE po_prepare_id = ? AND item_id = ?", array($id, $item));
}

// indent saved, sent to admin: the prepare id
function sent($b, $branch, $lines, $rows)
{
	$si = makeIndent($branch, $lines);
	$b->post('po_prepare.php', prep($b->form("po_prepare.php?si_id=$si"), $rows) + array('SAVE' => 'Save'));
	$id = prepId($si);
	$b->post('po_prepare.php', prep($b->form("po_prepare.php?po_prepare_id=$id"), $rows) + array('send_to_admin' => '1'));
	return $id;
}

function generate($b, $id, $extra = array())
{
	return $b->post('po_prepare_print.php', $b->form("po_prepare_print.php?po_prepare_id=$id") + array('GEN_PO' => 'GENERATE PO', 'po_prepare_id' => $id) + $extra);
}

function poCount($id)
{
	return (int)val("SELECT COUNT(*) FROM tbl_purchase_order WHERE po_prepare_id = ?", array($id));
}

function po($id, $col)
{
	return val("SELECT $col FROM tbl_purchase_order WHERE po_id = ?", array($id));
}

function lines($po)
{
	return (int)val("SELECT COUNT(*) FROM tbl_purchase_order_details WHERE po_id = ?", array($po));
}

// a line as the + button adds it
function addLine($f, $item, $qty, $cost = null)
{
	$cost = $cost === null ? val("SELECT ho_item_cost_price FROM tbl_item_stock WHERE item_id = ? ORDER BY stock_id LIMIT 1", array($item)) : $cost;
	$vat = (float)val("SELECT h.igst FROM tbl_item_details i JOIN mst_hsn h ON h.hsn_id = i.item_hsn WHERE i.item_id = ?", array($item));
	$a = $cost * $qty;
	$t = $a * $vat / 200;
	foreach (array('item_id' => $item, 'qty' => $qty, 'unit' => 'NOS', 'item_price' => $cost, 'discount_per' => 0, 'discount_val' => 0, 'cost_price' => $cost, 'po_price' => round($a, 2), 'vat' => $vat,
		'vat_val' => round($t, 2), 'cgst' => $vat / 2, 'cgst_val' => round($t, 2), 'sgst' => $vat / 2, 'sgst_val' => round($t, 2), 'net_amt' => round($a + 2 * $t, 2)) as $k => $v) {
		$f['temp_' . $k][] = $v;
	}
	return array_merge($f, array('supp_id' => SUPP, 'po_date' => TODAY));
}

function lastPo()
{
	return (int)val("SELECT MAX(po_id) FROM tbl_purchase_order");
}

$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN mst_uom u ON u.uom_id = i.item_uom AND u.uom_code = 'NOS' JOIN tbl_item_stock s ON s.item_id = i.item_id
	JOIN mst_hsn h ON h.hsn_id = i.item_hsn AND h.igst = 18 AND h.hsn_status = 1
	WHERE i.item_status = 1 AND i.item_type NOT IN (1, 7) AND s.ho_item_cost_price > 0 AND s.kl_item_cost_price > 0 GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b, $c) = $items;
$sup = $db->query("SELECT supp_id FROM mst_supplier_new WHERE supp_status = 1 AND supp_type = 'S' AND supp_approve_status = 1 AND company_branch_id = 1 ORDER BY supp_id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
define('SUPP', (int)$sup[0]);
define('SUPP2', (int)$sup[1]);
$cost = (float)val("SELECT ho_item_cost_price FROM tbl_item_stock WHERE item_id = ?", array($a));

$u = new Browser('purchase');
$u2 = new Browser('stores');
$admin = new Browser('admin@bie.com');
$kl = new Browser('kerala@bie.com');

echo "PO Prepare\n";
$si = makeIndent(1, array($a => 10, $b => 4));
$f1 = $u->form("po_prepare.php?si_id=$si");
$f2 = $u2->form("po_prepare.php?si_id=$si");
$rows = array(array($a, SUPP, 10), array($b, SUPP, 4));
$u->post('po_prepare.php', prep($f1, $rows) + array('SAVE' => 'Save'));
check('saved with both items', prepQty(prepId($si), $a) == 10 && prepQty(prepId($si), $b) == 4);
$u2->post('po_prepare.php', prep($f2, $rows) + array('SAVE' => 'Save'));
check('second user saving the same indent does not make a second one', val("SELECT COUNT(*) FROM tbl_po_prepare WHERE si_id = ?", array($si)) == 1);
$id = prepId($si);
$f1 = $u->form("po_prepare.php?po_prepare_id=$id");
$f2 = $u2->form("po_prepare.php?po_prepare_id=$id");
$u->post('po_prepare.php', prep($f1, array(array($a, SUPP, 7), array($b, SUPP, 4))) + array('UPDATE' => 'Draft'));
$r = $u2->post('po_prepare.php', prep($f2, array(array($a, SUPP, 3), array($b, SUPP, 4))) + array('UPDATE' => 'Draft'));
check('two users editing: the second save is refused', prepQty($id, $a) == 7, prepQty($id, $a));
check('two users editing: the second user is told who changed it', strpos($r, 'changed by') !== false);
$u->post('po_prepare.php', prep($u->form("po_prepare.php?po_prepare_id=$id"), array(array($a, SUPP, 11))) + array('UPDATE' => 'Draft'));
check('more than the indent refused', prepQty($id, $a) == 7);
$u->post('po_prepare.php', prep($u->form("po_prepare.php?po_prepare_id=$id"), array(array($a, SUPP, -2))) + array('UPDATE' => 'Draft'));
check('minus qty refused', prepQty($id, $a) == 7, prepQty($id, $a));
$u->post('po_prepare.php', prep($u->form("po_prepare.php?po_prepare_id=$id"), array(array($c, SUPP, 0))) + array('UPDATE' => 'Draft'));
check('an item not on the indent refused', val("SELECT COUNT(*) FROM tbl_po_prepare_dets WHERE po_prepare_id = ? AND item_id = ?", array($id, $c)) == 0);
$u->post('po_prepare.php', prep($u->form("po_prepare.php?po_prepare_id=$id"), array(array($a, '', 7), array($b, SUPP, 4))) + array('send_to_admin' => '1'));
check('send to admin without a supplier refused', val("SELECT send_to_admin_status FROM tbl_po_prepare WHERE po_prepare_id = ?", array($id)) == 0);
$kl->post('po_prepare.php', prep($kl->form("po_prepare.php?po_prepare_id=$id"), array(array($a, SUPP, 1))) + array('UPDATE' => 'Draft', 'txtHid' => $id, 'si_id' => $si));
check('a Kerala user cannot change a Head Office prepare', prepQty($id, $a) == 7, prepQty($id, $a));

echo "Generate PO\n";
$id = sent($u, 1, array($a => 10, $b => 4), array(array($a, SUPP, 0), array($b, SUPP, 4), array($a, SUPP2, 10)));
generate($u, $id);
check('one PO for each supplier, also when a line of it has no qty', poCount($id) == 2, poCount($id));
check('no zero qty line on the PO', val("SELECT COUNT(*) FROM tbl_purchase_order_details d JOIN tbl_purchase_order p ON p.po_id = d.po_id WHERE p.po_prepare_id = ? AND d.po_qty = 0", array($id)) == 0);
check('PO total = lines with GST', abs(val("SELECT SUM(po_value) FROM tbl_purchase_order WHERE po_prepare_id = ? AND supp_id = ?", array($id, SUPP2)) - round($cost * 10 * 1.18, 2)) < 0.02);
check('PO shows who made it', val("SELECT MIN(modify_by) FROM tbl_purchase_order WHERE po_prepare_id = ?", array($id)) == 5);
$n = poCount($id);
generate($u, $id);
check('generate again makes no second PO', poCount($id) == $n);
$id = sent($u, 1, array($a => 10), array(array($a, SUPP, 10)));
$f = $u->form("po_prepare_print.php?po_prepare_id=$id") + array('GEN_PO' => 'GENERATE PO', 'po_prepare_id' => $id);
$g = $u2->form("po_prepare_print.php?po_prepare_id=$id") + array('GEN_PO' => 'GENERATE PO', 'po_prepare_id' => $id);
Browser::together(array($u->handle('po_prepare_print.php', $f), $u2->handle('po_prepare_print.php', $g)));
check('two users generating together make one PO', poCount($id) == 1, poCount($id));
$po = (int)val("SELECT po_id FROM tbl_purchase_order WHERE po_prepare_id = ?", array($id));
$id = sent($u, 1, array($a => 10), array(array($a, SUPP, 10)));
$u->get("po_prepare_print.php?GEN_PO=1&po_prepare_id=$id");
check('a link cannot generate a PO', poCount($id) == 0);
$si = makeIndent(1, array($a => 5));
$u->post('po_prepare.php', prep($u->form("po_prepare.php?si_id=$si"), array(array($a, SUPP, 5))) + array('SAVE' => 'Save'));
generate($u, prepId($si));
check('a draft prepare makes no PO', poCount(prepId($si)) == 0);

echo "Item ordered in two parts\n";
$id = sent($u, 1, array($a => 10), array(array($a, SUPP, 4)));
generate($u, $id);
$po1 = (int)val("SELECT po_id FROM tbl_purchase_order WHERE po_prepare_id = ?", array($id));
$u->post("direct_purchase_order.php?po_id=$po1", $u->form("direct_purchase_order.php?po_id=$po1") + array('UPDATE' => 'UPDATE'));	// the PO is opened and saved
$f = $u->form("po_prepare.php?po_prepare_id=$id");
$f['supp_supp_id'][] = SUPP;
$f['new_item_id'][] = $a;
$f['pi_new_qty'][] = 6;
$u->post('po_prepare.php', $f + array('send_to_admin' => '1'));
check('the rest can be prepared, the ordered part is not added again', prepQty($id, $a) == 10, prepQty($id, $a));
generate($u, $id);
check('second PO has the rest only', poCount($id) == 2 && val("SELECT SUM(d.po_qty) FROM tbl_purchase_order_details d JOIN tbl_purchase_order p ON p.po_id = d.po_id WHERE p.po_prepare_id = ?", array($id)) == 10);

echo "Purchase Order form\n";
$f = $u->form("direct_purchase_order.php?po_id=$po");
$u->post("direct_purchase_order.php?po_id=$po", $f + array('UPDATE' => 'UPDATE'));
check('update keeps the lines', lines($po) == 1 && po($po, 'po_status') == 0);
check('update keeps the PO total', abs(po($po, 'po_value') - round($cost * 10 * 1.18, 2)) < 0.02, po($po, 'po_value'));
check('GST amount of the line is the full GST', abs(val("SELECT tax_value FROM tbl_purchase_order_details WHERE po_id = ?", array($po)) - round($cost * 1.8, 2)) < 0.02);
$f1 = $u->form("direct_purchase_order.php?po_id=$po");
$f2 = $u2->form("direct_purchase_order.php?po_id=$po");
$u->post("direct_purchase_order.php?po_id=$po", array_merge($f1, array('po_remarks' => 'first')) + array('UPDATE' => 'UPDATE'));
$r = $u2->post("direct_purchase_order.php?po_id=$po", array_merge($f2, array('po_remarks' => 'second')) + array('UPDATE' => 'UPDATE'));
check('two users editing: the second save is refused', po($po, 'po_remarks') == 'first', po($po, 'po_remarks'));
check('two users editing: the second user is told who changed it', strpos($r, 'changed by') !== false);
$f = $u->form("direct_purchase_order.php?po_id=$po");
$f['temp_cost_price'][0] = 1;
$f['temp_po_price'][0] = $f['temp_net_amt'][0] = 10;
$u->post("direct_purchase_order.php?po_id=$po", $f + array('UPDATE' => 'UPDATE'));
check('a price changed on the page is refused', abs(po($po, 'po_value') - round($cost * 10 * 1.18, 2)) < 0.02, po($po, 'po_value'));
$f = $u->form("direct_purchase_order.php?po_id=$po");
$f['temp_net_amt'][0] = 5;
$u->post("direct_purchase_order.php?po_id=$po", $f + array('UPDATE' => 'UPDATE'));
check('the total is worked out on the server', abs(po($po, 'po_value') - round($cost * 10 * 1.18, 2)) < 0.02, po($po, 'po_value'));
foreach (array('minus qty' => array('temp_qty', array(-5)), 'zero qty' => array('temp_qty', array(0)), 'no supplier' => array('supp_id', ''), 'future date' => array('po_date', date('Y-m-d', strtotime('+3 days'))), 'blank date' => array('po_date', '')) as $k => $v) {
	$f = $u->form("direct_purchase_order.php?po_id=$po");
	$f[$v[0]] = $v[1];
	$u->post("direct_purchase_order.php?po_id=$po", $f + array('UPDATE' => 'UPDATE'));
	check("$k refused", po($po, 'supp_id') == SUPP && po($po, 'po_date') == TODAY && val("SELECT SUM(po_qty) FROM tbl_purchase_order_details WHERE po_id = ?", array($po)) == 10);
	$db->exec("UPDATE tbl_purchase_order SET supp_id = " . SUPP . ", po_date = CURDATE() WHERE po_id = $po");
	$db->exec("UPDATE tbl_purchase_order_details SET po_qty = 10 WHERE po_id = $po");
}
$f = $u->form("direct_purchase_order.php?po_id=$po");
foreach (array_keys($f) as $k) {
	if (strpos($k, 'temp_') === 0) {
		unset($f[$k]);
	}
}
$u->post("direct_purchase_order.php?po_id=$po", $f + array('UPDATE' => 'UPDATE'));
check('a PO without items is refused', lines($po) == 1);

echo "Approval and edit lock\n";
if (lines($po) == 0) {
	$db->exec("INSERT INTO tbl_purchase_order_details (po_id, item_id, po_qty, po_unit, cost_price) VALUES ($po, $a, 10, 'NOS', $cost)");
}
$old = $u->form("direct_purchase_order.php?po_id=$po");
$u->post("direct_purchase_order.php?po_id=$po", $old + array('FINALIZE' => '1'));
check('sent for approval', po($po, 'po_status') == 3);
$u->post("direct_purchase_order.php?po_id=$po", array_merge($old, $u->form('direct_purchase_order.php?po_id='), array('txtHid' => $po, 'po_remarks' => 'late')) + array('UPDATE' => 'UPDATE'));
check('a PO waiting for approval cannot be changed', po($po, 'po_status') == 3 && po($po, 'po_remarks') != 'late', po($po, 'po_status'));
$db->exec("UPDATE tbl_purchase_order SET po_status = 5, po_approve_status = 1 WHERE po_id = $po");
$tok = $u->form('direct_purchase_order.php?po_id=');
$u->post("direct_purchase_order.php?po_id=$po", array_merge($old, array('txtHid' => $po, 'csrf_token' => $tok['csrf_token'], 'form_token' => $tok['form_token'], 'po_remarks' => 'late')) + array('UPDATE' => 'UPDATE'));
check('an approved PO cannot be changed', po($po, 'po_status') == 5 && po($po, 'po_approve_status') == 1, po($po, 'po_status'));
$r = $u->get("direct_purchase_order.php?po_id=$po");
check('an approved PO does not open for editing', strpos($r, 'name="UPDATE"') === false);

echo "New Purchase Order\n";
$yr = val("SELECT finyr FROM mst_finyear WHERE finyr_active = 1");
$max = (int)val("SELECT MAX(po_slno) FROM tbl_purchase_order WHERE po_finyr = ?", array($yr));
$before = lastPo();
$u->post('direct_purchase_order.php', addLine($u->form('direct_purchase_order.php'), $a, 3) + array('Draft' => 'Draft'));
$po = lastPo();
check('saved as draft', $po > $before && lines($po) == 1 && po($po, 'po_status') == 0);
check('gets the next number of the year', po($po, 'po_slno') == $max + 1, po($po, 'po_slno') . ' after ' . $max);
$x = addLine($u->form('direct_purchase_order.php'), $a, 3) + array('Draft' => 'Draft');
$y = addLine($u2->form('direct_purchase_order.php'), $a, 3) + array('Draft' => 'Draft');
Browser::together(array($u->handle('direct_purchase_order.php', $x), $u2->handle('direct_purchase_order.php', $y)));
check('two saved together get two numbers', (int)val("SELECT COUNT(DISTINCT po_refno) FROM tbl_purchase_order WHERE po_id > $po") == 2);
$n = lastPo();
$x = addLine($u->form('direct_purchase_order.php'), $a, 3) + array('Draft' => 'Draft');
Browser::together(array($u->handle('direct_purchase_order.php', $x), $u->handle('direct_purchase_order.php', $x)));
check('Save clicked twice makes one PO', lastPo() == $n + 1, lastPo() - $n);
$n = lastPo();
$x = addLine($u->form('direct_purchase_order.php'), $a, 3);
$r = $u->post('direct_purchase_order.php', array_merge($x, array('temp_item_id' => array(99999999))) + array('Draft' => 'Draft'));
check('an unknown item is refused, and not called saved', lastPo() == $n && strpos($r, 'succesfully') === false);

echo "Lists\n";
$list = function ($x, $page, $len) {
	return json_decode($x->post($page, array('draw' => 1, 'start' => 0, 'length' => $len, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'po_id')), 'search' => array('value' => ''))));
};
$j = $list($u, 'inc/datatable/ajaxPoList.php', 5000);
check('PO list counts every PO it shows, drafts too', $j && $j->iTotalDisplayRecords == count($j->aaData), $j ? $j->iTotalDisplayRecords . ' of ' . count($j->aaData) : 'no answer');

echo "Item list of the PO form\n";
$sup = (int)val("SELECT current_supp_id FROM tbl_item_details WHERE current_supp_id > 0 GROUP BY 1 ORDER BY COUNT(*) DESC LIMIT 1");
$want = (int)val("SELECT COUNT(*) FROM tbl_item_details WHERE FIND_IN_SET(?, supp_id) OR FIND_IN_SET(?, current_supp_id)", array($sup, $sup));
$r = $u->post('inc/cis_ajax/jquery_select_po_item.php', array('supp_id' => $sup, 'mode' => 'supp_item'));
check('lists all items of the supplier and only those', $want > 0 && substr_count($r, '~<b>') == $want, substr_count($r, '~<b>') . ' of ' . $want);

finish();
