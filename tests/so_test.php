<?php
// The sales order (gen_so.php): made from a quotation, edit, accounts, approval, cancel, print and list
require 'lib.php';

define('TODAY', date('Y-m-d'));

function lastId()
{
	return (int)val("SELECT MAX(so_id) FROM tbl_sales_order");
}

function so($id, $f)
{
	return val("SELECT $f FROM tbl_sales_order WHERE so_id = ?", array($id));
}

// an approved quotation: rows of array(item, qty, price, discount %, GST %), charges of array(charge, 1 % / 2 fixed, value, taxable value)
function quo($branch, $rows, $charges = array(), $set = array())
{
	global $db;
	static $n = 0;
	$n++;
	$q = $set + array('quo_slno' => 9000 + $n, 'quo_refno' => 'Q/T' . getmypid() . '-' . $n, 'quo_finyr' => '2627', 'quo_date' => date('Y-m-d', strtotime('-9 days')), 'bie_branch_id' => $branch, 'supp_id' => CUSTOMER,
		'branch_id' => 0, 'quo_verify_status' => 1, 'quo_approve_status' => 1);
	$db->prepare("INSERT INTO tbl_quotation (" . implode(', ', array_keys($q)) . ") VALUES (" . implode(', ', array_fill(0, count($q), '?')) . ")")->execute(array_values($q));
	$id = $db->lastInsertId();
	$total = 0;
	foreach ($rows as $r) {
		$v = round($r[1] * $r[2] * (100 - $r[3]) / 100, 2);
		$t = round($v * $r[4] / 100, 2);
		$db->exec("INSERT INTO tbl_quotation_details (quo_id, item_id, quo_qty, quo_unit, selling_price, quo_discount, quo_discount_amt, vat, quo_value, tax_value, net_value) VALUES ($id, $r[0], $r[1], 'NOS', $r[2], $r[3], $v, $r[4], $v, $t, $v + $t)");
		$total += $v + $t;
	}
	foreach ($charges as $c) {
		$t = round($c[3] * 0.18, 2);
		$db->exec("INSERT INTO tbl_quo_pack_details (quo_id, quo_pack_decp, quo_pack_percent, quo_pack_text, quo_pack_taxable_val, gst_id, quo_pack_vat, quo_pack_value, quo_pack_total) VALUES ($id, $c[0], $c[1], $c[2], $c[3], 998540, 18, $t, $c[3] + $t)");
		$total += $c[3] + $t;
	}
	$db->exec("UPDATE tbl_quotation SET quo_value = " . round($total) . " WHERE quo_id = $id");
	return $id;
}

// a new sales order from the form: its id, 0 when refused
function make($u, $quo, $set = array())
{
	$max = lastId();
	$f = $u->form("gen_so.php?quo_id=$quo");
	if (empty($f['quo_id'])) {
		$u->last = 'no form';
		return 0;
	}
	$u->last = $u->post('gen_so.php', $set + array('despatch_date' => date('Y-m-d', strtotime('+3 days'))) + $f + array('SAVE' => '1'));
	return lastId() > $max ? lastId() : 0;
}

function edit($u, $id, $set = array(), $button = 'UPDATE')
{
	$f = $u->form("gen_so.php?so_id=$id");
	return $u->last = empty($f['txtHid']) ? 'no form' : $u->post('gen_so.php', $set + $f + array($button => '1'));
}

$cus_branch = $db->query("SELECT * FROM mst_customer_branch WHERE branch_status = 1 ORDER BY branch_id DESC LIMIT 1")->fetch(PDO::FETCH_OBJ);
define('CUSTOMER', (int)$cus_branch->supp_id);
$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN mst_hsn h ON h.hsn_id = i.item_hsn WHERE i.item_status = 1 AND i.item_type = 2 AND h.igst = 18 ORDER BY i.item_id DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b) = $items;
$u = new Browser('sales');
$u2 = new Browser('accounts');
$admin = new Browser('admin@bie.com');
$kl = new Browser('kerala@bie.com');
$finyr = val("SELECT finyr FROM mst_finyear WHERE finyr_active = 1");

