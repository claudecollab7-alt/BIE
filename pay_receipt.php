<?PHP
ob_start();
session_start();
require_once("inc/common/userclass.php");
require_once("inc/common/css-js.php");
require_once("inc/common/save_guard.php");
require_once("inc/common/receipt.php");

isAdmin();
$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-12-24 the save is in inc/common/receipt.php: own branch, not on a cancelled order, dates, ledger, cash details, one payment entered once, same-time edit warning
// 2026-09-25 cash denomination list ordered by value, 2000 retired, 1/2/5 added

// 2026-10-01 csrf + form token guard, transaction rollback, errors logged
// 2026-10-07 posted row counts via fnRowCount() - count() on a single value is fatal on php 8
// 2026-10-13 mark as credit button for verifiers in Task Settings (SALES_RECEIPT V) - showed to every user (every user holds it to begin with)
// 2026-11-17 receipt: amount above 0 and not above the balance (+ Rs. 10 round-off); balance from the sales order, not the page
// 2026-10-15 revoke payment confirm / mark as credit (SALES_RECEIPT R) and credit approval (CREDIT_SALES R)

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

fnReceiptPost($conn);

$obj = fnReceiptOpen($conn);
$bal = (float)$obj->bal_value;
$closed = fnReceiptClosed($obj);
$receipts = $conn->query("SELECT * FROM tbl_receipt WHERE pay_status = 0 AND so_id = " . (int)$obj->so_id . " ORDER BY pay_date, receipt_id")->fetchAll();
$total_amt = array_sum(array_map(function ($r) { return (float)$r->pay_amount; }, $receipts));

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0" />
    <title><?php echo PAGE_TITLE; ?> - Sales Receipt </title>
    <link href="css/main.css" rel="stylesheet" type="text/css" />

    <?php include_once("inc/common/css-js.php"); ?>

    <!-- AUTO COMPLETE -->
    <script type='text/javascript' src='js/auto/jquery.autocomplete.js'></script>
    <!-- <link rel="stylesheet" type="text/css" href="js/auto/jquery.autocomplete.css" /> -->
    <?php include_once("inc/common/css-js.php"); ?>


</head>

