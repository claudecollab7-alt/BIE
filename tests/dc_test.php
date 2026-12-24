<?php
// The delivery challan (dc_add.php): new, edit, stock and sales order limits, packing, approval, print, package list and list
require 'lib.php';

define('TODAY', date('Y-m-d'));

function lastId()
{
	return (int)val("SELECT MAX(dc_id) FROM tbl_dc");
}

function dc($id, $f)
{
	return val("SELECT $f FROM tbl_dc WHERE dc_id = ?", array($id));
}

function line($id, $item, $f)
{
	return val("SELECT $f FROM tbl_dc_details WHERE dc_id = ? AND dc_item_id = ?", array($id, $item));
}

// an approved sales order: rows of array(item, qty)
function so($branch, $rows, $set = array())
{
	global $db;
	static $n = 0;
	$n++;
	$s = $set + array('so_refno' => 'SO/T' . getmypid() . '-' . $n, 'so_ref' => 'CUST-PO-77', 'so_finyr' => '2627', 'so_date' => date('Y-m-d', strtotime('-5 days')), 'bie_branch_id' => $branch, 'supp_id' => CUSTOMER, 'so_status' => 5, 'so_approve_status' => 1);
	$db->prepare("INSERT INTO tbl_sales_order (" . implode(', ', array_keys($s)) . ") VALUES (" . implode(', ', array_fill(0, count($s), '?')) . ")")->execute(array_values($s));
	$id = $db->lastInsertId();
	foreach ($rows as $r) {
		$db->exec("INSERT INTO tbl_sales_order_details (so_id, item_id, so_qty, so_unit) VALUES ($id, $r[0], $r[1], 'NOS')");
	}
	return $id;
}

// the form filled in: item => qty, or array(qty, box type, box count, box numbers, qty in each box)
function filled($f, $rows, $set = array())
{
	foreach ($f['dc_item_id'] as $x => $item) {
		$r = isset($rows[$item]) ? (array)$rows[$item] : array(0);
		$f['dc_dispatch_qty'][$x] = $r[0];
		$f['box_id'][$x] = isset($r[1]) ? $r[1] : 0;
		$f['no_of_box'][$x] = isset($r[2]) ? $r[2] : '';
		$f['pack_box_no_csv'][$x] = isset($r[3]) ? $r[3] : '';
		$f['pack_item_qty_csv'][$x] = isset($r[4]) ? $r[4] : '';
		$f['pack_total_qty'][$x] = isset($r[4]) ? array_sum(explode(',', $r[4])) : '';
		$f['pack_box_id'][$x] = $f['box_id'][$x];
		$f['pack_dispatch_qty'][$x] = $r[0];
	}
	return $set + $f;
}

// a new DC: its id, 0 when refused
function make($u, $so, $rows, $set = array())
{
	$max = lastId();
	$f = $u->form("dc_add.php?so_id=$so");
	if (empty($f['dc_item_id'])) {
		$u->last = 'no form';
		return 0;
	}
	$u->last = $u->post('dc_add.php', filled($f, $rows, $set) + array('SAVE' => '1'));
	return lastId() > $max ? lastId() : 0;
}

function edit($u, $id, $rows, $set = array(), $button = 'UPDATE')
{
	$f = $u->form("dc_add.php?dc_id=$id");
	return $u->last = empty($f['dc_item_id']) ? 'no form' : $u->post('dc_add.php', filled($f, $rows, $set) + array($button => '1'));
}

function decide($id, $as = 1)
{
	val("UPDATE tbl_dc SET dc_verify_status = 1, dc_approve_status = ? WHERE dc_id = ?", array($as, $id));
}

function stock($item, $qty)
{
	val("UPDATE tbl_item_stock SET ho_stock = ?, kl_stock = ? WHERE item_id = ?", array($qty, $qty, $item));
}

