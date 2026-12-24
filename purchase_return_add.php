<?PHP
ob_start();
session_start();
require_once("inc/common/userclass.php");
// require_once ("inc/common/dbrowiterator.php");	

isAdmin();



$conn = new dbconnect();
$dbconn = new dbhandler();
// 2026-09-24 csrf token check + transaction rollback on all post handlers
// 2026-10-07 posted row counts via fnRowCount() - count() on a single value is fatal on php 8
// 2026-11-24 item name / code / HSN read by id for a deleted item too - a document holding an item deleted later showed it blank

// 2026-12-25 the goods come from this GRN only (the rejected goods of every GRN were listed and saved), one return per GRN, checks in inc/common/purchase_return.php
require_once("inc/common/purchase_return.php");

if (isset($_POST['SAVE']) || isset($_POST['UPDATE']) || isset($_POST['FINALIZE'])) {
	if (!csrf_check('purchase_return')) {
		csrf_fail('purchase_return_list.php');
	}
	$rtn_id = isset($_POST['SAVE']) ? 0 : (int)$_POST['txtHid'];
	try {
		$no = fnPrSave($conn, $rtn_id, (int)$_POST['grn_id'], isset($_POST['FINALIZE']));
		$_SESSION['_msg'] = "Purchase Return " . $no . (isset($_POST['FINALIZE']) ? " sent for approval..!" : " successfully saved..!");
	} catch (Exception $e) {
		fnSaveFail($conn, $e, $rtn_id > 0 ? 'purchase_return_add.php?rtn_id=' . $rtn_id : 'purchase_return_list.php');
	}
	header("location:purchase_return_list.php");
	die();
}

// the return to edit, or the GRN to make one from
$row = isset($_REQUEST['rtn_id']) ? fnPrRow($conn, 'tbl_purchase_return', 'rtn_id', $_REQUEST['rtn_id']) : null;
$get = fnPrRow($conn, 'tbl_grn', 'grn_id', $row ? $row->grn_id : (isset($_REQUEST['grn_id']) ? $_REQUEST['grn_id'] : 0));
$no = isset($_REQUEST['rtn_id']) && !$row ? "Purchase return not found..!" : fnPrRefused($conn, $get, $row);
if ($no != '') {
	$_SESSION['_msg_err'] = $no;
	header("location:purchase_return_list.php");
	die();
}
$po_date = $dbconn->GetSingleReconrd("tbl_purchase_order","po_date","po_id",$get->po_id);
$po_date = $po_date > '2000-01-01' ? date("d-m-Y", strtotime($po_date)) : '';
$po_no = $dbconn->GetSingleReconrd("tbl_purchase_order","po_refno","po_id",$get->po_id);
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta type="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Purchase Return</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>

</head>

<script type="text/javascript">