<body>
    <!-- Main navbar -->
    <?php include("inc/common/header.php") ?>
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
                            <a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i> Home</a>
                            <a href="#" class="breadcrumb-item">Work Area</a>
                            <span class="breadcrumb-item active">Sales Receipt</span>
                        </div>
                        <a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
                    </div>
                </div>
            </div>
            <div class="content pt-0">
                <div class="row">
                    <div class="col-md-7">
                        <form name='thisForm' id="validate" class="form-horizontal" method='post' action="pay_receipt.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
                        	<?php csrf_fields('pay_receipt'); ?>
                            <?php fnEditStampField($conn, 'RECEIPT', $obj->so_id); ?>
                            <input type="hidden" name="so_id" id="so_id" value="<?php echo (int)$obj->so_id; ?>">
                            <input type="hidden" id="bal" value='<?php echo number_format($bal, 2, '.', ''); ?>' />
                            <input type="hidden" id="tot_value_hidd" value="" />
                            <div class="card">
                                <div class="card-header bg-pgheader text-white header-elements-inline">
                                    <h6 class="card-title">Sales Order Details</h6>
                                    <div class="header-elements">
                                        <div class="list-icons">
                                            <a class="list-icons-item" href="lst_sales_receipt.php" title="Sales Orders in Accounts "><i class="icon-arrow-left52 mr-2"></i></a>
                                            <a class="list-icons-item" data-action="fullscreen"></a>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body">

                                    <div class="form-group row">
                                        <label class="col-lg-2 col-form-label">SO No.</label>
                                        <label class="col-lg-3 col-form-label" style="font-size:12px; color: blue; font-weight: bold; white-space: nowrap;"><?php echo $obj->so_refno; ?></label>
                                        <label class="col-lg-3 col-form-label">Customer</label>
                                        <label class="col-lg-4 col-form-label" style="font-size:12px; color: blue; font-weight: bold;"><?php echo htmlspecialchars((string)$obj->supp_name); ?></label>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-lg-2 col-form-label">SO Amount</label>
                                        <label class="col-lg-3 col-form-label" style="font-size:15px; color: blue; font-weight: bold;"><?php echo number_format($obj->item_net_val, 2, '.', ''); ?></label>
                                        <label class="col-lg-3 col-form-label">Balance Amount</label>
                                        <label class="col-lg-4 col-form-label" id="bal_value" style="font-size:15px; color: blue; font-weight: bold;"><?php echo number_format(max($bal, 0), 2, '.', ''); ?></label>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-lg-2 col-form-label">Exceed Amt.</label>
                                        <label class="col-lg-3 col-form-label" id="exissed_amount" style="font-size:15px; color: <?php echo $bal < 0 ? 'red' : 'blue'; ?>; font-weight: bold;"><?php echo number_format(max(-$bal, 0), 2, '.', ''); ?></label>
                                        <?php if ($obj->so_cancel_status == 0 && (in_array((int)$obj->pay_status, array(3, 4)) || $obj->so_approve_status == 3)) { ?>
                                        <label class="col-lg-7 col-form-label" style="color:red;"><b><?php echo $bal <= 0 ? 'Credit Sales Completed' : ($obj->pay_status == 3 ? 'Credit Sales - waiting for credit approval' : 'Credit Sales - due on ' . date('d-m-Y', strtotime($obj->so_credit_due_date))); ?></b></label>
                                        <?php } ?>
                                        <?php if ($bal > 0 && $obj->so_approve_status == 3 && $obj->pay_status == 4 && $obj->so_status == 1 && $obj->so_cancel_status == 0) { echo fnRevokeButton('CREDIT', $obj->so_id, $obj->bie_branch_id, 'Revoke Credit Approval', 'btn btn-danger btn-sm'); } ?>
                                    </div>
                                    <?php if ($closed != '') { ?>
                                    <div class="alert alert-info mb-0"><?php echo $closed; ?></div>
                                    <?php } ?>
                                </div>
                                <?php if ($closed == '') { ?>
                                <div class="card-header bg-pgheader text-white header-elements-inline">
                                    <h6 class="card-title">New Receipt Details</h6>
                                </div>

                                <div class="card-body">
                                    <div class="form-group row">
                                        <!-- &nbsp;  -->
                                        <label class="col-lg-2 col-form-label">Receipt Dt. <span class="text-mandatory"> *</span></label>
                                        <div class=" col-lg-4">
                                            <input type="date" class="form-control col-lg-12" id="pay_date" name="pay_date" maxlength="75" max="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d'); ?>" />
                                        </div>
                                        <label class="col-lg-2 col-form-label">Amount <span class="text-mandatory"> *</span></label>
                                        <div class="  col-lg-4">
                                            <input type="text" name="pay_amount" id="pay_amount" class="form-control col-lg-12" onkeypress="return isNumberKey_With_Dot(event)" maxlength="12" value="" autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-lg-2 col-form-label">Ledger <span class="text-mandatory"> *</span></label>
                                        <div class=" col-lg-10">
                                            <select class=" form-control col-lg-12 select-search" name="ledger_id" id="ledger_id" data-placeholder="Choose a Ledger ..">
                                                <option value="">-- Select Ledger --</option>
                                                <?php
                                                echo $dbconn->fnFillComboFromTable_Where("ledger_id", "ledger_name", "mst_ledger", "ledger_id", " WHERE ledger_status = 1"); ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-lg-2 col-form-label">Pay Mode <span class="text-mandatory"> *</span></label>
                                        <div class="  col-lg-5">
                                            <select name="pay_type" id="pay_type" data-placeholder="Choose a Pay mode.." class=" col-lg-12 select">
                                                <option value="">--Select--</option>
                                                <option value="C">Cash</option>
                                                <option value="Q">Cheque</option>
                                                <option value="B">Card</option>
                                                <option value="N">Net Banking</option>
                                                <option value="A">Account Transfer</option>
                                            </select>
                                        </div>
                                        <div class="  col-lg-5">
                                            <input type="date" class="form-control" name="pay_chq_dt" id="pay_chq_dt" placeholder="Cheque Dt." value="" />
                                        </div>
                                    </div>
                                    <legend></legend>
                                    <div class="form-group row" id="pay_refno_div">
                                        <label class="col-lg-2 col-form-label">Ref No <span class="text-mandatory">*</span></label>
                                        <div class="form-group  col-lg-10">
                                            <input type="text" class="form-control" name="pay_refno" id="pay_refno" placeholder="Ref No." maxlength="50" value="" autocomplete="off" />
                                        </div>
                                    </div>

                                    <div class="form-group row" id="pay_chq_div">

                                        <label class=" col-lg-2 col-form-label">Cheque No.<span class="text-mandatory">*</span></label>
                                        <div class="col-lg-10">
                                            <input type="text" class="form-control  col-lg-12" name="pay_chq_no" id="pay_chq_no" placeholder="Cheque No." onkeypress="return isNumberKey(event)" maxlength="10" value="" autocomplete="off" />
                                        </div>
                                    </div>
                                    <div class="form-group row" id="pay_cardno_div">
                                        <label class="col-lg-2 col-form-label">Card No <span class="text-mandatory">*</span></label>
                                        <div class=" col-lg-10">
                                            <input type="text" class="form-control col-lg-12" name="pay_cardno" id="pay_cardno" placeholder="Card No" value="" maxlength="20" onkeypress="return isNumberKey(event)" />
                                        </div>
                                    </div>
                                    <div id="cash_denomination">
                                        <div class="form-group row">
                                            <label class="col-lg-3 col-form-label">Cash Denomination <span class="text-mandatory">*</span></label>
                                            <div class=" col-lg-3">
                                                <select name="cash_id" id="cash_id" data-placeholder="Choose a Cash.." class="form-control col-lg-12 select">
                                                    <option value=""></option>
                                                    <?php
                                                    $dbconn = new dbhandler();
                                                    echo $dbconn->fnFillComboFromTable_Where("cash_id", "cash_name", "tbl_cash_details", "cash_name", " WHERE cash_status = '1'") ?>
                                                </select>
                                            </div>
                                            <label class="  col-lg-2 col-form-label">Cash Count <span class="text-mandatory"> *</span></label>
                                            <div class="col-lg-2">
                                                <input type="text" class="form-control" name="cash_count" id="cash_count" maxlength="6" onkeypress="return isNumberKey(event)" value="" />
                                            </div>
                                            <div class="form-group col-lg-2">
                                                <button class=" form-control btn btn-success" id="add_items" name="add_items" type="button"> +</button>
                                            </div>
                                        </div>
                                        <div class="form-group row">
                                            <div id="show_table" class="col-md-12">
                                                <table class="table table-xs table-bordered" style="font-size: small !important;">
                                                    <thead>
                                                        <tr class="bg-teal">
                                                            <th width="5%">SNo.</th>
                                                            <th width="20%">Cash</th>
                                                            <th width="5%">Count</th>
                                                            <th width="5%">Total</th>
                                                            <th width="5%">Action</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>

                                                    </tbody>
                                                    <tfoot>
                                                        <td></td>
                                                        <td></td>
                                                        <td align="right"><b>Total</b></td>
                                                        <th style="text-align: right;" id="tot_cost"><b></b></th>
                                                        <td></td>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                        <!-- <script type="text/javascript">remove_item(0);</script> -->
                                    </div>
                                    <br>
                                    <!-- <legend></legend> -->
                                    <div class="form-group row">
                                        <label class="col-lg-2 col-form-label">Remarks <br> (if any)</label>
                                        <div class="col-lg-10">
                                            <textarea type="text" name="pay_remarks" id="pay_remarks" class="form-control" maxlength="250"></textarea>
                                        </div>
                                    </div>
                                </div>
                                <?php } ?>
                                <div class="card-footer text-center">
                                    <?php if ($closed == '') { ?>
                                        <INPUT class="btn btn-custom mr-2" type="submit" name="SAVE" value="SAVE">
                                    <?php } ?>
                                        <INPUT class="btn btn-light mr-2" type="button" name="cancel" value="Cancel" onClick="javascript:window.location.href='lst_sales_receipt.php'">
                                    <?php if ($bal > 0 && fnReceiptCanConfirm($obj)) { ?>
                                      	<span class="btn btn-warning mr-2" id="Credit">Mark as Credit Sales</span>
                                    <?php } ?>
                                    <?php if ($obj->so_status == 1 && $obj->so_verify_status == 1 && in_array((int)$obj->pay_status, array(1, 2, 3)) && $obj->so_approve_status == 0 && $obj->so_cancel_status == 0) {
                                        echo fnRevokeButton('PAY', $obj->so_id, $obj->bie_branch_id, $obj->pay_status == 3 ? 'Revoke Mark as Credit' : 'Revoke Payment Confirm');
                                    } elseif ($obj->pay_status == 0) {
                                        echo fnRevokeNote($conn, 'PAY', $obj->so_id);
                                    } ?>

                                
                                </div>
                            </div>

                    </div>
                    <div class="col-md-5">
                        <div class="card">
                            <div class="card-header bg-pgheader text-white header-elements-inline">
                                <h6 class="card-title">Receipt Details</h6>
                            </div>
                            <div class="card-body">
                                <table class="table table-xs table-bordered" style="font-size: small !important;">
                                    <thead>
                                        <tr class="bg-teal">
                                            <th width="20%">Date</th>
                                            <th>Amount</th>
                                            <th width="40%"> Payment Mode</th>
                                            <th>Remarks</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                    <?php foreach ($receipts as $r) {
                                        $mode = fnReceiptMode($r);
                                        if ($r->pay_type == 'C') {
                                            $mode = '<a data-toggle="modal" data-target="#modalCashDets" href="" data-id="' . $r->receipt_id . '">Cash</a>';
                                        }
                                        echo '<tr><td>' . date('d-m-Y', strtotime($r->pay_date)) . '</td><td align="right">' . number_format($r->pay_amount, 2) . '</td><td>' . $mode . '</td><td>' . htmlspecialchars($r->pay_remarks) . '</td></tr>';
                                    } ?>
                                    </tbody>
                                    <tr style="font-weight:bold"><td align="right">Total</td><td align="right"><?php echo number_format($total_amt, 2); ?></td><td></td><td></td></tr>
                                    <tr style="font-weight:bold"><td align="right">Balance</td><td align="right"><?php echo number_format($bal, 2); ?></td><td></td><td></td></tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </form>
            <?php include("inc/common/footer.php") ?>
        </div>
    </div>
    <?php include("modal_cash_dts.php") ?>

