<?php
ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/repair.php");

isAdmin();

$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-09-24 csrf token check + transaction rollback on all post handlers
// 2026-10-07 posted row counts via fnRowCount() - count() on a single value is fatal on php 8
// 2026-11-24 item name / code / HSN read by id for a deleted item too - a document holding an item deleted later showed it blank

// 2026-12-25 saves in inc/common/repair.php: prices from the item master (they came from the page), edit lock after sending, two users at once
if (isset($_POST['SAVE']) || isset($_POST['UPDATE'])) {
	if (!csrf_check('repair_indent')) {
		csrf_fail('repair_indent_list.php');
	}
	$update_id = isset($_POST['UPDATE']) ? (int)$_POST['txtHid'] : 0;
	try {
		$_SESSION['_msg'] = "Repair Indent " . fnRepairSave($conn, $update_id) . " successfully saved..!";
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'repair_indent_add.php' . ($update_id > 0 ? '?sal_repair_id=' . $update_id : ''));
	}
	header("location:repair_indent_list.php");
	die();
}

$sal_repair_date = date('Y-m-d');
$so_id = 0;
$inv_id = 0;
$supp_id = 0;

$get = null;
if (isset($_REQUEST['sal_repair_id'])) {
	$get = fnRepairGet($conn, $_REQUEST['sal_repair_id']);
	$no = fnRepairLocked($get);
	if ($no != '') {
		$_SESSION['_msg_err'] = $no;
		header("location:repair_indent_list.php");
		die();
	}
	$sal_repair_date = $get->sal_repair_date;
	$so_id = $get->so_id;
	$inv_id = $get->inv_id;
	$supp_id = $get->supp_id;
} elseif (isset($_REQUEST['inv_id'])) {
	$get_val = $conn->query("SELECT * FROM tbl_invoice WHERE inv_status = '1' AND inv_id = " . (int)$_REQUEST['inv_id']);
	if ($get_val->rowCount() > 0) {
		$inv = $get_val->fetch(PDO::FETCH_OBJ);

		$inv_id = $inv->inv_id;
		$supp_id = $inv->supp_id;
		$so_id = $inv->so_id;
	}
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta type="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title>
		<?php echo PAGE_TITLE; ?>-Repair Indent
	</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>

	<script src="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.js"></script>
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.12.1/jquery-ui.css" />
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
							<span class="breadcrumb-item active">Repair Indent</span>
						</div>
						<a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
					</div>
				</div>
			</div>
			<!-- /page header -->
			<!-- This Form UI Starts here --->
			<div class="content pt-0">
				<div class="row">
					<div class="col-md-12">
						<form name='thisForm' class="form-horizontal" method='post' action="repair_indent_add.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
							<?php csrf_fields('repair_indent'); ?>
							<?php if ($get) { fnEditStampField($conn, 'REPAIR', $get->sal_repair_id); } ?>
							<fieldset>
								<div class="card">
									<div class="card-header bg-pgheader text-white header-elements-inline">
										<h6 class="card-title"> Repair Indent Add</h6>
										<?php
										$repair_no = $get ? leadingZeros($get->sal_repair_slno, 3) : 'New';	// the number is given on save
										?>

										<div class="header-elements">
											<div class="list-icons">
												<a class="list-icons-item" href="repair_indent_list.php" title="Repair Indent List"><i class="icon-arrow-left52 mr-2"></i></a>
												<a class="list-icons-item" data-action="fullscreen"></a>
											</div>
										</div>
									</div>
									<div class="card-body">

										<div class="form-group row">
											<label class="col-lg-2 col-form-label">Repair No <span class="text-mandatory"></span></label>
											<div class="col-lg-4">
												<input type="text" class="form-control" readonly id="repair_no" name="repair_no" tabindex="-1" style="font-size: 16px; color: blue; font-weight: bold;" value="<?php echo fnV($repair_no); ?>" />
											</div>
											<label class="col-lg-2 col-form-label">Repair Date <span class="text-mandatory"> *</span></label>
											<div class="col-lg-4">
												<input type="date" name="sal_repair_date" id="sal_repair_date" class="form-control" max="<?php echo date('Y-m-d'); ?>" value="<?php echo $sal_repair_date; ?>" placeholder="Date" />
											</div>
										</div>

										<div class="form-group row">
											<label class="col-lg-2 col-form-label">Customer<span class="text-mandatory"> *</span></label>
											<div class="col-lg-4">
												<select name="supp_id" id="supp_id" data-placeholder="Choose a Customer.." class="select select-search">
													<option value="">-- Select Customer --</option>
													<?php
													$dbconn = new dbhandler();
													echo $dbconn->fnFillComboFromTable_Where("supp_id", "CONCAT(supp_name,' - ',supp_add2)", "mst_supplier_new", "supp_id", " WHERE supp_status = '1' AND supp_type = 'C'");
													?>
												</select>
												<script>
													document.thisForm.supp_id.value = "<?php echo $supp_id; ?>";
												</script>
											</div>

											<label class="col-lg-2 col-form-label">Invoice </label>
											<div class="col-lg-4">
												<select name="inv_id" id="inv_id" data-placeholder="Choose a Customer.." class="select select-search">
													<option value="" selected>-- Select Invoice --</option>
													<?php
													if ($inv_id != '') {
														$dbconn = new dbhandler();
														echo $dbconn->fnFillComboFromTable_Where("inv_id", "CONCAT(inv_slno,' - ',inv_date)", "tbl_invoice", "inv_id", " WHERE inv_status = 1 and inv_id=" . $inv_id);
													} ?>
												</select>
												<script>
													document.thisForm.inv_id.value = "<?php echo $inv_id > 0 ? $inv_id : ''; ?>";
												</script>
											</div>
										</div>

										<!-- <legend class="font-weight-semibold"></legend> -->
										<legend class="font-weight-semibold "><i class="icon-address-book  mr-2"></i>Repair Indent Details</legend>

										<div class="row pt-1">
											<div class="col-md-12">
												<fieldset>
													<div class="form-group row">
														<div class="form-group col-md-3">
															<p><b>Item Name</b></p>
															<div>
																<select name="repair_item_id" id="repair_item_id" class="select  select-search">
																	<option value="">-- Select --</option>
																	<?php
																	$dbconn = new dbhandler();
																	echo $dbconn->fnFillComboFromTable_Where("item_id", "CONCAT(item_desciption,' - ',item_code)", "tbl_item_details", "item_id", " WHERE item_status=1 AND item_dept_sales=1");
																	?>
																</select>
															</div>
														</div>

														<!-- <div class="form-group col-md-2">
															<p><b>Spare Item Name</b></p>
															<input type="text" class="form-control" name="item_name" id="item_name" value="" />
															<input type="hidden" name="item_id" id="item_id" value="">
														</div> -->

														<div class="form-group pl-0 col-md-1">
															<p><b>Qty</b></p>
															<input type="text" class="form-control" name="repair_qty" id="repair_qty" maxlength="6" onkeypress="return isNumberKey(event)" value="" />
														</div>

														<div class="form-group pl-2 col-md-1">
															<p><b>Unit</b></p>
															<input type="text" class="form-control" name="repair_unit" id="repair_unit" value="" tabIndex="-1" readonly />
														</div>

														<div class="form-group pl-0 col-md-1">
															<p><b>Sale Price</b></p>
															<input type="text" class="form-control" name="repair_selling_price" id="repair_selling_price" onkeypress="return isNumberKey_With_Dot(event)" tabIndex="-1" readonly value="" />
														</div>

														<div class="form-group pl-1 col-md-1">
															<p><b>VAT</b></p>
															<div class="input-append">
																<input type="text" class="form-control" name="repair_tax" id="repair_tax" maxlength="9" tabindex="-1" readonly value="" />
															</div>
														</div>

														<div class="form-group pl-1 col-md-1">
															<p><b>Total</b></p>
															<input type="text" class="form-control" name="repair_total_value" id="repair_total_value" maxlength="9" tabindex="-1" readonly value="" />
														</div>

														<div class="form-group pl-0" id="item_indv_add_btn">
															<button class="btn btn-success mr-2 mt-4 pt-1" id="add_items" name="add_items" type="button"> +</button>
														</div>
													</div>
												</fieldset>
											</div>
										</div>

										<div class="form-group row">
											<div id="package_table" class="col-md-12">
												<table class="table table-xs table-bordered" style="font-size: small !important;">
													<thead>
														<tr class="bg-teal">
															<th>Repair Item</th>
															<!-- <th>Spare Item</th> -->
															<th>Qty</th>
															<th>Unit</th>
															<th>Rate</th>
															<th>Taxable Value</th>
															<th>Tax %</th>
															<th>Amount</th>
															<th></th>
														</tr>
													</thead>
													<tbody>
														<?php
														if ($get) {
															foreach ($conn->query("SELECT d.*, CONCAT(i.item_desciption, ' - ', i.item_code) AS name FROM tbl_sales_repair_details d LEFT JOIN tbl_item_details i ON i.item_id = d.repair_item_id
																WHERE d.sal_repair_id = " . (int)$get->sal_repair_id . " ORDER BY d.repair_details_id")->fetchAll(PDO::FETCH_OBJ) as $obj) {
																echo fnRepairRow($obj->name, $obj);
															}
														}
														?>
													</tbody>
												</table>
											</div>
										</div>
									</div>
						</form>
						<div class="card-footer text-center pt-2">

							<?php if ($get) { ?>
								<INPUT class="btn btn-custom mr-2" type="submit" name="UPDATE" value="UPDATE">
								<input type="hidden" name="txtHid" id="txtHid" value="<?php echo (int)$get->sal_repair_id; ?>">
								<INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
							<?php } else { ?>
								<INPUT class="btn btn-custom mr-2" type="submit" name="SAVE" value="Save">
								<INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
								<input type="hidden" name="txtHid" value="0">
							<?php } ?>

							<!-- End of This Form UI  --->
						</div>
					</div>
				</div>
			</div>

		</div>
</body>
<!-- Footer -->
<?php include("inc/common/footer.php") ?>
<!-- /footer -->
<!---------script-------->

<script language="javascript">
	var wasSubmitted = false;

	function fnValidate() {

		if (isNull(document.thisForm.supp_id, "Customer..!")) {
			return false;
		}

		if ($('#package_table tbody tr').length == 0) {
			alert("Please add Repair Indent Details");
			return false;
		}

		if (!wasSubmitted) {
			wasSubmitted = true;
			return true;
		}
		return false;
	}
</script>
<script type="text/javascript">
	$(function() {
		<?php
		if (!empty($_SESSION['_msg'])) {
			echo "$.jGrowl('" . $_SESSION['_msg'] . "', { sticky: false, theme: 'growl-success',shutdown:'0.9', header: 'Success!' });";
			$_SESSION['_msg'] = "";
		}

		if (!empty($_SESSION['_msg_err'])) {
			echo "$.jGrowl('" . $_SESSION['_msg_err'] . "', { sticky: false, theme: 'growl-error', shutdown:'0.9', header: 'Error!' });";
			$_SESSION['_msg_err'] = "";
		}
		?>

		// When qty changes, recalculate total
		$('#repair_qty').change(function() {
			$('#repair_total_value').val('');
			if ($("#repair_item_id").val() == '' || $(this).val() == '') {
				return;
			}
			$.post('inc/cis_ajax/jquery_sales_repair_details.php', { repair_item_id: $("#repair_item_id").val(), repair_qty: $(this).val(), mode: 'total' }).done(function(msg) {
				$('#repair_total_value').val($.trim(msg).indexOf('ERR:') === 0 ? '' : $.trim(msg));
			});
		});

		$('#add_items').click(function() {
			if (isNull(document.thisForm.repair_item_id, "Item Name..!") || isNull(document.thisForm.repair_qty, "Qty..!")) {
				return false;
			}
			var repair_item_id = $("#repair_item_id").val();
			$.post('inc/cis_ajax/jquery_sales_repair_details.php', { repair_item_id: repair_item_id, repair_qty: $("#repair_qty").val() }).done(function(msg) {
				msg = $.trim(msg);
				if (msg.indexOf('ERR:') === 0) {
					alert(msg.substr(4));
					return;
				}
				if ($("#RI_" + repair_item_id).length) {	// the same item again replaces its row
					$("#RI_" + repair_item_id).replaceWith(msg);
				} else {
					$("#package_table tbody").append(msg);
				}
				$("#repair_item_id").val('').trigger('change');
			});
		});


		// When customer changes — load their invoices
		$("#supp_id").change(function() {
			let supp_id = $(this).val();
			if (supp_id > 0) {
				$.ajax({
					type: "POST",
					url: "inc/cis_ajax/jquery_select_customer_invoice.php",
					data: {
						"supp_id": supp_id,
						"mode": "InvoiceList",
					}
				}).done(function(msg) {
					$('#inv_id option').remove();
					var dataArr = msg.split('#');
					$.each(dataArr, function(i, element) {
						if (dataArr[i] != "") {
							var dataArr2 = dataArr[i].split('~');
							$('#inv_id').append("<option value='" + dataArr2[0] + "'>" + dataArr2[1] + "</option>");
						}
					});
					$("#s2id_inv_id").select2('val', '');
					$("#inv_id").trigger("liszt:updated");
				});
			}
		});


		// When invoice changes — load its items into repair_item_id dropdown
		$("#inv_id").change(function() {
			let inv_id = $(this).val();
			if (inv_id > 0) {
				$.ajax({
					type: "POST",
					url: "inc/cis_ajax/jquery_select_customer_invoice.php",
					data: {
						"inv_id": inv_id,
						"mode": "InvoiceItems",
					}
				}).done(function(msg) {
					$('#repair_item_id option').remove();
					var dataArr = msg.split('#');
					$.each(dataArr, function(i, element) {
						if (dataArr[i] != "") {
							var dataArr2 = dataArr[i].split('~');
							$('#repair_item_id').append("<option value='" + dataArr2[0] + "'>" + dataArr2[1] + "</option>");
						}
					});
					$("#s2id_repair_item_id").select2('val', '');
					$("#repair_item_id").trigger("liszt:updated");
				});
			}
		}).trigger('change');


		$("#repair_item_id").change(function() {
			// Clear dependent fields
			$("#repair_qty").val('');
			$("#repair_selling_price").val('');
			$("#repair_tax").val('');
			$("#repair_unit").val('');
			$('#repair_total_value').val('');

			var repair_item_id = $(this).val();
			if (!repair_item_id) return;

			$.ajax({
				type: "GET", // ← GET, not POST
				url: "inc/auto/select_repair_indent_items.php", // ← your actual path
				data: {
					"id": repair_item_id,
					"mode": "get_item_details"
				}
			}).done(function(data) {
				var parts = $.trim(data).split("~");
				// parts: [0]=qty, [1]=item_id, [2]=selling_price, [3]=tax, [4]=unit
				if (parts.length >= 5) {
					$("#repair_selling_price").val($.trim(parts[2]));
					$("#repair_tax").val($.trim(parts[3]));
					$("#repair_unit").val($.trim(parts[4]));
				}
			});
		});

	});


	function remove_item(repair_item_id) {
		$('#RI_' + repair_item_id).remove();
	}
</script>

</html>