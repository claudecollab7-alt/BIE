<?php
// Employees: employee form, salary package, salary setting, advance, deduction, debit note, attendance by hand, salary reports, issue salary
require 'lib.php';

$admin = new Browser('admin@bie.com');
function told($html, $text)
{
	return strpos($html, $text) !== false;
}
function row($sql)
{
	global $db;
	return $db->query($sql)->fetch(PDO::FETCH_OBJ);
}
$ledger = val("SELECT MIN(ledger_id) FROM mst_ledger WHERE ledger_status = 1");
$ym = date('Y-n', strtotime('first day of last month'));
list($year, $month) = explode('-', $ym);

echo "Employee form\n";
$n = function () { return (int)val("SELECT COUNT(*) FROM mst_employee"); };
$n0 = $n();
$emp = array('SAVE' => 1, 'branch_id' => 1, 'prefix' => 'Mr.', 'emp_name' => 'Test Person', 'emp_code' => 'BIE/HO/ST/999', 'emp_slno' => 999, 'bio_id' => '9991', 'emp_type' => 1, 'staff_status' => 1, 'labour_status' => 0, 'emp_pf' => 1,
	'emp_mobile1' => '9000000001', 'ledger_name' => 'Test Person', 'group_id' => 1, 'open_bal' => 0, 'open_bal_type' => 'D', 'login_access' => 0, 'emp_date_join' => '2026-01-01', 'emp_certname' => array('Degree'), 'branch_code' => 'H');
$add = function ($x = array(), $id = 0) use ($admin, $emp) {
	$p = 'mst_employee_add.php' . ($id ? "?emp_id=$id" : '');
	$d = $x + $emp;
	if ($id) {
		unset($d['SAVE']);
		$d += array('UPDATE' => 1, 'txtHid' => $id);
	}
	return $admin->post($p, $d + $admin->form($p));
};
$add(array('emp_name' => ''));
$add(array('emp_code' => val("SELECT emp_code FROM mst_employee WHERE rec_del_status = 1 LIMIT 1")));
$html = $add(array('bio_id' => val("SELECT bio_id FROM mst_employee WHERE rec_del_status = 1 AND bio_id > 0 LIMIT 1")));
check('no name, a used code or a used biometric number refused', $n() == $n0 && told($html, 'already belongs to'), $n() - $n0);
check('a login name of another user refused', told($add(array('login_access' => 1, 'emp_login_name' => 'sales', 'emp_login_password' => 'x')), 'already used') && $n() == $n0);
$add();
$id = val("SELECT MAX(emp_id) FROM mst_employee");
check('saved with its certificate', $n() == $n0 + 1 && val("SELECT emp_cert_name FROM mst_employee_certificate WHERE emp_id = $id") == 'Degree');
$login = array('login_access' => 1, 'emp_login_name' => 'testperson', 'emp_login_password' => 'abc');
$add($login, $id);
$u = row("SELECT * FROM tbl_user WHERE usr_logname = 'testperson'");
check('a login given later belongs to the employee', $u && $u->emp_id == $id && $u->usr_group == 'H' && $u->usr_status == 1);
$add(array('login_access' => 0), $id);
$off = val("SELECT usr_status FROM tbl_user WHERE usr_logname = 'testperson'");
$add($login, $id);
check('login off and on again works, one login only', $off == 0 && val("SELECT CONCAT(COUNT(*), SUM(usr_status)) FROM tbl_user WHERE usr_logname = 'testperson'") == '11', $off);

echo "Salary\n";
$pk = array('SAVE' => 1, 'sal_package_name' => 'TEST PACK', 'sal_period' => 2, 'sal_basic' => 40, 'sal_da' => 25, 'sal_hra' => 25, 'sal_convey' => 10, 'sal_pf' => 12);
$np = function () { return (int)val("SELECT COUNT(*) FROM mst_salary_setting"); };
$p0 = $np();
$pack = function ($x = array()) use ($admin, $pk) { return $admin->post('mst_salary_package_add.php', $x + $pk + $admin->form('mst_salary_package_add.php', 'thisform')); };
$pack(array('sal_basic' => '4x'));
$pack(array('sal_period' => '2 OR 1=1'));
$pack();
$pack();
check('salary package: wrong ones and the second one refused', $np() == $p0 + 1, $np() - $p0);
$sal = function ($x) use ($admin, $id) { $p = "emp_setsalary.php?emp_id=$id"; return $admin->post($p, $x + array('UPDATE' => 1, 'txtHid' => $id, 'sal_id' => 1, 'emp_ot_sal' => 0, 'emp_cl' => 0, 'is_allow_fh' => 1) + $admin->form($p)); };
$sal(array('emp_ctc' => '10a'));
$sal(array('emp_ctc' => '-5'));
check('salary that is not a number refused', val("SELECT COUNT(*) FROM tbl_emp_salary WHERE emp_id = $id") == 0);
$sal(array('emp_ctc' => '15000'));
$sal(array('emp_ctc' => '16000'));
check('new salary is the current one, the old one is kept', val("SELECT CONCAT(COUNT(*), '/', SUM(em_current), '/', MAX(emp_ctc * em_current)) FROM tbl_emp_salary WHERE emp_id = $id") == '2/1/16000.00', val("SELECT CONCAT(COUNT(*), '/', SUM(em_current), '/', MAX(emp_ctc * em_current)) FROM tbl_emp_salary WHERE emp_id = $id"));

