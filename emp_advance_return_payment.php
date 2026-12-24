<?php
ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/hr_pay.php");
require_once("inc/common/css-js.php");

// 2026-10-01 csrf + form token guard, transaction rollback, errors logged
// 2026-10-06 repaid total read on $conn - it left out the repayment being saved

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

isAdmin();

$conn = new dbconnect();
$dbconn = new dbhandler();


if (isset($_POST['SAVE'])) {
	if (!csrf_check('emp_advance_return_payment')) {
		csrf_fail('employee_advance.php');
	}
    // die();

	$update_id = (int)$_REQUEST['txtHid'];
	try {
		db_begin($conn);
		fnHrDeduct($conn, $update_id);	// 2026-12-25 checked and saved in inc/common/hr_pay.php
		db_commit($conn);
	} catch (Exception $e) {
		fnSaveFail($conn, $e, 'emp_advance_return_payment.php?id=' . $update_id . (fnHrText('atten_month') != '' ? '&atten_month=' . (int)fnHrText('atten_month') . '&atten_year=' . (int)fnHrText('atten_year')
			. '&net=' . (float)fnHrText('net_amount') . '&page=' . (fnHrText('redirect_page') == 'pf' ? 'pf' : 'wpf') : ''));
	}
	$_SESSION['_msg'] = "Employee Advance deduction saved..!";
	$page = array('pf' => 'attendance_report_pf.php', 'wpf' => 'attendance_report_withoutpf.php');
	header("location:" . (fnHrText('atten_month') != '' && isset($page[fnHrText('redirect_page')]) ? $page[fnHrText('redirect_page')] . '?month_id=' . (int)fnHrText('atten_month') . '&atten_year=' . (int)fnHrText('atten_year') : 'employee_advance.php'));
	die();
}

if ($_REQUEST['id'] != '') {
    // $result = $conn->query("SELECT * FROM mst_employee WHERE rec_del_status = '1' AND emp_id = " . (int)$_REQUEST['emp_id']);
    $result = $conn->query("SELECT * FROM mst_employee  WHERE emp_id = " . (int)$_REQUEST['id']);
    if ($result->rowCount() > 0) {
        $obj = $result->fetch(PDO::FETCH_OBJ);

        $emp_id = $obj->emp_id;

        $emp_name = $obj->emp_name;
        $emp_fat_hus_name = $obj->emp_fat_hus_name;
        $emp_code = $obj->emp_code;
        // $is_allow_fh = $obj->is_allow_fh;
    }
    $designation_name = $dbconn->GetSingleReconrd("mst_designation", "designation_name", "rec_del_status = 1  AND designation_id", $obj->designation_id);

    $balance_amount = $dbconn->GetSingleReconrd("tbl_emp_advance", "balance_amount", "advance_status != 3 AND emp_id",$emp_id); 
}
if (empty($emp_id)) {	// 2026-12-25 opened without an employee it stopped half way
	$_SESSION['_msg_err'] = 'Please choose the employee from the list..!';
	header("location:employee_advance.php");
	die();
}



?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta type="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>
        <?php echo PAGE_TITLE; ?>- Employee Advance Deduction
    </title>
    <link rel="icon" href="favicon.ico" type="image/x-icon" />
    <?php include_once("inc/common/css-js.php"); ?>
</head>