define('CUSTOMER', (int)val("SELECT supp_id FROM mst_customer_branch WHERE branch_status = 1 ORDER BY branch_id DESC LIMIT 1"));
$cus_branch = $db->query("SELECT * FROM mst_customer_branch WHERE supp_id = " . CUSTOMER . " AND branch_status = 1 ORDER BY branch_id DESC LIMIT 1")->fetch(PDO::FETCH_OBJ);
$pick = "SELECT i.item_id FROM tbl_item_details i JOIN tbl_item_stock s ON s.item_id = i.item_id WHERE i.item_status = 1 AND i.item_type %s
	AND NOT EXISTS (SELECT 1 FROM tbl_dc_details d JOIN tbl_dc c ON c.dc_id = d.dc_id WHERE d.dc_item_id = i.item_id AND c.dc_inv_status = 0) GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id DESC LIMIT 3";
list($a, $b, $c) = $db->query(sprintf($pick, '= 2'))->fetchAll(PDO::FETCH_COLUMN);
$labour = $db->query(sprintf($pick, '= 8'))->fetchColumn();
stock($a, 10);
stock($b, 10);
stock($c, 0);

$u = new Browser('admin@bie.com');
$kl = new Browser('kerala@bie.com');
$finyr = val("SELECT finyr FROM mst_finyear WHERE finyr_active = 1");

echo "New DC\n";
$s1 = so(1, array(array($a, 6), array($b, 4)));
$no = 1 + (int)val("SELECT MAX(dc_slno) FROM tbl_dc WHERE branch_id = 1 AND dc_finyr = ?", array($finyr));
$d1 = make($u, $s1, array($a => 4, $b => 1.5), array('pur_no' => 9999, 'dc_slno' => 9999, 'supp_id' => 1, 'dc_date' => TODAY));
check('it is saved', $d1 > 0, strip_tags(substr((string)$u->last, 0, 300)));
check('the next number is given by the server', dc($d1, 'dc_slno') == $no && dc($d1, 'dc_refno') == sprintf('DC/%04d/BIE/HO/%s', $no, $finyr), dc($d1, 'dc_refno'));
check('the customer is the one of the sales order', dc($d1, 'supp_id') == CUSTOMER);
check('qty, part qty and balance are right', line($d1, $a, 'dc_dispatch_qty') == 4 && line($d1, $a, 'bal_qty') == 2 && line($d1, $b, 'dc_dispatch_qty') == 1.5 && line($d1, $b, 'bal_qty') == 2.5);
check('the sales order qty is taken from the sales order', line($d1, $a, 'dc_qty') == 6);
check('the stock is not touched before the invoice', val("SELECT ho_stock FROM tbl_item_stock WHERE item_id = ?", array($a)) == 10);
check('who made it is kept', dc($d1, 'created_by') == 1 && dc($d1, 'created_dtm') >= TODAY);
check('a second draft for the same sales order is refused', make($u, $s1, array($a => 1)) == 0);

echo "Limits\n";
$s2 = so(1, array(array($a, 8), array($c, 3)));
check('more than the sales order is refused', make($u, $s2, array($a => 9)) == 0);
check('stock on another DC is not free (10 - 4 = 6)', make($u, $s2, array($a => 7)) == 0);
check('and the message says so', strpos($u->last, 'free stock 6') !== false);
check('an item without stock is refused', make($u, $s2, array($c => 1)) == 0);
check('a DC with nothing in it is refused', make($u, $s2, array()) == 0);
check('a minus qty is refused', make($u, $s2, array($a => -1)) == 0);
check('text as qty is refused', make($u, $s2, array($a => '2x')) == 0);
check('a date before the sales order is refused', make($u, $s2, array($a => 1), array('dc_date' => date('Y-m-d', strtotime('-20 days')))) == 0);
check('a date after today is refused', make($u, $s2, array($a => 1), array('dc_date' => date('Y-m-d', strtotime('+3 days')))) == 0);
$f = filled($u->form("dc_add.php?so_id=$s2"), array($a => 1));
$f['dc_item_id'][0] = $b;
$max = lastId();
$u->post('dc_add.php', $f + array('SAVE' => '1'));
check('an item that is not on the sales order is refused', lastId() == $max);
check('6 of the 8 can go', ($d2 = make($u, $s2, array($a => 6))) > 0);
if ($labour) {
	$s = so(1, array(array($labour, 2)));
	check('labour needs no stock', make($u, $s, array($labour => 2)) > 0);
}