echo "Advance and debit note\n";
$give = function ($k, $x = array()) use ($admin, $id, $ledger) {
	$p = ($k == 'advance' ? 'emp_advance_update' : 'emp_debit_note') . ".php?emp_id=$id";
	return $admin->post($p, $x + array('SAVE' => 1, 'txtHid' => $id, $k . '_date' => date('Y-m-d'), $k . '_amount' => '1000', 'ledger_id' => $ledger, 'pay_type' => 'C', $k . '_remarks' => "it's a test") + $admin->form($p));
};
$give('advance', array('advance_amount' => '-100'));
$give('advance', array('advance_amount' => "1); DROP"));
$give('advance', array('ledger_id' => ''));
$give('advance', array('advance_date' => date('Y-m-d', strtotime('+3 days'))));
check('wrong advances refused', val("SELECT COUNT(*) FROM tbl_emp_advance WHERE emp_id = $id") == 0);
$give('advance');
$give('advance', array('advance_amount' => '300'));
$a = $db->query("SELECT * FROM tbl_emp_advance WHERE emp_id = $id ORDER BY advance_id")->fetchAll(PDO::FETCH_OBJ);
check('two advances saved with their accounts', count($a) == 2 && $a[0]->balance_amount == 1000 && val("SELECT SUM(acc_tran_value) FROM tbl_accounts WHERE emp_id = $id") == 1300);
$html = $give('debit');
check('debit note saved, the list opens', val("SELECT debit_amount FROM tbl_emp_debit_note WHERE emp_id = $id") == 1000 && told($html, 'Debit'));
$ded = function ($adv, $amt, $x = array()) use ($admin, $id) {
	$p = "emp_advance_return_payment.php?id=$id";
	return $admin->post($p, $x + array('SAVE' => 1, 'txtHid' => $id, 'emp_id' => $id, 'advance_id' => $adv, 'payment_date' => date('Y-m-d'), 'payment_amount' => $amt, 'payment_remarks' => '') + $admin->form($p));
};
$bal = function () use ($id) { return implode(',', $GLOBALS['db']->query("SELECT ROUND(balance_amount) FROM tbl_emp_advance WHERE emp_id = $id ORDER BY advance_id")->fetchAll(PDO::FETCH_COLUMN)); };
$ded($a[1]->advance_id, 301);
$ded(1, 10);
$ded($a[0]->advance_id, -10);
check('more than the balance, another employee or a minus amount refused', $bal() == '1000,300', $bal());
$ded($a[1]->advance_id, 300);
$ded($a[0]->advance_id, 400, array('atten_month' => $month, 'atten_year' => $year));
check('deductions taken from the right advance', $bal() == '600,0' && val("SELECT advance_status FROM tbl_emp_advance WHERE advance_id = {$a[1]->advance_id}") == 3, $bal());