echo "New sales order\n";
$q1 = quo(1, array(array($a, 2, 1000, 12.5, 18), array($b, 1.5, 400, 0, 18)), array(array(7, 2, 1750, 1750), array(4, 1, 3, 70.5)));
$next = 1 + (int)val("SELECT MAX(so_slno) FROM tbl_sales_order WHERE so_finyr = ?", array($finyr));
$value = val("SELECT quo_value FROM tbl_quotation WHERE quo_id = ?", array($q1));
$s1 = make($u, $q1, array('so_ref' => 'PO-4711', 'so_remarks' => 'send by lorry', 'so_no' => 777, 'sales_order_total' => 1, 'supp_id' => 1, 'temp_selling_price' => array(1, 1), 'temp_net_amt' => array(1, 1), 'temp_qty' => array(9, 9)));
check('it is saved', $s1 > 0, strip_tags(substr((string)$u->last, 0, 200)));
check('the next number of the year is given by the server', so($s1, 'so_refno') == sprintf('SO/%04d/BIE/HO/%s', $next, $finyr), so($s1, 'so_refno'));
check('value and balance are those of the quotation', so($s1, 'item_net_val') == $value && so($s1, 'bal_value') == $value, so($s1, 'item_net_val'));
check('the customer is the one of the quotation', so($s1, 'supp_id') == CUSTOMER);
check('qty, price and amount are those of the quotation', val("SELECT COUNT(*) FROM tbl_sales_order_details s JOIN tbl_quotation_details q ON q.item_id = s.item_id AND q.quo_id = ? AND q.quo_qty = s.so_qty AND q.selling_price = s.so_selling_price
	AND q.quo_discount = s.so_discount AND q.net_value = s.item_total AND q.vat = s.so_vat WHERE s.so_id = ?", array($q1, $s1)) == 2);
check('a fixed charge of 1,750 is kept as 1750', val("SELECT pack_text FROM tbl_sales_order_pack_dts WHERE so_id = ? AND pack_decp = 7", array($s1)) == 1750, val("SELECT pack_text FROM tbl_sales_order_pack_dts WHERE so_id = ? AND pack_decp = 7", array($s1)));
check('the sales order ref is saved', trim(so($s1, 'so_ref')) == 'PO-4711', so($s1, 'so_ref'));
check('the form starts with the date of today, not of the quotation', so($s1, 'so_date') == TODAY, so($s1, 'so_date'));
check('who made it is kept', so($s1, 'created_by') == 3 && so($s1, 'created_dtm') >= TODAY);
check('the quotation is marked', val("SELECT so_gen_status = 1 AND quo_so_id = $s1 FROM tbl_quotation WHERE quo_id = ?", array($q1)) == 1);
check('a second sales order from the same quotation is refused', make($u, $q1) == 0);

echo "Which quotations\n";
$good = "gen_so.php?quo_id=" . quo(1, array(array($a, 1, 100, 0, 18)));
$f = array('quo_id' => 0, 'despatch_date' => TODAY, 'so_date' => TODAY) + $u->form($good) + array('SAVE' => '1');
$try = function ($q) use ($u, $f, $good) {	// posted straight, without the page
	$max = lastId();
	$u->post('gen_so.php', array('quo_id' => $q) + $u->again($good, $f));
	return lastId() == $max;
};
$row = array(array($a, 1, 100, 0, 18));
check('one that is not approved is refused', $try(quo(1, $row, array(), array('quo_approve_status' => 0))));
check('a deleted one is refused', $try(quo(1, $row, array(), array('rec_del_status' => 1))));
check('an invoiced one is refused', $try(quo(1, $row, array(), array('inv_gen_status' => 1))));
check('one of another branch is refused', $try(quo(2, $row)));
check('one that does not exist is refused', $try(99999999));
check('a date before the quotation is refused', make($u, quo(1, $row), array('so_date' => date('Y-m-d', strtotime('-20 days')))) == 0);
check('a date after today is refused', make($u, quo(1, $row), array('so_date' => date('Y-m-d', strtotime('+2 days')))) == 0);
check('a despatch date before the sales order is refused', make($u, quo(1, $row), array('despatch_date' => date('Y-m-d', strtotime('-2 days')))) == 0);
check('no despatch date is refused', make($u, quo(1, $row), array('despatch_date' => '')) == 0);
$other = val("SELECT branch_id FROM mst_customer_branch WHERE supp_id <> ? AND branch_status = 1 LIMIT 1", array(CUSTOMER));
check('a branch of another customer is refused', make($u, quo(1, $row), array('select_branch_id' => $other)) == 0);
$k = make($kl, quo(2, $row));
check('Kerala makes its own', $k > 0 && strpos(so($k, 'so_refno'), '/KL/') !== false, $k ? so($k, 'so_refno') : 0);

echo "Edit\n";
$ref = so($s1, 'so_refno');
edit($u, $s1, array('so_ref' => 'PO-4712', 'sales_order_total' => 5, 'so_remarks' => 'by van', 'temp_net_amt' => array(1, 1)));
check('the number stays when a newer sales order is there', so($s1, 'so_refno') == $ref, so($s1, 'so_refno'));
check('ref and remarks are changed', trim(so($s1, 'so_ref')) == 'PO-4712' && so($s1, 'so_remarks') == 'by van');
check('the value stays', so($s1, 'item_net_val') == $value, so($s1, 'item_net_val'));
check('the form shows the ref', trim((string)@$u->form("gen_so.php?so_id=$s1")['so_ref']) == 'PO-4712');
$f1 = array('so_ref' => 'first') + $u->form("gen_so.php?so_id=$s1") + array('UPDATE' => '1');
$f2 = array('so_ref' => 'second') + $admin->form("gen_so.php?so_id=$s1") + array('UPDATE' => '1');
sleep(1);
$u->post('gen_so.php', $f1);
$r = $admin->post('gen_so.php', $f2);
check('two users at the same time: the second save is refused', trim(so($s1, 'so_ref')) == 'first', so($s1, 'so_ref'));
check('and is told so', stripos($r, 'changed by') !== false);
$kf = array('txtHid' => $s1, 'so_ref' => 'kerala') + $kl->form("gen_so.php?so_id=$k") + array('UPDATE' => '1');
$kl->post('gen_so.php', $kf);
check('Kerala cannot change a Head Office one', trim(so($s1, 'so_ref')) == 'first', so($s1, 'so_ref'));
$old = array('so_ref' => 'too late') + $u->form("gen_so.php?so_id=$s1") + array('UPDATE' => '1');
edit($u, $s1, array('so_ref' => 'with accounts'), 'ACCOUNTS');
check('Send to Accounts saves what was typed and sends it', so($s1, 'accounts_status') == 1 && trim(so($s1, 'so_ref')) == 'with accounts', so($s1, 'so_ref'));
$u->post('gen_so.php', $old);
check('it cannot be changed while accounts has it', trim(so($s1, 'so_ref')) == 'with accounts');
check('and its form does not open', empty($u->form("gen_so.php?so_id=$s1")['txtHid']));

echo "Approval\n";
val("UPDATE tbl_sales_order SET so_verify_status = 1, pay_status = 1, bal_value = 0 WHERE so_id = ?", array($s1));
$ask = function ($task, $remarks) use ($admin, $s1) {
	$html = $admin->get("print_sales_order.php?so_id=$s1");
	$t = preg_match('/csrf[-_]token["\'\s:=]+(?:content=)?["\']([a-f0-9]{20,})/i', $html, $m) ? $m[1] : '';
	return $admin->status('inc/cis_ajax/jquery_so_approval.php', array('so_id' => $s1, 'task' => $task, 'remarks' => $remarks, 'csrf_token' => $t));
};
$ask('SO_REJ', '');
check('a rejection without a reason is refused', so($s1, 'so_status') == 1, so($s1, 'so_status'));
$code = $ask('SO_REJ', 'wrong address');
check('it is rejected, with the date', so($s1, 'so_status') == 4 && so($s1, 'so_approve_date_time') >= TODAY, $code . ' ' . so($s1, 'so_approve_date_time'));
check('the form of a rejected one opens and shows the reason', strpos($u->get("gen_so.php?so_id=$s1"), 'wrong address') !== false);
edit($u, $s1, array('so_remarks' => 'address corrected'), 'ACCOUNTS');
check('sent again it waits for the approval again', so($s1, 'so_status') == 1 && so($s1, 'so_approve_status') == 0 && so($s1, 'so_verify_status') == 1, so($s1, 'so_status'));
$ask('SO_APP', '');
check('it is approved, the remarks stay', so($s1, 'so_status') == 5 && so($s1, 'so_approve_status') == 1 && so($s1, 'so_remarks') == 'address corrected', so($s1, 'so_remarks'));
$u->post('gen_so.php', $u->again($good, $old));
check('an approved one cannot be changed', trim(so($s1, 'so_ref')) == 'with accounts');

echo "Cancel\n";
$cancel = function ($u, $id, $reason) {
	$f = $u->form('modal_so_reject_dets.php', 'none');
	$html = $u->get('modal_so_reject_dets.php');
	preg_match_all('/<input[^>]*name=["\'](\w+)["\'][^>]*value=["\']([^"\']*)["\']/i', $html, $m, PREG_SET_ORDER);
	foreach ($m as $x) {
		$f[$x[1]] = $x[2];
	}
	unset($f['cancel']);
	return $u->last = $u->post('modal_so_reject_dets.php', array('so_id' => $id, 'so_cancel_reason' => $reason, 'CONFIRM' => '1') + $f);
};
$s3 = make($u, quo(1, $row));
$cancel($admin, $s3, '  ');
check('a cancel without a reason is refused', so($s3, 'so_cancel_status') == 0);
$cancel($admin, $s3, 'customer does not want it');
check('it is cancelled', so($s3, 'so_cancel_status') == 1 && so($s3, 'so_status') == 6);
$cancel($admin, $s3, 'again');
check('a second cancel changes nothing', so($s3, 'so_cancel_reason') == 'customer does not want it', so($s3, 'so_cancel_reason'));
check('a cancelled one does not open for editing', empty($u->form("gen_so.php?so_id=$s3")['txtHid']));
$db->exec("INSERT INTO tbl_dc (dc_finyr, dc_slno, dc_refno, dc_date, so_id, supp_id, branch_id, dc_status) VALUES ('$finyr', 9901, 'DC/T9901', CURDATE(), $s1, " . CUSTOMER . ", 1, 1)");
$dc = $db->lastInsertId();
$db->exec("INSERT INTO tbl_dc_details (dc_id, dc_item_id, dc_qty, dc_dispatch_qty) VALUES ($dc, $a, 2, 2)");
$db->exec("UPDATE tbl_sales_order SET dc_status = 1 WHERE so_id = $s1");
$cancel($admin, $s1, 'too late');
check('one with a DC cannot be cancelled', so($s1, 'so_cancel_status') == 0 && so($s1, 'so_status') == 5, so($s1, 'so_status'));

echo "At the same moment\n";
$q5 = quo(1, $row);
$f5 = array('despatch_date' => TODAY) + $u->form("gen_so.php?quo_id=$q5") + array('SAVE' => '1');
$f6 = array('despatch_date' => TODAY) + $admin->form("gen_so.php?quo_id=$q5") + array('SAVE' => '1');
Browser::together(array($u->handle('gen_so.php', $f5), $admin->handle('gen_so.php', $f6)));
check('one quotation twice: only one sales order', val("SELECT COUNT(*) FROM tbl_sales_order WHERE quo_id = ?", array($q5)) == 1, val("SELECT COUNT(*) FROM tbl_sales_order WHERE quo_id = ?", array($q5)));
$q6 = quo(1, $row);
$q7 = quo(1, $row);
$f5 = array('despatch_date' => TODAY) + $u->form("gen_so.php?quo_id=$q6") + array('SAVE' => '1');
$f6 = array('despatch_date' => TODAY) + $admin->form("gen_so.php?quo_id=$q7") + array('SAVE' => '1');
Browser::together(array($u->handle('gen_so.php', $f5), $admin->handle('gen_so.php', $f6)));
check('two sales orders get two numbers', val("SELECT COUNT(DISTINCT so_slno) FROM tbl_sales_order WHERE quo_id IN ($q6, $q7)") == 2);
check('no number is used twice', val("SELECT COUNT(*) FROM (SELECT so_slno FROM tbl_sales_order WHERE so_slno > 0 GROUP BY so_finyr, so_slno HAVING COUNT(*) > 1) x") == 0);

echo "Print, list and Daily Check\n";
$text = function ($html) {
	return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)));
};
$p = $text($admin->get("print_sales_order.php?so_id=$s1"));
check('the print gives the total of the sales order', strpos($p, number_format($value, 2)) !== false, $value);
val("UPDATE mst_hsn SET igst = 28 WHERE hsn_id = (SELECT item_hsn FROM tbl_item_details WHERE item_id = ?)", array($b));
$p2 = $text($admin->get("print_sales_order.php?so_id=$s1"));
val("UPDATE mst_hsn SET igst = 18 WHERE hsn_id = (SELECT item_hsn FROM tbl_item_details WHERE item_id = ?)", array($b));
check('also when the GST rate changes later', strpos($p2, number_format($value, 2)) !== false);
check('a discount of 12.5 is printed as 12.5', strpos($p, '12.5%') !== false);
check('approved by the user who approved it', strpos($p, 'Approved by : ' . val("SELECT usr_name FROM tbl_user WHERE usr_id = ?", array(so($s1, 'so_approve_by')))) !== false, substr($p, (int)strpos($p, 'Approved by'), 60));
check('Kerala cannot print a Head Office one', strpos($kl->get("print_sales_order.php?so_id=$s1"), $ref) === false);
$list = function ($who, $set) {
	return json_decode($who->post('inc/datatable/ajaxSaleslist.php', $set + array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'so_refno')), 'search' => array('value' => ''))), true);
};
$one = function ($id) use ($list, $admin) {
	$l = $list($admin, array('searchByCode' => so($id, 'so_refno')));
	return $l['aaData'][0];
};
$l = $list($admin, array('start' => 10));
check('list: row numbers go on over the pages', $l['aaData'][0]['sno'] == 11, $l['aaData'][0]['sno']);
val("UPDATE tbl_sales_order SET so_date = '2026-08-15' WHERE so_id = ?", array($s3));
$l = $list($admin, array('searchByCode' => '15-08-2026'));
check('list: search by the date as shown', $l['iTotalDisplayRecords'] == val("SELECT COUNT(*) FROM tbl_sales_order WHERE so_date = '2026-08-15'"), $l['iTotalDisplayRecords']);
check('list: a DC in draft does not count as sent', strpos($one($s1)['full_dc'], '0 / 3.5') !== false, $one($s1)['full_dc']);
check('list: the truck opens the draft DC', strpos($one($s1)['action'], "dc_add.php?dc_id=$dc") !== false, $one($s1)['action']);
val("UPDATE tbl_dc SET dc_verify_status = 1, dc_approve_status = 1 WHERE dc_id = ?", array($dc));
$r = $one($s1);
check('list: part sent, the truck makes the next DC', strpos($r['dc_status'], 'Partially') !== false && strpos($r['action'], "dc_add.php?so_id=$s1") !== false, $r['dc_status']);
val("UPDATE tbl_sales_order SET so_credit_days = 30 WHERE so_id = ?", array($s3));
check('list: a cancelled one with credit days shows Cancelled', strpos($one($s3)['so_status'], 'Cancelled') !== false, $one($s3)['so_status']);
$l = $list($admin, array('searchByBranch' => 2, 'searchByCode' => so($k, 'so_refno')));
check('list: no edit link on one of another branch', strpos($l['aaData'][0]['action'], 'href="gen_so.php') === false);
$pop = $admin->post('inc/cis_ajax/jquery_modal_sales_det.php', array('id' => $s1));
check('the details popup shows the real number', strpos($pop, $ref) !== false);
$s8 = make($u, quo(1, $row));
val("UPDATE tbl_sales_order SET so_date = DATE_SUB(CURDATE(), INTERVAL 10 DAY) WHERE so_id = ?", array($s8));
check('Daily Check shows one that waits for more than 7 days', strpos($admin->get('daily_check.php'), so($s8, 'so_refno')) !== false);

finish();
