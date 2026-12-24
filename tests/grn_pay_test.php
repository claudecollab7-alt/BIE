<?php
// GRN Payment (grn_pay_receipt.php): the supplier bill, its payments, several GRNs on one bill, list and pending list
require 'lib.php';

define('TODAY', date('Y-m-d'));

// a saved GRN of 10 pieces at 118 with GST each (goods value 1,180)
function makeGrn($branch = 1, $bill_no = '', $status = 2)
{
	global $db;
	$supp = (int)val("SELECT supp_id FROM mst_supplier_new WHERE supp_type = 'S' AND supp_status = 1 ORDER BY supp_id LIMIT 1");
	$item = (int)val("SELECT MIN(item_id) FROM tbl_item_details");
	$no = 90000 + (int)val("SELECT COUNT(*) FROM tbl_grn");
	$db->exec("INSERT INTO tbl_purchase_order (po_slno, po_finyr, po_refno, po_date, supp_id, branch_id, po_approve_status, po_status, grn_status) VALUES ($no, '2627', 'PO/PAY/$no', CURDATE(), $supp, $branch, 1, 5, 2)");
	$po = $db->lastInsertId();
	$db->exec("INSERT INTO tbl_purchase_order_details (po_id, item_id, po_qty, po_unit, cost_price, net_value) VALUES ($po, $item, 10, 'NOS', 100, 1180)");
	$db->exec("INSERT INTO tbl_grn (grn_slno, grn_finyr, grn_ref_code, grn_refno, grn_date, party_bill_date, supp_id, po_id, branch_id, grn_status) VALUES ($no, '2627', 'GRN/PAY/$no', '" . ($bill_no != '' ? $bill_no : 'B' . $no) . "', CURDATE(), CURDATE(), $supp, $po, $branch, $status)");
	$g = $db->lastInsertId();
	$db->exec("INSERT INTO tbl_grn_details (grn_id, grn_item_id, grn_unit, po_qty, grn_recived_qty, grn_accepted_qty) VALUES ($g, $item, 'NOS', 10, 10, 10)");
	return (int)$g;
}

function grn($id, $f)
{
	return val("SELECT $f FROM tbl_grn WHERE grn_id = ?", array($id));
}

function pays($id, $f = 'COUNT(*)')
{
	return val("SELECT $f FROM tbl_grn_pay_receipt WHERE grn_id = ?", array($id));
}

function form($b, $id)
{
	return $b->form('grn_pay_receipt.php?grn_id=' . $id) + array('grn_id' => $id, 'hide_grn_bill_copy' => '');
}

function bill($b, $id, $amount, $set = array())
{
	return $b->post('grn_pay_receipt.php', array_merge(form($b, $id), array('SAVE' => 'SAVE', 'grn_pay_amount' => $amount), $set));
}

function payment($id, $amount, $set = array())
{
	return array_merge(array('UPDATE' => 'Update', 'txtHid' => $id, 'pay_date' => TODAY, 'pay_amount' => $amount, 'pay_type' => 'C', 'pay_cardno' => '', 'pay_creditcardno' => '', 'pay_debitcardno' => '',
		'pay_at' => '', 'pay_netbank' => '', 'pay_refno' => '', 'pay_chq_no' => '', 'pay_chq_dt' => '', 'pay_remarks' => ''), $set);
}

function pay($b, $id, $amount, $set = array())
{
	return $b->post('grn_pay_receipt.php', array_merge(form($b, $id), payment($id, $amount, $set)));
}

$acc = new Browser('accounts');
$admin = new Browser('admin@bie.com');
$ker = new Browser('kerala@bie.com');

echo "The bill\n";
$g = makeGrn();
bill($acc, $g, '1180.50');
check('bill saved, waiting for payment', grn($g, 'grn_pay_amount') == 1180.5 && grn($g, 'grn_bal_value') == 1180.5 && grn($g, 'grn_pay_finished_status') == 1 && grn($g, 'pay_type') == 'S');
check('saved by', grn($g, 'modify_by') == 4, grn($g, 'modify_by'));
bill($acc, $g, '2000');
check('a saved bill is changed only by an approver', grn($g, 'grn_pay_amount') == 1180.5);
bill($admin, $g, '1200');
check('the admin changes it', grn($g, 'grn_pay_amount') == 1200 && grn($g, 'grn_bal_value') == 1200);
$n = makeGrn();
foreach (array('0', '-5', 'abc', '') as $v) {
	bill($acc, $n, $v);
	check('bill amount "' . $v . '" refused', grn($n, 'grn_pay_amount') == 0 && grn($n, 'grn_bill_status') == 0);
}
$d = makeGrn(1, '', 1);
$acc->post('grn_pay_receipt.php', array_merge(form($acc, $n), array('grn_id' => $d, 'SAVE' => 'SAVE', 'grn_pay_amount' => 500)));
check('bill on a draft GRN refused', grn($d, 'grn_pay_amount') == 0);
$ker->post('grn_pay_receipt.php', array_merge(form($ker, makeGrn(2)), array('grn_id' => $n, 'SAVE' => 'SAVE', 'grn_pay_amount' => 500)));
check('Kerala user: bill on a Head Office GRN refused', grn($n, 'grn_pay_amount') == 0);
check('Kerala user: a Head Office GRN does not open', strpos($ker->get('grn_pay_receipt.php?grn_id=' . $n), 'of another branch') !== false);
$k = makeGrn(2);
bill($ker, $k, 1180);
check('Kerala user: own GRN is billed', grn($k, 'grn_pay_amount') == 1180);
bill($acc, $n, 1180, array('hide_grn_bill_copy' => '"><b>x'));
check('the name of the bill copy is not taken from the page', grn($n, 'grn_bill_copy') == '', grn($n, 'grn_bill_copy'));