</html>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.js"></script>
<script language="javascript">
    $(document).ready(function() {
        $('#pay_chq_div').hide();
        $('#pay_refno_div').hide();
        $('#pay_chq_dt').hide();
        $('#pay_cardno_div').hide();
        $('#cash_denomination').hide();
        $('#pay_type').trigger("change");
    });
    $('#pay_type').change(function() {
        var pay_mode = $('#pay_type').val();
        if (pay_mode == "Q") {
            $('#pay_chq_div').show();
            $('#pay_refno_div').hide();
            $('#pay_refno').val('');
            $('#pay_chq_dt').show();
            $('#pay_cardno_div').hide();
            $('#pay_cardno').val('');
            $('#cash_denomination').hide();
        } else if (pay_mode == "N") {
            $('#pay_refno_div').show();
            $('#pay_chq_dt').show();
            $('#pay_chq_div').hide();
            $('#pay_chq_no').val('');
            $('#pay_cardno_div').hide();
            $('#pay_cardno').val('');
            $('#cash_denomination').hide();

        } else if (pay_mode == "B") {
            $('#pay_cardno_div').show();
            $('#pay_chq_dt').show();
            $('#pay_chq_div').hide();
            $('#pay_chq_no').val('');
            $('#pay_refno_div').hide();
            $('#pay_refno').val('');
            $('#cash_denomination').hide();
        } else if (pay_mode == "A") {
            $('#pay_refno_div').show();
            $('#pay_chq_dt').show();
            $('#pay_chq_div').hide();
            $('#pay_chq_no').val('');
            $('#pay_cardno_div').hide();
            $('#pay_cardno').val('');
            $('#cash_denomination').hide();
        } else if (pay_mode == "C") {
            $('#pay_refno_div').hide();
            $('#pay_chq_dt').hide();
            $('#pay_chq_div').hide();
            $('#pay_chq_no').val('');
            $('#pay_cardno_div').hide();
            $('#pay_cardno').val('');
            $('#cash_denomination').show();
        } else {
            $('#pay_chq_div').hide();
            $('#pay_chq_no').val('');
            $('#pay_refno_div').hide();
            $('#pay_refno').val('');
            $('#pay_chq_dt').hide();
            $('#pay_cardno_div').hide();
            $('#pay_cardno').val('');
            $('#cash_denomination').hide();
        }
    });

    var saving = false;

    function fnValidate() {
        if (saving) { // a second click
            return false;
        }
        var f = document.thisForm;
        var amount = parseFloat(f.pay_amount.value);
        if (isNaN(amount) || amount <= 0) {
            alert("Please enter the Amount..!");
            f.pay_amount.focus();
            return false;
        }
        if (amount > parseFloat($('#bal').val()) + 10) {
            alert("The Amount is more than the balance of " + $('#bal').val() + "..!");
            f.pay_amount.focus();
            return false;
        }
        if (notSelected(f.ledger_id, "Ledger ..!") || notSelected(f.pay_type, "Payment Mode ..!")) {
            return false;
        }
        var type = f.pay_type.value;
        if (type == "Q" && isNull(f.pay_chq_no, "Cheque No. ..!") || type == "B" && isNull(f.pay_cardno, "Card No. ..!") || (type == "N" || type == "A") && isNull(f.pay_refno, "Reference No. ..!")) {
            return false;
        }
        if (type != "C" && isNull(f.pay_chq_dt, type == "Q" ? "Cheque Dt. ..!" : "Date of the payment ..!")) {
            return false;
        }
        if (type == "C" && Math.abs(amount - (parseFloat($('#tot_value_hidd').val()) || 0)) > 0.005) {
            alert("The Cash Denomination total must be the same as the Amount..!");
            return false;
        }
        saving = true;
        return true;
    }

    function remove_item(auto_id) {
        $('#cash_' + auto_id).remove();
        findReciptTotal();
    }



    function findReciptTotal() {
        var sales_total_cost = 0;
        $("#show_table tr").each(function() {
            sales_order_reci = parseFloat($(this).closest('tr').find('.cash_value').val());
            if (isNaN(sales_order_reci)) sales_order_reci = 0;
            sales_total_cost += sales_order_reci;
        });
        $('#tot_cost').html(sales_total_cost.toFixed(2));
        $('#tot_value_hidd').val(sales_total_cost.toFixed(2));
    }


    $('#add_items').click(function() {

        if (notSelected(document.thisForm.cash_id, "Cash Denomination ..!")) {
            return false;
        }
        if (isNull(document.thisForm.cash_count, "Cash Count. ..!")) {
            return false;
        }

        var table = document.getElementById("show_table");
        var rowCount = ($('#show_table').find('tr').length) - 1;
        var cash_id = $("#cash_id").val();
        var cash_count = $("#cash_count").val();


        $.ajax({
            type: "POST",
            url: "inc/cis_ajax/jquery_cash_receipt_details.php",
            data: {
                "cash_id": cash_id,
                "cash_count": cash_count,
                "row_count": rowCount,
                'mode': 'save'
            }
        }).done(function(msg) {
            $('#cash_' + cash_id).remove(); // the same note again replaces its row
            $("#show_table tbody").append(msg);
            $("#show_table tbody tr").each(function(i) {
                $(this).find('td:first').text(i + 1);
            });
            $("#cash_count").val('');
            $("#cash_id").val('').trigger('change');
            findReciptTotal();
        });
    });
    $('#pay_amount').change(function() {
        var left = parseFloat($('#bal').val()) - (parseFloat($('#pay_amount').val()) || 0);
        $('#bal_value').html(Math.max(left, 0).toFixed(2));
        $('#exissed_amount').html(Math.max(-left, 0).toFixed(2));
    });
    $('#modalCashDets').on('show.bs.modal', function(e) {
        var id = $(e.relatedTarget).data('id');
        if (id != '') {
            $.ajax({
                type: 'post',
                url: 'inc/cis_ajax/jquery_modal_cash_dts.php',
                data: {
                    'id': id
                }
            }).done(function(data) {
                // alert(data); 
                string = data.split("~");
                $('#m_supp_code').html(string[0]);
                $('#m_cash_dets').html(string[1]);
                $('#m_supp_name').html(string[2]);
                // $('#m_supp_dets').html(string[1]);
            });
        }
    });


    $("#Credit").click(function(){
		if($("#pay_remarks").val()=='')
		{
			alert('Please Enter the Remarks'); 
			return false;

		}
		else
		{
			var remarks = $("#pay_remarks").val();
			var so_id = $("#so_id").val();
			$.ajax({
			type: "POST",
			url: "inc/cis_ajax/jquery_so_pay_status.php",
			data: {'remarks':remarks, 'so_id':so_id}
			}).done(function( msg ) {
				
				window.location.replace("lst_sales_receipt.php");
			});
		}
    });

</script>