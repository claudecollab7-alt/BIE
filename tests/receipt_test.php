<?php
// Receipt (pay_receipt.php), payment confirm, credit sales, its list, and the payments of a credit invoice (mng_credit.php)
require 'lib.php';

define('TODAY', date('Y-m-d'));
define('CUSTOMER', (int)val("SELECT MAX(supp_id) FROM tbl_sales_order"));
define('LEDGER', (int)val("SELECT ledger_id FROM mst_ledger WHERE ledger_name = 'Sales A/c'"));

function so($id, $f)
{
	return val("SELECT $f FROM tbl_sales_order WHERE so_id = ?", array($id));
}

// a sales order in accounts
function order($value, $set = array())
{
	global $db;
	static $n = 0;
	$n++;
	$s = $set + array('so_slno' => 8000 + $n, 'so_refno' => 'SO/R' . getmypid() . '-' . $n, 'so_finyr' => '2627', 'so_date' => date('Y-m-d', strtotime('-5 days')), 'bie_branch_id' => 1, 'supp_id' => CUSTOMER, 'quo_id' => 0,
		'item_net_val' => $value, 'bal_value' => $value, 'so_status' => 1, 'accounts_status' => 1);
	$db->prepare("INSERT INTO tbl_sales_order (" . implode(', ', array_keys($s)) . ") VALUES (" . implode(', ', array_fill(0, count($s), '?')) . ")")->execute(array_values($s));
	return $db->lastInsertId();
}

function received($id)
{
	return (float)val("SELECT IFNULL(SUM(pay_amount), 0) FROM tbl_receipt WHERE so_id = ?", array($id));
}

// a receipt from the form; true when saved
function pay($u, $id, $amount, $set = array())
{
	static $n = 0;
	$n++;
	$was = (int)val("SELECT COUNT(*) FROM tbl_receipt");
	$f = $u->form("pay_receipt.php?so_id=$id");
	$u->last = $u->post('pay_receipt.php', $set + array('so_id' => $id, 'pay_amount' => $amount, 'ledger_id' => LEDGER, 'pay_type' => 'N', 'pay_refno' => 'utr' . getmypid() . '/' . $n, 'pay_chq_dt' => TODAY, 'pay_date' => TODAY) + $f + array('SAVE' => '1'));
	return (int)val("SELECT COUNT(*) FROM tbl_receipt") > $was;
}

function ajax($u, $page, $data)
{
	$html = $u->get('lst_sales_receipt.php');
	preg_match('/csrf[^"\']*["\'][^>]*content=["\']([a-f0-9]{20,})/i', $html, $m);
	$u->code = $u->status($page, $data + array('csrf_token' => isset($m[1]) ? $m[1] : ''));
}

function confirm($u, $id)
{
	ajax($u, 'so_verify.php', array('task' => 'SO', 'dataId' => $id));
}

function credit($u, $id, $remarks = 'old customer')
{
	ajax($u, 'inc/cis_ajax/jquery_so_pay_status.php', array('so_id' => $id, 'remarks' => $remarks, 'mode' => 'admin'));
}

$u = new Browser('accounts');
$admin = new Browser('admin@bie.com');
$sales = new Browser('sales');
$kl = new Browser('kerala@bie.com');
$finyr = val("SELECT finyr FROM mst_finyear WHERE finyr_active = 1");

