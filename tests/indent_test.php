<?php
// Store Indent form, list, print and delete (store_indent_add.php)
require 'lib.php';

define('TODAY', date('Y-m-d'));

// the form as filled in the browser: rows of array(item, qty, unit)
function lines($f, $rows)
{
	foreach (array('temp_item_id', 'temp_si_qty', 'temp_si_unit', 'temp_item_uom', 'item_moq', 'curr_stock', 'item_desciption') as $n) {
		$f[$n] = array();
	}
	foreach ($rows as $r) {
		$uom = val("SELECT item_uom FROM tbl_item_details WHERE item_id = ?", array($r[0]));
		$f['temp_item_id'][] = $r[0];
		$f['temp_si_qty'][] = $r[1];
		$f['temp_si_unit'][] = isset($r[2]) ? $r[2] : $uom;
		$f['temp_item_uom'][] = $uom;
		$f['item_moq'][] = 0;
		$f['curr_stock'][] = 777;
		$f['item_desciption'][] = 'x';
	}
	return $f;
}

function lastId()
{
	return (int)val("SELECT MAX(si_id) FROM tbl_store_indent");
}

function si($id, $f)
{
	return val("SELECT $f FROM tbl_store_indent WHERE si_id = ?", array($id));
}

function qty($id, $item)
{
	return (float)val("SELECT SUM(si_qty) FROM tbl_store_indent_details WHERE si_id = ? AND item_id = ?", array($id, $item));
}

// a draft made on the page; returns its id
function draft($u, $rows)
{
	$max = lastId();
	$u->post('store_indent_add.php', lines($u->form('store_indent_add.php'), $rows) + array('SAVE' => 'SAVE'));
	return lastId() > $max ? lastId() : 0;
}

$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN tbl_item_stock s ON s.item_id = i.item_id WHERE i.item_status = 1 AND i.item_uom > 0 AND s.ho_item_order_min_qty <= 1 AND s.kl_item_order_min_qty <= 1 GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b, $c) = $items;
$u = new Browser('stores');
$page = 'store_indent_add.php';

echo "New indent\n";
$id = draft($u, array(array($a, 5), array($b, 2.5)));
check('draft saved', $id > 0 && qty($id, $a) == 5 && qty($id, $b) == 2.5);
check('number and branch', si($id, 'branch_id') == 1 && si($id, 'si_refno') === 'SI/' . str_pad(si($id, 'si_slno'), 4, '0', STR_PAD_LEFT) . '/BIE/HO/' . si($id, 'si_finyr'), si($id, 'si_refno'));
check('stock is the real one, not the one posted', (float)val("SELECT curr_stock FROM tbl_store_indent_details WHERE si_id = ? AND item_id = ?", array($id, $a)) == (float)val("SELECT ho_stock FROM tbl_item_stock WHERE item_id = ?", array($a)));

$bad = function ($name, $rows, $set = array()) use ($u, $page) {
	$max = lastId();
	$r = $u->post($page, $set + lines($u->form($page), $rows) + array('SAVE' => 'SAVE'));
	check($name, lastId() == $max && strpos($r, 'alert-danger') !== false && strpos($r, 'succesfully') === false, lastId() - $max);
};
$bad('no items refused', array());
$bad('zero qty refused', array(array($a, 0)));
$bad('minus qty refused', array(array($a, -4)));
$bad('text as qty refused', array(array($a, 'abc')));
$bad('same item twice refused', array(array($a, 1), array($a, 2)));
$bad('unknown item refused', array(array(99999999, 1)));
$bad('a unit the item does not have refused', array(array($a, 1, 9999)));
$bad('future date refused', array(array($a, 1)), array('si_date' => date('Y-m-d', strtotime('+2 days'))));
$bad('blank date refused', array(array($a, 1)), array('si_date' => ''));
$moq = $db->query("SELECT i.item_id, s.ho_item_order_min_qty AS m FROM tbl_item_details i JOIN tbl_item_stock s ON s.item_id = i.item_id WHERE i.item_status = 1 AND i.item_uom > 0 AND s.ho_item_order_min_qty > 1 GROUP BY i.item_id HAVING COUNT(*) = 1 LIMIT 1")->fetch(PDO::FETCH_OBJ);
$bad('less than the MOQ refused', array(array($moq->item_id, $moq->m - 1)));
$max = lastId();
$w = array(new Browser('stores'), new Browser('stores'), new Browser('stores'));
$h = array();
foreach ($w as $x) {
	$h[] = $x->handle($page, lines($x->form($page), array(array($a, 1))) + array('SAVE' => 'SAVE'));
}
Browser::together($h);
check('three users save at the same moment: three numbers', (int)val("SELECT COUNT(DISTINCT si_slno) FROM tbl_store_indent WHERE si_id > ?", array($max)) == 3, (int)val("SELECT COUNT(DISTINCT si_slno) FROM tbl_store_indent WHERE si_id > ?", array($max)));
$f = lines($u->form($page), array(array($a, 1))) + array('SAVE' => 'SAVE');
$max = lastId();
$u->post($page, $f);
$u->post($page, $f);
check('the same form sent twice makes one indent', lastId() == $max + 1);

