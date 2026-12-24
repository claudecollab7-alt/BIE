<?php
// 2026-12-25 money of an employee: advance (emp_advance_update.php), debit note (emp_debit_note.php), deduction of an advance
// (emp_advance_return_payment.php), salary setting (emp_setsalary.php). Checks and saves; each runs inside the caller's transaction
require_once(__DIR__ . '/save_guard.php');

function fnHrText($k)
{
	return isset($_POST[$k]) && !is_array($_POST[$k]) ? trim($_POST[$k]) : '';
}

function fnHrAmount($k, $name)
{
	$v = fnHrText($k);
	if (!is_numeric($v) || $v <= 0) {
		throw new SaveRefused($name . ' must be a number above 0..!');
	}
	return round((float)$v, 2);
}

function fnHrDate($k, $name)
{
	$v = fnHrText($k);
	$t = strtotime($v);
	if ($v == '' || !$t || $t > strtotime(date('Y-m-d')) || $t < strtotime('2015-01-01')) {
		throw new SaveRefused($name . ' is missing or wrong (not after today)..!');
	}
	return date('Y-m-d', $t);
}

function fnHrEmployee($conn, $emp_id)
{
	$e = $conn->query("SELECT emp_id, emp_name, branch_id, ledger_id FROM mst_employee WHERE rec_del_status = 1 AND emp_id = " . (int)$emp_id . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
	if (!$e) {
		throw new SaveRefused('This employee is not there or is deleted..!');
	}
	return $e;
}

function fnHrAccount($conn, $emp_id, $type, $col, $id, $amount, $dr, $cr)
{
	$conn->prepare("INSERT INTO tbl_accounts (acc_date, emp_id, voucher_type, record_type, " . $col . ", acc_tran_value, dr_ledger_id, cr_ledger_id) VALUES (?, ?, ?, 'M', ?, ?, ?, ?)")
		->execute(array(date('Y-m-d'), $emp_id, $type, $id, $amount, $dr, $cr));
}

// advance or debit note given to an employee. $k = advance or debit
function fnHrGive($conn, $k, $emp_id)
{
	$name = $k == 'advance' ? 'Advance' : 'Debit';
	$table = $k == 'advance' ? 'tbl_emp_advance' : 'tbl_emp_debit_note';
	fnSaveLock($conn, 'hr_pay');
	$e = fnHrEmployee($conn, $emp_id);
	$date = fnHrDate($k . '_date', $name . ' Date');
	$amount = fnHrAmount($k . '_amount', $name . ' Amount');
	$ledger = (int)fnHrText('ledger_id');
	if ($conn->query("SELECT COUNT(*) FROM mst_ledger WHERE ledger_status = 1 AND ledger_id = " . $ledger)->fetchColumn() == 0) {
		throw new SaveRefused('Please select the Ledger..!');
	}
	// what each pay mode needs, as on the form
	$need = array('C' => array(), 'Q' => array('pay_chq_no' => 'Cheque No.'), 'B' => array('pay_cardno' => 'Card No.'), 'N' => array('pay_refno' => 'Reference No.'), 'A' => array('pay_refno' => 'Reference No.'));
	$type = fnHrText('pay_type');
	if (!isset($need[$type])) {
		throw new SaveRefused('Please select the Pay Mode..!');
	}
	foreach ($need[$type] as $f => $label) {
		if (fnHrText($f) == '') {
			throw new SaveRefused($label . ' is needed..!');
		}
	}
	$pay = function ($f) use ($need, $type) {
		return isset($need[$type][$f]) ? fnHrText($f) : '';
	};
	$paid_on = $type == 'C' ? '0000-00-00' : fnHrDate('pay_chq_dt', 'Passed Date');
	$finyr = $conn->query("SELECT finyr FROM mst_finyear WHERE finyr_active = 1")->fetchColumn();
	$slno = (int)$conn->query("SELECT MAX(" . $k . "_slno) FROM " . $table . " WHERE pay_finyr = '" . $finyr . "'")->fetchColumn() + 1;
	$conn->prepare("INSERT INTO $table (emp_id, {$k}_slno, {$k}_date, {$k}_amount, return_amount, balance_amount, pay_finyr, ledger_id, pay_type, pay_cardno, pay_refno, pay_chq_no, pay_chq_dt, chq_passed, {$k}_remarks,
		is_current, {$k}_status, update_by, update_dtm) VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, ?, NOW())")
		->execute(array($e->emp_id, $slno, $date, $amount, $amount, $finyr, $ledger, $type, $pay('pay_cardno'), strtoupper($pay('pay_refno')), $pay('pay_chq_no'), $paid_on, $type == 'Q' ? 'NO' : '',
			fnHrText($k . '_remarks'), (int)$_SESSION['_user_id']));
	$id = (int)$conn->lastInsertId();
	fnHrAccount($conn, $e->emp_id, $k == 'advance' ? 'Employee Advance' : 'Employee Debit Note', $k . '_id', $id, $amount, $e->ledger_id, $ledger);
}