echo "Receipt\n";
$s1 = order(1000);
$next = 1 + (int)val("SELECT MAX(pay_slno) FROM tbl_receipt WHERE pay_finyr = ?", array($finyr));
check('a part payment is saved', pay($u, $s1, '400.50', array('supp_id' => 1, 'bal' => 1, 'bal_value_hidd' => 0, 'pay_remarks' => "part's")), strip_tags(substr((string)$u->last, 0, 200)));
check('the balance is worked out by the server', so($s1, 'bal_value') == 599.50, so($s1, 'bal_value'));
$r = $db->query("SELECT * FROM tbl_receipt WHERE so_id = $s1")->fetch(PDO::FETCH_OBJ);
check('number, customer, remarks, who and when', $r && $r->pay_slno == $next && $r->supp_id == CUSTOMER && $r->pay_remarks == "part's" && $r->created_by == 4 && $r->created_dtm >= TODAY, $r);
check('still in accounts after a part payment', so($s1, 'pay_status') == 0 && so($s1, 'so_verify_status') == 0);
check('more than the balance is refused', !pay($u, $s1, '700'));
check('minus is refused', !pay($u, $s1, '-5'));
check('0 is refused', !pay($u, $s1, '0'));
check('text is refused', !pay($u, $s1, '12abc'));
check('no ledger is refused', !pay($u, $s1, '100', array('ledger_id' => '')));
check('a ledger that does not exist is refused', !pay($u, $s1, '100', array('ledger_id' => 99999999)));
check('no pay mode is refused', !pay($u, $s1, '100', array('pay_type' => '')));
check('net banking without a reference is refused', !pay($u, $s1, '100', array('pay_refno' => ' ')));
check('cheque without a number is refused', !pay($u, $s1, '100', array('pay_type' => 'Q', 'pay_chq_no' => '')));
check('no date of the payment is refused', !pay($u, $s1, '100', array('pay_chq_dt' => '')));
check('a receipt date after today is refused', !pay($u, $s1, '100', array('pay_date' => date('Y-m-d', strtotime('+1 day')))));
check('a wrong receipt date is refused', !pay($u, $s1, '100', array('pay_date' => 'x')));
check('a payment with a reference is saved', pay($u, $s1, '100', array('pay_refno' => 'SAME-REF-1')));
check('the same payment again is refused', !pay($u, $s1, '100', array('pay_refno' => 'SAME-REF-1')));
$s2 = order(100);
check('the same reference on another order is saved', pay($u, $s2, '100', array('pay_refno' => 'SAME-REF-1')));
check('and the user is told', strpos($u->last, so($s1, 'so_refno')) !== false && strpos($u->last, 'Please check') !== false);
check('paid in full: goes to the approval, who and when saved', so($s2, 'pay_status') == 1 && so($s2, 'so_verify_status') == 1 && so($s2, 'so_verify_by') == 4 && so($s2, 'so_verify_date_time') >= TODAY, so($s2, 'so_verify_by'));
check('no more receipts on an order paid in full', !pay($u, $s2, '5'));
check('up to Rs. 10 more is taken as round-off', pay($u, $s1, '507.50') && so($s1, 'bal_value') == -8, so($s1, 'bal_value'));
check('a cancelled order is refused', !pay($u, order(100, array('so_cancel_status' => 1, 'so_status' => 6)), '50'));
check('an order not sent to accounts is refused', !pay($u, order(100, array('accounts_status' => 0)), '50'));

echo "Cash\n";
$s3 = order(1000);
list($n500, $n100) = array(val("SELECT cash_id FROM tbl_cash_details WHERE cash_name = 500"), val("SELECT cash_id FROM tbl_cash_details WHERE cash_name = 100"));
$cash = function ($ids, $counts) {
	return array('pay_type' => 'C', 'receipt_cash_id' => $ids, 'cash_count' => $counts, 'cash_value' => array_fill(0, count($ids), 700));
};
check('cash that does not add up is refused', !pay($u, $s3, '700', $cash(array($n500), array(1))));
check('cash without details is refused', !pay($u, $s3, '700', array('pay_type' => 'C')));
check('half a note is refused', !pay($u, $s3, '250', $cash(array($n500), array('0.5'))));
check('cash is saved', pay($u, $s3, '700', $cash(array($n500, $n100, $n100), array(1, 1, 1))));
$rid = val("SELECT MAX(receipt_id) FROM tbl_receipt");
check('value of the notes from the server, one row for each note', val("SELECT GROUP_CONCAT(cash_count, 'x', cash_value ORDER BY cash_value) FROM tbl_receipt_details WHERE receipt_id = ?", array($rid)) == '2x200.00,1x500.00',
	val("SELECT GROUP_CONCAT(cash_count, 'x', cash_value ORDER BY cash_value) FROM tbl_receipt_details WHERE receipt_id = ?", array($rid)));
