<?php
	ob_start();
	session_start();

	require_once("../common/dbconnect.php");
	require_once("../common/csrf.php");
	require_once("../common/access.php");
	require_once("../common/indent.php");

	// 2026-10-13 login + csrf; only the table / column pairs the screens use, status set to 0, id bound
	//            - it took table, column and value from the post with no login, so any row of any table could be changed
	// 2026-10-23 a principal or brand still used by items cannot be deleted
	// 2026-11-24 an item with stock or on this year's quotation / sales order cannot be deleted (it went blank on the DC);
	//            item delete needs Task Settings ITEM creator, as the delete link on the list

	// 2026-12-24 the user needs the menu right of the screen the delete link is on (any staff could delete a user, supplier, branch, ...);
	//            a store indent: draft of the own branch only

	fnAjaxGuard();

	// table => array(status column, id column) - the delete links on the list and master screens
	$allowed = array(
		'mst_branch' => array('branch_status', 'branch_id'),
		'mst_brand' => array('brand_status', 'brand_id'),
		'mst_category' => array('category_status', 'category_id'),
		'mst_city' => array('city_status', 'city_id'),
		'mst_color' => array('color_status', 'color_id'),
		'mst_department' => array('rec_del_status', 'department_id'),
		'mst_designation' => array('rec_del_status', 'designation_id'),
		'mst_district' => array('district_status', 'district_id'),
		'mst_division' => array('division_status', 'division_id'),
		'mst_employee' => array('rec_del_status', 'emp_id'),
		'mst_hsn' => array('hsn_status', 'hsn_id'),
		'mst_labour' => array('rec_del_status', 'labour_id'),
		'mst_principal' => array('principal_status', 'principal_id'),
		'mst_salary_setting' => array('rec_del_status', 'sal_id'),
		'mst_state' => array('state_status', 'state_id'),
		'mst_supplier' => array('supp_status', 'supp_id'),
		'mst_supplier_new' => array('supp_status', 'supp_id'),
		'mst_uom' => array('uom_status', 'uom_id'),
		'tbl_dc_package_box' => array('box_status', 'box_id'),
		'tbl_item_details' => array('item_status', 'item_id'),
		'tbl_item_group' => array('status', 'item_group_id'),
		'tbl_month_master' => array('month_master_status', 'auto_id'),
		'tbl_store_indent' => array('si_status', 'si_id'),
		'tbl_user' => array('usr_status', 'usr_id'),
	);

	$delete_id = isset($_POST["id"]) ? $_POST["id"] : '';
	$table = isset($_POST["table"]) ? $_POST["table"] : '';
	$status = isset($_POST["status"]) ? $_POST["status"] : '';
	$where = isset($_POST["where"]) ? $_POST["where"] : '';

	if (!isset($allowed[$table]) || $allowed[$table][0] !== $status || $allowed[$table][1] !== $where) {
		fnAccessDenied(true);
	}

	// table => the screens with its delete link; the masters have the page of their own name
	$screens = array(
		'mst_employee' => array('lst_staff.php', 'lst_labour.php'),
		'mst_salary_setting' => array('lst_salary_package.php'),
		'mst_supplier' => array('lst_supplier.php'),
		'mst_supplier_new' => array('lst_supplier.php', 'lst_customers.php'),
		'tbl_dc_package_box' => array('mst_boxtype.php'),
		'tbl_item_details' => array('lst_item_details.php'),
		'tbl_item_group' => array('lst_item_grouping.php'),
		'tbl_month_master' => array('mst_month_master.php'),
		'tbl_store_indent' => array('store_indent_list.php'),
		'tbl_user' => array('mst_user.php'),
	);
	$pages = isset($screens[$table]) ? $screens[$table] : array($table . '.php');
	if (count(array_filter($pages, 'fnMenuCan')) == 0) {
		fnAccessDenied(true);
	}

	// masters that other records point to: table => array(table, column, its status column, what it is, by whom)
	// 2026-12-25 unit, HSN, category ... too: an item kept the deleted unit or HSN and showed it blank (18 items on live)
	$in_use = array(
		'mst_principal' => array('tbl_item_details', 'item_principal', 'item_status', 'principal', 'item'),
		'mst_brand' => array('tbl_item_details', 'item_brand_make', 'item_status', 'brand', 'item'),
		'mst_uom' => array('tbl_item_details', 'item_uom', 'item_status', 'unit', 'item'),
		'mst_hsn' => array('tbl_item_details', 'item_hsn', 'item_status', 'HSN', 'item'),
		'mst_category' => array('tbl_item_details', 'item_category', 'item_status', 'category', 'item'),
		'mst_division' => array('tbl_item_details', 'item_division', 'item_status', 'division', 'item'),
		'mst_color' => array('tbl_item_details', 'item_color', 'item_status', 'color', 'item'),
		'mst_branch' => array('tbl_user', 'branch_id', 'usr_status', 'branch', 'user'),
		'mst_state' => array('mst_supplier_new', 'state_id', 'supp_status', 'state', 'customer / supplier'),
		'mst_district' => array('mst_supplier_new', 'district_id', 'supp_status', 'district', 'customer / supplier'),
		'mst_city' => array('mst_supplier_new', 'city_id', 'supp_status', 'city', 'customer / supplier'),
		'mst_department' => array('mst_employee', 'department_id', 'rec_del_status', 'department', 'employee'),
		'mst_designation' => array('mst_employee', 'designation_id', 'rec_del_status', 'designation', 'employee'),
		'mst_labour' => array('mst_employee', 'labour_id', 'rec_del_status', 'labour group', 'employee'),
		'mst_salary_setting' => array('tbl_emp_salary', 'sal_id', 'em_current', 'salary package', 'employee'),
	);

	if ($delete_id !== '')
	{
		try
		{
			$conn = new dbconnect();
			if ($table == 'tbl_user') {
				$u = $conn->prepare("SELECT usr_type FROM tbl_user WHERE usr_id = :id");
				$u->execute(array(':id' => $delete_id));
				if ($delete_id == $_SESSION['_user_id'] || ($u->fetchColumn() == 'A' && !fnTaskIsAdmin())) {
					fnAccessDenied(true);
				}
			}
			if ($table == 'tbl_store_indent') {
				$si = $conn->prepare("SELECT * FROM tbl_store_indent WHERE si_id = :id");
				$si->execute(array(':id' => $delete_id));
				$locked = fnIndentLocked($si->fetch(PDO::FETCH_OBJ));
				if ($locked != '') {
					die($locked);
				}
			}
			if (isset($in_use[$table])) {
				$used = $conn->prepare("SELECT COUNT(*) FROM `" . $in_use[$table][0] . "` WHERE `" . $in_use[$table][2] . "` = 1 AND `" . $in_use[$table][1] . "` = :id");
				$used->execute(array(':id' => $delete_id));
				$n = (int)$used->fetchColumn();
				if ($n > 0) {
					http_response_code(409);
					die("This " . $in_use[$table][3] . " is used by " . $n . " " . $in_use[$table][4] . "(s) - it cannot be deleted..!");
				}
			}
			if ($table == 'tbl_item_details') {
				if (!fnTaskCan('ITEM', 'C')) {
					fnAccessDenied(true);
				}
				// 2026-11-24 still in use: stock in any branch, or on a quotation / sales order of the active year that is not
				// cancelled - a deleted item showed blank on the DC and printed documents of those orders
				$why = array();
				$fields = $conn->query("SELECT branch_stock_field FROM mst_branch WHERE branch_stock_field <> ''")->fetchAll(PDO::FETCH_COLUMN);
				$fields = array_filter($fields, function ($f) { return preg_match('/^[a-z_]{1,30}$/', $f); });
				if (count($fields) > 0) {
					$q = $conn->prepare("SELECT SUM(" . implode(' + ', array_map(function ($f) { return "ABS(IFNULL(`" . $f . "`, 0))"; }, $fields)) . ") FROM tbl_item_stock WHERE item_id = :id");
					$q->execute(array(':id' => $delete_id));
					if ((float)$q->fetchColumn() > 0) {
						$why[] = "it has stock";
					}
				}
				$finyr = $conn->query("SELECT finyr FROM mst_finyear WHERE finyr_active = 1 LIMIT 1")->fetchColumn();
				$q = $conn->prepare("SELECT GROUP_CONCAT(DISTINCT s.so_refno ORDER BY s.so_id SEPARATOR ', ') FROM tbl_sales_order_details d
									 JOIN tbl_sales_order s ON s.so_id = d.so_id
									 WHERE d.item_id = :id AND s.so_finyr = :f AND s.so_cancel_status <> 1");
				$q->execute(array(':id' => $delete_id, ':f' => $finyr));
				$sos = (string)$q->fetchColumn();
				if ($sos != '') {
					$why[] = "it is on sales order " . (strlen($sos) > 120 ? substr($sos, 0, 120) . '...' : $sos);
				}
				$q = $conn->prepare("SELECT COUNT(DISTINCT d.quo_id) FROM tbl_quotation_details d JOIN tbl_quotation q ON q.quo_id = d.quo_id
									 WHERE d.item_id = :id AND q.quo_finyr = :f AND q.rec_del_status = 0");
				$q->execute(array(':id' => $delete_id, ':f' => $finyr));
				$nq = (int)$q->fetchColumn();
				if ($nq > 0) {
					$why[] = "it is on " . $nq . " quotation(s) this year";
				}
				if (count($why) > 0) {
					die("This item cannot be deleted - " . implode('; ', $why) . "..!");
				}
			}
			$who = defined('BIE_HR_DELETE') ? ", rec_del_by = " . (int)$_SESSION['_user_id'] . ", rec_del_dtm = '" . date('Y-m-d H:i:s') . "'" : '';
			$stmt = $conn->prepare("UPDATE `" . $table . "` SET `" . $status . "` = 0" . $who . " WHERE `" . $where . "` = :id");
			$stmt->execute(array(':id' => $delete_id));
			if ($table == 'mst_employee') {	// 2026-12-25 the login of a deleted employee kept working
				$conn->prepare("UPDATE tbl_user SET usr_status = 0 WHERE emp_id = :id AND usr_type <> 'A'")->execute(array(':id' => $delete_id));
			}
			echo 1;
		}
		catch(Exception $e)
		{
			fnLogError($e);
			$str= filter_var($e->getMessage(), FILTER_SANITIZE_STRING);
			echo $str;
		}

		$conn=null;
	}

?>
