<?php
ob_start();

session_start();

require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");
require_once("../common/access.php");
require_once("../common/so.php");

$conn = new dbconnect();
$dbconn = new dbhandler();


// 2026-12-24 status and links worked out once: a cancelled or rejected order with credit days showed as Approved, a second DC in draft showed as Despatched;
//            row numbers go on over the pages, search by the date as shown, edit and DC links in the own branch only, cancel until a DC is made
// 2026-11-03 dispatched / ordered qty shown via fnQty (part qty)
// 2026-10-27 search / sort input through fnSqlText / fnSqlColumn / fnSqlDir - a ' in a search box broke the query
// 2026-10-26 DC / invoice / qty / quotation lookups read once for the page's SOs, not about 11 queries per SO
// 2026-10-13 all branches for viewers in Task Settings (SALES_ORDER W) - was admin or head office
// 2026-10-13 cancel link for Sales Order Cancel in Task Settings (SO_CANCEL A) - was admin
// ini_set('display_errors', '1');
//  ini_set('display_startup_errors', '1');
//  error_reporting(E_ALL);

## Read value
$draw = $_POST['draw'];
$row = (int)($_POST['start']);
$rowperpage = (int)($_POST['length']); // Rows display per page
$columnIndex = $_POST['order'][0]['column']; // Column index
$columnName = fnSqlColumn($_POST['columns'][$columnIndex]['data']); // Column name
$columnSortOrder = fnSqlDir($_POST['order'][0]['dir']); // asc or desc
$sorts = array('so_refno' => 'a.so_finyr ' . $columnSortOrder . ', a.so_slno', 'so_date' => 'a.so_date', 'so_value' => 'a.item_net_val', 'dc_status' => 'a.dc_status', 'so_status' => 'a.so_status');
$sortBy = isset($sorts[$columnName]) ? $sorts[$columnName] : $columnName;
$searchValue = fnSqlText($_POST['search']['value']); // Search value


$searchByCode = fnSqlText(isset($_POST['searchByCode']) ? $_POST['searchByCode'] : '');
$searchByBranch = fnSqlText(isset($_POST['searchByBranch']) ? $_POST['searchByBranch'] : '');
$searchByYear = fnSqlText(isset($_POST['searchByYear']) ? $_POST['searchByYear'] : '');




$searchQuery = " ";

if ($searchByCode != '') {
    $searchQuery .= " and (d.supp_name like '%" . $searchByCode . "%' OR a.so_refno like '%" . $searchByCode . "%'  OR DATE_FORMAT(a.so_date, '%d-%m-%Y') like '%" . $searchByCode . "%') ";
}
if ($searchByBranch != '') {
    
    $searchQuery .= " and (a.bie_branch_id = " . (int)$searchByBranch . ") ";
}
if ($searchByYear != '') {
    
    $searchQuery .= " and (a.so_finyr = " . (int)$searchByYear . ") ";
}