check('the popup shows them', strpos($u->post('inc/cis_ajax/jquery_modal_cash_dts.php', array('id' => $rid)), so($s3, 'so_refno')) !== false);
check('not to a user of another branch', strpos($kl->post('inc/cis_ajax/jquery_modal_cash_dts.php', array('id' => $rid)), '700') === false);

echo "Who and when\n";
$s4 = order(300);
$db->exec("DELETE a FROM tbl_task_assign a JOIN mst_task t ON t.task_id = a.task_id WHERE t.task_code = 'SALES_RECEIPT' AND a.usr_id = 3");	// the sales user holds it in the copy
check('a user without the menu is refused', !pay($sales, $s4, '10') && received($s4) == 0);
check('Kerala cannot enter a receipt of Head Office', !pay($kl, $s4, '10'));
$fill = function ($ref) use ($s4) {
	return array('so_id' => $s4, 'pay_amount' => '200', 'ledger_id' => LEDGER, 'pay_type' => 'N', 'pay_refno' => $ref, 'pay_chq_dt' => TODAY, 'pay_date' => TODAY, 'SAVE' => '1');
};
$f1 = $fill('one') + $u->form("pay_receipt.php?so_id=$s4");
$f2 = $fill('two') + $admin->form("pay_receipt.php?so_id=$s4");
Browser::together(array($u->handle('pay_receipt.php', $f1), $admin->handle('pay_receipt.php', $f2)));
check('two users at the same moment: one receipt', received($s4) == 200, received($s4));
$s5 = order(500);
$f1 = array('pay_amount' => '100', 'so_id' => $s5) + $fill('three') + $u->form("pay_receipt.php?so_id=$s5");
$f2 = array('pay_amount' => '100', 'so_id' => $s5) + $fill('four') + $admin->form("pay_receipt.php?so_id=$s5");
$u->post('pay_receipt.php', $f1);
$r = $admin->post('pay_receipt.php', $f2);
check('a form opened before the other receipt is refused', received($s5) == 100, received($s5));
check('and is told so', stripos($r, 'after you opened it') !== false);
$a = order(50);
$b = order(60);
$x = array($u->form("pay_receipt.php?so_id=$a"), $admin->form("pay_receipt.php?so_id=$b"));
Browser::together(array($u->handle('pay_receipt.php', array('so_id' => $a, 'pay_amount' => '50') + $fill('five') + $x[0]), $admin->handle('pay_receipt.php', array('so_id' => $b, 'pay_amount' => '60') + $fill('six') + $x[1])));
check('two receipts at the same moment get two numbers', val("SELECT COUNT(DISTINCT pay_slno) FROM tbl_receipt WHERE so_id IN ($a, $b)") == 2, val("SELECT GROUP_CONCAT(pay_slno) FROM tbl_receipt WHERE so_id IN ($a, $b)"));

echo "Confirm payment\n";
$c1 = order(1000);
confirm($admin, $c1);
check('without a receipt it is refused', so($c1, 'pay_status') == 0 && so($c1, 'so_verify_status') == 0, so($c1, 'pay_status'));
pay($u, $c1, '600');
confirm($sales, $c1);
check('a user who is not a verifier is refused', so($c1, 'pay_status') == 0);
confirm($admin, $c1);
check('a part payment is confirmed, who and when saved', so($c1, 'pay_status') == 2 && so($c1, 'so_verify_status') == 1 && so($c1, 'so_verify_by') == 1 && so($c1, 'so_verify_date_time') >= TODAY, so($c1, 'so_verify_by'));
$ap = order(1000, array('so_status' => 5, 'so_approve_status' => 1, 'so_verify_status' => 1, 'pay_status' => 4, 'bal_value' => 400));
$db->exec("INSERT INTO tbl_receipt (so_id, supp_id, pay_slno, pay_finyr, pay_date, pay_type, pay_amount) VALUES ($ap, " . CUSTOMER . ", 9999, '2324', '" . TODAY . "', 'N', 600)");
confirm($admin, $ap);
check('an approved credit order stays a credit order', so($ap, 'pay_status') == 4, so($ap, 'pay_status'));
credit($admin, $ap);
check('and cannot be marked as credit again', so($ap, 'pay_status') == 4, so($ap, 'pay_status'));
$full = order(100, array('bal_value' => 0));
$db->exec("INSERT INTO tbl_receipt (so_id, supp_id, pay_slno, pay_finyr, pay_date, pay_type, pay_amount) VALUES ($full, " . CUSTOMER . ", 9998, '2324', '" . TODAY . "', 'N', 100)");
confirm($admin, $full);
check('paid in full and revoked: can be confirmed again', so($full, 'pay_status') == 1 && so($full, 'so_verify_status') == 1, so($full, 'pay_status'));

