<?PHP
ob_start();
session_start();
require_once("inc/common/userclass.php");
require_once("inc/common/indent.php");
// require_once ("inc/common/dbrowiterator.php");	

isAdmin();



$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-09-24 csrf token check + transaction rollback on all post handlers
// 2026-10-07 posted row counts via fnRowCount() - count() on a single value is fatal on php 8
// 2026-10-13 named approver from Task Settings (STORE_INDENT A, else admin) - was tbl_task_user 1
// 2026-10-13 named approver may be a holder for the indent's branch - a branch-only holder was ignored

//ini_set('display_errors', '1');ini_set('display_startup_errors', '1');error_reporting(E_ALL);

// 2026-12-24 saves go through fnIndentSave (inc/common/indent.php): checks on the server, a sent indent is locked, same-time edit warning;
//            the form shows the indent's own date (every edit changed it to today)

$si_id = isset($_REQUEST['si_id']) ? (int)$_REQUEST['si_id'] : 0;

if (isset($_POST['SAVE']) || isset($_POST['UPDATE']) || isset($_POST['FINALIZE'])) {
	$si_id = isset($_POST['SAVE']) ? 0 : (int)$_REQUEST['txtHid'];
	$back = $si_id > 0 ? 'store_indent_add.php?si_id=' . $si_id : (isset($_POST['SAVE']) ? 'store_indent_add.php' : 'store_indent_list.php');
	if (!csrf_check('store_indent')) {
		csrf_fail('store_indent_list.php');
	}
	try {
		if ($si_id == 0 && !isset($_POST['SAVE'])) {
			throw new SaveRefused("Store Indent not found..!");
		}
		$refno = fnIndentSave($conn, $si_id, isset($_POST['FINALIZE']));
		$_SESSION['_msg'] = "Store Indent " . $refno . (isset($_POST['FINALIZE']) ? " sent to purchase..!" : " saved as draft..!");
		header("location:store_indent_list.php");
		die();
	} catch (Exception $e) {
		fnSaveFail($conn, $e, $back);
	}
}

$si = false;
if ($si_id > 0) {
	$si = $conn->query("SELECT * FROM tbl_store_indent WHERE si_id = " . $si_id)->fetch(PDO::FETCH_OBJ);
	$locked = fnIndentLocked($si);
	if ($locked != '') {
		$_SESSION['_msg_err'] = fnMsgText($locked);
		header("location:store_indent_list.php");
		die();
	}
}
$si_date = $si ? $si->si_date : date("Y-m-d");
$si_remarks = $si ? $si->si_remarks : '';

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta type="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?php echo PAGE_TITLE; ?> - Store Indent</title>
    <link rel="icon" href="favicon.ico" type="image/x-icon" />
    <?php include_once("inc/common/css-js.php"); ?>

</head>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.js"></script>
<!-- <script type='text/javascript' src='js/auto/jquery.autocomplete.js'></script>
<link rel="stylesheet" type="text/css" href="js/auto/jquery.autocomplete.css" /> -->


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