// deduction of an advance, by hand or from the salary of a month
function fnHrDeduct($conn, $emp_id)
{
	fnSaveLock($conn, 'hr_pay');
	$e = fnHrEmployee($conn, $emp_id);
	$a = $conn->query("SELECT * FROM tbl_emp_advance WHERE is_current = 1 AND advance_status != 3 AND emp_id = " . (int)$e->emp_id . " AND advance_id = " . (int)fnHrText('advance_id') . " FOR UPDATE")->fetch(PDO::FETCH_OBJ);
	if (!$a) {
		throw new SaveRefused('Please select the advance to deduct from..!');
	}
	$date = fnHrDate('payment_date', 'Date');
	$amount = fnHrAmount('payment_amount', 'Amount');
	if ($amount > $a->balance_amount) {
		throw new SaveRefused('Rs.' . $amount . ' is more than the balance Rs.' . $a->balance_amount . ' of this advance..!');
	}
	$month = (int)fnHrText('atten_month');
	$year = fnHrText('atten_year');
	if ($month > 0 && $conn->query("SELECT COUNT(*) FROM tbl_emp_monthly_salary WHERE salary_status = 1 AND salary_type IN ('WPF', 'WOPF') AND emp_id = " . (int)$e->emp_id . " AND salary_for = '" . (int)$year . "-" . $month . "'")->fetchColumn() > 0) {
		throw new SaveRefused('The salary of this month is already issued, the deduction cannot be added to it..!');
	}
	$finyr = $conn->query("SELECT finyr FROM mst_finyear WHERE finyr_active = 1")->fetchColumn();
	$slno = (int)$conn->query("SELECT MAX(payment_slno) FROM tbl_emp_advance_return_payment WHERE pay_finyr = '" . $finyr . "'")->fetchColumn() + 1;
	$conn->prepare("INSERT INTO tbl_emp_advance_return_payment (emp_id, payment_slno, pay_finyr, advance_id, payment_date, payment_amount, payment_remarks, atten_month, atten_year, payment_status, update_by, update_dtm)
		VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())")
		->execute(array($e->emp_id, $slno, $finyr, $a->advance_id, $date, $amount, fnHrText('payment_remarks'), $month, $month > 0 ? (int)$year : '', (int)$_SESSION['_user_id']));
	$id = (int)$conn->lastInsertId();
	$left = round($a->balance_amount - $amount, 2);
	$conn->prepare("UPDATE tbl_emp_advance SET return_amount = return_amount + ?, balance_amount = ?, advance_status = ?, update_by = ?, update_dtm = NOW() WHERE advance_id = ?")
		->execute(array($amount, $left, $left <= 0 ? 3 : $a->advance_status, (int)$_SESSION['_user_id'], $a->advance_id));
	fnHrAccount($conn, $e->emp_id, 'Employee Advance Deduction', 'advance_deduction_id', $id, $amount, $a->ledger_id, $e->ledger_id);
}