echo "Which sales orders\n";
$good = "dc_add.php?so_id=" . so(1, array(array($b, 1)));
$f = $u->form($good);
$try = function ($u, $so) use ($f, $b, $good) {	// posted straight, without the page
	$max = lastId();
	$u->post('dc_add.php', filled($u->again($good, $f), array($b => 1), array('so_id' => $so, 'dc_date' => TODAY)) + array('SAVE' => '1'));
	return lastId() == $max;
};
check('a sales order not approved is refused', $try($u, so(1, array(array($b, 1)), array('so_status' => 1, 'so_approve_status' => 0))));
check('a cancelled one is refused', $try($u, so(1, array(array($b, 1)), array('so_cancel_status' => 1))));
check('one of another branch is refused', $try($u, so(2, array(array($b, 1)))));
check('one that does not exist is refused', $try($u, 99999999));
$k = make($kl, so(2, array(array($b, 1))), array($b => 1));
check('Kerala makes the DC of its own sales order', $k > 0 && strpos(dc($k, 'dc_refno'), '/KL/') !== false, dc($k, 'dc_refno'));

echo "Edit\n";
val("UPDATE tbl_dc SET dc_date = ? WHERE dc_id = ?", array(date('Y-m-d', strtotime('-2 days')), $d1));
$ref = dc($d1, 'dc_refno');
edit($u, $d1, array($a => 3, $b => 2));
check('the qty is changed', line($d1, $a, 'dc_dispatch_qty') == 3 && line($d1, $b, 'dc_dispatch_qty') == 2);
check('number and date stay', dc($d1, 'dc_refno') == $ref && dc($d1, 'dc_date') == date('Y-m-d', strtotime('-2 days')), dc($d1, 'dc_date'));
check('one line for each item', val("SELECT COUNT(*) FROM tbl_dc_details WHERE dc_id = ?", array($d1)) == 2);
edit($u, $d1, array($a => 5, $b => 2));
check('more than the free stock is refused on an edit (10 - 6 = 4)', line($d1, $a, 'dc_dispatch_qty') == 3, line($d1, $a, 'dc_dispatch_qty'));
$two = new Browser('sales');
$f1 = filled($u->form("dc_add.php?dc_id=$d1"), array($a => 2, $b => 2));
$f2 = filled($two->form("dc_add.php?dc_id=$d1"), array($a => 1, $b => 2));
sleep(1);
$u->post('dc_add.php', $f1 + array('UPDATE' => '1'));
$r = $two->post('dc_add.php', $f2 + array('UPDATE' => '1'));
check('two users at the same time: the second save is refused', line($d1, $a, 'dc_dispatch_qty') == 2, line($d1, $a, 'dc_dispatch_qty'));
check('and is told so', stripos($r, 'changed') !== false);
$old = filled($u->form("dc_add.php?dc_id=$d1"), array($a => 1, $b => 1));
edit($u, $d1, array($a => 2, $b => 2), array(), 'FINALIZE');
check('sent for approval', dc($d1, 'dc_verify_status') == 1 && dc($d1, 'dc_approve_status') == 0);
$u->post('dc_add.php', $old + array('UPDATE' => '1'));
check('it cannot be changed while waiting', line($d1, $a, 'dc_dispatch_qty') == 2 && dc($d1, 'dc_verify_status') == 1);
check('and its form does not open', empty($u->form("dc_add.php?dc_id=$d1")['dc_item_id']));
$old = $u->again($good, $old);
decide($d1, 2);
edit($u, $d1, array($a => 4, $b => 2), array(), 'FINALIZE');
check('a rejected one can be corrected and sent again', line($d1, $a, 'dc_dispatch_qty') == 4 && dc($d1, 'dc_approve_status') == 0);
decide($d1);
$u->post('dc_add.php', $old + array('UPDATE' => '1'));
check('an approved one cannot be changed', line($d1, $a, 'dc_dispatch_qty') == 4 && dc($d1, 'dc_approve_status') == 1);
$f = filled($kl->form('dc_add.php?dc_id=' . $k), array($b => 1), array('txtHid' => $d2, 'so_id' => $s2));
$kl->post('dc_add.php', $f + array('UPDATE' => '1'));
check('Kerala cannot change a Head Office DC', dc($d2, 'branch_id') == 1 && line($d2, $a, 'dc_dispatch_qty') == 6);

