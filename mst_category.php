<?php
ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/master.php");	// 2026-12-25 must fields and same name / code checked on the server

isAdmin();

$conn = new dbconnect();
$dbconn= new dbhandler();
// 2026-10-27 delete cancel uses return false (return false() threw a script error)

// 2026-10-01 csrf + form token guard, transaction rollback, errors logged

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);


if (isset($_POST['SAVE']))
{		
	if (!csrf_check('mst_category')) {
		csrf_fail('mst_category.php');
	}
	
	try
	{
		db_begin($conn);
		$bad = fnMasterError($conn, 'mst_category', 'category_id', 'category_status', 0, array('category_name' => array('Category Name', $_REQUEST['category_name']), 'category_code' => array('Category Code', $_REQUEST['category_code'])));
		if ($bad != '') {
			fnMasterRefuse($conn, $bad, 'mst_category.php');
		}
	
	
		$stmt = null;				
		$stmt = $conn->prepare("INSERT INTO mst_category (category_name, category_code, category_status, created_by, created_dtm) VALUES 
											(:category_name, :category_code, '1', :created_by, :created_dtm)");		
		$data = array(				
			':category_name' => ucwords(trim($_REQUEST['category_name'])),
			':category_code' => strtoupper(trim($_REQUEST['category_code'])),
			':created_by' => $_SESSION['_user_id'],
			':created_dtm' => date('Y-m-d H:i:s')
		);
		$stmt->execute($data);
		$_SESSION['_msg'] = "category Succesfully Saved..!";
		db_commit($conn);
	}
	catch (Exception $e)
	{
		db_rollback($conn);
		fnLogError($e);		
		$str = filter_var($e->getMessage(), FILTER_SANITIZE_STRING);			
		$_SESSION['_msg_err'] = $str;			
	}
	
	header("location:mst_category.php");	
	die();	
}


if (isset($_POST['UPDATE']))
{
	if (!csrf_check('mst_category')) {
		csrf_fail('mst_category.php');
	}
	
	$update_id = (int)$_REQUEST['txtHid'];		
	
	try
	{
		db_begin($conn);
		$bad = fnMasterError($conn, 'mst_category', 'category_id', 'category_status', $update_id, array('category_name' => array('Category Name', $_REQUEST['category_name']), 'category_code' => array('Category Code', $_REQUEST['category_code'])));
		if ($bad != '') {
			fnMasterRefuse($conn, $bad, 'mst_category.php');
		}
	
		$stmt = null;				
		$stmt = $conn->prepare("UPDATE mst_category SET 
							category_name = :category_name, category_code = :category_code, 
							modify_by = :modify_by, modify_dtm = :modify_dtm
				WHERE category_id = :category_id");		
		$data = array(				
			':category_id' => $update_id,
			':category_name' => ucwords(trim($_REQUEST['category_name'])),
			':category_code' => strtoupper(trim($_REQUEST['category_code'])),
			':modify_by' => $_SESSION['_user_id'],
			':modify_dtm' => date('Y-m-d H:i:s')			
		);
		
		$stmt->execute($data);
		
		$_SESSION['_msg'] = "category succesfully Updated..!";
		db_commit($conn);
	}
	catch (Exception $e)
	{
		db_rollback($conn);
		fnLogError($e);		
		$str= filter_var($e->getMessage(), FILTER_SANITIZE_STRING);			
		$_SESSION['_msg_err'] = $str;			
	}
	
	header("location:mst_category.php");	
	die();		
}


if (isset($_REQUEST['id']) && $_REQUEST['id'] != "")
{
	$converter = new Encryption;
	$url_data = $converter->decode($_REQUEST['id']);
	$url_data = explode("~",$url_data);
    
	if($url_data[1] == $_SESSION['_user_id']){
		$_REQUEST['category_id'] = $url_data[0];
	}else{
		$_SESSION['_msg_err'] = "You don\'t have permission..!";	
		header("location:mst_category.php");			
		die();
	}	
}

$category_id="";
$category_name="";
$category_code="";

if (isset($_REQUEST['category_id']) && $_REQUEST['category_id'] != "")
{
	$result = $conn->query("SELECT * FROM mst_category WHERE category_status = '1' AND category_id = ".$_REQUEST['category_id']);	
	if ($result->rowCount()>0)
	{
		$obj = $result->fetch(PDO::FETCH_OBJ);	
		$category_id=$obj->category_id;
		$category_name=$obj->category_name;
		$category_code=$obj->category_code;	
	}
	
}



?>
<!DOCTYPE html>

<html lang="en">
<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Category</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />

	<?php include_once("inc/common/css-js.php"); ?>		
</head>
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
							<a href="#" class="breadcrumb-item"> Settings</a>
							<span class="breadcrumb-item active">Category</span>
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
				
					<!-- This Form UI Starts here --->
					
					
					<div class="col-md-6">
						<div class="card">
							<div class="card-header bg-pgheader text-white header-elements-inline">
								<h6 class="card-title">List of Category</h6>
								<div class="header-elements">									
									<div class="list-icons">				                												
										<a class="list-icons-item" data-action="fullscreen"></a>
				                	</div>									
			                	</div>	
							</div>
							<div class="card-body pt-0">	
								<table class="datatable-col3 table table-xs table-hover table-bordered" id="categoryTable">
									<thead>
										<tr class="bg-table-header">	
											<th>Category Name</th>
											<th>Category Code</th>
											<th class="text-center">Actions</th>											
										</tr>							
									</thead>										

									<tbody>									
									<?php
											
										$sql = "SELECT * FROM mst_category WHERE category_status = 1";
										$searchRes1 = $conn->query($sql);	
										$iSno = 1 ;

										if ($searchRes1->rowCount() > 0)
										{	
											while($rs=$searchRes1->fetch())
											{										
												$converter = new Encryption;
												$token = $converter->encode($rs->category_id.'~'.$_SESSION['_user_id']);
												
												//$ref_records = $dbconn->GetSingleReconrd("mst_products","count(*)","prod_category",$rs->category_id);
												//$ref_records = 0;
												
												echo '<tr>';	
													echo '<td>'.$rs->category_name.' </td>';	
													echo '<td>'.$rs->category_code.'</td>';								
													echo '<td class="text-center">';													
													echo "<a href='mst_category.php?id=".$token."' data-popup='tooltip' title='Edit'>
															<i class='icon-pencil5 bg-edit mr-2'></i></a>";
														
														if($_SESSION['_user_type'] == 'S' || $_SESSION['_user_type'] == 'A')
														{															
															/*if($ref_records >0)
																echo '<i class="icon-bin bg-delete-disabled mr-2" data-popup="tooltip" title="You can\'t delete this"></i>';
															else*/
																echo '<a href="javascript:;" class="delete" rel="'.$rs->category_id.'" data-popup="tooltip" title="Delete">
																<i class="icon-bin bg-delete mr-2"></i></a>';
															
														}else{
															echo "<a href='javascript:;' title='Delete'><i class='icon-bin bg-delete mr-2'></i></a>";
														}
													echo '</td>';
												echo '</tr>';
												$iSno++;
											}
										}
										else
										{
											echo '<tr><td colspan="3">No Records...</td></tr>';	
										}
									?>
									</tbody>									
								</table>
							</div>
						</div>
					</div>
					<!-- /basic datatable -->

					<div class="col-md-6">
						<form name='categoryForm' class="form-horizontal" method='POST' action=""   onSubmit="return fnValidate();" 	>
							<?php csrf_fields('mst_category'); ?>							
							
							<div class="card">
								<div class="card-header bg-pgheader text-white header-elements-inline">
									<h6 class="card-title">New Category</h6>									
								</div>

								<div class="card-body" style="">
									<div class="row">
										<div class="col-md-12">
											<fieldset>										
												<div class="form-group row">
													<label class="col-lg-3 col-form-label">Category Name <span class="text-mandatory"> *</span></label>
													<div class="col-lg-9">
														<input type="text" class="form-control text-capitalize alpha_only" id="category_name" name="category_name" maxlength="75"  
														value="<?php echo fnV($category_name); ?>">
													</div>
												</div>
												<div class="form-group row">
													<label class="col-lg-3 col-form-label">Category Code</label>
													<div class="col-lg-9">
														<input type="text" class="form-control text-uppercase" id="category_code" name="category_code" maxlength="4"
														value="<?php echo fnV($category_code); ?>">
													</div>
												</div>														
											</fieldset>
										</div>
									</div>								
								</div>
								<div class="card-footer text-center">									
									<?php if(isset($_REQUEST["id"]) && $_REQUEST["category_id"]!='')  { ?>
										  <INPUT class="btn btn-custom" type="submit" name="UPDATE" value="Update">
										  <INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
										  <input type="hidden" name="txtHid" id="txtHid" value="<?php echo fnV($_REQUEST['category_id']); ?>">
									<?php }else{ ?>
										  <INPUT class="btn btn-custom" type="submit" name="SAVE" value="Save">
										  <INPUT class="btn btn-light" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
										  <input type="hidden" name="txtHid" value="0">
									<?php } ?>
								</div>
							</div>
						</form>
					</div>
					
					
					
					<!-- End of This Form UI  --->
				
				</div>
				<!-- /dashboard content -->
			</div>
			<!-- /content area -->

			<!-- Footer -->
				<?php include("inc/common/footer.php") ?>
			<!-- /footer -->
		</div>
		<!-- /main content -->
	</div>
	<!-- /page content -->
</body>

<script language="javascript" type="text/javascript">
$(document).ready(function(){
	
	<?php
		if(isset($_SESSION['_msg']) && $_SESSION['_msg']!=""){
			echo "$.jGrowl('".$_SESSION['_msg']."', { sticky: false, theme: 'alert-styled-left alert-arrow-left alert-success', position: 'bottom-right', life:'2000', header: 'Success!' });";
			$_SESSION['_msg'] = "";
		}		
		if(isset($_SESSION['_msg_err']) && $_SESSION['_msg_err']!=""){
			echo "$.jGrowl('".$_SESSION['_msg_err']."', { sticky: false, theme: 'alert-styled-left alert-arrow-left alert-danger', position: 'top-right', shutdown:'3000', header: 'Error!' });";
			$_SESSION['_msg_err'] = "";
		}
	?>	
	$('#category_name').focus();
	
	$('#categoryTable').on('click', 'a.delete', function (e) {
		e.preventDefault();
		var id = $(this).attr('rel');
		var table = "mst_category";
		var status = "category_status";
		var value = "0";
		var where = "category_id";				
		var nRow = $(this).parents('tr')[0];			
			$.ajax({
				type:'post',
				url:'inc/cis_ajax/jquery_delete_records.php',
				data: {"id":id,"table":table,"status":status,"value":value,"where":where},
				beforeSend:function(){
					if (confirm('Are your sure, to Delete this Record..?')) {
					} else {
					return false;
					}
				},
				complete:function(){
				},
				success:function(result){
					location.reload();
						//$('#categoryTable').DataTable().row(nRow).remove().draw();
				}
			});	
	});	
		

});

function fnValidate()
{
	//alert("validations..");
	if(isNull(document.categoryForm.category_name,"Category Name...!")){ document.categoryForm.category_name.focus(); return false; }
	if(isNull(document.categoryForm.category_code,"Category Code...!")){ document.categoryForm.category_code.focus(); return false; }

	document.categoryForm.submit();

}



</script>
</html>