// new salary of an employee: the old row stays as history
function fnHrSalary($conn, $emp_id)
{
	fnSaveLock($conn, 'hr_pay');
	$e = fnHrEmployee($conn, $emp_id);
	$sal_id = (int)fnHrText('sal_id');
	if ($conn->query("SELECT COUNT(*) FROM mst_salary_setting WHERE rec_del_status = 1 AND sal_id = " . $sal_id)->fetchColumn() == 0) {
		throw new SaveRefused('Please select the Salary Package..!');
	}
	$ctc = fnHrText('emp_ctc');
	if ($ctc == '' || $ctc == '0') {	// left empty: the salary stays
		$ctc = $conn->query("SELECT emp_ctc FROM tbl_emp_salary WHERE em_current = 1 AND emp_id = " . (int)$e->emp_id . " ORDER BY em_id DESC LIMIT 1")->fetchColumn();
	}
	foreach (array(array($ctc, 'Salary'), array(fnHrText('emp_ot_sal'), 'OT Salary'), array(fnHrText('emp_cl'), 'Leave With Pay')) as $v) {
		if (!is_numeric($v[0]) || $v[0] < 0 || ($v[1] == 'Salary' && $v[0] <= 0)) {
			throw new SaveRefused($v[1] . ' is missing or not a number..!');
		}
	}
	if (fnHrText('emp_cl') > 31) {
		throw new SaveRefused('Leave With Pay is days in a month, 31 at most..!');
	}
	$conn->exec("UPDATE tbl_emp_salary SET em_current = 0 WHERE emp_id = " . (int)$e->emp_id);
	$conn->prepare("INSERT INTO tbl_emp_salary (emp_id, sal_id, emp_ctc, emp_ot_sal, emp_cl, em_from, em_current, em_remarks, is_allow_fh, em_update_by, em_date_time) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW())")
		->execute(array($e->emp_id, $sal_id, $ctc, fnHrText('emp_ot_sal'), (int)fnHrText('emp_cl'), date('Y-m-d'), fnHrText('em_remarks'), fnHrText('is_allow_fh') == '1' ? 1 : 2, (int)$_SESSION['_user_id']));
	$conn->prepare("UPDATE mst_employee SET emp_ctc = ?, em_id = ? WHERE emp_id = ?")->execute(array($ctc, $conn->lastInsertId(), $e->emp_id));
}

// salary about to be issued: the page may be old, so what it shows is compared with the records. '' when right
function fnHrIssueError($conn, $p)
{
	$emp_id = (int)$p['emp_id'];
	if (!in_array($p['salary_type'], array('WPF', 'WOPF', 'OT'), true) || !preg_match('/^(20\d\d)-0?([1-9]|1[0-2])$/', $p['salary_for'], $m)) {
		return 'The salary month is wrong..!';
	}
	if (sprintf('%04d-%02d', $m[1], $m[2]) > date('Y-m')) {
		return 'The salary of a month to come cannot be issued..!';
	}
	foreach ($p['salary_type'] == 'OT' ? array('ot_amount', 'tiffen_amount', 'total_ot_amount') : array('earned_salary', 'epf_amount', 'deduction_amount', 'debit_deduction_payment', 'net_amount') as $k) {
		if (!isset($p[$k]) || !is_numeric($p[$k])) {
			return 'The salary amounts are not complete, please open the page again..!';
		}
	}
	if ($p['salary_type'] == 'OT') {
		return $p['total_ot_amount'] <= 0 ? 'There is no OT amount to issue..!' : (abs($p['ot_amount'] + $p['tiffen_amount'] - $p['total_ot_amount']) > 1 ? 'The OT amounts do not add up, please open the page again..!' : '');
	}
	$ded = (float)$conn->query("SELECT SUM(payment_amount) FROM tbl_emp_advance_return_payment WHERE emp_id = $emp_id AND atten_month = " . (int)$m[2] . " AND atten_year = " . (int)$m[1])->fetchColumn();
	if (abs($ded - $p['deduction_amount']) > 0.01) {
		return 'The advance deduction of this month is changed (now Rs.' . $ded . '), please open the page again..!';
	}
	if (abs($p['earned_salary'] - $p['epf_amount'] - $p['deduction_amount'] - $p['debit_deduction_payment'] - $p['net_amount']) > 1) {
		return 'The salary amounts do not add up, please open the page again..!';
	}
	return $p['net_amount'] <= 0 ? 'There is no salary to issue..!' : '';
}