echo "Edit\n";
$db->exec("UPDATE tbl_store_indent SET si_date = '2026-11-02', si_remarks = 'first \"note\"' WHERE si_id = $id");
$f = $u->form("$page?si_id=$id");
check('the form shows the date and remarks of the indent', $f['si_date'] == '2026-11-02' && $f['si_remarks'] === 'first "note"', array($f['si_date'], $f['si_remarks']));
$u->post($page, lines($f, array(array($a, 6), array($c, 1))) + array('UPDATE' => 'UPDATE'));
check('update saves the lines', qty($id, $a) == 6 && qty($id, $b) == 0 && qty($id, $c) == 1);
check('update keeps the date', si($id, 'si_date') == '2026-11-02', si($id, 'si_date'));
$u2 = new Browser('stores');
$f1 = $u->form("$page?si_id=$id");
$f2 = $u2->form("$page?si_id=$id");
$u->post($page, lines($f1, array(array($a, 7))) + array('UPDATE' => 'UPDATE'));
$r = $u2->post($page, lines($f2, array(array($a, 8))) + array('UPDATE' => 'UPDATE'));
check('two users: the second save is refused with a warning', qty($id, $a) == 7 && strpos($r, 'after you opened it') !== false, qty($id, $a));
$u->post($page, lines($u->form("$page?si_id=$id"), array(array($a, -3))) + array('UPDATE' => 'UPDATE'));
check('a refused update changes nothing', qty($id, $a) == 7, qty($id, $a));
$kl = new Browser('kerala@bie.com');
$kl->post($page, array('txtHid' => $id) + lines($kl->form($page), array(array($a, 9))) + array('UPDATE' => 'UPDATE'));
check('another branch cannot change it', qty($id, $a) == 7, qty($id, $a));

echo "Send to Purchase\n";
$u->post($page, lines($u->form("$page?si_id=$id"), array(array($a, 7))) + array('FINALIZE' => 'Send to Purchase'));
check('sent', si($id, 'send_purchase_status') == 1 && si($id, 'send_purchase_by') == 6 && qty($id, $a) == 7);
$f = $u->form($page);
foreach (array('UPDATE', 'FINALIZE') as $btn) {
	$u->post($page, array('txtHid' => $id) + lines($u->form($page), array(array($a, 50))) + array($btn => '1'));
	check("a sent indent cannot be changed ($btn)", qty($id, $a) == 7, qty($id, $a));
	$db->exec("UPDATE tbl_store_indent_details SET si_qty = 7 WHERE si_id = $id");
}
check('the form of a sent indent does not open', strpos($u->get("$page?si_id=$id"), 'cannot be changed') !== false);

echo "Print\n";
check('another branch cannot open the print', strpos($kl->get("store_indent_print.php?si_id=$id"), si($id, 'si_refno')) === false);
check('Head Office staff can open a Kerala print', strpos($u->get('store_indent_print.php?si_id=' . val("SELECT MAX(si_id) FROM tbl_store_indent WHERE branch_id = 2")), '/BIE/KL/') !== false);
check('print without an indent goes to the list', strpos($u->get('store_indent_print.php'), 'Store Indent List</title>') !== false);

echo "Delete calls\n";
preg_match('/name="csrf-token" content="([^"]+)"/', $u->get('home.php'), $t);
$del = function ($table, $status, $where, $id) use ($u, $t) {
	return $u->post('inc/cis_ajax/jquery_delete_records.php', array('table' => $table, 'status' => $status, 'where' => $where, 'id' => $id, 'csrf_token' => $t[1]));
};
$del('tbl_store_indent', 'si_status', 'si_id', $id);
check('a sent indent cannot be deleted', si($id, 'si_status') == 1);
$db->exec("UPDATE tbl_store_indent SET si_status = 1 WHERE si_id = $id");
$del('tbl_user', 'usr_status', 'usr_id', 7);
check('staff cannot delete a user', val("SELECT usr_status FROM tbl_user WHERE usr_id = 7") == 1);
$db->exec("UPDATE tbl_user SET usr_status = 1 WHERE usr_id = 7");
$d2 = draft($u, array(array($a, 1)));
$del('tbl_store_indent', 'si_status', 'si_id', $d2);
check('a draft of the own branch can be deleted', si($d2, 'si_status') == 0);

echo "List\n";
$list = function ($u, $x) {
	return json_decode($u->post('inc/datatable/ajax_SiList.php', $x + array('draw' => 1, 'start' => 0, 'length' => 25, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'si_id')), 'search' => array('value' => ''))));
};
$l = $list($u, array('searchByCode' => si($d2, 'si_refno')));
check('a deleted indent is not listed', count($l->aaData) == 0, count($l->aaData));
$l = $list($u, array('searchByCode' => si($id, 'si_refno')));
check('a sent indent has no edit link', strpos($l->aaData[0]->action, 'store_indent_add') === false && strpos($l->aaData[0]->action, 'href=""') === false);
$l = $list($u, array('searchByStatus' => '1) OR (1=1'));
check('a changed filter does not reach the query', is_object($l) && $l->iTotalDisplayRecords < (int)val("SELECT COUNT(*) FROM tbl_store_indent WHERE si_status > 0"), $l ? $l->iTotalDisplayRecords : null);

finish();