$('#add_items').click(function() {
		
//  alert();
		var table = document.getElementById("show_table");
		var rowCount = 1;
		var item_id = $("#item_id").val();
		var supp_id = $("#supp_id").val();
		var curr_stock = $("#curr_stock").val();
		var si_qty = parseFloat($("#si_qty").val());
		var item_moq = parseFloat($("#item_moq").val());
		var item_uom = $("#item_uom").val();
		var si_unit = $("#si_unit").val();
        
       
		var arr = [];
		var is_ch = 0;

        if (isNull(document.thisForm.item_code, "Item Name..!")) {
            return false;
        }
        if (isNull(document.thisForm.si_qty, "Quantity...!")) {
            return false;
        }
        if (!(parseInt(item_id) > 0) || !(si_qty > 0)) {	// 2026-12-24 a typed name that is not picked from the list, or qty 0
            alert(!(parseInt(item_id) > 0) ? "Please select the Item from the list..!" : "Please check the Quantity..!");
            return false;
        }
        // 2026-11-13 MOQ is in the main unit - checked only when the main unit (first in the list) is chosen
        if(si_qty < item_moq && $('#si_unit').prop('selectedIndex') <= 0)
        {
            alert("Please check the Quantity (MOQ " + item_moq + ")");
            $("#si_qty").val('');
            return false; 
        }
       
       // alert();


		$("#show_table tr").each(function() {
			arr.push(this.id);
		});

		if (jQuery.inArray('item' + item_id, arr) != -1) {	// 2026-12-24 row ids are item123 - adding an item again made a second line

			var is_ch = 1;
		}

		$.ajax({
			type: "POST",
			url: "inc/cis_ajax/jquery_store_indent_details.php",
			data: {
				"item_id": item_id,
				"curr_stock": curr_stock,
				"item_uom": item_uom,
				"item_moq": item_moq,
				"si_qty": si_qty,
				"si_unit": si_unit,
				"si_id": <?php echo $si_id; ?>,
				'mode': 'save'
			}
		}).done(function(msg) {
            //alert(msg);
			if (is_ch == 0) {
				$("#show_table tbody").append(msg);
			} else {
				$("#item" + item_id).replaceWith(msg);
                //alert(msg);
			}
			$("#item_id").val('');
			$("#item_code").val('');
			$("#curr_stock").val('');
			$("#item_uom").val('');
			$("#item_moq").val('');
			$("#si_qty").val('');
			$("#si_unit").val('');
			
			// findQuotationItemTotal();
		});
        
        // if(si_qty < item_moq)
        // {
        //     // alert();
        //     alert('Store Indent Qty Must be Greater or Equal to MOQ Qty');
            
        //     return false;
        //     $("#si_qty").val('');
        // }
        // document.thisForm.submit();

	});

    

    $('#item_code').autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: "inc/auto/select_store_indent_items.php",
                    dataType: "json",
                    data: {
                        q: request.term,
                        si_id: <?php echo $si_id; ?>
                    },
                    beforeSend:function(){
                        $('#item_id').val('');
                        $('#curr_stock').val('');
                        $('#item_moq').val('');
                        $('#si_qty').val('');
                        $('#item_uom').val('');
                        $('#si_unit').val('');
                       
                    },
                    success: function(data) {
                        response(data);
                    }
                });
            },
            minLength: 1,
            select: function(event, ui) {

                // $('#search_item').val(ui.item.value);
                $("#curr_stock").val(ui.item.item_curr_stock);
                $("#item_uom").val(ui.item.item_uom);
                $("#item_moq").val(ui.item.item_order_min_qty);
                $('#item_id').val(ui.item.id);
            }
        }).data('ui-autocomplete')._renderItem = function(ul, item) {
            return $("<li class='ui-autocomplete-row'></li>")
                .data("item.autocomplete", item)
                .append(item.label)
                .appendTo(ul);
            };

            $("#item_code").on("autocompleteselect", function(event, ui) {
				if (ui && ui.item) {
					var string = ui.item.value.split('~'); // Assuming 'formatted' contains the selected value
					$("#item_id").val(string[3]);
					$("#curr_stock").val(string[1]);
					$("#item_moq").val(string[2]);
					$("#item_uom").val(string[4]);

                    var item_id = ui.item.id;
					//var item_id = string[3];
					
					$.ajax({
						type: "POST",
						url: "inc/cis_ajax/jquery_multi_uom.php",
						data: {
							"item_id": item_id,
						}
					}).done(function(msg) {
                       // alert(msg);
                        console.log("Response from PHP script:", msg); 
						// console.log("Response from PHP script:", msg);
						// alert("Dropdown population function called");
						$('#si_unit').empty(); // Clear the dropdown before appending options
						var optionArray = msg.split('#');
						for (var i = 0; i < optionArray.length; i++) {
							if (optionArray[i].trim() !== "") {
								var optionDetails = optionArray[i].split('~');
								// console.log("Option details:", optionDetails); 
								// console.log("Option value:", optionDetails[0]); // Log the option value
                                // console.log("Option label:", optionDetails[1]); // Log the option label
								$('#si_unit').append("<option value='" + optionDetails[0] + "'>" + optionDetails[1] + "</option>");
							}
						}
						// Reinitialize the Select2 plugin after updating options
						$("#si_unit").select2();
					});
				}
			});

       

          
           
});

