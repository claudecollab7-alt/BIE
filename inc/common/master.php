<?php
// 2026-12-25 checks used by the save of every small master: a must field is filled, the name / code is not used twice

// '' when the record can be saved, else the message for the user
// $fields: column => array(label, typed value); $scope: column => value, the same name is allowed outside it (a city in another district)
function fnMasterError($conn, $table, $id_col, $status_col, $id, $fields, $scope = array())
{
	foreach ($fields as $col => $f) {
		if (trim((string)$f[1]) === '') {
			return 'Please enter the ' . $f[0] . '..!';
		}
	}
	foreach ($scope as $col => $v) {
		if ((int)$v <= 0) {
			return 'Please select the ' . str_replace('_id', '', $col) . '..!';
		}
	}
	$old = $conn->query("SELECT * FROM " . $table . " WHERE " . $id_col . " = " . (int)$id)->fetch(PDO::FETCH_ASSOC);
	if ((int)$id > 0 && (!$old || $old[$status_col] != 1)) {
		return 'This record is deleted, it cannot be changed..!';
	}
	foreach ($fields as $col => $f) {
		$v = trim((string)$f[1]);
		$where = '';
		$same_scope = true;
		foreach ($scope as $c => $x) {
			$where .= " AND " . $c . " = " . (int)$x;
			$same_scope = $same_scope && $old && $old[$c] == $x;
		}
		if ($old && $same_scope && strcasecmp(trim($old[$col]), $v) == 0) {
			continue;	// not changed
		}
		$st = $conn->prepare("SELECT COUNT(*) FROM " . $table . " WHERE " . $col . " = ? AND " . $status_col . " = 1 AND " . $id_col . " <> " . (int)$id . $where);
		$st->execute(array($v));
		if ($st->fetchColumn() > 0) {
			return $f[0] . ' ' . $v . ' already exists..!';
		}
	}
	return '';
}

// a refused save of a master: message, back to the page
function fnMasterRefuse($conn, $msg, $back)
{
	db_rollback($conn);
	fnLogRefused($msg);
	$_SESSION['_msg_err'] = fnMsgText($msg);
	header("location:" . $back);
	die();
}
