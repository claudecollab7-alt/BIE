<?php
// MD approvals app - BIE approve / reject, copied from the web screens (same UPDATEs, same "still waiting" rule).
// Each one names the web file it was copied from - change both together.
// 2026-12-11 new

// the audit triggers fill created_by / modify_by from @bie_user_id (db/post_upload_111126_audit.sql)
function bie_begin($me)
{
	$db = api_db();
	$db->exec("SET @bie_user_id = " . (int)$me['uid']);
	$db->beginTransaction();
	return $db;
}

// run one UPDATE; nothing changed means it was approved / rejected meanwhile
function bie_update($me, $sql, $params, $done)
{
	$db = bie_begin($me);
	try {
		$st = $db->prepare($sql);
		$st->execute($params);
		if ($st->rowCount() == 0) {
			throw new ApiRefused('Not waiting for approval - it may already be approved or rejected.');
		}
		$db->commit();
	} catch (Exception $e) {
		$db->rollBack();
		throw $e;
	}
	return $done;
}

// inc/cis_ajax/jquery_so_approval.php
function bie_act_so_approve($id, $remarks, $in, $me)
{
	return bie_update($me, "UPDATE tbl_sales_order SET so_approve_status = 1, so_approve_by = :by, so_approve_date_time = :dtm, so_remarks = COALESCE(NULLIF(:rem, ''), so_remarks), so_status = 5
							WHERE so_id = :id AND so_verify_status = 1 AND so_status = 1",
		array(':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), 'Sales Order approved.');
}

function bie_act_so_reject($id, $remarks, $in, $me)
{
	return bie_update($me, "UPDATE tbl_sales_order SET so_approve_status = 2, so_approve_by = :by, so_approve_date_time = :dtm, so_remarks = :rem, so_status = 4
							WHERE so_id = :id AND so_verify_status = 1 AND so_status = 1",
		array(':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), 'Sales Order rejected.');
}

// inc/cis_ajax/jquery_po_approval.php
function bie_act_po_approve($id, $remarks, $in, $me)
{
	return bie_update($me, "UPDATE tbl_purchase_order SET po_approve_status = 1, po_approve_by = :by, po_approve_date_time = :dtm, po_approve_remarks = :rem, po_status = 5
							WHERE po_id = :id AND po_status = 3",
		array(':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), 'Purchase Order approved.');
}

function bie_act_po_reject($id, $remarks, $in, $me)
{
	return bie_update($me, "UPDATE tbl_purchase_order SET po_approve_status = 2, po_approve_by = :by, po_approve_date_time = :dtm, po_approve_remarks = :rem, po_status = 4
							WHERE po_id = :id AND po_status = 3",
		array(':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), 'Purchase Order rejected.');
}

// inc/cis_ajax/jquery_quo_approval.php
function bie_act_quo($id, $remarks, $me, $status, $done)
{
	return bie_update($me, "UPDATE tbl_quotation SET quo_approve_status = :st, quo_approve_id = :by, quo_approve_date_time = :dtm, quo_approve_remarks = :rem
							WHERE quo_id = :id AND quo_verify_status = 1 AND quo_approve_status = 0",
		array(':st' => $status, ':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), $done);
}

function bie_act_quo_approve($id, $remarks, $in, $me)
{
	return bie_act_quo($id, $remarks, $me, 1, 'Quotation approved.');
}

function bie_act_quo_reject($id, $remarks, $in, $me)
{
	return bie_act_quo($id, $remarks, $me, 2, 'Quotation rejected.');
}

// modal_so_det.php (CONFIRM) - credit days a whole number 0 - 365, due date from the order date
function bie_act_credit_approve($id, $remarks, $in, $me)
{
	$days = isset($in['credit_days']) ? trim((string)$in['credit_days']) : '';
	if (!preg_match('/^\d{1,3}$/', $days) || (int)$days > 365) {
		throw new ApiRefused('Credit days must be a whole number from 0 to 365.');
	}
	$so_date = api_value("SELECT so_date FROM tbl_sales_order WHERE so_id = :id", array(':id' => $id));
	return bie_update($me, "UPDATE tbl_sales_order SET so_credit_approval_remarks = :rem, so_credit_days = :days, so_credit_due_date = :due, so_approve_status = IF(so_status = 5, so_approve_status, 3),
							so_approve_by = IF(so_status = 5, so_approve_by, :by), so_approve_date_time = IF(so_status = 5, so_approve_date_time, :dtm), pay_status = 4 WHERE so_id = :id AND pay_status = 3 AND so_status IN (1, 5) AND so_cancel_status = 0",
		array(':rem' => $remarks, ':days' => (int)$days, ':due' => date('Y-m-d', strtotime($so_date . ' + ' . (int)$days . ' days')),
			  ':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':id' => $id), 'Credit approved for ' . (int)$days . ' days.');
}

// inc/cis_ajax/jquery_dc_approval.php
function bie_act_dc($id, $remarks, $me, $status, $done)
{
	return bie_update($me, "UPDATE tbl_dc SET dc_approve_status = :st, dc_approve_by = :by, dc_approve_date_time = :dtm, dc_remarks = :rem
							WHERE dc_id = :id AND dc_verify_status = 1 AND dc_approve_status = 0",
		array(':st' => $status, ':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), $done);
}

function bie_act_dc_approve($id, $remarks, $in, $me)
{
	return bie_act_dc($id, $remarks, $me, 1, 'Delivery Challan approved.');
}

function bie_act_dc_reject($id, $remarks, $in, $me)
{
	return bie_act_dc($id, $remarks, $me, 2, 'Delivery Challan rejected.');
}

// inc/cis_ajax/jquery_purchase_return_approval.php
function bie_act_pr($id, $remarks, $me, $status, $done)
{
	return bie_update($me, "UPDATE tbl_purchase_return SET rtn_approve_status = :st, rtn_approve_by = :by, rtn_approve_date_time = :dtm, rtn_approve_remarks = :rem
							WHERE rtn_id = :id AND rtn_verify_status = 1 AND rtn_approve_status = 0",
		array(':st' => $status, ':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':rem' => $remarks, ':id' => $id), $done);
}

function bie_act_pr_approve($id, $remarks, $in, $me)
{
	return bie_act_pr($id, $remarks, $me, 1, 'Purchase Return approved.');
}

function bie_act_pr_reject($id, $remarks, $in, $me)
{
	return bie_act_pr($id, $remarks, $me, 2, 'Purchase Return rejected.');
}

// mst_supplier_approve.php (APPROVE)
function bie_act_supp_approve($id, $remarks, $in, $me)
{
	return bie_update($me, "UPDATE mst_supplier_new SET supp_approve_status = '1', supp_approve_by = :by, supp_approve_dt = :dtm WHERE supp_id = :id AND supp_approve_status = 0",
		array(':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':id' => $id), 'Supplier approved.');
}

// inc/cis_ajax/jquery_sales_repair_status.php (mode approve)
function bie_act_repair_approve($id, $remarks, $in, $me)
{
	return bie_update($me, "UPDATE tbl_sales_repair SET sal_repair_approve_status = 1, sal_repair_approve_by = :by, sal_repair_approve_date_time = :dtm
							WHERE sal_repair_id = :id AND sal_repair_verify_status = 1 AND sal_repair_approve_status = 0",
		array(':by' => $me['uid'], ':dtm' => date('Y-m-d H:i:s'), ':id' => $id), 'Sales Repair approved.');
}

// grn_pay_receipt.php (DN_APPROVE) - the GRN balance must still be the amount sent
function bie_act_gdn_approve($id, $remarks, $in, $me)
{
	$db = bie_begin($me);
	try {
		$dn = api_row("SELECT * FROM tbl_grn_debit_note WHERE gdn_id = :id AND gdn_status = 1 FOR UPDATE", array(':id' => $id));
		if (!$dn || $dn['gdn_verify_status'] != 1 || $dn['gdn_approve_status'] == 1) {
			throw new ApiRefused('This GRN has no debit note waiting for approval.');
		}
		$g = api_row("SELECT grn_id, grn_pay_amount FROM tbl_grn WHERE grn_id = :g FOR UPDATE", array(':g' => $dn['grn_id']));
		if (!$g) {
			throw new ApiRefused('GRN not found.');
		}
		$bill_p = (int)round((float)$g['grn_pay_amount'] * 100);
		$paid_p = (int)round((float)api_value("SELECT IFNULL(SUM(pay_amount), 0) FROM tbl_grn_pay_receipt WHERE grn_id = :g", array(':g' => $dn['grn_id'])) * 100);
		$bal_p = $bill_p - $paid_p;
		if ($bal_p <= 0 || $bal_p != (int)round((float)$dn['gdn_amount'] * 100)) {
			throw new ApiRefused("The GRN balance is now Rs. " . number_format(max($bal_p, 0) / 100, 2) . ", not the Rs. " . number_format((float)$dn['gdn_amount'], 2) . " sent - revoke and send it again on the web.");
		}
		$now = date('Y-m-d H:i:s');
		$db->prepare("UPDATE tbl_grn_debit_note SET gdn_approve_status = 1, gdn_approve_by = :by, gdn_approve_dtm = :dtm WHERE gdn_id = :id")
			->execute(array(':by' => $me['uid'], ':dtm' => $now, ':id' => $id));
		$db->prepare("UPDATE tbl_grn SET grn_dn_amount = :dn, grn_bal_value = 0, grn_pay_finished_status = 3, grn_pay_status = 1 WHERE grn_id = :id")
			->execute(array(':dn' => $bal_p / 100, ':id' => $dn['grn_id']));
		$db->commit();
	} catch (Exception $e) {
		$db->rollBack();
		throw $e;
	}
	return 'Debit note ' . $dn['gdn_refno'] . ' approved - GRN closed as Completed.';
}

// po_transfer_view.php (APPROVE) - runs the web's own fnPtApprove (inc/common/po_transfer.php): it re-checks the
// quantities against both POs and moves them, so that logic is used as it is rather than copied
function bie_act_pt_approve($id, $remarks, $in, $me)
{
	if (session_status() != PHP_SESSION_ACTIVE) {
		@session_start();
	}
	$_SESSION['_user_id'] = $me['uid'];
	$_SESSION['_user_type'] = 'A';
	require_once APP_WEB_DIR . '/inc/common/dbconnect.php';
	require_once APP_WEB_DIR . '/inc/common/functions.php';
	require_once APP_WEB_DIR . '/inc/common/db_txn.php';
	require_once APP_WEB_DIR . '/inc/common/po_transfer.php';
	$conn = new dbconnect();
	$conn->exec("SET @bie_user_id = " . (int)$me['uid']);
	try {
		db_begin($conn);
		$refno = fnPtApprove($conn, $id);
		db_commit($conn);
	} catch (Exception $e) {
		db_rollback($conn);
		if (substr($e->getMessage(), -3) === '..!') {
			throw new ApiRefused(rtrim($e->getMessage(), '.!') . '.');
		}
		throw $e;
	}
	return 'PO Transfer ' . $refno . ' approved - both POs are updated.';
}
