<?php
// 2026-12-25 attendance and salary pages: the month in the address, a day added or corrected by hand (checkattendance.php)
require_once(__DIR__ . '/save_guard.php');

// month and year of the page as plain numbers (a wrong one crashed the page); $salary: the month must be in the Month Master,
// without its working days the salary page stopped half way
function fnAttnMonth($conn, $salary = false)
{
	$m = isset($_REQUEST['month_id']) && $_REQUEST['month_id'] != '' ? (int)$_REQUEST['month_id'] : '';
	$y = isset($_REQUEST['atten_year']) && $_REQUEST['atten_year'] != '' ? (int)$_REQUEST['atten_year'] : '';
	$_REQUEST['month_id'] = $m >= 1 && $m <= 12 ? $m : '';
	$_REQUEST['atten_year'] = $y >= 2015 && $y <= 2100 ? $y : '';
	if (isset($_REQUEST['emp_id'])) {
		$_REQUEST['emp_id'] = (int)$_REQUEST['emp_id'] > 0 ? (int)$_REQUEST['emp_id'] : '';
	}
	if ($_REQUEST['month_id'] == '') {
		return;
	}
	if ($_REQUEST['atten_year'] == '') {
		$_REQUEST['atten_year'] = (int)date('Y');
	}
	if ($salary && !isset($_POST['GET_ATTN']) && $conn->query("SELECT COUNT(*) FROM tbl_month_master WHERE month_master_status = 1 AND working_days > 0 AND year = " . $_REQUEST['atten_year'] . " AND month = " . $_REQUEST['month_id'])->fetchColumn() == 0) {
		$_SESSION['_msg_err'] = 'Working days of ' . date('F', mktime(0, 0, 0, $_REQUEST['month_id'], 1)) . ' ' . $_REQUEST['atten_year'] . ' are not in the Month Master, please enter them first..!';
		$_REQUEST['month_id'] = '';
	}
}

// check in / check out of one day. $attn_id 0 = a new day
function fnAttnSave($conn, $attn_id)
{
	fnSaveLock($conn, 'attendance');
	$emp_id = (int)$_POST['emp_id'];
	$in = isset($_POST['check_in_time']) ? strtotime('2000-01-01 ' . $_POST['check_in_time']) : false;
	$out = isset($_POST['check_out_time']) ? strtotime('2000-01-01 ' . $_POST['check_out_time']) : false;
	if (!$in || !$out || date('H:i', $in) == '00:00' || date('H:i', $out) == '00:00') {
		throw new SaveRefused('Please enter the check in and the check out time..!');
	}
	if ($attn_id > 0) {
		$a = $conn->query("SELECT work_date, shift_id FROM tbl_attendance WHERE attn_id = " . (int)$attn_id . " AND emp_id = " . $emp_id)->fetch(PDO::FETCH_OBJ);
		if (!$a) {
			throw new SaveRefused('This attendance is not there any more, please open the page again..!');
		}
		$date = $a->work_date;
		$shift_id = (int)$a->shift_id;
	} else {
		$t = isset($_POST['attn_date']) ? strtotime($_POST['attn_date']) : false;
		if (!$t || $t > time() || $t < strtotime('2015-01-01')) {
			throw new SaveRefused('The date is missing or after today..!');
		}
		$date = date('Y-m-d', $t);
		$shift_id = 1;
		if ($conn->query("SELECT COUNT(*) FROM tbl_attendance WHERE emp_id = " . $emp_id . " AND work_date = '" . $date . "'")->fetchColumn() > 0) {
			throw new SaveRefused('Attendance already exists..!');
		}
	}
	$bio_id = $conn->query("SELECT bio_id FROM mst_employee WHERE emp_id = " . $emp_id)->fetchColumn();
	if ($bio_id === false) {
		throw new SaveRefused('This employee is not there..!');
	}
	$shift = $conn->query("SELECT check_in, check_out, is_nxtday_checkout FROM mst_shifts WHERE shift_id = " . $shift_id)->fetch(PDO::FETCH_OBJ);
	$next = 0;
	if ($out <= $in) {	// 05:30 typed for 17:30 was counted as a full day
		if (!$shift || $shift->is_nxtday_checkout != 1) {
			throw new SaveRefused('The check out time must be after the check in time..!');
		}
		$next = 86400;	// night shift, checked out the next morning
	}
	// minutes early or late against the shift
	$diff = function ($time, $shift_time) {
		return $shift_time == '' ? 0 : (int)((strtotime('2000-01-01 ' . date('H:i:s', $time)) - strtotime('2000-01-01 ' . $shift_time)) / 60);
	};
	$d_in = $diff($in, $shift ? $shift->check_in : '');
	$d_out = $diff($out, $shift ? $shift->check_out : '');
	$v = array('check_in' => date('H:i:s', $in), 'check_out' => date('H:i:s', $out), 'check_in_dtm' => $date . ' ' . date('H:i:s', $in), 'check_out_dtm' => date('Y-m-d', strtotime($date) + $next) . ' ' . date('H:i:s', $out),
		'late_in' => max(0, $d_in), 'early_in' => max(0, -$d_in), 'late_out' => max(0, $d_out), 'early_out' => max(0, -$d_out), 'work_time' => (int)(($out + $next - $in) / 60), 'is_ot' => isset($_POST['is_ot']) ? 1 : 0,
		'manual_update_by' => (int)$_SESSION['_user_id'], 'manual_update_dtm' => date('Y-m-d H:i:s'));
	if ($attn_id > 0) {
		$conn->prepare("UPDATE tbl_attendance SET " . implode(' = ?, ', array_keys($v)) . " = ? WHERE attn_id = " . (int)$attn_id)->execute(array_values($v));
	} else {
		$v += array('emp_id' => $emp_id, 'bio_id' => $bio_id, 'work_date' => $date, 'shift_id' => $shift_id);
		$conn->prepare("INSERT INTO tbl_attendance (" . implode(', ', array_keys($v)) . ") VALUES (" . implode(', ', array_fill(0, count($v), '?')) . ")")->execute(array_values($v));
	}
}