// ----- employee form (mst_employee_add.php) and salary package (mst_salary_package_add.php)

// checks before an employee is saved. The browser checked the same, another employee's number or login was never refused
function fnHrEmployeeCheck($conn, $id)
{
	fnSaveLock($conn, 'employee');
	foreach (array('branch_id' => 'branch', 'emp_name' => 'employee name', 'emp_code' => 'employee code') as $f => $label) {
		if (fnHrText($f) == '' || fnHrText($f) === '0') {
			throw new SaveRefused('Please enter the ' . $label . '..!');
		}
	}
	$used = function ($sql, $value) use ($conn, $id) {
		$st = $conn->prepare($sql);
		$st->execute(array($value, $id));
		return $st->fetchColumn();
	};
	if ($used("SELECT emp_name FROM mst_employee WHERE emp_code = ? AND emp_id <> ? AND rec_del_status = 1 LIMIT 1", fnHrText('emp_code')) !== false) {
		throw new SaveRefused('This employee code is already used, please open the form again..!');
	}
	$_REQUEST['bio_id'] = (int)fnHrText('bio_id');
	if ($_REQUEST['bio_id'] > 0 && ($name = $used("SELECT emp_name FROM mst_employee WHERE bio_id = ? AND emp_id <> ? AND rec_del_status = 1 LIMIT 1", $_REQUEST['bio_id'])) !== false) {
		throw new SaveRefused('Biometric number ' . $_REQUEST['bio_id'] . ' already belongs to ' . $name . ', the attendance would go to the wrong person..!');
	}
	if (fnHrText('login_access') == 1) {
		if (fnHrText('emp_login_name') == '' || fnHrText('emp_login_password') == '') {
			throw new SaveRefused('Please enter the login name and the password..!');
		}
		if ($used("SELECT usr_id FROM tbl_user WHERE usr_logname = ? AND (IFNULL(emp_id, 0) = 0 OR emp_id <> ?) LIMIT 1", fnHrText('emp_login_name')) !== false) {
			throw new SaveRefused('This login name is already used, please choose another..!');
		}
	}
}

function fnHrPackageCheck($conn, $id)
{
	fnSaveLock($conn, 'salary_package');
	if (fnHrText('sal_package_name') == '') {
		throw new SaveRefused('Please enter the package name..!');
	}
	if (!in_array(fnHrText('sal_period'), array('1', '2'), true)) {
		throw new SaveRefused('Please choose the salary period..!');
	}
	foreach (array('sal_basic', 'sal_da', 'sal_hra', 'sal_convey', 'sal_pf') as $f) {
		$v = fnHrText($f) == '' ? 0 : fnHrText($f);
		if (!is_numeric($v) || $v < 0) {
			throw new SaveRefused('The amounts must be numbers..!');
		}
		$_REQUEST[$f] = $v;
	}
	$st = $conn->prepare("SELECT COUNT(*) FROM mst_salary_setting WHERE sal_package_name = ? AND sal_period = ? AND sal_id <> ? AND rec_del_status = 1");
	$st->execute(array(fnHrText('sal_package_name'), fnHrText('sal_period'), $id));
	if ($st->fetchColumn() > 0) {
		throw new SaveRefused('Salary Package Name Already Exist..!');
	}
}
