<?PHP
ob_start();
session_start();

require_once("inc/common/userclass.php");

include_once('package_list_print.php');

isAdmin();
$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-12-24 one loop for every type of box (Wooden Crate was missing); box numbers split on the comma, more than one box showed as one; own branch, viewers or the approver
$obj = $conn->query("SELECT * FROM tbl_dc WHERE dc_id = " . (isset($_REQUEST['dc_id']) ? (int)$_REQUEST['dc_id'] : 0))->fetch(PDO::FETCH_OBJ);
if (!$obj || (!fnTaskCan('DC', 'W') && !fnTaskCan('DC', 'A', $obj->branch_id) && $obj->branch_id != $_SESSION['_user_branch'])) {
    $_SESSION['_msg_err'] = $obj ? "This DC is of another branch..!" : "DC not found..!";
    header("location:dc_list.php");
    die();
}

// what is in each box: type of box, box number, items
$box_list = array();
foreach ($conn->query("SELECT * FROM tbl_package_box_details WHERE dc_id = " . (int)$obj->dc_id . " ORDER BY box_id, pack_id")->fetchAll(PDO::FETCH_OBJ) as $p) {
    $qty = explode(',', $p->pack_item_qty);
    foreach (explode(',', $p->pack_box_no) as $i => $no) {
        $box_list[$p->box_id][trim($no)][] = array($p->item_id, isset($qty[$i]) ? trim($qty[$i]) : '');
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta type="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?php echo PAGE_TITLE; ?> - Package List</title>
    <link rel="icon" href="favicon.ico" type="image/x-icon" />
    <?php include_once("inc/common/css-js.php"); ?>

<script type="text/javascript" src="print_me.js"></script>
</head>

<body>
    <?php include("inc/common/header.php") ?>
    <div class="page-content">
        <?php include("inc/common/sidebar.php") ?>
        <div class="content-wrapper">
            <div class="page-header">
                <div class="breadcrumb-line breadcrumb-line-light header-elements-md-inline">
                    <div class="d-flex">
                        <div class="breadcrumb">
                            <a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i> Home</a>
                            <a href="#" class="breadcrumb-item"> Work Area</a>
                            <span class="breadcrumb-item active">Package List</span>
                        </div>
                        <a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
                    </div>
                </div>
            </div>
            <div class="content pt-0">
                <div class="row">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header bg-pgheader text-white header-elements-inline">
                                <h6 class="card-title">Package List - <?php echo $obj->dc_refno; ?></h6>
                                <div class="header-elements">
                                    <div class="list-icons">
                                        <a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a>
                                        <a class="list-icons-item" href="javascript:PrintPartsNew(new Array('print_content1'),'<?php echo $obj->dc_slno; ?>');" id="print_page" title="Print Package List"><i class="icon-printer2 mr-1"></i></a>
                                        <a class="list-icons-item" href="dc_list.php" title="Dc List"><i class="icon-arrow-left52 mr-2"></i></a>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="invoice" id="print_content1" style="width:100%;">


                                        <?php
                                        foreach ($box_list as $box_id => $nos) {
                                            foreach ($nos as $box_no => $items) {
                                                tbl_header($conn, $obj, $box_id, $box_no);
                                                foreach ($items as $i => $item) {
                                                    tbl_body($conn, $item[0], $item[1], $i + 1);
                                                }
                                                tbl_foot();
                                            }
                                        }
                                        if (count($box_list) == 0) {
                                            echo '<p class="text-center">No packing is entered on this DC.</p>';
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php include("inc/common/footer.php") ?>
        </div>
    </div>
</body>

</html>