function fnValidate()
{
    if ($('#show_table .temp_item_id').length == 0) {
        alert("Please add Products to this Store Indent..");
        return false;
    }
    return true;	// 2026-12-24 the form was sent twice on one click (submit() here and the button itself)
}

function remove_item_si_details(item_id){

$('#item' + item_id).remove();


}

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
                            <span class="breadcrumb-item active">Store Indent</span>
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
                                <h6 class="card-title"> Store Indent</h6>
                                <div class="header-elements">
                                    <div class="list-icons">
                                        <a class="list-icons-item" href="store_indent_list.php" title="Direct Store Indent"><i class="icon-arrow-left52 mr-2"></i></a>
                                        <a class="list-icons-item" data-action="fullscreen"></a>
                                    </div>
                                </div>
                            </div>
                                <form name='thisForm' id="validate" class="form-horizontal" method='post' action="store_indent_add.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
                                	<?php csrf_fields('store_indent'); fnEditStampField($conn, 'STORE_INDENT', $si_id); ?>
                                    <input type="hidden" name="txtHid" id="txtHid" value="<?php echo $si_id; ?>">
                                    <!-- <input type="hidden" name="si_qty" id="si_qty" value=""> -->
                                    <!--<input type="hidden" name="manu_item_id" id="manu_item_id" value="">-->

                                    <fieldset>
                                        <?php
										// echo $_SESSION['_user_branch'];
                                            if ($si) {
                                                $si_no = leadingZeros($si->si_slno, 4);
                                            } else {
                                                // $si_no = leadingZeros($dbconn->GetMaxValue('tbl_store_indent', 'si_slno', '  1 ', 1) + 1, 4);
												$si_finyr=$dbconn->GetSingleReconrd("mst_finyear", "finyr", "finyr_active", 1);
                                                //$si_no = leadingZeros($dbconn->GetMaxValue('tbl_store_indent', 'si_slno', 'si_finyr',$si_finyr) + 1, 4);
												$si_no = leadingZeros($dbconn->GetMaxValue('tbl_store_indent', 'si_slno', ' branch_id="'.$_SESSION['_user_branch'].'" AND si_finyr',$si_finyr) + 1, 4);
                                                

                                            }
                                        ?>

                                       
                                        <div class="card-body">
                                            <div class="form-group">
                                                <div class="row">
                                                    <label class="col-lg-1 col-form-label">Store Indent No. <span class="text-mandatory"> *</span></label>
                                                    <div class="col-lg-3">
                                                        <input type="text" class="form-control" name="si_no" readonly value="<?php echo fnV($si_no); ?>" />
                                                    </div>

                                                    <label class="col-lg-1 col-form-label">Indent Date <span class="text-mandatory"> *</span></label>
                                                    <div class="col-lg-3">
													    <input type="date" name="si_date" id="si_date" class="form-control" required maxlength="75" max="<?php echo date('Y-m-d'); ?>"  value="<?php echo $si_date; ?>" placeholder="Date" />
                                                    </div>
                                                </div>
                                            </div>
                                            <legend class="font-weight-semibold"><i class="icon-cart mr-2"></i>Store Indent Details</legend>

                                            <div class="form-group row">
                                                <div class="form-group col-md-4">
                                                    <label>Item Name<span class="text-mandatory"> *</span></label>
                                                    <input type="text" class="form-control" placeholder="Items" name="item_code" id="item_code" autocomplete="" />
											        <input type="hidden" name="item_id" id="item_id" value="">
                                                </div>

                                                <div class="form-group pl-0 col-md-1">
                                                    <p><b>In Stock</b></p>
                                                    <input type="text" class="form-control" name="curr_stock" id="curr_stock" maxlength="9" readonly value="" />
                                                </div>

                                               

                                                <div class="form-group pl-0 col-md-2">
                                                    <p><b>MOQ</b></p>
                                                 
                                                        <input type="text" class="form-control" name="item_moq" id="item_moq" maxlength="7" tabIndex="-1" readonly value="" />
                                                 
                                                </div>
                                                <div class="form-group pl-0 col-md-2">
                                                    <p><b>Quantity</b><span class="text-mandatory"> *</span></p>
                                                    
                                                        <input type="text" class="form-control" name="si_qty" id="si_qty" maxlength="7" tabIndex="-1" onkeypress="return isNumberKey_With_Dot(event)" value="" />
                                                  
                                                </div>
                                                <div class="form-group pl-0 col-md-2">
                                                    <p><b>UOM</b></p>
                                                    <select name="si_unit" id="si_unit"  data-placeholder="Choose a UOM.." class="select">
                                                       
                                                    </select>
                                                    <!-- <script>
                                                        document.thisForm.pi_unit.value = "<?php //echo $get->pi_unit; ?>";
                                                    </script> -->
                                                </div>

                                                <div class="form-group pl-0" id="item_indv_add_btn">
                                                    <button class="btn btn-success mr-2 mt-4 pt-1" id="add_items" name="add_items" type="button"> +</button>
                                                </div>
                                            </div>


                                            <div class="form-group row">
                                                <div id="show_table" class="col-md-12">
                                                    <table class="table table-bordered" style="font-size: small !important;">
                                                        <thead>
                                                            <tr class="bg-teal">
                                                                
                                                                <th width="10%">Item Code</th>
                                                                <th width="20%">Description</th>
                                                                <th width="5%">In Stock</th>
                                                                <th width="5%" style="text-align:center;">UOM</th>
                                                                <th width="5%">MOQ</th>
                                                                <th width="5%" style="text-align:center;">Quantity</th>
                                                                <th width="10%" style="text-align:center;">Action</th>
                                                                <!--<th width="8%">&nbsp;</th>-->
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php
															// 2026-12-24 saved lines and added lines through one function (fnIndentRow)
															if ($si) {
																foreach ($conn->query("SELECT * FROM tbl_store_indent_details WHERE si_id = " . $si_id . " ORDER BY si_details_id")->fetchAll(PDO::FETCH_OBJ) as $itm) {
																	$item = fnIndentItem($conn, $itm->item_id, $si->branch_id);
																	$unit = $itm->si_unit > 0 ? $itm->si_unit : $item->item_uom;
																	echo fnIndentRow($item, $itm->si_qty, $unit, $dbconn->GetSingleReconrd("mst_uom", "uom_name", "uom_id", (int)$unit), $itm->item_moq, $itm->curr_stock);
																}
															}
															?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                                <!-- <script type="text/javascript">
                                                    remove_item(0);
                                                </script> -->

                                            <div class="form-group pl-0 col-md-12 pt-4">
                                                <label>Remarks (if any) : <span class="text-mandatory"></span></label>
                                                <textarea name="si_remarks" maxlength="500" id="si_remarks" class="form-control"><?php echo htmlspecialchars((string)$si_remarks); ?></textarea>
										    </div>

                                        </div>
                                        <div class="card-footer text-center">

                                            <?php if ($si) { ?>
                                                <INPUT class="btn btn-info" type="submit" name="UPDATE" value="UPDATE">
                                                <INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
												<INPUT class="btn btn-success mr-2" type="submit" name="FINALIZE" value="Send to Purchase">
                                            <?php } else { ?>
                                                <INPUT class="btn btn-info" type="submit" name="SAVE" value="SAVE">
                                                <INPUT class="btn btn-light " type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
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