echo "Credit sales\n";
$d1 = order(2000);
credit($admin, $d1, ' ');
check('without remarks it is refused', so($d1, 'pay_status') == 0, so($d1, 'pay_status'));
credit($admin, $d1);
check('marked as credit, who saved', so($d1, 'pay_status') == 3 && so($d1, 'pay_remarks') == 'old customer' && so($d1, 'so_verify_by') == 1);
$credit = function ($id, $days = 30) use ($admin) {
	$h = $admin->get('lst_so_approval.php');
	preg_match('/modal_so_det\.php.*?name="csrf_token" value="([^"]+)".*?name="form_token" value="([^"]+)"/s', $h, $m);
	return $admin->last = $admin->post('modal_so_det.php', array('csrf_token' => $m[1], 'form_token' => $m[2], 'so_id' => $id, 'so_credit_days' => $days, 'so_credit_approval_remarks' => 'ok', 'CONFIRM' => '1'));
};
$credit($d1);
check('credit is approved with the due date', so($d1, 'pay_status') == 4 && so($d1, 'so_approve_status') == 3 && so($d1, 'so_credit_due_date') == date('Y-m-d', strtotime(so($d1, 'so_date') . ' + 30 days')), so($d1, 'pay_status'));
check('back on the credit approval list with a message', strpos($admin->last, 'Credit Sales Order for Approval') !== false && strpos($admin->last, 'Credit sales approved') !== false);
check('it is in the sales order report', strpos($admin->post('rpt_sales_order.php', array('keyword' => so($d1, 'so_refno'), 'keyword1' => '', 'supp_id' => '', 'branch_id' => 1, 'sch_by' => '', 'from_date' => date('Y-m-d', strtotime('-9 days')), 'to_date' => TODAY, 'Report' => '1')), '>' . number_format(2000, 2, '.', '') . '<') !== false);
check('its money is received', pay($u, $d1, '2000'));
check('paid in full it stays approved', so($d1, 'so_approve_status') == 3 && so($d1, 'pay_status') == 4 && so($d1, 'bal_value') == 0, so($d1, 'pay_status'));
$rej = order(700, array('pay_status' => 3, 'so_verify_status' => 1, 'so_status' => 4, 'so_approve_status' => 2));
$credit($rej);
check('credit of a rejected order is refused', so($rej, 'so_approve_status') == 2 && so($rej, 'pay_status') == 3, so($rej, 'so_approve_status'));
$app = order(800, array('pay_status' => 3, 'so_verify_status' => 1, 'so_status' => 5, 'so_approve_status' => 1, 'so_approve_by' => 3));
$credit($app);
check('an order approved before keeps its approval', so($app, 'so_approve_status') == 1 && so($app, 'so_approve_by') == 3 && so($app, 'pay_status') == 4, so($app, 'so_approve_status'));

