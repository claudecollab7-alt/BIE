<?php
// 2026-10-13 access checks for approve / verify / reject actions
// 2026-10-13 task roles from Task Settings (mst_task + tbl_task_assign) instead of user ids in the code
// 2026-10-13 named approver also takes a holder for the document's branch

// stop a call the user may not make - ajax gets 403, a page post goes back with a message
function fnAccessDenied($ajax = true, $back = 'home.php')
{
	if ($ajax) {
		http_response_code(403);
		die('Not allowed');
	}
	$_SESSION['_msg_err'] = "You are not allowed to do this..!";
	header("location:" . $back);
	die();
}

// ajax writes need a logged in user and the csrf token
function fnAjaxGuard()
{
	if (empty($_SESSION['_user_id']) || !function_exists('csrf_check_ajax') || !csrf_check_ajax()) {
		fnAccessDenied(true);
	}
}

// 2026-12-23 may the user open this menu page: admin, or the page is ticked in User Rights
// 2026-12-25 a row where sub menu no. = main menu no. was the tick of the main menu itself, it gives no right to that sub menu
function fnMenuCan($url)
{
	if (empty($_SESSION['_user_id'])) {
		return false;
	}
	if (fnTaskIsAdmin()) {
		return true;
	}
	$db = new dbconnect();
	$st = $db->prepare("SELECT COUNT(*) FROM tbl_user_rights r JOIN mst_sub_menu s ON s.sm_id = r.sm_id AND (s.mm_id = r.mm_id OR r.sm_id <> r.mm_id) WHERE r.usr_id = ? AND TRIM(REPLACE(REPLACE(s.sm_url, CHAR(13), ''), CHAR(10), '')) = ?");
	$st->execute(array((int)$_SESSION['_user_id'], $url));
	return $st->fetchColumn() > 0;
}

// 2026-12-23 an admin user's details and rights are changed by an admin only
function fnUserEditGuard($conn, $usr_id)
{
	if (!fnTaskIsAdmin() && db_value($conn, "SELECT usr_type FROM tbl_user WHERE usr_id = :u", array(':u' => (int)$usr_id)) == 'A') {
		fnAccessDenied(false, 'mst_user.php');
	}
}

// admin users can do every task
function fnTaskIsAdmin()
{
	return isset($_SESSION['_user_type']) && $_SESSION['_user_type'] == 'A';
}

// the logged in user's rows, read once per request: [task_code][role] => list of branch ids (0 = all)
function fnTaskRows()
{
	static $rows = null;
	if ($rows !== null) {
		return $rows;
	}
	$rows = array();
	if (empty($_SESSION['_user_id'])) {
		return $rows;
	}
	try {
		$db = new dbconnect();
		$stmt = $db->prepare("SELECT t.task_code, a.task_role, a.branch_id FROM tbl_task_assign a
							  JOIN mst_task t ON t.task_id = a.task_id AND t.task_status = 1
							  WHERE a.usr_id = :u");
		$stmt->execute(array(':u' => (int)$_SESSION['_user_id']));
		foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
			$rows[$r['task_code']][$r['task_role']][] = (int)$r['branch_id'];
		}
	} catch (Exception $e) {
		fnLogError($e);
	}
	return $rows;
}

// can the user act in this role - for the given branch, or for every branch when none is given
// roles: C creator / editor, V verifier, A approver (also rejects), W viewer (sees every branch)
function fnTaskCan($code, $role, $branch_id = null)
{
	if (empty($_SESSION['_user_id'])) {
		return false;
	}
	if (fnTaskIsAdmin()) {
		return true;
	}
	$rows = fnTaskRows();
	$branches = isset($rows[$code][$role]) ? $rows[$code][$role] : array();
	if (in_array(0, $branches, true)) {
		return true;
	}
	return $branch_id !== null && $branch_id !== '' && in_array((int)$branch_id, $branches, true);
}

// branches the user holds the role for: null = every branch (admin or an All row), list of ids, empty = none
function fnTaskBranches($code, $role)
{
	if (empty($_SESSION['_user_id'])) {
		return array();
	}
	if (fnTaskIsAdmin()) {
		return null;
	}
	$rows = fnTaskRows();
	$branches = isset($rows[$code][$role]) ? $rows[$code][$role] : array();
	return in_array(0, $branches, true) ? null : array_values(array_unique($branches));
}

// user saved as the named approver on a new document: an all-branch holder of the role first,
// then one for the document's branch, else the admin
function fnTaskDefaultUser($code, $role, $branch_id = 0)
{
	try {
		$db = new dbconnect();
		$stmt = $db->prepare("SELECT a.usr_id FROM tbl_task_assign a JOIN mst_task t ON t.task_id = a.task_id AND t.task_status = 1
							  WHERE t.task_code = :c AND a.task_role = :r AND a.branch_id IN (0, :b) ORDER BY a.branch_id, a.assign_id LIMIT 1");
		$stmt->execute(array(':c' => $code, ':r' => $role, ':b' => (int)$branch_id));
		$id = $stmt->fetchColumn();
		if ($id) {
			return $id;
		}
		return $db->query("SELECT MIN(usr_id) FROM tbl_user WHERE usr_type = 'A'")->fetchColumn();
	} catch (Exception $e) {
		fnLogError($e);
		return 1;
	}
}