<body>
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
                            <a href="#" class="breadcrumb-item">Masters</a>
                            <span class="breadcrumb-item active">Employee Advance Deduction</span>
                        </div>
                        <a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
                    </div>
                </div>
            </div>

            <div class="content pt-0">
                <div class="row">
                    <div class="col-md-12">

                        <form name="thisForm" class="form-horizontal" method='POST' action="emp_advance_return_payment.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
                        	<?php csrf_fields('emp_advance_return_payment'); ?>

                            <input type="hidden" name="emp_id" id="emp_id" value="<?php echo $emp_id; ?>">
                            <input type="hidden" name="atten_year" id="atten_year" value="<?php echo fnV($_REQUEST['atten_year']); ?>">
                            <input type="hidden" name="atten_month" id="atten_month" value="<?php echo fnV($_REQUEST['atten_month']); ?>">
                            <input type="hidden" name="net_amount" id="net_amount" value="<?php echo fnV($_REQUEST['net']); ?>">
                            <input type="hidden" name="redirect_page" id="redirect_page" value="<?php echo fnV($_REQUEST['page']); ?>">
                            <input type="hidden" name="balance_amount" id="balance_amount" value="<?php echo $balance_amount; ?>">
                            <fieldset>
                                <div class="card">  
                                    <div class="card-header bg-pgheader text-white header-elements-inline">
                                        <h6 class="card-title">Employee Advance Deduction</h6>
                                        <div class="header-elements">
                                            <div class="list-icons">
                                                <a class="list-icons-item" href="employee_advance.php" title="Employee Advance List"><i class="icon-arrow-left52 mr-2"></i></a>
                                                <a class="list-icons-item" data-action="fullscreen"></a>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-body" id="">
                                        <div class="form-group col-lg-12 p-2">
                                            <div class="row">
                                                <div class="col-lg-10">
                                                    <div class="form-group col-lg-12">
                                                        <div class="row">
                                                            <label class="col-lg-6 col-form-label"><b>Employee Name
                                                                    <span style="padding-left:60px; color: blue; font-size: 15px; font-weight: bold;"><?php echo $obj->prefix . "&nbsp;" . $emp_name ?></span></b>
                                                            </label>
                                                            <label class="col-lg-6 col-form-label"><b>Father/Husband Name<span style="padding-left:60px; color: blue; font-size: 15px; font-weight: bold;"><?php echo $emp_fat_hus_name ?></span></b></label>
                                                        </div>
                                                    </div>
                                                    <div class="form-group col-lg-12    ">
                                                        <div class="row">
                                                            <label class="col-lg-6 col-form-label"><b>Employee Code<span style="padding-left:70px; color: blue; font-size: 15px; font-weight: bold;"><?php echo $emp_code ?></span></b></label>
                                                            <label class="col-lg-6 col-form-label"><b>Designation<span style="padding-left:122px; color: blue; font-size: 15px; font-weight: bold;"><?php echo $designation_name ?></span></b></label>
                                                        </div>
                                                    </div>
                                                    <div class="form-group col-lg-12">
                                                        <div class="row">
                                                            <label class="col-lg-6 col-form-label"><b>Mobile Number<span style="padding-left:70px; color: blue; font-size: 15px; font-weight: bold;"><?php echo $obj->emp_mobile ?></span></b></label>
                                                            <label class="col-lg-6 col-form-label"><b>Date of Joining<span style="padding-left:103px; color: blue; font-size: 15px; font-weight: bold;"><?php echo date("d-m-Y", strtotime($obj->emp_date_join)) ?></span></b></label>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-2">
                                                    <img src="project_img/emp_photo/<?php if ($obj->emp_photo != '') {
                                                                                        echo $obj->emp_photo;
                                                                                    } else { ?>usravatar.png <?php } ?>" class="img-fluid">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-group col-lg-12 p-2">
                                            <div class="row">
                                                <div class=" col-lg-6">
                                                    <div class="card">
                                                        <div class="card-header bg-info text-white header-elements-inline">
                                                            <h6 class="card-title">Advance Deduction Details</h6>
                                                        </div>
                                                        <div class="card-body">
                                                            <div class="col-lg-12">
                                                                <div class="form-group row  pt-2">
                                                                    <label class="col-lg-5 col-form-label"><b>Date <span class="text-mandatory">*</span></b></label>
                                                                    <!-- <input class="col-lg-6 form-control" type="text" name="" id="" value=""/> -->
                                                                    <div class="col-lg-7">
                                                                        <input type="date" name="payment_date" id="payment_date" class="form-control " min="" maxlength="" value="" max="">
                                                                    </div>
                                                                </div>

                                                                <div class="form-group row  pt-2">
                                                                    <label class="col-lg-5 col-form-label"><b>Deduction for <span class="text-mandatory">*</span></b></label>
                                                                    <div class="col-lg-7">
                                                                        <select name="advance_id" id="advance_id" data-placeholder="Choose" class="select-search">
                                                                            <option value="">Select Advance</option>
                                                                            <?php
                                                                            echo $dbconn->fnFillComboFromTable_Where("advance_id", "CONCAT(advance_date,'~',balance_amount)", "tbl_emp_advance", "advance_id", " WHERE advance_status != 3 AND emp_id = '" . $emp_id . "'");
                                                                            ?>
                                                                        </select>
                                                                    </div>
                                                                </div>

                                                                <div class="form-group row  pt-2">
                                                                    <label class="col-lg-5 col-form-label"><b>Advance <span class="text-mandatory">*</span></b></label>
                                                                    <div class="col-lg-7">
                                                                        <input class=" form-control" type="text" name="payment_amount" id="payment_amount" onkeypress="return event.charCode >= 48 && event.charCode <= 57" maxlength="7" value="2000" />
                                                                    </div>
                                                                </div>


                                                                <div class="form-group row  pt-2">
                                                                    <label class="col-lg-5 col-form-label"><b>Remarks if</b></label>
                                                                    <div class="col-lg-7">
                                                                        <textarea class="form-control" name="payment_remarks" id="payment_remarks" value=""></textarea>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="card-footer text-center">
                                                            <INPUT class="btn btn-info" type="submit" name="SAVE" id="submit" value="Save">
                                                            <INPUT class="btn btn-light" type="button" name="Cancel" value="Cancel" onClick="javascript:history.go(-1);">
                                                            <input type="hidden" name="txtHid" id="txtHid" value="<?php echo $emp_id;?>">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group col-lg-6">
                                                    <?php
                                                    echo '<div class="card">
                                                        <div class="card-header bg-info text-white header-elements-inline">
                                                            <h6 class="card-title">Advance Deduction History</h6>
                                                        </div>
                                                        <div class="card-body">
                                                            <div class="col-lg-12">
                                                                <div class="row">';

                                                    $advance_amount = 0;

                                                    $SQL1 = "SELECT DISTINCT * FROM tbl_emp_advance_return_payment WHERE emp_id = " . $emp_id . " ORDER BY payment_date ASC";

                                                    $result1 = $conn->query($SQL1);
                                                    if ($result1->rowCount() > 0) {
                                                        // echo "hi";
                                                        $sno = 1;
                                                        while ($ut = $result1->fetch()) {




                                                            echo '  <div class="col-lg-2" style="  text-align:center; padding-top:5px;">
                                                                                            <b>' . $sno . '</b>
                                                                                        </div>
                                                                                        <div class="col-lg-10">
                                                                                        Payment  <strong>Rs.' . $ut->payment_amount . '</strong> <span class="add-on" id="history"></span> is taken by ' . $dbconn->GetSingleReconrd("tbl_user","usr_name","usr_id",$ut->update_by) . ' on ' . date("d-M-Y", strtotime($ut->update_dtm)) . '';
                                                            if ($ut->payment_remarks != '') {
                                                                echo '<br>Note : ' . $ut->payment_remarks . '';
                                                            }
                                                            echo ' </div><legend class="font-weight-semibold"></legend>';
                                                            // $emp_ctc = $ut->emp_ctc;
                                                            $sno++;
                                                        }
                                                        // echo'</div><legend class="font-weight-semibold"></legend>';
                                                    }

                                                    echo '</div>
                                                        </div>
                                                    </div>';
                                                    ?>
                                                </div>

                                            </div>
                                        </div>
                                    </div>

                                </div>

                            </fieldset>
                        </form>
                    </div>
                </div>
            </div>
            <?php include("inc/common/footer.php") ?>
        </div>

    </div>