echo "List\n";
$list = function ($who, $search, $start = 0) {
	return json_decode($who->post('inc/datatable/ajaxReceiptlist.php', array('draw' => 1, 'start' => $start, 'length' => 25, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'so_date')),
		'search' => array('value' => ''), 'searchByCode' => $search, 'searchByBranch' => '', 'searchByYear' => '')), true);
};
$row = function ($id) use ($list, $admin) {
	foreach ($list($admin, so($id, 'so_refno'))['aaData'] as $r) {
		if (strpos($r['so_refno'], '>' . so($id, 'so_refno') . '<') !== false) {
			return $r;
		}
	}
	return array('so_status' => 'not found', 'action' => '');
};
check('row numbers go on over the pages', $list($admin, '', 25)['aaData'][0]['sno'] == 26);
check('search by the date as shown', count($list($admin, '30-10-2026')['aaData']) > 0);
check('Confirm payment is there for a part payment', strpos($row($s5)['action'], 'data-soid="' . $s5 . '"') !== false, $row($s5)['action']);
check('and gone when it is confirmed', strpos($row($c1)['action'], 'data-soid') === false, $row($c1)['action']);
check('credit waiting for approval is told', strpos($row($rej)['so_status'], 'waiting for approval') !== false, $row($rej)['so_status']);
check('credit shows the due date', strpos($row($ap)['so_status'], 'Credit Sales') !== false && strpos($row($app)['so_status'], 'due ') !== false, $row($app)['so_status']);
check('paid in full shows Completed', strpos($row($s2)['so_status'], 'Completed') !== false, $row($s2)['so_status']);
$daily = $admin->get('daily_check.php?from_date=' . TODAY . '&to_date=' . TODAY);
check('the daily check has both new checks', strpos($daily, 'Received more than the sales order') !== false && strpos($daily, 'Credit sales past the due date') !== false);

echo "Payment of a credit invoice\n";
$inv = val("SELECT inv_id FROM tbl_invoice WHERE pay_id = 7 AND inv_status = 1 AND branch_id = 1 AND inv_tot_value > 500 ORDER BY inv_id DESC LIMIT 1");
$tot = (float)val("SELECT inv_tot_value FROM tbl_invoice WHERE inv_id = ?", array($inv));
$paid = function () use ($inv) {
	return (float)val("SELECT IFNULL(SUM(paid_amount), 0) FROM tbl_invoice_credit_details WHERE inv_id = ?", array($inv));
};
$post = function ($who, $set) use ($inv) {
	$f = $who->form("mng_credit.php?inv_id=$inv");
	return $who->last = $who->post('mng_credit.php', $set + array('txtHid' => $inv, 'pay_id' => 4, 'pay_chq_dt' => TODAY, 'pay_refno' => 'neft 1', 'amount' => 100) + $f + array('UPDATE' => '1'));
};
$post($admin, array('amount' => $tot + 1));
check('more than the balance is refused', $paid() == 0, $paid());
$post($admin, array('amount' => -100));
check('minus is refused', $paid() == 0, $paid());
$post($admin, array('pay_refno' => ''));
check('no reference is refused', $paid() == 0, $paid());
$post($kl, array());
check('another branch is refused', $paid() == 0, $paid());
$post($admin, array());
check('a payment is saved and the balance is right', $paid() == 100 && abs(val("SELECT inv_bal_value FROM tbl_invoice WHERE inv_id = ?", array($inv)) - ($tot - 100)) < 0.01, $paid());
$note = val("SELECT cash_id FROM mst_cash_details WHERE cash_name = 100 AND cash_status = 1");
$post($admin, array('pay_id' => 1, 'amount' => 300, 'temp_cash_id' => array($note), 'temp_cash_count' => array(2), 'temp_total' => array(300), 'temp_cash_name' => array(150)));
check('cash that does not add up is refused', $paid() == 100, $paid());
$post($admin, array('pay_id' => 1, 'amount' => 200, 'temp_cash_id' => array($note), 'temp_cash_count' => array(2), 'temp_total' => array(1), 'temp_cash_name' => array(1)));
check('cash is saved with its notes', $paid() == 300 && val("SELECT den_total FROM tbl_invoice_denomination_details WHERE inv_id = ? ORDER BY 1 DESC LIMIT 1", array($inv)) == 200, $paid());

finish();
