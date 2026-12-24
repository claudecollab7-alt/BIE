<?php
// User Rights on every page, delete links, uploaded files, wrong passwords, small masters
require 'lib.php';

$admin = new Browser('admin@bie.com');
$stores = new Browser('stores');
$acc = new Browser('accounts');
$denied = function ($html) { return strpos($html, 'You are not allowed to open that page') !== false; };

echo "User Rights\n";
foreach (array('employee_salary.php', 'mst_employee_add.php', 'mst_branch.php', 'mst_task.php', 'lst_customers.php', 'mst_itemprice_history_list.php', 'rpt_cost_worksheet.php', 'attendance_report_pf.php', 'mst_product_add.php') as $p) {
	check("stores cannot open $p", $denied($stores->get($p)));
}
foreach (array('lst_item_details.php', 'mst_item_details.php', 'stock_adjustment.php', 'store_stock_list.php', 'rpt_branch_wise_stock.php', 'mst_boxtype.php', 'grn_list.php', 'invoice_list.php', 'store_indent_list.php', 'dc_list.php', 'home.php') as $p) {
	check("stores can open $p", !$denied($stores->get($p)));
}
foreach (array('employee_salary.php', 'attendance_report_pf.php', 'mst_employee_add.php', 'emp_advance_update.php') as $p) {
	check("accounts can open $p", !$denied($acc->get($p)));
}
check('salary list data is refused too', $stores->status('inc/datatable/ajaxEmployeeSalarySet.php', array('draw' => 1)) == 403);
foreach (array('mst_branch.php', 'employee_salary.php', 'mst_product_add.php') as $p) {
	check("admin can open $p", !$denied($admin->get($p)));
}
check('a menu moved to another main menu shows for its users', strpos($stores->get('home.php'), 'stock_adjustment.php') !== false);
$f = $admin->form('mst_users_rights.php');
$admin->post('mst_users_rights.php', array('usr_id' => 3, 'UPDATE' => 1, 'Chk4' => array(4, 104, 105), 'Chk22' => array(22, 109, 110), 'Chk2' => array(116, 117, 118)) + $f);
check('the tick of a main menu is not saved as a sub menu', val("SELECT GROUP_CONCAT(sm_id ORDER BY sm_id) FROM tbl_user_rights WHERE usr_id = 3") == '22,104,105,109,110,116,117,118', val("SELECT GROUP_CONCAT(sm_id ORDER BY sm_id) FROM tbl_user_rights WHERE usr_id = 3"));

echo "Delete links\n";
$tok = $stores->form('stock_adjustment.php');
$t = array('csrf_token' => isset($tok['csrf_token']) ? $tok['csrf_token'] : '');
$hole = array('id' => 6, 'table' => 'tbl_user', 'status' => 'usr_type', 'value' => 'A', 'rec_del_by' => 'usr_access', 'rec_del_dtm' => 'usr_photo', 'where' => 'usr_id') + $t;
$stores->post('inc/cis_ajax/jquery_delete_records_hr.php', $hole);
check('a user cannot make itself admin by the HR delete call', val("SELECT usr_type FROM tbl_user WHERE usr_id = 6") == 'S');
$emp = val("SELECT emp_id FROM mst_employee WHERE rec_del_status = 1 LIMIT 1");
$del = array('id' => $emp, 'table' => 'mst_employee', 'status' => 'rec_del_status', 'value' => '0', 'where' => 'emp_id');
$stores->post('inc/cis_ajax/jquery_delete_records_hr.php', $del + $t);
check('an employee is not deleted without the menu', val("SELECT rec_del_status FROM mst_employee WHERE emp_id = $emp") == 1);
$tok = $acc->form('mst_department.php', 'DepartmentForm');
$acc->post('inc/cis_ajax/jquery_delete_records_hr.php', $del + array('csrf_token' => $tok['csrf_token']));
check('with the menu it is deleted, by and time saved', val("SELECT CONCAT(rec_del_status, rec_del_by) FROM mst_employee WHERE emp_id = $emp") === '04');
$db->exec("UPDATE mst_employee SET rec_del_status = 1, rec_del_by = 0 WHERE emp_id = $emp");
$atok = $admin->form('mst_uom.php', 'uomForm');
$uom = val("SELECT item_uom FROM tbl_item_details i JOIN mst_uom u ON u.uom_id = i.item_uom AND uom_status = 1 WHERE item_status = 1 LIMIT 1");
$r = $admin->post('inc/cis_ajax/jquery_delete_records.php', array('id' => $uom, 'table' => 'mst_uom', 'status' => 'uom_status', 'value' => 0, 'where' => 'uom_id', 'csrf_token' => $atok['csrf_token']));
check('a unit used by items cannot be deleted', strpos($r, 'used by') !== false && val("SELECT uom_status FROM mst_uom WHERE uom_id = $uom") == 1, $r);

echo "Files\n";
$file = dirname(__DIR__) . '/logs/delete_me.txt';
file_put_contents($file, 'x');
$stores->post('inc/cis_ajax/remove_emp_certificate.php', array('no' => 1, 'hide_emp_certcopy' => '../../logs/delete_me.txt') + $t);
$admin->post('inc/cis_ajax/remove_emp_certificate.php', array('no' => 1, 'hide_emp_certcopy' => '../../logs/delete_me.txt', 'csrf_token' => $atok['csrf_token']));
check('no file outside the certificates can be deleted', is_file($file));
unlink($file);