</body>

<script language="javascript" type="text/javascript">
<?php	// 2026-12-25 a refused save comes back to this form with its reason
if (isset($_SESSION['_msg_err']) && $_SESSION['_msg_err'] != "") {
	echo "$.jGrowl('" . $_SESSION['_msg_err'] . "', { sticky: false, theme: 'alert-styled-left alert-arrow-left alert-danger', position: 'top-right', shutdown:'3000', header: 'Error!' });";
	$_SESSION['_msg_err'] = "";
}
?>
    function fnValidate() {

        if(isNull(document.thisForm.payment_date,"Date..!")){ return false; }

        if(notSelected(document.thisForm.advance_id,"Deduction..!")){ return false; }

        if(isNull(document.thisForm.payment_amount,"Amount..!")){ return false; }

        // if(isNull(document.thisForm.payment_remarks," Remarks..!")){ return false; }

	var net = parseFloat($('#net_amount').val());

    // 2026-12-25 the balance of the picked advance (it was the first advance, compared as text, and only from the salary page)
    var balance_amount = parseFloat($('#advance_id option:selected').text().split('~').pop());
	var pay_amount = parseFloat($('#payment_amount').val());
	if(pay_amount > balance_amount){
		alert("Deduction is more than the balance of this advance..!");
		$('#payment_amount').val('').focus();
		return false;
	}
    if(net > 0){
		if(pay_amount > net){
			alert("Advance Deduction is Higher than salary!");
			$('#payment_amount').val('').focus();
			return false;
		}
	}



        return true;
    }




   
    // $('#advance_date').datepicker('setDate', 'today');
</script>
<!-- Footer -->