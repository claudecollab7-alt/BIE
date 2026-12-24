<?php
ob_start();

session_start();

require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/access.php");
require_once("../common/revoke.php");
require_once("../common/receipt.php");

$conn = new dbconnect();
$dbconn = new dbhandler();


// 2026-12-24 status and links worked out once; Confirm payment also for an order paid in full after a revoke (it was stuck); credit due date; row numbers go on over the pages;
//            search by the date as shown
// 2026-10-27 search / sort input through fnSqlText / fnSqlColumn / fnSqlDir - a ' in a search box broke the query
// 2026-10-13 all branches for viewers in Task Settings (SALES_RECEIPT W) - was admin or head office
// 2026-10-15 revoke next to a confirmed payment for Revokers (SALES_RECEIPT R) - branch read from the sales order, the join repeats bie_branch_id
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);


## Read value
$draw = $_POST['draw'];
$start = (int)($_POST['start']);
$rowperpage = (int)($_POST['length']); // Rows display per page
$columnIndex = $_POST['order'][0]['column']; // Column index
$columnName = fnSqlColumn($_POST['columns'][$columnIndex]['data']); // Column name
$columnSortOrder = fnSqlDir($_POST['order'][0]['dir']); // asc or desc
$sorts = array('so_refno' => 'a.so_finyr ' . $columnSortOrder . ', a.so_slno', 'so_date' => 'a.so_date ' . $columnSortOrder . ', a.so_id', 'supp_name' => 'd.supp_name', 'quo_refno' => 'b.quo_finyr ' . $columnSortOrder . ', b.quo_slno');
$sortBy = isset($sorts[$columnName]) ? $sorts[$columnName] : 'a.so_id';

$searchByCode = fnSqlText(isset($_POST['searchByCode']) ? $_POST['searchByCode'] : '');
$searchByBranch = isset($_POST['searchByBranch']) ? $_POST['searchByBranch'] : '';
$searchByYear = isset($_POST['searchByYear']) ? $_POST['searchByYear'] : '';

$where = "a.accounts_status = 1";
if (!fnTaskCan('SALES_RECEIPT', 'W')) {
    $where .= " AND a.bie_branch_id = " . (int)$_SESSION['_user_branch'];
}
if ($searchByCode != '') {
    $where .= " AND (d.supp_name LIKE '%" . $searchByCode . "%' OR a.so_refno LIKE '%" . $searchByCode . "%' OR DATE_FORMAT(a.so_date, '%d-%m-%Y') LIKE '%" . $searchByCode . "%')";
}
if ($searchByBranch != '') {
    $where .= " AND a.bie_branch_id = " . (int)$searchByBranch;
}
if ($searchByYear != '') {
    $where .= " AND a.so_finyr = " . (int)$searchByYear;
}

$from = " FROM tbl_sales_order a LEFT JOIN tbl_quotation b ON b.quo_id = a.quo_id LEFT JOIN mst_supplier_new d ON d.supp_id = a.supp_id WHERE " . $where;
$total = (int)$conn->query("SELECT COUNT(*)" . $from)->fetchColumn();
$rows = $conn->query("SELECT a.*, b.quo_refno, d.supp_name, (SELECT IFNULL(SUM(r.pay_amount), 0) FROM tbl_receipt r WHERE r.pay_status = 0 AND r.so_id = a.so_id) AS received" . $from
    . " ORDER BY " . $sortBy . " " . $columnSortOrder . " LIMIT " . $start . "," . $rowperpage)->fetchAll();

$data = array();
$iSno = $start + 1;
foreach ($rows as $row) {
    $credit = in_array((int)$row->pay_status, array(3, 4)) || $row->so_approve_status == 3;
    if ($row->so_cancel_status == 1) {
        $status = array('SO Cancelled', 'danger');
    } elseif ($row->pay_status == 0) {
        $status = array('Processing', 'blue');
    } elseif ($row->bal_value <= 0) {
        $status = array('Completed', 'success');
    } else {
        $status = $credit ? array('Credit Sales', 'warning') : array('Pending', 'grey');
    }
    $sales_status = '<span class="badge bg-' . $status[1] . '">' . $status[0] . '</span>';
    if ($status[0] == 'Credit Sales') {
        $late = $row->pay_status == 4 && $row->so_credit_due_date >= '2000-01-01' && $row->so_credit_due_date < date('Y-m-d');
        $sales_status .= $row->pay_status == 3 ? '<br><small>waiting for approval</small>'
            : ($row->so_credit_due_date >= '2000-01-01' ? '<br><small' . ($late ? ' style="color:red;"' : '') . '>due ' . date('d-m-Y', strtotime($row->so_credit_due_date)) . '</small>' : '');
    }

    $action = '<a href="pay_receipt.php?so_id=' . $row->so_id . '" data-popup="tooltip" title="Pay Receipt"><i class="fa fa-rupee mr-2" style="font-size:16px"></i></a>';
    if ($row->received > 0 && fnReceiptCanConfirm($row)) {
        $action .= '<a href="javascript:;" class="q" data-soid="' . $row->so_id . '" title="Confirm payment"><i class="fa fa-plus"></i></a>';
    } elseif ($row->pay_status == 2) {
        $action .= '<i class="fa fa-plus bg-edit-disabled" title="Payment confirmed"></i>';
    }
    if (in_array((int)$row->pay_status, array(1, 2)) && $row->so_verify_status == 1 && $row->so_status == 1 && $row->so_approve_status == 0 && $row->so_cancel_status == 0) {
        $action .= fnRevokeButton('PAY', $row->so_id, $row->bie_branch_id, 'Revoke', 'badge badge-danger ml-1');
    }
    $data[] = array(
        "sno" => $iSno++,
        "so_refno" => '<a data-toggle="modal" data-target="#modalSalesDets" href="" data-id="' . $row->so_id . '" data-popup="tooltip" title="Sales Details">' . $row->so_refno . '</a>',
        "so_date" => date("d-m-Y", strtotime($row->so_date)),
        "supp_name" => '<b>' . htmlspecialchars((string)$row->supp_name) . '</b>',
        "quo_refno" => '<a href="print_quotation.php?quo_id=' . $row->quo_id . '" target="_blank">' . $row->quo_refno . '</a>',
        "so_value" => $row->item_net_val,
        "bal_value" => $row->bal_value,
        "so_status" => $sales_status,
        "action" => $action
    );
}

##Response
$response = array(
    "draw" => intval($draw),
    "iTotalRecords" => $total,
    "iTotalDisplayRecords" => $total,
    "aaData" => $data
);
echo json_encode($response);