if (fnTaskCan('SALES_ORDER', 'W'))
{

    $sel = $conn->query("SELECT count(*) as allcount FROM tbl_sales_order as a
    LEFT JOIN  mst_supplier_new as d ON a.supp_id = d.supp_id 
    WHERE a.accounts_verify_status = 0 " . $searchQuery);
    $records = $sel->fetch();
    $totalRecords = $records->allcount;

    $sel = $conn->query("SELECT count(*) as allcount FROM tbl_sales_order as a 
    LEFT JOIN  mst_supplier_new as d ON a.supp_id = d.supp_id 
    WHERE a.accounts_verify_status = 0 " . $searchQuery);
    $records = $sel->fetch();
    $totalRecordwithFilter = $records->allcount;


    $cusQuery = "SELECT a.*, b.quo_refno, c.branch_name, c.branch_add2, d.supp_name from tbl_sales_order as a  LEFT JOIN tbl_quotation as b ON  b.quo_id = a.quo_id  LEFT JOIN mst_customer_branch as c  ON a.branch_id = c.branch_id LEFT JOIN mst_supplier_new as d  ON a.supp_id = d.supp_id 
    where a.accounts_verify_status = 0 " . $searchQuery . " order by " . $sortBy . " " . $columnSortOrder . " limit " . $row . "," . $rowperpage;
}
else{

    $sel = $conn->query("SELECT count(*) as allcount FROM tbl_sales_order as a
    LEFT JOIN  mst_supplier_new as d ON a.supp_id = d.supp_id 
    WHERE a.accounts_verify_status = 0 AND a.bie_branch_id='".$_SESSION['_user_branch']."' " . $searchQuery);
    $records = $sel->fetch();
    $totalRecords = $records->allcount;

    $sel = $conn->query("SELECT count(*) as allcount FROM tbl_sales_order as a 
    LEFT JOIN  mst_supplier_new as d ON a.supp_id = d.supp_id 
    WHERE a.accounts_verify_status = 0 AND a.bie_branch_id='".$_SESSION['_user_branch']."' " . $searchQuery);
    $records = $sel->fetch();
    $totalRecordwithFilter = $records->allcount;


    $cusQuery = "SELECT a.*, b.quo_refno, c.branch_name, c.branch_add2, d.supp_name from tbl_sales_order as a  LEFT JOIN tbl_quotation as b ON  b.quo_id = a.quo_id  LEFT JOIN mst_customer_branch as c  ON a.branch_id = c.branch_id LEFT JOIN mst_supplier_new as d  ON a.supp_id = d.supp_id 
    WHERE a.accounts_verify_status = 0 AND a.bie_branch_id='".$_SESSION['_user_branch']."' " . $searchQuery . " order by " . $sortBy . " " . $columnSortOrder . " limit " . $row . "," . $rowperpage;

}

  
$cusRecords = $conn->query($cusQuery);
$so_page = $cusRecords->fetchAll();
$data = array();

// lookups for the SOs on this page in one query each - item count, qty, DCs, dispatched qty, invoices, quotation no.
$so_ids = array(0);
foreach ($so_page as $r) {
    $so_ids[] = (int)$r->so_id;
}
$in = implode(',', array_unique($so_ids));
$m_items = $dbconn->GetMap("SELECT so_id, COUNT(*) FROM tbl_sales_order_details WHERE so_id IN ($in) GROUP BY so_id");
$m_qty = $dbconn->GetMap("SELECT so_id, SUM(so_qty) FROM tbl_sales_order_details WHERE so_id IN ($in) GROUP BY so_id");
// the DC not approved yet (only one at a time), and the qty on approved DCs
$m_dc_open = $dbconn->GetMap("SELECT so_id, IF(dc_verify_status = 1 AND dc_approve_status = 0, -dc_id, dc_id) FROM tbl_dc WHERE dc_status = 1 AND dc_approve_status <> 1 AND so_id IN ($in) ORDER BY dc_id");
$m_dispatch = $dbconn->GetMap("SELECT d.so_id, SUM(dd.dc_dispatch_qty) FROM tbl_dc d JOIN tbl_dc_details dd ON dd.dc_id = d.dc_id
    WHERE d.dc_status = 1 AND d.dc_approve_status = 1 AND d.so_id IN ($in) GROUP BY d.so_id");
$m_has_dc = $dbconn->GetMap("SELECT so_id, COUNT(*) FROM tbl_dc WHERE dc_status = 1 AND so_id IN ($in) GROUP BY so_id");
$m_inv = $dbconn->GetMap("SELECT so_id, GROUP_CONCAT(inv_id,'~',inv_slno,'~',inv_refno ORDER BY inv_id) FROM tbl_invoice WHERE so_id IN ($in) GROUP BY so_id");

$iSno = $row + 1;
foreach ($so_page as $row) {
    $own = $row->bie_branch_id == $_SESSION['_user_branch'];	// changed and despatched in its own branch
    $del_item = $dbconn->MapValue($m_items, $row->so_id, 0);
    $quotation_link = '<a href="print_quotation.php?quo_id=' . $row->quo_id . '" target="_blank">' . $row->quo_refno . '</a>';

    list($text, $colour) = fnSoStatus($row);
    $so_status = '<span class="badge bg-' . $colour . '">' . $text . '</span>';
    $note = $text == 'Cancelled' ? $row->so_cancel_reason : ($text == 'Approval Rejected' ? $row->so_remarks : '');
    if ($note != '') {
        $so_status .= '<br>' . htmlspecialchars($note);
    }
    if ($text == 'Approved' && $row->so_credit_days > 0) {
        $so_status .= '<br><small style="color:red;">Credit Sales</small>';
    }

    $edit_link = $own && fnSoLocked($row) == ''
        ? '<a href="gen_so.php?so_id=' . $row->so_id . '" data-popup="tooltip" title="Edit"><i class="icon-pencil5 bg-edit mr-2"></i></a>'
        : '<a href="javascript:;" data-popup="tooltip" title="Edit"><i class="icon-pencil5 bg-edit-disabled mr-2"></i></a>';
    $so_print = '<a href="print_sales_order.php?so_id=' . $row->so_id . '" class="tip" title="Print Sales Order"><i class="icon-printer bg-edit mr-2"></i></a>';

    // despatch: qty on approved DCs of the qty ordered, and the link to the next DC or to the one still open
    $dc_add_link = $full_dc = $item_status = '';
    if ($text == 'Approved') {
        $total = (float)$dbconn->MapValue($m_qty, $row->so_id, 0);
        $sent = (float)$dbconn->MapValue($m_dispatch, $row->so_id, 0);
        $open = (int)$dbconn->MapValue($m_dc_open, $row->so_id, 0);   // minus: waiting for approval
        $full = $total - $sent < 0.0005;
        $full_dc = '<span class="badge bg-success">' . fnQty($sent) . ' / ' . fnQty($total) . '</span>';
        $item_status = $full ? '<span class="badge bg-success">Despatched</span>' : ($sent > 0 ? '<span class="badge bg-secondary">Partially Despatched</span>' : '<span class="badge bg-primary">Processing</span>');
        $dc_url = $open > 0 ? 'dc_id=' . $open : 'so_id=' . $row->so_id;
        $dc_add_link = $own && $open >= 0 && (!$full || $open > 0)
            ? '<a href="dc_add.php?' . $dc_url . '" class="tip" title="Generate DC"><i class="fas fa-truck"></i></a>'
            : '<a href="javascript:;" class="tip disable" title="Generate DC"><i class="fas fa-truck bg-edit-disabled"></i></a>';
    }

    $so_refno = '<a data-toggle="modal" data-target="#modalSalesDets" href="" data-id="'.$row->so_id.'" data-popup="tooltip" title="Sales Details">'.$row->so_refno.'</a>';

    $reject_link = '';
    if (fnTaskCan('SO_CANCEL', 'A', $row->bie_branch_id)) {
        $reject_link = $row->so_cancel_status == 0 && !$dbconn->MapValue($m_has_dc, $row->so_id, 0)
            ? '<a data-toggle="modal" data-target="#modalRejectDets" href="" data-id="' . $row->so_id . '" data-popup="tooltip" title="Cancel Sales Order"><i class="icon-bin bg-delete px-2 mr-2"></i></a>'
            : '<a href="javascript:;" class="tip disable" title="Cancel Sales Order"><i class="icon-bin bg-delete-disabled px-2 mr-2"></i></a>';
    }

    $invoice_nos="";

    $inv_data = $dbconn->MapValue($m_inv, $row->so_id, null);

    if($inv_data !="")
    {
        $inv_dets = explode(",",$inv_data);
        foreach ($inv_dets as $value) {
            $ind_inv_dets = explode("~",$value);
            
            $invoice_nos .=  ($invoice_nos == '' ? '' : ',<br>') . '<a target="_blank" href="quo_invoice_print.php?inv_id='.$ind_inv_dets[0].'" title="'.$ind_inv_dets[2].'">'.$ind_inv_dets[1].'</a>';
        }
    }

   
    
    $data[] = array(
        "sno" => $iSno,
        "so_refno" => $so_refno,
        "so_date" => date("d-m-Y", strtotime($row->so_date)),
        "supp_name" => '<b>' . $row->supp_name . '</b><br><small>' . $row->branch_name . '<br></small>' . $row->branch_add2 . '',
        "quo_refno" => $quotation_link,
        "so_value" => $row->item_net_val,
        "bal_value" => $row->bal_value,
        "del_item" => $del_item,
        "so_status" => $so_status,
        "invoice_nos" => $invoice_nos,
        "full_dc"=>$full_dc,
        "dc_status"=>$item_status,
        "action" => $edit_link . $so_print . $dc_add_link . $reject_link

    );
    $iSno++;
}

##Response
$response = array(
    "draw" => intval($draw),
    "iTotalRecords" => $totalRecords,
    "iTotalDisplayRecords" => $totalRecordwithFilter,

    "aaData" => $data
);
echo json_encode($response);
