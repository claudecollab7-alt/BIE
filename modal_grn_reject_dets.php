<?PHP

ob_start();
// own session when the form posts here directly - included in a page it is already running
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

require_once("inc/common/dbconnect.php");
require_once("inc/common/functions.php");
require_once("inc/common/dbhandler.php");
require_once("inc/common/csrf.php");
require_once("inc/common/access.php");
require_once("inc/common/db_txn.php");

$conn = new dbconnect();
$dbconn= new dbhandler();

// 2026-10-01 csrf + form token guard, transaction rollback, errors logged
// 2026-10-06 loads its own csrf and txn helpers - opened on its own it died on csrf_fields()
// 2026-10-13 session started when posted directly - every confirm failed the csrf check since 2026-10-01
// 2026-10-13 cancel allowed only for users who see the cancel link (admin or head office); cancelled-by is the user, was always 1
// 2026-10-13 cancel for approvers in Task Settings (GRN A)

// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

if (isset($_POST['CONFIRM']))
{
	if (!csrf_check('modal_grn_reject_dets')) {
		csrf_fail('grn_list.php');
	}
	if (!fnTaskCan('GRN', 'A', $dbconn->GetSingleReconrd("tbl_grn", "branch_id", "grn_id", (int)$_REQUEST['grn_id']))) {
		fnAccessDenied(false, 'grn_list.php');
	}

	// 2026-12-23 cancelling a saved GRN left its stock in and the PO closed
	if ((int)$dbconn->GetSingleReconrd("tbl_grn", "grn_status", "grn_id", (int)$_REQUEST['grn_id']) == 2) {
		$_SESSION['_msg_err'] = "This GRN is saved and its stock is added - it cannot be cancelled..!";
		header("location:grn_list.php");
		die();
	}

	try {
		db_begin($conn);
		$so_date = $dbconn->GetSingleReconrd("tbl_grn","grn_date","grn_id",$_REQUEST['grn_id']);
		// $_REQUEST['so_credit_due_date'] = date('Y-m-d', strtotime($so_date. ' + '.$_REQUEST['so_credit_days'].' days')); 
		$stmt = null;				
		$stmt = $conn->prepare("UPDATE tbl_grn SET grn_cancel_by = :grn_cancel_by, grn_cancel_date_time = :grn_cancel_date_time, grn_cancel_reason = :grn_cancel_reason, grn_status = :grn_status, 
		grn_approve_status = :grn_approve_status, grn_cancel_status = :grn_cancel_status WHERE grn_id = :grn_id");
		$data = array(
			'grn_id'=>$_REQUEST['grn_id'],
			':grn_cancel_by' => $_SESSION['_user_id'],
			':grn_cancel_date_time' => date('Y-m-d H:i:s'),
			':grn_cancel_reason' => $_REQUEST['grn_cancel_reason'],
			':grn_status' => '3',
			':grn_approve_status' => '0',
			':grn_cancel_status' => '1'
	
		);
   
		$stmt->execute($data);
	    // .

	// print_r($data);die();
		db_commit($conn);
		header("location:grn_list.php");	
		die();
	
	} catch (Exception $e) {
		fnLogError($e);
		db_rollback($conn);
		$_SESSION['_msg_err'] = filter_var($e->getMessage(), FILTER_SANITIZE_STRING);
	}
	header("location:grn_list.php");
	die();
}
?>
<!-- Basic modal -->

<!-- Basic modal -->
<div id="modalRejectGrnDets" class="modal fade" tabindex="-1" data-backdrop="false">
		<div class="modal-dialog   modal-dialog-scrollable">
			<div class="modal-content">
				<div class="modal-header pb-2 pt-2 bg-modal">
					<h6 class="modal-title" style="width: 800px;">
	                <span id="m_sales_rej_rec" class="font-weight-bold"></span></h6>
					<!-- <h6 class="modal-title font-weight-bold"><span id="m_sales_rec"></span> - <span id="inv_netamt" class="font-weight-bold"></span></h6> -->
					<button type="button" class="close" data-dismiss="modal">&times;</button>
				</div>
            <form action="modal_grn_reject_dets.php" method="POST">
            	<?php csrf_fields('modal_grn_reject_dets'); ?>
                <div class="modal-body py-0" id="m_sales_rej_code">				
                    <div class="col-md-6 pt-5 pb-5 text-center">
                        <span id="spinner-light" class="text-loading">
                            <i class="icon-spinner spinner mr-2 "></i>
                                Loading ...
                        </span>
                    </div>
                </div>
                <div class="container">
					<div style="text-align: center"><hr>
	
						<INPUT class="btn btn-danger" type="submit" name="CONFIRM" value="Cancelled">
						<INPUT class="btn btn-light mr-2" type="button" name="cancel" value="Close" onClick="javascript:window.location.href='grn_list.php'">
					
					</div>
				</div><br>
			</form>
			
			<div class="modal-footer pt-0 pb-2 bg-modal">				
				<!--button type="button" class="btn btn-light" data-dismiss="modal">Close</button-->				
			</div>
		</div>
	</div>
		</div>			
<!-- /basic modal -->