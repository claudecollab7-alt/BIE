<?php
// What can be opened or saved without a login, or by the wrong user
require 'lib.php';

$anon = new Browser(null);
$out = function ($html) { return strpos($html, 'Login to your account') !== false || strpos($html, 'Session expired') !== false; };

echo "Without a login\n";
foreach (array('mst_user.php', 'mst_users_add.php', 'mst_users_rights.php?usr_id=2', 'grn_add.php?po_id=1', 'quotation.php', 'mng_invoice.php') as $p) {
	check("$p asks for the login", $out($anon->get($p)));
}
$new = array('SAVE' => 1, 'usr_name' => 'x', 'usr_mobile' => '9000000009', 'usr_email' => 'x@test', 'usr_logname' => 'xtest', 'usr_logpwd' => 'x', 'usr_type' => 'A', 'usr_status' => 1, 'usr_access' => 1, 'branch_id' => 1);
$anon->post('mst_users_add.php', $new);
check('no user can be created', val("SELECT COUNT(*) FROM tbl_user WHERE usr_logname = 'xtest'") == 0);
$open = array();
foreach (array('cis_ajax', 'datatable', 'auto') as $d) {
	foreach (glob(dirname(__DIR__) . "/inc/$d/*.php") as $f) {
		if (strpos($f, 'item_search_lib') === false && !preg_match('/[0-9]{8}| - Copy|Untitled/', $f)) {
			$code = $anon->status("inc/$d/" . basename($f), array('id' => 1, 'branch_id' => 1));
			if ($code != 403) {
				$open[] = basename($f) . " $code";
			}
		}
	}
}
check('no data call answers', count($open) == 0, $open);

echo "Staff user\n";
$staff = new Browser('stores');
check('user list is not open without the User menu right', strpos($staff->get('mst_user.php'), 'List of Users</title>') === false);
$admin_pw = val("SELECT usr_logpwd FROM tbl_user WHERE usr_id = 1");
$f = $staff->form('myprofile.php', 'profileForm');
$f['txtHid'] = 1;
$f['usr_mobile'] = '9000000001';
$staff->post('myprofile.php', array('pwd' => 'test', 'conf_pwd' => 'test', 'UPDATE' => 1) + $f);
check('My Profile cannot change the admin', val("SELECT usr_mobile FROM tbl_user WHERE usr_id = 1") != '9000000001' && val("SELECT usr_logpwd FROM tbl_user WHERE usr_id = 1") == $admin_pw);
check('My Profile still saves the own details', val("SELECT usr_mobile FROM tbl_user WHERE usr_id = 6") == '9000000001');
check("another user's login is not given out", $staff->status('inc/cis_ajax/jquery_multi_login.php', array('branch_id' => 1)) == 403);
$staff->post('inc/cis_ajax/jquery_multi_login_direct.php', array('branch_id' => 2));
check('staff cannot switch branch', strpos($staff->get('home.php'), 'Head Office') !== false);
$n = val("SELECT COUNT(*) FROM tbl_item_details") + val("SELECT COUNT(*) FROM tbl_item_stock");
foreach (array('excel_insert.php', 'update_stock.php', 'update_stock%20copy.php', 'test.php') as $p) {
	$staff->get($p);
}
check('old one-time imports do nothing when opened', val("SELECT COUNT(*) FROM tbl_item_details") + val("SELECT COUNT(*) FROM tbl_item_stock") == $n);

echo "Staff user with the User menu right (Rajapalayam has it)\n";
$raj = new Browser('rajapalayam@bie.com');
check('user list opens', strpos($raj->get('mst_user.php'), 'List of Users</title>') !== false);
$raj->post('mst_users_add.php', array('usr_logname' => 'xstaff', 'usr_email' => 'xstaff@test') + $new + $raj->form('mst_users_add.php'));
check('a new user is always staff, never admin', val("SELECT usr_type FROM tbl_user WHERE usr_logname = 'xstaff'") === 'S', val("SELECT usr_type FROM tbl_user WHERE usr_logname = 'xstaff'"));
$raj->post('mst_users_add.php', array('txtHid' => 1, 'UPDATE' => 1, 'usr_name' => 'changed', 'usr_logpwd' => 'x', 'usr_email' => 'z@test') + $raj->form('mst_users_add.php'));
check('an admin user cannot be edited by staff', val("SELECT usr_logpwd FROM tbl_user WHERE usr_id = 1") == $admin_pw);

echo "Admin\n";
$admin = new Browser('admin@bie.com');
$admin->post('inc/cis_ajax/jquery_multi_login_direct.php', array('branch_id' => 2));
check('admin can still switch branch', strpos($admin->get('home.php'), 'Kerala') !== false);
$id = (int)val("SELECT usr_id FROM tbl_user WHERE usr_logname = 'xstaff'");
$admin->post('mst_users_add.php', array('txtHid' => $id, 'UPDATE' => 1, 'usr_name' => 'New name', 'branch_id' => 1, 'usr_mobile' => '9000000009', 'usr_logname' => 'xstaff', 'usr_logpwd' => 'x', 'usr_email' => 'xstaff@test', 'hide_usr_photo' => '') + $admin->form('mst_users_add.php'));
check('admin can edit a user, type stays staff', val("SELECT CONCAT(usr_name, usr_type) FROM tbl_user WHERE usr_id = ?", array($id)) === 'New nameS');
$db->exec("DELETE FROM tbl_user WHERE usr_logname IN ('xstaff', 'xtest')");
$db->exec("UPDATE tbl_user SET usr_logpwd = MD5(CONCAT('" . TEST_PASSWORD . "', ':Tulips2015')) WHERE usr_id IN (1, 6)");

finish();