echo "Second DC of the sales order\n";
$f = $u->form("dc_add.php?so_id=$s1");
check('the form offers what is left, not more than the free stock', isset($f['dc_dispatch_qty']) && $f['dc_dispatch_qty'][0] == 0 && $f['dc_dispatch_qty'][1] == 2, isset($f['dc_dispatch_qty']) ? $f['dc_dispatch_qty'] : null);
stock($a, 100);
check('more than what is left is refused', make($u, $s1, array($a => 3)) == 0);
check('the rest is saved', ($d3 = make($u, $s1, array($a => 2, $b => 2))) > 0);
check('nothing is left', $d3 > 0 && line($d3, $a, 'bal_qty') == 0 && line($d3, $b, 'bal_qty') == 0);
decide($d3);
check('no DC can be made after that', empty($u->form("dc_add.php?so_id=$s1")['dc_item_id']));

echo "Packing\n";
stock($b, 100);
$s4 = so(1, array(array($a, 10), array($b, 5)), array('branch_id' => $cus_branch->branch_id));
check('packing not the same as the qty is refused', make($u, $s4, array($a => array(10, 1, 2, '1,2', '5,4'))) == 0);
check('box numbers not the same as the box count are refused', make($u, $s4, array($a => array(10, 1, 3, '1,2', '5,5'))) == 0);
$d4 = make($u, $s4, array($a => array(10, 1, 2, '1,2', '6,4'), $b => array(5, 1, 1, '2', '5')));
check('packing is saved', $d4 > 0 && val("SELECT total_qty FROM tbl_package_box_details WHERE dc_id = ? AND item_id = ?", array($d4, $a)) == 10);
check('a box shared by two items counts once', dc($d4, 'corrugated_box') == 2, dc($d4, 'corrugated_box'));
$p = $u->get("package_list.php?dc_id=$d4");
check('the package list has one sheet for each box', substr_count($p, 'CUSTOMER NAME') == 2, substr_count($p, 'CUSTOMER NAME'));
edit($u, $d4, array($a => array(10, 5, 1, '1', '10')));
check('an edit replaces the packing', val("SELECT COUNT(*) FROM tbl_package_box_details WHERE dc_id = ?", array($d4)) == 1);
check('the package list knows every type of box', strpos($u->get("package_list.php?dc_id=$d4"), 'Wooden Crate') !== false);

echo "At the same moment\n";
$s5 = so(1, array(array($a, 1)));
$s6 = so(1, array(array($a, 1)));
$u2 = new Browser('admin@bie.com');
$f5 = filled($u->form("dc_add.php?so_id=$s5"), array($a => 1)) + array('SAVE' => '1');
$f6 = filled($u2->form("dc_add.php?so_id=$s6"), array($a => 1)) + array('SAVE' => '1');
Browser::together(array($u->handle('dc_add.php', $f5), $u2->handle('dc_add.php', $f6)));
check('two DCs get two numbers', val("SELECT COUNT(DISTINCT dc_slno) FROM tbl_dc WHERE so_id IN ($s5, $s6)") == 2);
$s7 = so(1, array(array($a, 2)));
$f5 = filled($u->form("dc_add.php?so_id=$s7"), array($a => 1)) + array('SAVE' => '1');
$f6 = filled($u2->form("dc_add.php?so_id=$s7"), array($a => 1)) + array('SAVE' => '1');
Browser::together(array($u->handle('dc_add.php', $f5), $u2->handle('dc_add.php', $f6)));
check('the same sales order twice: only one DC', val("SELECT COUNT(*) FROM tbl_dc WHERE so_id = ?", array($s7)) == 1, val("SELECT COUNT(*) FROM tbl_dc WHERE so_id = ?", array($s7)));
check('no number is used twice', val("SELECT COUNT(*) FROM (SELECT dc_refno FROM tbl_dc WHERE dc_status = 1 GROUP BY dc_refno HAVING COUNT(*) > 1) x") == 0);