echo "Attendance\n";
$back = "checkattendance.php?month_id=$month&atten_year=$year&emp_id=$id";
$att = function ($x) use ($admin, $id, $back, $month, $year) { return $admin->post($back, $x + array('emp_id' => $id, 'month_id' => $month, 'atten_year' => $year) + $admin->form($back)); };
$day = date('Y-m-d', mktime(0, 0, 0, $month, 5, $year));
$na = function () use ($id) { return (int)val("SELECT COUNT(*) FROM tbl_attendance WHERE emp_id = $id"); };
$att(array('ADD' => 1, 'attn_date' => $day, 'check_in_time' => '09:10', 'check_out_time' => '05:30'));
$att(array('ADD' => 1, 'attn_date' => date('Y-m-d', strtotime('+2 days')), 'check_in_time' => '09:10', 'check_out_time' => '17:30'));
$att(array('ADD' => 1, 'attn_date' => $day, 'check_in_time' => '', 'check_out_time' => '17:30'));
check('out before in, a day to come or no time refused', $na() == 0, $na());
$att(array('ADD' => 1, 'attn_date' => $day, 'check_in_time' => '09:10', 'check_out_time' => '17:30'));
$html = $att(array('ADD' => 1, 'attn_date' => $day, 'check_in_time' => '09:10', 'check_out_time' => '17:30'));
$t = row("SELECT * FROM tbl_attendance WHERE emp_id = $id");
check('day saved once, minutes right', $na() == 1 && told($html, 'already exists') && $t->late_in == 10 && $t->work_time == 500 && $t->early_out == 0, "$t->late_in $t->work_time");
$att(array('UPDATE' => 1, 'attn_id' => $t->attn_id, 'check_in_time' => '08:50', 'check_out_time' => '18:00', 'is_ot' => 1));
$t = row("SELECT * FROM tbl_attendance WHERE emp_id = $id");
check('day corrected', $t->early_in == 10 && $t->late_in == 0 && $t->late_out == 30 && $t->work_time == 550 && $t->is_ot == 1);
$bad = array();
foreach (array('add', 'update') as $k) {
	$html = $admin->post("inc/cis_ajax/jquery_modal_employee_atte_$k.php", array('id' => $id, 'attn_id' => $t->attn_id, 'date' => $day, 'month' => $month, 'year' => $year));
	if (!preg_match('/name="csrf_token" value="([^"]+)".*?name="form_token" value="([^"]+)"/s', $html, $m)) {
		$bad[] = $k;
	}
}
$admin->post('checkattendance.php', array('csrf_token' => $m[1], 'form_token' => $m[2], 'UPDATE' => 1, 'attn_id' => $t->attn_id, 'emp_id' => $id, 'month_id' => $month, 'atten_year' => $year, 'check_in_time' => '09:00', 'check_out_time' => '17:30', 'is_ot' => 1));
check('the add and the correct box can be saved', !$bad && val("SELECT work_time FROM tbl_attendance WHERE attn_id = $t->attn_id") == 510 && strpos($html, 'checked') !== false, implode(' ', $bad));
$other = row("SELECT attn_id, check_in FROM tbl_attendance WHERE emp_id <> $id ORDER BY attn_id DESC LIMIT 1");
$att(array('UPDATE' => 1, 'attn_id' => $other->attn_id, 'check_in_time' => '01:11', 'check_out_time' => '18:00'));
check('the day of another employee is not changed', val("SELECT check_in FROM tbl_attendance WHERE attn_id = $other->attn_id") == $other->check_in);

echo "Reports\n";
$bad = array();
$db->exec("UPDATE tbl_month_master SET month_master_status = 0 WHERE year = $year AND month = $month");
foreach (array('attendance_report_pf', 'attendance_report_withoutpf', 'attendance_report_ot', 'attendance_report_epf', 'attendance_report', 'checkattendance', 'attendance_new') as $p) {
	foreach (array("month_id=$month&atten_year=$year", 'month_id=x&atten_year=y', 'month_id=13&atten_year=1') as $q) {
		$html = $admin->get("$p.php?$q&emp_id=$id");
		if (strlen($html) < 20000 || told($html, 'Fatal error')) {
			$bad[] = "$p?$q";
		}
	}
}
check('open with a wrong month or without the Month Master', !$bad, implode(' ', $bad));
check('says that the working days are missing', told($admin->get("attendance_report_withoutpf.php?month_id=$month&atten_year=$year"), 'not in the Month Master'));

echo "Issue salary\n";
$issue = function ($x = array()) use ($admin, $id, $ym) {
	preg_match('/csrf-token" content="([^"]+)/', $admin->get('home.php'), $t);
	return $admin->post('issue_salary.php', $x + array('csrf_token' => $t[1], 'emp_id' => $id, 'salary_for' => $ym, 'total_working_days' => 26, 'paid_days' => 26, 'work_days' => 26, 'fh_days' => 0, 'emp_lwp' => 0, 'emp_ctc' => 16000, 'earned_salary' => 16000,
		'basic_salary' => 6400, 'da_salary' => 4000, 'basic_da' => 10400, 'hra_salary' => 4000, 'convay_salary' => 1600, 'epf_amount' => 0, 'advance_amount' => 1000, 'deduction_amount' => 400, 'balance_amount' => 600,
		'debit_amount' => 0, 'debit_deduction_payment' => 0, 'balance_debit_amount' => 0, 'net_amount' => 15600, 'salary_type' => 'WOPF'));
};
$ns = function () use ($id) { return (int)val("SELECT COUNT(*) FROM tbl_emp_monthly_salary WHERE emp_id = $id"); };
$issue(array('deduction_amount' => 0, 'net_amount' => 16000));
$issue(array('net_amount' => 25600));
$issue(array('salary_for' => date('Y-n', strtotime('first day of next month'))));
$issue(array('salary_for' => '2026-13'));
check('old deduction, wrong net amount or wrong month refused', $ns() == 0, $ns());
$html = $issue();
$issue(array('salary_for' => sprintf('%04d-%02d', $year, $month)));
check('salary issued once with its deduction', $ns() == 1 && val("SELECT deduction_amount FROM tbl_emp_monthly_salary WHERE emp_id = $id") == 400, $ns() . ' ' . substr($html, 0, 100));
$ded($a[0]->advance_id, 100, array('atten_month' => $month, 'atten_year' => $year));
check('no more deduction for a month already issued', $bal() == '600,0', $bal());
finish();
