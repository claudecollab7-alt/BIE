    <?PHP
ob_start();
session_start();
require_once("inc/common/userclass.php");
require_once("inc/common/po.php");
// require_once ("inc/common/dbrowiterator.php");	

isAdmin();



$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-09-24 csrf token check + transaction rollback on all post handlers
// 2026-10-06 prepared qty read on $conn - it left out the lines just saved, so a complete po went to admin as partial
// 2026-10-13 _userid (never set at login) replaced by _user_id
// 2026-11-11 save refuses a qty above the store indent; a refused save returns to the page with the reason
// 2026-11-11 extra unit price from tbl_item_uom_price; line values worked out on save; no-price lines in red and kept from Send to Admin

//ini_set('display_errors', '1');ini_set('display_startup_errors', '1');error_reporting(E_ALL);
$po_pre_date = date("Y-m-d");

// 2026-11-11 fnPoPrepareLine / fnPoPrepareDetsData are in inc/common/functions.php (PO generation uses them too)

// 2026-12-24 Save, Draft and Send to Admin go through fnPoPrepareSave() (inc/common/po.php): one PO Prepare per store indent, the part already
// ordered is kept as it is and shown for reading only, same-time edit warning, own branch, supplier and qty checked on the server
$prep_id = empty($_REQUEST['po_prepare_id']) ? 0 : (int)$_REQUEST['po_prepare_id'];
$_REQUEST['po_prepare_id'] = $prep_id > 0 ? $prep_id : '';
$_REQUEST['si_id'] = empty($_REQUEST['si_id']) ? '' : (int)$_REQUEST['si_id'];
if (isset($_POST['SAVE']) || isset($_POST['UPDATE']) || isset($_POST['send_to_admin'])) {
    if (!csrf_check('po_prepare')) {
        csrf_fail('po_prepare_list.php');
    }
    $save_id = isset($_POST['SAVE']) ? 0 : (int)$_POST['txtHid'];
    try {
        fnPoPrepareSave($conn, $dbconn, $save_id, $_REQUEST['si_id'], isset($_POST['send_to_admin']));
    } catch (Exception $e) {
        fnSaveFail($conn, $e, 'po_prepare.php?' . ($save_id > 0 ? 'po_prepare_id=' . $save_id : 'si_id=' . (int)$_REQUEST['si_id']));
    }
    $_SESSION['_msg'] = isset($_POST['send_to_admin']) ? "PO Prepare sent to admin..!" : "PO Prepare saved..!";
    header("location:po_prepare_list.php");
    die();
}

// $po_prepare_date = date('d-m-Y');


if ($_REQUEST['po_prepare_id'] != "") {
    $dbconn = new dbhandler();
    $res = $conn->query("SELECT * FROM tbl_po_prepare WHERE po_prepare_id = " . $_REQUEST['po_prepare_id']);
    if ($res->rowCount() > 0) {
        $po_obj = $res->fetch(PDO::FETCH_OBJ);
    $si_date = $dbconn->GetSingleReconrd("tbl_store_indent", "si_date", "si_id", $po_obj->si_id);
        
        if ($si_date != "0000-00-00" && $si_date != "") {
            $si_date = date("d-m-Y", strtotime($si_date));
        }
        $si_id = $po_obj->si_id;
        $po_prepare_date = date('d-m-Y', strtotime($po_obj->po_prepare_date));
    }

    $res1 = $conn->query("SELECT * FROM tbl_store_indent WHERE si_id = " . $si_id);
    if ($res1->rowCount() > 0) {
        $pi_obj = $res1->fetch(PDO::FETCH_OBJ);
    }
    $si_type = $dbconn->GetSingleReconrd("tbl_store_indent", "si_type", "si_id", $si_id);
}