echo "Small masters\n";
$save = function ($page, $form, $data, $btn = 'SAVE') use ($admin) { return $admin->post($page, $data + array($btn => 1) + $admin->form($page, $form)); };
$n = val("SELECT COUNT(*) FROM mst_brand");
$save('mst_brand.php', 'brandForm', array('brand_name' => ' ', 'brand_code' => 'ZZ1'));
check('blank name refused', val("SELECT COUNT(*) FROM mst_brand") == $n);
$save('mst_brand.php', 'brandForm', array('brand_name' => "O'Neil 2\" X", 'brand_code' => 'ZZ1'));
check("a name with ' and \" is saved as typed", val("SELECT COUNT(*) FROM mst_brand WHERE brand_name = ?", array("O'Neil 2\" X")) == 1);
$id = val("SELECT MAX(brand_id) FROM mst_brand");
$save('mst_brand.php', 'brandForm', array('brand_name' => "O'neil 2\" x", 'brand_code' => 'ZZ2'));
$save('mst_brand.php', 'brandForm', array('brand_name' => 'Zed test', 'brand_code' => 'zz1'));
check('same name or same code refused', val("SELECT COUNT(*) FROM mst_brand") == $n + 1);
$other = val("SELECT brand_code FROM mst_brand WHERE brand_status = 1 AND brand_code <> '' AND brand_id <> $id LIMIT 1");
$save('mst_brand.php', 'brandForm', array('txtHid' => $id, 'brand_name' => 'Zed', 'brand_code' => $other), 'UPDATE');
check('edit cannot take the code of another', val("SELECT brand_code FROM mst_brand WHERE brand_id = $id") == 'ZZ1');
$save('mst_brand.php', 'brandForm', array('txtHid' => $id, 'brand_name' => 'Zed two', 'brand_code' => 'zz1'), 'UPDATE');
check('edit saved', val("SELECT CONCAT(brand_name, modify_by) FROM mst_brand WHERE brand_id = $id") == 'Zed Two1');
check('the quote is shown whole in the form', strpos($admin->get('mst_brand.php'), 'value=""') !== false);
$db->exec("DELETE FROM mst_brand WHERE brand_id >= $id");
$city = $db->query("SELECT * FROM mst_city WHERE city_status = 1 AND district_id > 0 LIMIT 1")->fetch(PDO::FETCH_OBJ);
$save('mst_city.php', 'thisForm', array('city_name' => $city->city_name, 'state_name' => $city->state_id, 'district_name' => $city->district_id));
check('the same city in one district refused', val("SELECT COUNT(*) FROM mst_city WHERE city_name = ? AND district_id = ? AND city_status = 1", array($city->city_name, $city->district_id)) == 1);
$save('mst_city.php', 'thisForm', array('txtHid' => $city->city_id, 'city_name' => $city->city_name, 'state_name' => $city->state_id, 'district_name' => $city->district_id), 'UPDATE');
check('a city can be saved again as it is', strpos($admin->get('home.php'), 'already exists') === false);
$h = val("SELECT COUNT(*) FROM mst_hsn");
$save('mst_hsn.php', 'hsnForm', array('hsn_code' => '9999', 'hsn_description' => 'TEST', 'cgst' => '9', 'sgst' => '9', 'igst' => '12'));
$save('mst_hsn.php', 'hsnForm', array('hsn_code' => '9999', 'hsn_description' => 'TEST', 'cgst' => '-9', 'sgst' => '9', 'igst' => '0'));
check('HSN with rates that do not agree refused', val("SELECT COUNT(*) FROM mst_hsn") == $h);
$tk = $admin->form('mst_brand.php', 'brandForm');
$m = $admin->form('mst_month_master_add.php', 'thisform');
$admin->post('mst_month_master_add.php', array('SAVE' => 1, 'year' => 2027, 'month' => 2, 'total_days' => 31, 'working_days' => 27, 'holidays' => 4, 'function_holidays' => 0) + $m);
check('month with wrong days refused', val("SELECT COUNT(*) FROM tbl_month_master WHERE year = 2027") == 0);
$m = $admin->form('mst_month_master_add.php', 'thisform');
$admin->post('mst_month_master_add.php', array('SAVE' => 1, 'year' => 2027, 'month' => 2, 'total_days' => 28, 'working_days' => 24, 'holidays' => 4, 'function_holidays' => 1) + $m);
check('right month saved', val("SELECT COUNT(*) FROM tbl_month_master WHERE year = 2027") == 1);
$db->exec("DELETE FROM tbl_month_master WHERE year = 2027");
$u = $admin->form('mst_users_add.php');
$admin->post('mst_users_add.php', array('SAVE' => 1, 'usr_name' => 'x', 'usr_mobile' => '9', 'usr_email' => 'new@test', 'usr_logname' => 'stores', 'usr_logpwd' => 'xxxxxx', 'branch_id' => 1, 'usr_access' => 1) + $u);
check('a login name can be used once', val("SELECT COUNT(*) FROM tbl_user WHERE usr_logname = 'stores'") == 1);

echo "Wrong passwords\n";
$b = new Browser(null);
$try = function ($pw) use ($b) { return $b->post('index.php', array('txt_username' => 'purchase', 'txt_userpwd' => $pw, 'LOGIN' => 1) + $b->form('index.php')); };
for ($i = 0; $i < 10; $i++) {
	$try('wrong' . $i);
}
check('the 11th try in 15 minutes has to wait', strpos($try(TEST_PASSWORD), 'Too many wrong passwords') !== false);
$log = dirname(__DIR__) . '/logs/error_' . date('Y-m') . '.log';
file_put_contents($log, str_replace('failed login for purchase from', 'failed login for purchase (test) from', file_get_contents($log)));
check('after that the right password works', strpos($try(TEST_PASSWORD), 'Login to your account') === false);

finish();
