<?PHP
ob_start();
session_start();
require_once("inc/common/userclass.php");
require_once("inc/common/save_guard.php");
require_once("inc/common/invoice.php");
require_once("inc/common/so.php");

isAdmin();
$conn = new dbconnect();
$dbconn = new dbhandler();
// 2026-12-24 the saves are in inc/common/so.php: items, prices and total from the approved quotation (not from the page), number kept on an edit, own branch,
//            edit lock, same-time edit warning. Sales Order Ref was never saved. A rejected sales order goes to the approver again
// 2026-11-03 part qty (0.5, 1.25 - up to 3 decimals) shown without trailing zeros (fnQty); qty columns are decimal (db/post_upload_031126.sql)

// 2026-09-24 csrf token check + transaction rollback on all post handlers
// 2026-09-24 try/catch added, handlers had none before
// 2026-10-07 posted row counts via fnRowCount() - count() on a single value is fatal on php 8

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

fnSoPost($conn);

list($so, $quo) = fnSoOpen($conn);
$so_id = $so ? (int)$so->so_id : 0;
$supp_id = (int)($so ? $so->supp_id : $quo->supp_id);
$branch_id = (int)($so ? $so->branch_id : $quo->branch_id);
$rejected = $so && $so->so_status == 4;
list($item_sql, $charge_sql) = fnSoSql($so_id, $quo ? $quo->quo_id : 0);
$stock_field = db_value($conn, "SELECT branch_stock_field FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$_SESSION['_user_branch']));
$money = function ($v) { return number_format((float)$v, 2, '.', ''); };
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0" />
    <title><?php echo PAGE_TITLE; ?> - Sales Order</title>
    <link href="css/main.css" rel="stylesheet" type="text/css" />

    <?php include_once("inc/common/css-js.php"); ?>

</head>

<body>
    <?php include("inc/common/header.php") ?>
    <!-- /main navbar -->
    <!-- Page content -->
    <div class="page-content">
        <!-- Main sidebar -->
        <?php include("inc/common/sidebar.php") ?>
        <!-- Main content -->
        <div class="content-wrapper">
            <!-- Page header -->
            <div class="page-header">
                <div class="breadcrumb-line breadcrumb-line-light header-elements-md-inline">
                    <div class="d-flex">
                        <div class="breadcrumb">
                            <a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i>Home</a>
                            <a href="#" class="breadcrumb-item"> Sales</a>
                            <span class="breadcrumb-item active">Sales Order</span>
                        </div>
                        <a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
                    </div>
                </div>
            </div>
            <!-- This Form UI Starts here --->
            <div class="content pt-0">
                <div class="row">
                    <div class="col-md-12">
                        <form name='thisForm' id="validate" class="form-horizontal" method='post' action="gen_so.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
                        	<?php csrf_fields('gen_so'); ?>
                            <?php fnEditStampField($conn, 'SO', $so_id); ?>
                            <input type="hidden" name="quo_id" id="quo_id" value="<?php echo $quo ? (int)$quo->quo_id : 0; ?>">
                            <fieldset>
                                <div class="card">
                                    <div class="card-header bg-pgheader text-white header-elements-inline">
                                        <h6 class="card-title">Sales Order<?php echo $so ? ' - ' . $so->so_refno : ''; ?></h6>
                                        <div class="header-elements">
                                            <div class="list-icons">
                                                <a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a>
                                                <a class="list-icons-item" href="lst_sales_order.php" title="Sales Order List"><i class="icon-arrow-left52 mr-2"></i></a>
                                                <a class="list-icons-item" data-action="fullscreen"></a>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-body">
<?php if ($rejected) { ?>
                                        <div class="alert alert-danger">Rejected: <?php echo htmlspecialchars($so->so_remarks); ?></div>
<?php } ?>
                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">Sales Order No</label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" id="so_no" style="font-size: 16px; color: blue; font-weight: bold;" value="<?php echo $so ? $so->so_refno : 'New (number is given when saved)'; ?>" readonly />
                                            </div>
                                            <label class="col-lg-2 col-form-label">Date <span class="text-mandatory"> *</span></label>
                                            <div class="col-lg-4">
                                                <input type="date" name="so_date" id="so_date" class="form-control" min="<?php echo $so ? min($so->so_date, $quo ? $quo->quo_date : $so->so_date) : $quo->quo_date; ?>" max="<?php echo date('Y-m-d'); ?>" value="<?php echo $so ? $so->so_date : date('Y-m-d'); ?>" />
                                            </div>
                                        </div>

                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">Customer</label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" id="supp_name" readonly value="<?php echo htmlspecialchars(db_value($conn, "SELECT supp_name FROM mst_supplier_new WHERE supp_id = :s", array(':s' => $supp_id))); ?>" />
                                            </div>
                                            <label class="col-lg-2 col-form-label">Branch</label>
                                            <div class="col-lg-4">
                                                <select name="select_branch_id" id="select_branch_id" class="select select-search">
                                                    <option value="0">-- Select Branch --</option>
                                                    <?php echo $dbconn->fnFillComboFromTable_Where("branch_id", "CONCAT(branch_name,' - ',branch_add2)", "mst_customer_branch", "branch_id", " WHERE supp_id = " . $supp_id . " AND (branch_status = '1' OR branch_id = " . $branch_id . ")"); ?>
                                                </select>
                                                <script>document.thisForm.select_branch_id.value = "<?php echo $branch_id; ?>";</script>
                                            </div>
                                        </div>

                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">Sales Order Ref</label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" id="so_ref" name="so_ref" maxlength="35" placeholder="Order no. of the customer" value="<?php echo $so ? htmlspecialchars($so->so_ref) : ''; ?>" />
                                            </div>
                                            <label class="col-lg-2 col-form-label">Despatch Date<span class="text-mandatory"> *</span></label>
                                            <div class="col-lg-4">
                                                <input type="date" name="despatch_date" id="despatch_date" class="form-control" value="<?php echo $so ? $so->despatch_date : ''; ?>" />
                                            </div>
                                        </div>
                                        <legend class="font-weight-semibold "><i class="icon-address-book  mr-2"></i>Sales Order Details</legend>

                                        <!-----individual description table--------->

                                        <div class="form-group row">
                                            <div id="quo_table" class="col-md-12">
                                                <table class="table table-xs table-bordered" style="font-size: small !important;">
                                                    <thead>
                                                        <tr class="bg-teal">
                                                            <th>Description</th>
                                                            <th>Item Code</th>
                                                            <th>Avl Qty</th>
                                                            <th>Qty</th>
                                                            <th>Unit</th>
                                                            <th>Unit Price</th>
                                                            <th>Disc %</th>
                                                            <th>Amount</th>
                                                            <th>GST %</th>
                                                            <th>Net Amount</th>

                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php
                                                        $tot_qty = $tot_amt = $tot_netamt = $pack_total = 0;
                                                        foreach ($conn->query($item_sql)->fetchAll(PDO::FETCH_OBJ) as $l) {
                                                            $it = $conn->query("SELECT i.item_code, i.item_desciption, i.item_type, (SELECT SUM(`" . $stock_field . "`) FROM tbl_item_stock WHERE item_id = i.item_id) AS stock FROM tbl_item_details i WHERE i.item_id = " . (int)$l->item_id)->fetch(PDO::FETCH_OBJ);
                                                            $short = !$it || $it->stock < $l->so_qty;
                                                            $tot_qty += $l->so_qty;
                                                            $tot_amt += $l->so_value;
                                                            $tot_netamt += $l->item_total;
                                                            echo '<tr>
                                                                <td>' . ($it ? $it->item_desciption : '') . '</td>
                                                                <td>' . ($it ? $it->item_code : '') . '</td>
                                                                <td class="text-right">' . ($it && $it->item_type == 8 ? '-' : '<span style="color:' . ($short ? 'red' : 'green') . ';"><b>' . fnQty($it ? $it->stock : 0) . '</b></span>') . '</td>
                                                                <td class="text-right">' . fnQty($l->so_qty) . '</td>
                                                                <td class="text-right">' . $l->so_unit . '</td>
                                                                <td class="text-right">' . $money($l->so_selling_price) . '</td>
                                                                <td class="text-right">' . (float)$l->so_discount . '</td>
                                                                <td class="text-right">' . $money($l->so_value) . '</td>
                                                                <td class="text-right">' . (float)$l->so_vat . '</td>
                                                                <td class="text-right">' . $money($l->item_total) . '</td>
                                                            </tr>';
                                                        }
                                                        ?>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr>
                                                            <th colspan="3" class="text-right">Total </th>
                                                            <th class="text-right"><?php echo fnQty($tot_qty); ?></th>
                                                            <th colspan="3"></th>
                                                            <th class="text-right"><?php echo $money($tot_amt); ?></th>
                                                            <th></th>
                                                            <th class="text-right"><?php echo $money($tot_netamt); ?></th>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>

                                        <legend class="font-weight-semibold"></legend>

                                        <!----------------------------package table---------------------------->
                                        <div class="form-group row">
                                            <div id="package_table" class="col-md-12">

                                                <table class="table table-xs table-bordered" style="font-size: small !important;">
                                                    <thead>
                                                        <tr class="bg-teal">
                                                            <th>Description</th>
                                                            <th>%/Fixed Amt</th>
                                                            <th>Taxable Value</th>
                                                            <th>HSN</th>
                                                            <th>GST %</th>
                                                            <th>GST Amount</th>
                                                            <th>Total Value</th>

                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php
                                                        foreach ($conn->query($charge_sql)->fetchAll(PDO::FETCH_OBJ) as $c) {
                                                            $pack_total += $c->pack_total;
                                                            echo '<tr>
                                                                <td>' . $dbconn->GetSingleReconrd("mst_quo_details", "quo_pack_decp", "quo_id", (int)$c->pack_decp) . '</td>
                                                                <td>' . ($c->pack_percent == 1 ? (float)$c->pack_text . ' %' : $money($c->pack_taxable_val) . ' - FA') . '</td>
                                                                <td class="text-right">' . $money($c->pack_taxable_val) . '</td>
                                                                <td class="text-right">' . $c->gst_id . '</td>
                                                                <td class="text-right">' . (float)$c->pack_vat . '</td>
                                                                <td class="text-right">' . $money($c->pack_value) . '</td>
                                                                <td class="text-right">' . $money($c->pack_total) . '</td>
                                                            </tr>';
                                                        }
                                                        ?>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr>
                                                            <th colspan="6" class="text-right">Total</th>
                                                            <th class="text-right"><?php echo $money($pack_total); ?></th>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>

                                        <div align="right">
                                            <span style="font-size: 15px;">Sales Order Value: </span>
                                            <b style="font-size:15px; color: blue;"><?php echo $money($so ? $so->item_net_val : $quo->quo_value); ?></b>
                                        </div>


                                        <legend class="font-weight-semibold"></legend>

                                        <div class="control-group">
                                            <div class="span12">
                                                <label class="col-lg-2 col-form-label">Remarks if any :</label>
                                                <textarea name="so_remarks" id="so_remarks" maxlength="250" class="form-control"><?php echo $so && !$rejected ? htmlspecialchars($so->so_remarks) : ''; ?></textarea>
                                            </div>
                                        </div><br><br>
                                    </div>

                                    <div class="card-footer text-center">

                                        <?php if ($so) { ?>
                                            <input type="hidden" name="txtHid" id="txtHid" value="<?php echo $so_id; ?>">
                                            <INPUT class="btn btn-custom mr-2" type="submit" name="UPDATE" value="UPDATE">
                                            <INPUT class="btn btn-warning mr-2" type="submit" name="ACCOUNTS" value="<?php echo $rejected && $so->so_verify_status == 1 ? 'Send for Approval' : 'Send to Accounts'; ?>">
                                            <a class="btn btn-light mr-2" href="lst_sales_order.php">Cancel</a>
                                        <?php } else { ?>
                                            <INPUT class="btn btn-custom mr-2" type="submit" name="SAVE" value="SAVE">
                                            <a class="btn btn-light mr-2" href="lst_quotation.php">Cancel</a>
                                        <?php } ?>
                                    </div>
                                </div>
                    </div>
                </div>

                </fieldset>
                </form>

            </div>
            <!-- Footer -->
            <?php include("inc/common/footer.php") ?>
            <!-- /footer -->
        </div>
    </div>
    </div>
    </div>
</body>

</html>
<!---------Script-------->
<script type="text/javascript">
    var wasSubmitted = false;

    function fnValidate() {
        if (isNull(document.thisForm.so_date, "Order date..!")) {
            return false;
        }
        if (isNull(document.thisForm.despatch_date, "Despatch date..!")) {
            return false;
        }
        if ($('#despatch_date').val() < $('#so_date').val()) {
            alert('Despatch Date cannot be before the Date..!');
            return false;
        }
        if (wasSubmitted) {
            return false;
        }
        wasSubmitted = true;
        return true;
    }
</script>