echo "Bill copy\n";
function upload($b, $id, $name)
{
	$tmp = tempnam(sys_get_temp_dir(), 'up');
	file_put_contents($tmp, 'test');
	$f = array_merge(form($b, $id), array('SAVE' => 'SAVE', 'grn_pay_amount' => 1180, 'grn_bill_copy' => new CURLFile($tmp, 'application/octet-stream', $name)));
	unset($f['grn_ids']);
	$c = $b->handle('grn_pay_receipt.php', array());
	curl_setopt($c, CURLOPT_POSTFIELDS, $f);
	return curl_exec($c);
}
$u = makeGrn();
$r = upload($acc, $u, 'x.php');
check('a program file is refused and nothing is saved', grn($u, 'grn_pay_amount') == 0 && strpos($r, 'Bill Copy could not be taken') !== false);
upload($acc, $u, 'my bill.pdf');
check('a PDF is saved with the bill', grn($u, 'grn_pay_amount') == 1180 && strpos(grn($u, 'grn_bill_copy'), $u . '_grn_bill') !== false && substr(grn($u, 'grn_bill_copy'), -4) == '.pdf', grn($u, 'grn_bill_copy'));

echo "Payments\n";
$bad = function ($name, $amount, $set = array()) use ($acc, $g) {
	pay($acc, $g, $amount, $set);
	check($name . ' refused', pays($g) == 0 && grn($g, 'grn_bal_value') == 1200, pays($g));
	$GLOBALS['db']->exec("DELETE FROM tbl_grn_pay_receipt WHERE grn_id = $g");
	$GLOBALS['db']->exec("UPDATE tbl_grn SET grn_bal_value = 1200, grn_pay_finished_status = 1, grn_pay_status = 0 WHERE grn_id = $g");
};
$bad('more than the balance', '1200.01');
$bad('minus amount', '-100');
$bad('amount 0', '0');
$bad('amount in letters', 'abc');
$bad('no pay mode', '100', array('pay_type' => ''));
$bad('unknown pay mode', '100', array('pay_type' => 'X'));
$bad('cheque without number', '100', array('pay_type' => 'Q', 'pay_chq_dt' => TODAY));
$bad('cheque without date', '100', array('pay_type' => 'Q', 'pay_chq_no' => '123456'));
$bad('net banking without reference', '100', array('pay_type' => 'N'));
$bad('a date after today', '100', array('pay_date' => date('Y-m-d', strtotime('+1 day'))));
$bad('a date older than 6 days', '100', array('pay_date' => date('Y-m-d', strtotime('-7 days'))));
$bad('a blank date', '100', array('pay_date' => ''));

pay($acc, $g, '500.25', array('pay_type' => 'N', 'pay_netbank' => 'INDB26359001234'));
check('part payment: balance, Partial Payment', grn($g, 'grn_bal_value') == 699.75 && grn($g, 'grn_pay_finished_status') == 2 && pays($g, 'pay_netbank') == 'INDB26359001234');
check('saved by and supplier on the payment', pays($g, 'created_by') == 4 && pays($g, 'supp_id') == grn($g, 'supp_id'));
$h = $acc->get('grn_pay_receipt.php?grn_id=' . $g);
check('the payment is shown with its paise', strpos($h, '>500.25<') !== false);
bill($admin, $g, '400');
check('bill less than the paid amount refused', grn($g, 'grn_pay_amount') == 1200);
bill($admin, $g, '1300');
check('bill changed after a payment: new balance', grn($g, 'grn_bal_value') == 799.75 && grn($g, 'grn_pay_finished_status') == 2);
pay($acc, $g, '799.75', array('pay_type' => 'Q', 'pay_chq_no' => '123456', 'pay_chq_dt' => TODAY));
check('full payment: Completed', grn($g, 'grn_bal_value') == 0 && grn($g, 'grn_pay_finished_status') == 3 && pays($g) == 2);
$acc->post('grn_pay_receipt.php', array_merge(form($acc, $g), payment($g, '10')));
check('a payment on a paid bill refused', pays($g) == 2);
$x = makeGrn();
$acc->post('grn_pay_receipt.php', array_merge(form($acc, $x), payment($x, '100')));
check('a payment before the bill refused', pays($x) == 0 && grn($x, 'grn_pay_finished_status') == 0);
$ker->post('grn_pay_receipt.php', array_merge(form($ker, $k), array('grn_id' => $n), payment($n, '100')));
check('Kerala user: payment on a Head Office GRN refused', pays($n) == 0);
$a = form($acc, $n);
$b = form($admin, $n);
$acc->post('grn_pay_receipt.php', array_merge($a, payment($n, '600')));
$r = $admin->post('grn_pay_receipt.php', array_merge($b, payment($n, '300')));
check('two users: the second payment is refused with a message', pays($n) == 1 && strpos($r, 'after you opened it') !== false, pays($n));
$two = array(makeGrn(), makeGrn());
foreach ($two as $t) {
	bill($acc, $t, 1180);
}
$a = array_merge(form($acc, $two[0]), payment($two[0], '100'));
$b = array_merge(form($admin, $two[1]), payment($two[1], '100'));
Browser::together(array($acc->handle('grn_pay_receipt.php', $a), $admin->handle('grn_pay_receipt.php', $b)));
check('two payments at once get two numbers', pays($two[0]) == 1 && pays($two[1]) == 1 && pays($two[0], 'pay_slno') != pays($two[1], 'pay_slno'));
foreach (array('CN' => array('pay_creditcardno', 'Credit Note'), 'DN' => array('pay_debitcardno', 'Debit Note')) as $m => $x) {
	pay($acc, $two[0], '10', array('pay_type' => $m, $x[0] => 'REF' . $m));
	check($x[1] . ' is shown under its own name', strpos($acc->get('grn_pay_receipt.php?grn_id=' . $two[0]), $x[1] . ' <br> <b>Ref.No:</b>REF' . $m) !== false);
}