function fnValidate()
{
	if (document.thisForm.rtn_date.value == '') {
		alert('Please enter the Purchase Return Date..!');
		document.thisForm.rtn_date.focus();
		return false;
	}
	return true;
}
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
							<span class="breadcrumb-item active">Purchase Return</span>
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
								<h6 class="card-title"> Purchase Return</h6>
								<div class="header-elements">
									<div class="list-icons">
										<a class="list-icons-item" href="purchase_return_list.php" title="Purchase Return List"><i class="icon-arrow-left52 mr-2"></i></a>
										<a class="list-icons-item" data-action="fullscreen"></a>
									</div>
								</div>

							</div>
							<form name='thisForm' id="validate" class="form-horizontal" method='post' action="purchase_return_add.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
								<?php csrf_fields('purchase_return'); ?>
                                  
                                <fieldset>
                                    <div class="row-fluid well">	
                                    <input type="hidden" name="grn_id" id="grn_id" value="<?php echo (int)$get->grn_id; ?>">
                                    

                                        <div class="row pt-2 pl-2 pr-2">
                                            
                                                <label class="col-lg-1 col-form-label">Purchase Order No <span class="text-error"></span></label>
                                                <div class="col-lg-3"><input type="text" tabindex="-1" class="form-control" name="po_no" readonly value="<?php echo fnV($po_no); ?>" /></div>
                                            
                                          
                                                <label class="col-lg-1 col-form-label">Purchase Order Date <span class="text-error"></span></label>
                                                <div class="col-lg-3"><input type="text" readonly tabindex="-1" class="form-control" name="pi_date" value="<?php echo $po_date; ?>" /></div>
                                            
                                            
                                                <label class="col-lg-1 col-form-label">Suppliers <span class="text-error">*</span></label>
                                                <div class="col-lg-3">
                                                    <input type="text" class="form-control" readonly tabindex="-1" value="<?php echo fnV($dbconn->GetSingleReconrd("mst_supplier_new", "supp_name", "supp_id", $get->supp_id)); ?>" />
                                                </div>
                                            

                                            
                                        </div>

                                        <div class="row pt-2 pl-2 pr-2">
                                            
                                                <label class="col-lg-1 col-form-label">Purchase Return No <span class="text-error"></span></label>
                                                <div class="col-lg-3"><input type="text" class="form-control" name="rtn_no" readonly tabindex="-1" value="<?php echo $row ? fnV($row->rtn_refno) : 'New'; ?>" /></div>
                                           
                                            
                                            
                                                <label class="col-lg-1 col-form-label">Purchase Return Date <span class="text-error"></span></label>
                                                <div class="col-lg-3"><input type="date" class="form-control" min="<?php echo $get->grn_date; ?>" max="<?php echo date('Y-m-d'); ?>" name="rtn_date" value="<?php echo $row ? $row->rtn_date : date('Y-m-d'); ?>" placeholder="Date" /></div>
                                           
                                            
                                            
                                                <label class="col-lg-1 col-form-label">Bill Ref.No<span class="text-error"></span></label>
                                                <div class="col-lg-3"><input type="text" class="form-control" name="rtn_refno" readonly tabindex="-1" value="<?php echo fnV($get->grn_refno); ?>" /></div>
                                           
                                            
                                        </div>


                                        <div class="row pt-2 pl-2 pr-2">
                                            
                                                <label class="col-lg-1 col-form-label">Party DC No <span class="text-error"></span></label>
                                                <div class="col-lg-3"><input type="text" class="form-control" name="party_dc_no"  readonly tabindex="-1" value="<?php echo fnV($get->party_dc_no); ?>" /></div>
                                           
                                                <label class="col-lg-1 col-form-label">Remarks:</label>
                                                <div class="col-lg-3"><textarea name="common_remarks" id="common_remarks" maxlength="250" class="form-control"><?php echo $row ? htmlspecialchars($row->common_remarks) : ''; ?></textarea></div>
                                           
                                        </div>

                                    

                                    <div class="form-headings align-left">
                                        <label class="col-lg-3"><strong>Return Details</strong></label>
                                    </div>
                                
                                        <div class="row pr-2 pl-2">
                                            <div id="show_table" class="col-md-12">
                                                <table class="table table-xs table-bordered table-dets-responsive" style="font-size: small !important;">
                                                    <thead>
                                                        <tr class="bg-teal">
                                                            <th width="20%">Description</th>
                                                            <th width="5%">Unit</th>
                                                            <th width="5%">PO Qty</th>
                                                            <th width="5%">Bill/DC Qty</th>
                                                            <th width="5%">Return Qty</th> 
                                                            <!-- <th width="1%">Remarks</th>     -->
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                    <?php foreach (fnPrLines($conn, $get->grn_id) as $l) { ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($l->item_desciption); ?> - <b><?php echo htmlspecialchars($l->item_code); ?></b></td>
                                                            <td class="text-center"><?php echo htmlspecialchars($l->grn_unit); ?></td>
                                                            <td class="text-center"><?php echo $l->po_qty; ?></td>
                                                            <td class="text-center"><?php echo $l->grn_recived_qty; ?></td>
                                                            <td class="text-center"><?php echo $l->grn_rejected_qty; ?></td>
                                                        </tr>
                                                    <?php } ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                        <div class="card-footer text-center">
                                            <?php if ($row) { fnEditStampField($conn, 'PURCHASE_RETURN', $row->rtn_id); ?>
                                            <INPUT class="btn btn-info mr-2" type="submit" name="UPDATE" value="UPDATE">
                                            <INPUT class="btn btn-light mr-2" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
											<INPUT class="btn btn-success" type="submit" name="FINALIZE" value="Send for Approval" onclick="return fnValidate();">
                                            <input type="hidden" name="txtHid" id="txtHid" value="<?php echo (int)$row->rtn_id; ?>">
                                            
                                            <?php } else { ?>
												<INPUT class="btn btn-custom mr-2" type="submit" name="SAVE" value="Draft" >
                                                <INPUT class="btn btn-light mr-2" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);" />
                                            <input type="hidden" name="txtHid" value="0">
                                        <?php } ?>
                                            
                                        </div>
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
    <!-- <script type="text/javascript">
    	$(".rtn_remarks_id").trigger('ready');
    </script> -->
</body>

</html>