if ($_REQUEST['si_id'] != "") {
    $si_id = $_REQUEST['si_id'];
    $dbconn = new dbhandler();
    $res = $conn->query("SELECT * FROM tbl_store_indent WHERE si_id = " . $_REQUEST['si_id']);
    if ($res->rowCount() > 0) {
        $pi_obj = $res->fetch(PDO::FETCH_OBJ);

        if ($pi_obj->si_date != "0000-00-00" && $pi_obj->si_date != "") {
            $si_date = date("d-m-Y", strtotime($pi_obj->si_date));
        }

        // $si_date = $po_obj->si_date;
        // echo date('d-m-Y', strtotime($obj->po_prepare_date));
        // $si_dates = date('Y-m-d', strtotime($si_dates));

    }
    $isexists = $dbconn->GetSingleReconrd("tbl_po_prepare", "po_prepare_id", "si_id", $_REQUEST['si_id']);
    if ($isexists > 0) {
        header("location:po_prepare.php?po_prepare_id=" . $isexists);
        die();
    }
    $si_type = $dbconn->GetSingleReconrd("tbl_store_indent", "si_type", "si_id", $_REQUEST['si_id']);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta type="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?php echo PAGE_TITLE; ?> - Prepare Purchase Order</title>
    <link rel="icon" href="favicon.ico" type="image/x-icon" />
    <?php include_once("inc/common/css-js.php"); ?>

    <!-- AUTO COMPLETE -->
    <script type='text/javascript' src='js/auto/jquery.autocomplete.js'></script>
    <link rel="stylesheet" type="text/css" href="js/auto/jquery.autocomplete.css" />

  

    <script type="text/javascript">
        var wasSubmitted = false;

        function fnValidate() {

            var a = 0;
            var b = 0;
            var c = 0;
            var d = 0;
            if (($("#si_type").val()) == 'S') {
                // alert();


                $(".supp_supp_id").each(function() {
                    // alert();

                    a++;
                    if ($(this).val() != '') {
                        b++;
                    }
                });
                $(".pi_new_qty").each(function() {

                    c++;
                    if ($(this).val() != '') {
                        d++;
                    }

                });

                // if(a != b){
                //     alert('Please Select the Supplier. ');
                //     return false;
                // }
                // if(c != d){
                //     alert('Please Check the Quantity, one or more Quantity values missing. ');
                //     return false;
                // }
                // $err_found=0;
                // $('.avl_qty').each(function() 
                // {
                // 	allbox = 0;
                // 	var id = $( this ).val();
                // 	$('.qty_'+id).each(function() 
                // 	{
                // 		allbox += parseFloat( $( this ).val() ) || 0;			 
                // 	});
                // 	var tot_item = $('.avl_'+id).val();

                // if (allbox != tot_item) {
                //     $err_found = 1;
                //     alert('Please Check the Quantity. It is not equal to Store Indent Quantity.');
                //     return false;
                // }
                // });



                // 2026-11-11 $err_found was never defined - the check threw and the browser sent the form itself;
                // a normal submit keeps the pressed button (Save / Draft / Send to Admin) in the post, form.submit() leaves it out
                if (!wasSubmitted) {
                    wasSubmitted = true;
                    return true;
                }
                return false;

            } else {

            }
        }

        function getCount() {
            return $("select.supp_id option:selected[value!='']").length;
        }
        $(function() {

            <?php
            if ($_SESSION['_msg'] != "") {
                echo "$.jGrowl('" . $_SESSION['_msg'] . "', { sticky: false, theme: 'growl-success',shutdown:'0.5', header: 'Success!' });";
                $_SESSION['_msg'] = "";
            }

            if ($_SESSION['_msg_err'] != "") {
                echo "$.jGrowl('" . $_SESSION['_msg_err'] . "', { sticky: false, theme: 'growl-error', shutdown:'5.0', header: 'Error!' });";
                $_SESSION['_msg_err'] = "";
            }
            ?>
            $('.supp_id').change(function() {
                var item_id = $(this).closest('tr').find('.indent_id').val();
                var si_qty = $(this).closest('tr').find('.si_qty').val();
                var supp_id = $(this).val();
                var $this = $(this);
                //alert(item_id); 
                if (supp_id > 0) {
                    //alert(supp_id);
                    var arr = [];
                    $('.supp_supp_id').each(function() {
                        arr.push($(this).val());
                    });

                    if ($.inArray(supp_id, arr) != -1) {
                        alert('This Supplier was already selected.');
                        return false;
                    }


                    $.ajax({
                        type: "POST",
                        url: "inc/cis_ajax/jquery_get_item_dets.php",
                        data: {
                            'supp_id': supp_id,
                            'item_id': item_id,
                            'si_qty': si_qty
                        }
                    }).done(function(msg) {
                        var response = msg.trim();
                        string = response.split("~");
                        console.log($this.closest('tr').find('.unit_price').val(string[0]));
                        $this.closest('tr').find('.unit_price').val(string[0]);
                        $this.closest('tr').find('.cls_unit_price').html(string[0]);

                        $this.closest('tr').find('.vat').val(string[1]);
                        $this.closest('tr').find('.vat_id').val(string[5]);
                        $this.closest('tr').find('.cls_vat').html(string[1]);

                        $this.closest('tr').find('.price').val(string[3]);
                        $this.closest('tr').find('.cls_price').html(string[3]);

                        $this.closest('tr').find('.net_amt').val(string[4]);
                        $this.closest('tr').find('.cls_net_amt').html(string[4]);
                    });
                }

            }).change();

            $(document).on('change', '.supp_supp_id', function() {
                if ($(this).val() > 0) {

                    var suppitm = ($(this).data('suppitm'));
                    var arr = [];
                    $('.itmid_' + suppitm).each(function() {
                        var value = $(this).val();

                        if (arr.indexOf(value) == -1) {
                            arr.push(value);
                        } else {
                            alert('This Supplier was already selected.');
                            $(this).val('').change();
                            
                            
                        }

                    });

                }

            });






        });
    </script>
    <script type="text/javascript">
        $(function() {



            $('.select-search').select2({
                placeholder: 'Select an Option',
                allowClear: true,
                
            });

            //alert ($("#pi_type").val());

            $('.add_supp').click(function() {

                /* appened supplier and piqty for each item  */
                var id = $(this).closest('tr').find('.indent_id').val(); //getting indent id
                var old_count = $('#' + id).children('tr').length; //getting table length of an item
                var si_id = $('#si_id').val();
                var count = old_count + 1;

                $.ajax({
                    type: "POST",
                    url: "inc/cis_ajax/jquery_multi_supp_details.php",
                    data: {

                        mode: 'getsupp',
                        id: id,
                        count: count,
                        si_id: si_id,

                    }
                }).done(function(msg) {
                    $('#' + id).append(msg);

                    $('.select-search').select2({
                        placeholder: 'Select an Option',
                        allowClear: true
                    });
                });

            });




            // 2026-11-11 a line to order with no price cannot go to admin (the save checks it too)
            if ($('.po_line_missing').length > 0) {
                $('#no_price_note').show();
            }
            $('input[name=send_to_admin]').click(function() {
                var items = [];
                $('.po_line_missing').each(function() {
                    var qty = 0;
                    $('.qty_' + $(this).data('itemid')).each(function() {
                        qty += parseFloat($(this).val()) || 0;
                    });
                    if (qty > 0) {
                        items.push($.trim($(this).find('td').eq(1).text()));
                    }
                });
                if (items.length > 0) {
                    alert('These lines have no price - set it on the Item Price screen first:\n\n' + items.join('\n'));
                    return false;
                }
            });

            $(document).on('click', '.delete', function() {
                $(this).closest('tr').remove();
            });


            $(document).on('change', '.pi_new_qty', function() {

                var qtyid = ($(this).data('qtyid'));
                var tot_item = parseFloat($('.avl_' + qtyid).val());
                var siqty = parseFloat($(".si_qty").val());
                if ($(this).val() <= 0) {
                    alert('Please enter valid Quantity.');
                    $(this).val('');
                }
                var allbox = 0;
                $('.qty_' + qtyid).each(function() {

                    allbox += parseFloat($(this).val()) || 0;
                });

                var tot = tot_item - parseFloat(allbox);
                if (allbox > tot_item) {
                    alert('Please Check the Quantity. It is more than Store Indent Quantity.');
                    $(this).val('');
                }

            });

        });
    </script>

</head>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.js"></script>

<script type="text/javascript">
    $(function() {

        <?php
        if (isset($_SESSION['_msg']) && $_SESSION['_msg'] != "") {
            echo "$.jGrowl('" . $_SESSION['_msg'] . "', { sticky: false, theme: 'alert-styled-left alert-arrow-left alert-success', position: 'bottom-right', life:'2000', header: 'Success!' });";
            $_SESSION['_msg'] = "";
        }
        if (isset($_SESSION['_msg_err']) && $_SESSION['_msg_err'] != "") {
            echo "$.jGrowl('" . $_SESSION['_msg_err'] . "', { sticky: false, theme: 'alert-styled-left alert-arrow-left alert-danger', position: 'top-right', shutdown:'3000', header: 'Error!' });";
            $_SESSION['_msg_err'] = "";
        }
        ?>

    });
</script>




<body>
    <!-- Main navbar -->
    <?php include("inc/common/header.php") ?>
    <!-- /main navbar -->


    <!-- Page content -->
    <div class="page-content">

        <!-- Main sidebar -->
        <?php include("inc/common/sidebar.php") ?>
        <!-- /main sidebar -->


        <!-- Main content -->
        <div class="content-wrapper">

            <!-- Page header -->
            <div class="page-header">

                <div class="breadcrumb-line breadcrumb-line-light header-elements-md-inline">
                    <div class="d-flex">
                        <div class="breadcrumb">
                            <a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i> Home</a>
                            <a href="#" class="breadcrumb-item"> Work Area</a>
                            <span class="breadcrumb-item active">Prepare Purchase Order</span>
                        </div>
                        <a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
                    </div>
                </div>
            </div>
            <!-- /page header -->

            <!-- Content area -->
            <div class="content pt-0">
                <!-- Dashboard content -->
                <div class="row">
                    <div class="col-md-12">
                        <!-- This Form UI Starts here --->
                        <div class="card">
                            <div class="card-header bg-pgheader text-white header-elements-inline">
                                <h6 class="card-title"> Prepare Purchase Order</h6>
                                <div class="header-elements">
                                    <div class="list-icons">
                                        <a class="list-icons-item" href="po_prepare_list.php" title="List of Prepare Purchae Order"><i class="icon-arrow-left52 mr-2"></i></a>
                                        <a class="list-icons-item" data-action="fullscreen"></a>
                                    </div>
                                </div>
                            </div>
                            <form name='thisForm' id="validate" class="form-horizontal" method='post' action="po_prepare.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
                            	<?php csrf_fields('po_prepare'); fnEditStampField($conn, 'PO_PREPARE', $prep_id); ?>
                                                                <input type="hidden" name="si_id" id="si_id" value="<?php echo $si_id; ?>">
                                <input type="hidden" name="si_type" id="si_type" value="<?php echo $si_type; ?>">




                                <fieldset>
                                    <!-- <?php
                                            // if ($_REQUEST['si_id'] != "") {
                                            //     $si_no = leadingZeros($dbconn->GetSingleReconrd('tbl_store_indent', 'si_slno', 'si_id', $_REQUEST['si_id']), 4);
                                            // } else {
                                            //     $si_no = leadingZeros($dbconn->GetMaxValue('tbl_store_indent', 'si_slno', 'branch_id="'.$_SESSION['_user_branch'].'" AND 1 ', 1) + 1, 4);
                                            // }
                                            ?> -->


                                    <div class="card-body">
                                        <div class="form-group">
                                            <div class="row">


                                                <label class="col-lg-1 col-form-label">PO Date <span class="text-mandatory"> *</span></label>
                                                <div class="col-lg-3">
                                                    <input type="date" name="po_prepare_date" id="po_prepare_date" class="form-control" maxlength="75" min="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" value="<?php echo $po_pre_date; ?>" placeholder="Date" />
                                                </div>

                                               
                                                <div class="col-md-4 text-right" style="line-height:2rem;">
                                                    Store Indent No. <a target="_blank" href="store_indent_print.php?si_id=<?php echo $si_id; ?>"><label ><?php echo $pi_obj->si_refno; ?></label></a>
                                                </div>

                                                <div class="col-md-4 text-right" style="line-height:2rem;">
                                                    Store Indent Date : <?php echo '<b>' . $si_date . '</b>'; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <legend class="font-weight-semibold"><i class="icon-cart mr-2"></i>Store Indent Details</legend>




                                        <div id="no_price_note" class="alert alert-danger py-2" style="display:none;">
                                            Lines in red have no price (shown as 0). Set the price on the Item Price screen, then reopen this page - it cannot be sent to admin until then.
                                        </div>
                                        <div class="form-group row">
                                            <div id="show_table" class="col-md-12">
                                                <table class="table table-xs table-bordered" style="font-size: small !important;">
                                                    <thead>
                                                        <tr class="bg-teal">

                                                            <th width="1%">S.No</th>
                                                            <th width="40%">Item</th>
                                                            <th width="50%">Supplier</th>
                                                            <th width="6%">SI. Qty</th>
                                                            <th width="5%">Unit</th>
                                                            <th width="5%">Unit Price</th>
                                                            <th width="5%">Discount%</th>
                                                            <th width="5%" style="text-align:right">Amount</th>
                                                            <th width="5%">GST%</th>
                                                            <th width="5%" style="text-align:right">Net Amt.</th>
                                                            <!--<th width="8%">&nbsp;</th>-->
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php
                                                        $pisql = "SELECT tbl_store_indent_details.item_id, SUM(tbl_store_indent_details.si_qty) AS si_qty FROM tbl_store_indent
													LEFT JOIN tbl_store_indent_details ON tbl_store_indent.si_id = tbl_store_indent_details.si_id
													WHERE tbl_store_indent.si_id = '" . $si_id . "' AND tbl_store_indent_details.item_id IN (SELECT item_id FROM tbl_item_details WHERE item_type != 1 AND item_type != 7  )
													GROUP BY tbl_store_indent_details.item_id ORDER BY MIN(tbl_store_indent_details.si_details_id) ";	// 2026-12-24 an item indented on two lines is one line here

                                                        $result = $conn->query($pisql);

                                                        if ($result->rowCount() > 0) {

                                                            $iSno = 1;
                                                            $netTotal = 0;
                                                            $missing_lines = 0;
                                                            while ($pod = $result->fetch()) {

                                                                $item_name = $dbconn->GetSingleReconrd("tbl_item_details", "CONCAT(item_desciption,' - ',item_code)", "item_id", $pod->item_id);

                                                                $item_uom = $dbconn->GetSingleReconrd("tbl_item_details", "item_uom", "item_id", $pod->item_id);
                                                                $item_uom = $dbconn->GetSingleReconrd("tbl_item_details", "item_uom", "item_id", $pod->item_id);

                                                                $uom = $dbconn->GetSingleReconrd("mst_uom", "uom_code", "uom_status='1' AND uom_id", $item_uom);
                                                                // 2026-11-11 unit / price / gst of the line, as the save works it out
                                                                $line = fnPoPrepareLine($conn, $dbconn, $si_id, $pod->item_id);
                                                                if ($line['missing'] != '') {
                                                                    $missing_lines++;
                                                                }

                                                        ?>
                                                                <tr class="<?php echo $line['missing'] != '' ? 'table-danger po_line_missing' : ''; ?>" data-itemid="<?php echo $pod->item_id; ?>">
                                                                    <td>
                                                                        <?php echo $iSno; ?>
                                                                    </td>
                                                                    <td>
                                                                        <input type="hidden" class="item_id" name="item_id[]" value="<?php echo $pod->item_id; ?>" />
                                                                        <?php echo $item_name; ?>



                                                                    </td>
                                                                    <td>
                                                                        <input type="hidden" class="avl_qty" name="avl_qty[]" value="<?php echo $pod->item_id; ?>" />
                                                                        <?php
                                                                        // 2026-12-24 the ordered part is shown for reading only; a line saved with no supplier or with another
                                                                        // branch's supplier keeps showing that (the first supplier of the list was shown and saved instead)
                                                                        $si_qty = $pod->si_qty;
                                                                        $ordered = 0;
                                                                        $rows = array();
                                                                        if ($prep_id > 0) {
                                                                            foreach ($conn->query("SELECT d.*, s.supp_name FROM tbl_po_prepare_dets d LEFT JOIN mst_supplier_new s ON s.supp_id = d.supp_id
                                                                                    WHERE d.item_id = " . (int)$pod->item_id . " AND d.po_prepare_id = " . $prep_id . " ORDER BY d.auto_id")->fetchAll(PDO::FETCH_OBJ) as $r) {
                                                                                if ($r->gen_po_status == 1) {
                                                                                    $ordered += $r->si_qty;
                                                                                    echo '<div class="small text-success">Ordered: ' . fnQty($r->si_qty) . ' from ' . htmlspecialchars($r->supp_name) . '</div>';
                                                                                } else {
                                                                                    $rows[] = $r;
                                                                                }
                                                                            }
                                                                        }
                                                                        if (count($rows) == 0 && ($ordered == 0 || $si_qty > $ordered)) {
                                                                            $rows[] = (object)array('supp_id' => 0, 'supp_name' => '', 'si_qty' => '');
                                                                        }
                                                                        $supp_ids = preg_replace('/[^0-9,]/', '', (string)$dbconn->GetSingleReconrd("tbl_item_details", "supp_id", "item_id", $pod->item_id));
                                                                        $supps = $conn->query("SELECT supp_id, supp_name FROM mst_supplier_new WHERE supp_status = '1' AND supp_type = 'S' AND company_branch_id = '" . (int)$_SESSION['_user_branch'] . "'"
                                                                            . (trim($supp_ids, ',') != '' ? " AND supp_id IN (" . trim(preg_replace('/,+/', ',', $supp_ids), ',') . ")" : "") . " ORDER BY supp_name")->fetchAll(PDO::FETCH_KEY_PAIR);
                                                                        foreach ($rows as $n => $r) {
                                                                            $opts = $supps;
                                                                            if ($r->supp_id > 0 && !isset($opts[$r->supp_id])) {
                                                                                $opts[$r->supp_id] = $r->supp_name;
                                                                            }
                                                                        ?>
                                                                            <table class="table table-bordered table-xs">
                                                                                <tr>
                                                                                    <td width="100%" style="border-bottom-style: none;border-top-style: none;">
                                                                                        <select data-placeholder="Select Supplier" name="supp_supp_id[]" class="select-search supp_supp_id itmid_<?php echo $pod->item_id; ?>" data-suppitm="<?php echo $pod->item_id; ?>">
                                                                                            <option value="">--Select Supplier--</option>
                                                                                            <?php foreach ($opts as $oid => $oname) { ?>
                                                                                                <option value="<?php echo $oid; ?>" <?php echo $oid == $r->supp_id ? 'selected' : ''; ?>><?php echo htmlspecialchars($oname); ?></option>
                                                                                            <?php } ?>
                                                                                        </select>
                                                                                    </td>
                                                                                    <td width="20%" style="border-bottom-style: none;border-top-style: none;">
                                                                                        <input type="hidden" class="new_item_id" name="new_item_id[]" value="<?php echo $pod->item_id; ?>" />
                                                                                        <input size="5%" type="text" onkeypress="return event.charCode == 46 || (event.charCode >= 48 && event.charCode <= 57)" class="pi_new_qty qty_<?php echo $pod->item_id; ?>" maxlength="10" name="pi_new_qty[]" data-qtyid="<?php echo $pod->item_id; ?>" value="<?php echo $r->si_qty; ?>" />
                                                                                        <input type="hidden" class="si_qty" value="<?php echo $r->si_qty; ?>" />
                                                                                    </td>
                                                                                    <td style="border-bottom-style: none;border-top-style: none;">
                                                                                        <?php if ($n == 0) { ?>
                                                                                            <a class="add_supp"><i class="fa fa-plus" style="padding: 10px;"></i></a>
                                                                                            <input type="hidden" class="indent_id" value="<?php echo $pod->item_id; ?>" />
                                                                                        <?php } else { ?>
                                                                                            <a class="delete" title="Remove"><i class="fa fa-times-circle" style="padding: 10px;"></i></a>
                                                                                        <?php } ?>
                                                                                    </td>
                                                                                </tr>
                                                                            </table>
                                                                        <?php } ?>
                                                                        <table class="new_add table-bordered table-xs" id="<?php echo $pod->item_id; ?>">
                                                                        </table>
                                                                       
                                                                        <?php
                                                                        // 2026-11-11 values from fnPoPrepareLine() - the extra unit price was read from the first (oldest) history row, 0 when there was none
                                                                        $uom = $line['uom_code'];
                                                                        $unit_price = $line['unit_price'];
                                                                        $item_discount = $line['item_discount'];
                                                                        $vat = $line['gst'];
                                                                        $vat_id = $line['gst_id'];
                                                                        $qty = $si_qty;
                                                                        $price = number_format((float)$unit_price * (float)$qty, 2, ".", "");
                                                                        $net_amt = number_format($price + $price * (float)$vat / 100, 2, ".", "");
                                                                        ?>


                                                                    </td>

                                                                    <td style="text-align:center;"><?php echo $si_qty; ?>
                                                                        <input type="hidden" name="curr_qty[]" class="curr_qty avl_<?php echo $pod->item_id; ?>" value="<?php echo round($si_qty - $ordered, 3); ?>" />

                                                                    </td>
                                                                    <td><?php echo $uom; ?><input type="hidden" class="uom" name="uom[]" value="<?php echo $line['uom']; ?>" />
                                                                        <input type="hidden" class="uom_code" name="uom_code[]" value="<?php echo $uom; ?>" />
                                                                    </td>
                                                                    <td style="text-align:right;"><span class="cls_unit_price"><?php echo $unit_price; ?></span>
                                                                        <?php if ($line['missing'] != '') { ?><div class="text-danger small text-left" style="min-width:140px;"><?php echo $line['missing']; ?> - <a href="mst_itemprice_history.php?item_id=<?php echo $pod->item_id; ?>" target="_blank">set price</a></div><?php } ?>
                                                                        <input type="hidden" class="unit_price" name="unit_price[]" value="<?php echo $unit_price; ?>" />
                                                                    </td>
                                                                    <td style="text-align:right;"><span class="cls_item_discount"><?php echo $item_discount; ?></span>
                                                                        <input type="hidden" class="item_discount" name="item_discount[]" value="<?php echo $item_discount; ?>" />
                                                                    </td>

                                                                    <td style="text-align:right;"><span class="cls_price"><?php echo $price; ?></span><input type="hidden" class="price" name="price[]" value="<?php echo $price; ?>" /></td>

                                                                    <td><span class="cls_vat"><?php echo $vat; ?></span>
                                                                        <input type="hidden" class="vat" name="vat[]" value="<?php echo $vat; ?>" />
                                                                        <input type="hidden" class="vat_id" name="vat_id[]" value="<?php echo $vat_id; ?>" />
                                                                    </td>

                                                                    <td style="text-align:right;"><span class="cls_net_amt"><?php echo $net_amt; ?></span><input type="hidden" class="net_amt" name="net_amt[]" value="<?php echo $net_amt; ?>" />

                                                                    </td>

                                                                </tr>



                                                        <?php
                                                                $iSno++;
                                                            }
                                                        }
                                                        ?>
                                                        <input type="hidden" name="tot_items" id="tot_items" value="<?php echo $iSno - 1; ?>" />

                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        <!-- <script type="text/javascript">
                                                    remove_item(0);
                                                </script> -->

                                        <div class="form-group pl-0 col-md-12 pt-4">
                                            <label>Remarks (if any) : <span class="text-mandatory"></span></label>
                                            <textarea name="si_remarks" maxlength="250" id="si_remarks" class="form-control"><?php echo isset($po_obj) ? htmlspecialchars($po_obj->po_prepare_remarks) : ''; ?></textarea>
                                        </div>

                                    </div>
                                    <div class="card-footer text-center">

                                        <?php if ($_REQUEST["po_prepare_id"] != '') {
                                            if ($po_obj->send_admin_status == 0 || $po_obj->send_admin_status < 2) {
                                        ?>
                                                <INPUT class="btn btn-info" type="submit" name="UPDATE" value="Draft">
                                                <INPUT class="btn btn-success" type="submit" name="send_to_admin" value="Send to Admin">
                                            <?php } else { ?>
                                                <span style="color:red !important;"> In Admin Approvel &nbsp;</span>
                                            <?php } ?>
                                            <INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
                                            <input type="hidden" name="txtHid" id="txtHid" value="<?php echo fnV($_REQUEST['po_prepare_id']); ?>">
                                        <?php } else { ?>
                                            <INPUT class="btn btn-info" type="submit" name="SAVE" value="Save">
                                            <INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
                                            <input type="hidden" name="txtHid" value="0">
                                        <?php } ?>

                                    </div>




                                </fieldset>


                            </form>


                        </div>
                    </div>
                </div>
            </div>
            <?php include("inc/common/footer.php") ?>

        </div>
    </div>
</body>

</html>