echo "Print, list and Daily Check\n";
val("UPDATE tbl_dc SET dc_verify_status = 1, dc_approve_status = 1, dc_approve_by = 4, dc_approve_date_time = NOW() WHERE dc_id = ?", array($d4));
$p = $u->get("dc_print.php?dc_id=$d4");
$text = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($p)));
check('it prints the customer order number', strpos($text, 'CUST-PO-77') !== false);
check('and the date of the sales order', strpos($text, 'ORDER DATE : ' . date('d-m-Y', strtotime('-5 days'))) !== false);
$name = preg_replace('/\s+/', ' ', trim(html_entity_decode((string)val("SELECT supp_name FROM mst_supplier_new WHERE supp_id = ?", array(CUSTOMER)))));
check('billed to the customer, also when it goes to its branch', strpos($text, '(Billed to) ' . $name) !== false || strpos($text, '(Billed to)' . $name) !== false, substr($text, strpos($text, 'Billed to') - 5, 120));
check('with the address of the branch', strpos($text, 'Shipped to : ' . trim($cus_branch->branch_name)) !== false);
check('approved by the user who approved it', preg_match('/Approved by : ' . preg_quote(val("SELECT usr_name FROM tbl_user WHERE usr_id = 4"), '/') . '/', $text) == 1, substr($text, (int)strpos($text, 'Approved by'), 60));
check('Kerala cannot print it', strpos($kl->get("dc_print.php?dc_id=$d4"), 'CUST-PO-77') === false);
check('nor see its package list', strpos($kl->get("package_list.php?dc_id=$d4"), 'CUSTOMER NAME') === false);
$list = function ($who, $set) {
	return json_decode($who->post('inc/datatable/ajaxDclist.php', $set + array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'dc_slno')), 'search' => array('value' => ''))), true);
};
$l = $list($u, array('start' => 10));
check('list: row numbers go on over the pages', $l['aaData'][0]['sno'] == 11, $l['aaData'][0]['sno']);
val("UPDATE tbl_dc SET dc_date = '2026-08-15' WHERE dc_id = ?", array($d4));
$n = val("SELECT COUNT(*) FROM tbl_dc WHERE dc_date = '2026-08-15' AND dc_status > 0");
$l = $list($u, array('searchByCode' => '15-08-2026'));
check('list: search by the date as shown', $l['iTotalDisplayRecords'] == $n, $l['iTotalDisplayRecords']);
$l = $list($u, array('searchByCode' => dc($d4, 'dc_refno')));
check('list: search by the DC number as shown', $l['iTotalDisplayRecords'] == 1 && strpos($l['aaData'][0]['supp_name'], $cus_branch->branch_name) !== false, $l['iTotalDisplayRecords']);
val("UPDATE tbl_dc SET dc_approve_status = 2, dc_remarks = 'wrong box' WHERE dc_id = ?", array($d4));
$l = $list($u, array('searchByCode' => dc($d4, 'dc_refno')));
check('list: the reason of a rejection shows once', substr_count($l['aaData'][0]['dc_status'], 'wrong box') == 1, $l['aaData'][0]['dc_status']);
$l = $list($u, array('searchByBranch' => 2));
check('list: no edit link on the DC of another branch', strpos($l['aaData'][0]['action'], 'href="dc_add.php') === false);
check('Daily Check shows a DC that is not invoiced', strpos($u->get('daily_check.php'), dc($d4, 'dc_refno')) !== false);

finish();