echo "One bill, several GRNs\n";
$m1 = makeGrn(1, 'MB-1');
$m2 = makeGrn(1, 'MB-1');
$m3 = makeGrn(1, 'MB-1');
bill($acc, $m1, 3540);
$r = bill($acc, $m2, 3540);
check('the same bill in full on a second GRN refused', grn($m2, 'grn_pay_amount') == 0 && strpos($r, 'already entered on ' . grn($m1, 'grn_ref_code')) !== false, grn($m2, 'grn_pay_amount'));
check('the form tells where the bill is entered', strpos($acc->get('grn_pay_receipt.php?grn_id=' . $m2), 'is also entered on') !== false);
bill($admin, $m1, 3540, array('grn_ids' => array($m2, $m3)));
check('the other GRNs are put on the bill', grn($m1, 'pay_type') == 'M' && grn($m1, 'grn_ids') == "$m2,$m3" && grn($m2, 'pay_type') == 'N' && grn($m2, 'grn_ids') == $m1 && grn($m3, 'pay_type') == 'N');
$acc->post('grn_pay_receipt.php', array_merge(form($acc, $m1), array('grn_id' => $m2, 'SAVE' => 'SAVE', 'grn_pay_amount' => 1180)));
check('a GRN on another bill gets no bill of its own', grn($m2, 'grn_pay_amount') == 0 && grn($m2, 'pay_type') == 'N');
check('it opens the GRN of the bill', strpos($acc->get('grn_pay_receipt.php?grn_id=' . $m2), 'name="grn_id" id="grn_id" value="' . $m1 . '"') !== false);
$o = makeGrn(1, 'MB-1');
bill($acc, $o, 1000, array('grn_ids' => array($m3)));
check('a GRN already on a bill cannot be taken to another one', grn($m3, 'grn_ids') == $m1 && grn($o, 'grn_pay_amount') == 0);
bill($admin, $m1, 3540, array('grn_ids' => array($m2)));
check('a GRN taken off the bill is free again', grn($m1, 'grn_ids') == $m2 && grn($m3, 'pay_type') == 'S' && grn($m3, 'grn_pay_amount') == 0);
$s1 = makeGrn(1, 'MB-2');
$s2 = makeGrn(1, 'MB-2');
bill($acc, $s1, 1180);
bill($acc, $s2, 1180);
check('one bill split over two GRNs by their goods is allowed', grn($s2, 'grn_pay_amount') == 1180);

echo "List and pending list\n";
$list = function ($b, $set) {
	return json_decode($b->post('inc/datatable/ajaxGrnPaymentList.php', array_merge(array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'desc')),
		'columns' => array(array('data' => 'grn_date')), 'search' => array('value' => ''), 'searchByCode' => '', 'searchByBranch' => '', 'searchByYear' => '', 'searchByStatus' => ''), $set)), true);
};
$r = $list($acc, array('start' => 10));
check('row numbers go on over the pages', $r['aaData'][0]['sno'] == 11, $r['aaData'][0]['sno']);
$r = $list($acc, array('searchByCode' => 'MB-2'));
check('search by party bill no.', $r['iTotalDisplayRecords'] == 2, $r['iTotalDisplayRecords']);
$r = $list($ker, array('searchByCode' => 'MB-2'));
check('Kerala user: only own GRNs in the list', $r['iTotalDisplayRecords'] == 0);
$p = $admin->get('grn_payment_details_pending.php');
check('pending list: without GRNs billed on another GRN', strpos($p, grn($m2, 'grn_ref_code')) === false && strpos($p, grn($m3, 'grn_ref_code')) !== false);
finish();
