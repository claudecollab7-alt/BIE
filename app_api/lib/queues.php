<?php
// 2026-12-24 GRNs billed on another GRN (Multiple) left out of GRN Payment Pending
// MD approvals app - BIE pending queues (the same waiting rules as inc/common/task_queues.php, approve step only)
// 2026-12-11 new

function app_companies()
{
	return array(array('key' => 'BIE', 'source' => APP_SOURCE, 'company_id' => null, 'name' => APP_COMPANY_NAME, 'short' => 'BIE', 'logo' => 'bie'));
}

function app_company($key)
{
	foreach (app_companies() as $c) {
		if ($c['key'] == $key) {
			return $c;
		}
	}
	api_fail('Unknown company.', 404);
}

function app_queues()
{
	static $q = null;
	if ($q !== null) {
		return $q;
	}
	$q = array(
		'SO_APPROVE' => array('label' => 'Sales Order', 'module' => 'Sales', 'icon' => 'sales_order',
			'from' => "tbl_sales_order a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.bie_branch_id",
			'where' => "a.so_verify_status = 1 AND a.so_status = 1 AND a.so_approve_status = 0", 'fy' => 'a.so_finyr',
			'id' => 'a.so_id', 'ref' => 'a.so_refno', 'date' => 'a.so_date', 'party' => 's.supp_name', 'party_label' => 'Customer',
			'value' => 'a.item_net_val', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_so',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'optional', 'confirm' => 'Are you sure to Approve this Sales Order?', 'run' => 'bie_act_so_approve'),
				'reject' => array('label' => 'Reject', 'remarks' => 'required', 'confirm' => 'Are you sure to Reject this Sales Order?', 'run' => 'bie_act_so_reject'))),

		'PO_APPROVE' => array('label' => 'Purchase Order', 'module' => 'Purchase', 'icon' => 'purchase_order',
			'from' => "tbl_purchase_order a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.branch_id",
			'where' => "a.po_status = 3", 'fy' => 'a.po_finyr',
			'id' => 'a.po_id', 'ref' => 'a.po_refno', 'date' => 'a.po_date', 'party' => 's.supp_name', 'party_label' => 'Supplier',
			'value' => 'a.po_value', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_po',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'optional', 'confirm' => 'Are you sure to Approve this Purchase Order?', 'run' => 'bie_act_po_approve'),
				'reject' => array('label' => 'Reject', 'remarks' => 'required', 'confirm' => 'Are you sure to Reject this Purchase Order?', 'run' => 'bie_act_po_reject'))),

		'QUO_APPROVE' => array('label' => 'Quotation', 'module' => 'Sales', 'icon' => 'quotation',
			'from' => "tbl_quotation a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.bie_branch_id",
			'where' => "a.quo_verify_status = 1 AND a.quo_approve_status = 0 AND a.quo_status = 1", 'fy' => 'a.quo_finyr',
			'id' => 'a.quo_id', 'ref' => 'a.quo_refno', 'date' => 'a.quo_date', 'party' => 's.supp_name', 'party_label' => 'Customer',
			'value' => 'a.quo_value', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_quo',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'optional', 'confirm' => 'Are you sure to Approve this Quotation?', 'run' => 'bie_act_quo_approve'),
				'reject' => array('label' => 'Reject', 'remarks' => 'required', 'confirm' => 'Are you sure to Reject this Quotation?', 'run' => 'bie_act_quo_reject'))),

		'CREDIT_APPROVE' => array('label' => 'Credit Sales Order', 'module' => 'Sales', 'icon' => 'credit',
			'from' => "tbl_sales_order a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.bie_branch_id",
			'where' => "a.pay_status = 3 AND a.so_status IN (1, 5) AND a.so_cancel_status = 0", 'fy' => 'a.so_finyr',
			'id' => 'a.so_id', 'ref' => 'a.so_refno', 'date' => 'a.so_date', 'party' => 's.supp_name', 'party_label' => 'Customer',
			'value' => 'a.item_net_val', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_so',
			'actions' => array(
				'approve' => array('label' => 'Approve Credit', 'remarks' => 'optional', 'confirm' => 'Approve credit for this Sales Order?', 'run' => 'bie_act_credit_approve',
					'fields' => array(array('name' => 'credit_days', 'label' => 'Credit Days (0 - 365)', 'type' => 'number', 'required' => true))))),

		'DC_APPROVE' => array('label' => 'Delivery Challan', 'module' => 'Sales', 'icon' => 'dc',
			'from' => "tbl_dc a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.branch_id",
			'where' => "a.dc_status > 0 AND a.dc_verify_status = 1 AND a.dc_approve_status = 0", 'fy' => 'a.dc_finyr',
			'id' => 'a.dc_id', 'ref' => 'a.dc_refno', 'date' => 'a.dc_date', 'party' => 's.supp_name', 'party_label' => 'Customer',
			'value' => null, 'branch' => 'b.branch_name', 'detail' => 'bie_detail_dc',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'optional', 'confirm' => 'Are you sure to Approve this Delivery Challan?', 'run' => 'bie_act_dc_approve'),
				'reject' => array('label' => 'Reject', 'remarks' => 'required', 'confirm' => 'Are you sure to Reject this Delivery Challan?', 'run' => 'bie_act_dc_reject'))),

		'PR_APPROVE' => array('label' => 'Purchase Return', 'module' => 'Purchase', 'icon' => 'purchase_return',
			'from' => "tbl_purchase_return a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.branch_id",
			'where' => "a.rtn_verify_status = 1 AND a.rtn_approve_status = 0", 'fy' => 'a.rtn_finyr',
			'id' => 'a.rtn_id', 'ref' => 'a.rtn_refno', 'date' => 'a.rtn_date', 'party' => 's.supp_name', 'party_label' => 'Supplier',
			'value' => null, 'branch' => 'b.branch_name', 'detail' => 'bie_detail_pr',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'optional', 'confirm' => 'Are you sure to Approve this Purchase Return?', 'run' => 'bie_act_pr_approve'),
				'reject' => array('label' => 'Reject', 'remarks' => 'required', 'confirm' => 'Are you sure to Reject this Purchase Return?', 'run' => 'bie_act_pr_reject'))),

		'SUPP_APPROVE' => array('label' => 'Supplier', 'module' => 'Purchase', 'icon' => 'supplier',
			'from' => "mst_supplier_new s LEFT JOIN mst_branch b ON b.branch_id = s.company_branch_id",
			'where' => "s.supp_status = '1' AND s.supp_type = 'S' AND s.supp_approve_status = 0", 'fy' => null,
			'id' => 's.supp_id', 'ref' => 's.supp_code', 'date' => null, 'party' => 's.supp_name', 'party_label' => 'Supplier',
			'value' => null, 'branch' => 'b.branch_name', 'detail' => 'bie_detail_supp',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'none', 'confirm' => 'Approve this supplier?', 'run' => 'bie_act_supp_approve'))),

		'REPAIR_APPROVE' => array('label' => 'Sales Repair', 'module' => 'Service', 'icon' => 'repair',
			'from' => "tbl_sales_repair a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.company_id",
			'where' => "a.sal_repair_status = '1' AND a.sal_repair_verify_status = 1 AND a.sal_repair_approve_status = 0", 'fy' => 'a.sal_repair_finyr',
			'id' => 'a.sal_repair_id', 'ref' => "CONCAT('SR/', a.sal_repair_slno, '/', a.sal_repair_finyr)", 'date' => 'a.sal_repair_date', 'party' => 's.supp_name',
			'party_label' => 'Customer', 'value' => 'a.sal_repair_value', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_repair',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'none', 'confirm' => 'Are you sure to Approve this Sales Repair?', 'run' => 'bie_act_repair_approve'))),

		'GDN_APPROVE' => array('label' => 'GRN Debit Note', 'module' => 'Accounts', 'icon' => 'debit_note',
			'from' => "tbl_grn_debit_note a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.branch_id",
			'where' => "a.gdn_status = 1 AND a.gdn_verify_status = 1 AND a.gdn_approve_status = 0", 'fy' => 'a.gdn_finyr',
			'id' => 'a.gdn_id', 'ref' => 'a.gdn_refno', 'date' => 'a.gdn_date', 'party' => 's.supp_name', 'party_label' => 'Supplier',
			'value' => 'a.gdn_amount', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_gdn',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'none', 'confirm' => 'Approve this debit note? The GRN will be closed as Completed.', 'run' => 'bie_act_gdn_approve'))),

		'PT_APPROVE' => array('label' => 'PO Transfer', 'module' => 'Purchase', 'icon' => 'transfer',
			'from' => "tbl_po_transfer a LEFT JOIN mst_supplier_new s ON s.supp_id = a.to_supp_id LEFT JOIN mst_branch b ON b.branch_id = a.branch_id",
			'where' => "a.pt_status = 1 AND a.verify_status = 1 AND a.approve_status = 0", 'fy' => 'a.pt_finyr',
			'id' => 'a.pt_id', 'ref' => 'a.pt_refno', 'date' => 'a.pt_date', 'party' => 's.supp_name', 'party_label' => 'To Supplier',
			'value' => null, 'branch' => 'b.branch_name', 'detail' => 'bie_detail_pt',
			'actions' => array(
				'approve' => array('label' => 'Approve', 'remarks' => 'none', 'confirm' => 'Approve this PO transfer? Both POs will be updated.', 'run' => 'bie_act_pt_approve'))),

		// these need prices / amounts typed in, so they stay on the web for now - shown here to see what is waiting
		'ITEM_APPROVE' => array('label' => 'New Item', 'module' => 'Item Masters', 'icon' => 'item',
			'from' => "tbl_item_details i LEFT JOIN mst_branch b ON b.branch_id = i.branch_id",
			'where' => "i.branch_status = 0", 'fy' => null,
			'id' => 'i.item_id', 'ref' => 'i.item_code', 'date' => null, 'party' => 'i.item_desciption', 'party_label' => 'Item',
			'value' => 'i.item_price', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_item', 'actions' => array(),
			'note' => 'New items are approved with their branch prices on the web (Branch Wise Item Update).'),

		'GRN_PAY' => array('label' => 'GRN Payment Pending', 'module' => 'Accounts', 'icon' => 'payment',
			'from' => "tbl_grn a LEFT JOIN mst_supplier_new s ON s.supp_id = a.supp_id LEFT JOIN mst_branch b ON b.branch_id = a.branch_id",
			'where' => "a.grn_status = 2 AND a.grn_bill_status != '1' AND a.grn_pay_status != '1' AND a.pay_type != 'N'", 'fy' => 'a.grn_finyr',
			'id' => 'a.grn_id', 'ref' => 'a.grn_refno', 'date' => 'a.grn_date', 'party' => 's.supp_name', 'party_label' => 'Supplier',
			'value' => 'a.grn_pay_amount', 'branch' => 'b.branch_name', 'detail' => 'bie_detail_grn', 'actions' => array(),
			'note' => 'GRN payments are entered with the bill and paid amounts on the web (GRN Payment).'),
	);
	return $q;
}

// ---------- details (native preview) ----------

function bie_party($supp_id)
{
	$s = api_row("SELECT s.supp_name, s.supp_mobile1, s.supp_gst, s.supp_add1, s.supp_add2, s.supp_pincode, c.city_name, st.state_name FROM mst_supplier_new s
				  LEFT JOIN mst_city c ON c.city_id = s.city_id LEFT JOIN mst_state st ON st.state_id = s.state_id WHERE s.supp_id = :s", array(':s' => (int)$supp_id));
	if (!$s) {
		return array('name' => '', 'address' => '', 'gst' => '', 'mobile' => '');
	}
	return array('name' => api_txt($s['supp_name']), 'address' => api_txt(implode(', ', array_filter(array(api_txt($s['supp_add1']), api_txt($s['supp_add2']), api_txt($s['city_name']),
				 trim(api_txt($s['state_name']) . ($s['supp_pincode'] ? ' - ' . api_txt($s['supp_pincode']) : ''), ' -'))))),
				 'gst' => api_txt($s['supp_gst']), 'mobile' => api_txt($s['supp_mobile1']));
}

function bie_branch($id)
{
	return (string)api_value("SELECT branch_name FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$id));
}

function bie_unit($u)
{
	if (preg_match('/^\d+$/', (string)$u)) {
		$n = api_value("SELECT uom_name FROM mst_uom WHERE uom_id = :u", array(':u' => (int)$u));
		return $n ? $n : $u;
	}
	return (string)$u;
}

function bie_doc($title, $ref, $date, $party_label, $party, $head, $lines, $totals, $remarks = '')
{
	return array('title' => $title, 'ref' => $ref, 'date' => api_date($date), 'party_label' => $party_label, 'party' => $party,
				 'head' => $head, 'lines' => $lines, 'totals' => $totals, 'remarks' => (string)$remarks);
}

// GST as the print pages show it: the tax columns saved on the lines are often 0, so tax = taxable x GST% (same as the print).
// Same state code (BIE branch vs customer branch, else customer) = CGST + SGST, otherwise IGST.
function bie_same_state($bie_branch_id, $cust_branch_id, $supp_id)
{
	$own = (string)api_value("SELECT branch_state_code FROM mst_branch WHERE branch_id = :b", array(':b' => (int)$bie_branch_id));
	if ((int)$cust_branch_id > 0) {
		$their = (string)api_value("SELECT st.state_code FROM mst_customer_branch b JOIN mst_state st ON st.state_id = b.state_id WHERE b.branch_id = :b",
								   array(':b' => (int)$cust_branch_id));
	} else {
		$their = (string)api_value("SELECT st.state_code FROM mst_supplier_new s JOIN mst_state st ON st.state_id = s.state_id WHERE s.supp_id = :s",
								   array(':s' => (int)$supp_id));
	}
	return $own === '' || $their === '' || (int)$own === (int)$their;
}

function bie_detail_so($id)
{
	$h = api_row("SELECT * FROM tbl_sales_order WHERE so_id = :id", array(':id' => $id));
	$lines = array();
	$sub = $tax = 0;
	foreach (api_rows("SELECT d.*, i.item_code, i.item_desciption FROM tbl_sales_order_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
					   WHERE d.so_id = :id ORDER BY d.so_details_id", array(':id' => $id)) as $d) {
		$disc = (float)$d['so_discount'] > 0 ? 'Disc ' . app_qty($d['so_discount']) . '%' : '';
		$lines[] = app_line($d['item_desciption'], trim($d['item_code'] . ($disc ? '  ·  ' . $disc : '') . '  ·  GST ' . app_qty($d['so_vat']) . '%'),
							$d['so_qty'], bie_unit($d['so_unit']), $d['so_selling_price'], $d['so_value']);
		$sub += (float)$d['so_value'];
		$tax += (float)$d['so_value'] * (float)$d['so_vat'] / 100;
	}
	$head = array(app_kv('Branch', bie_branch($h['bie_branch_id'])), app_kv('Despatch Date', api_date($h['despatch_date'])),
				  app_kv('Verified By', app_user_name($h['so_verify_by']) . ' ' . api_dtm($h['so_verify_date_time'])));
	if ($h['pay_status'] == 3) {
		$head[] = app_kv('Payment', 'Credit sales - waiting for credit approval');
		$head[] = app_kv('Payment Remarks', $h['pay_remarks']);
	}
	return bie_doc('Sales Order', $h['so_refno'], $h['so_date'], 'Customer', bie_party($h['supp_id']), $head, $lines,
				   app_tax_totals($sub, $tax, app_charges("SELECT * FROM tbl_sales_order_pack_dts WHERE so_id = :id", $id, 'pack_'),
								  bie_same_state($h['bie_branch_id'], $h['branch_id'], $h['supp_id']), 'SO Value', $h['item_net_val']), $h['so_remarks']);
}

function bie_detail_po($id)
{
	$h = api_row("SELECT * FROM tbl_purchase_order WHERE po_id = :id", array(':id' => $id));
	$lines = array();
	$sub = $tax = 0;
	foreach (api_rows("SELECT d.*, i.item_purchase_code, i.item_desciption FROM tbl_purchase_order_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
					   WHERE d.po_id = :id ORDER BY d.details_id", array(':id' => $id)) as $d) {
		$disc = (float)$d['discount_per'] > 0 ? 'Disc ' . app_qty($d['discount_per']) . '%' : '';
		$lines[] = app_line($d['item_desciption'], trim($d['item_purchase_code'] . ($disc ? '  ·  ' . $disc : '') . '  ·  GST ' . app_qty($d['vat']) . '%'),
							$d['po_qty'], bie_unit($d['po_unit']), $d['item_price'], $d['net_value']);
		$sub += (float)$d['po_value'];
		$tax += (float)$d['net_value'] - (float)$d['po_value'];
	}
	$totals = array(app_kv('Taxable Value', app_money($sub)), app_kv('GST', app_money($tax)));
	if ((float)$h['loading_charges'] > 0) {
		$totals[] = app_kv('Loading Charges', app_money($h['loading_charges']));
	}
	if ((float)$h['freight'] > 0) {
		$totals[] = app_kv('Freight', app_money($h['freight']));
	}
	$totals[] = app_kv('PO Value', app_money($h['po_value']));
	$head = array(app_kv('Branch', bie_branch($h['branch_id'])), app_kv('Delivery', $h['remarks_delivery']), app_kv('Packing', $h['remarks_packing']),
				  app_kv('Payment', $h['remarks_payment']), app_kv('Sent for Approval', api_dtm($h['po_approve_sent_dtm'])));
	if ($h['po_approve_status'] == 2) {
		$head[] = app_kv('Earlier Rejected', $h['po_approve_remarks']);
	}
	return bie_doc('Purchase Order', $h['po_refno'], $h['po_date'], 'Supplier', bie_party($h['supp_id']), $head, $lines, $totals, $h['po_remarks']);
}

function bie_detail_quo($id)
{
	$h = api_row("SELECT * FROM tbl_quotation WHERE quo_id = :id", array(':id' => $id));
	$lines = array();
	$sub = $tax = 0;
	foreach (api_rows("SELECT d.*, i.item_code, i.item_desciption FROM tbl_quotation_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
					   WHERE d.quo_id = :id ORDER BY d.details_id", array(':id' => $id)) as $d) {
		$disc = (float)$d['quo_discount'] > 0 ? 'Disc ' . app_qty($d['quo_discount']) . '%' : '';
		$lines[] = app_line($d['item_desciption'], trim($d['item_code'] . ($disc ? '  ·  ' . $disc : '') . '  ·  GST ' . app_qty($d['vat']) . '%'),
							$d['quo_qty'], bie_unit($d['quo_unit']), $d['selling_price'], $d['quo_value']);
		$sub += (float)$d['quo_value'];
		$tax += (float)$d['quo_value'] * (float)$d['vat'] / 100;
	}
	$head = array(app_kv('Branch', bie_branch($h['bie_branch_id'])), app_kv('Version', $h['quo_version']),
				  app_kv('Verified By', app_user_name($h['quo_verify_by']) . ' ' . api_dtm($h['quo_verify_date_time'])));
	return bie_doc('Quotation', $h['quo_refno'], $h['quo_date'], 'Customer', bie_party($h['supp_id']), $head, $lines,
				   app_tax_totals($sub, $tax, app_charges("SELECT * FROM tbl_quo_pack_details WHERE quo_id = :id", $id, 'quo_pack_'),
								  bie_same_state($h['bie_branch_id'], $h['branch_id'], $h['supp_id']), 'Quotation Value', $h['quo_value']), $h['quo_remarks']);
}

function bie_detail_dc($id)
{
	$h = api_row("SELECT a.*, so.so_refno FROM tbl_dc a LEFT JOIN tbl_sales_order so ON so.so_id = a.so_id WHERE a.dc_id = :id", array(':id' => $id));
	$lines = array();
	foreach (api_rows("SELECT d.*, i.item_code, i.item_desciption FROM tbl_dc_details d LEFT JOIN tbl_item_details i ON i.item_id = d.dc_item_id
					   WHERE d.dc_id = :id ORDER BY d.dc_details_id", array(':id' => $id)) as $d) {
		$lines[] = app_line($d['item_desciption'], trim($d['item_code'] . ($d['dc_remarks'] ? '  ·  ' . $d['dc_remarks'] : '')), $d['dc_dispatch_qty'], bie_unit($d['dc_unit']), null, null);
	}
	$head = array(app_kv('Branch', bie_branch($h['branch_id'])), app_kv('Sales Order', $h['so_refno']),
				  app_kv('Boxes', trim(($h['corrugated_box'] ? 'Corrugated ' . $h['corrugated_box'] . '  ' : '') . ($h['wooden_box'] ? 'Wooden ' . $h['wooden_box'] . '  ' : '')
					  . ($h['gunny_bags'] ? 'Gunny ' . $h['gunny_bags'] . '  ' : '') . ($h['poly_bags'] ? 'Poly ' . $h['poly_bags'] : ''))));
	return bie_doc('Delivery Challan', $h['dc_refno'], $h['dc_date'], 'Customer', bie_party($h['supp_id']), $head, $lines, array(), $h['dc_remarks']);
}

function bie_detail_pr($id)
{
	$h = api_row("SELECT a.*, g.grn_refno, p.po_refno FROM tbl_purchase_return a LEFT JOIN tbl_grn g ON g.grn_id = a.grn_id
				  LEFT JOIN tbl_purchase_order p ON p.po_id = a.po_id WHERE a.rtn_id = :id", array(':id' => $id));
	$lines = array();
	foreach (api_rows("SELECT d.*, i.item_purchase_code, i.item_desciption FROM tbl_purchase_return_details d LEFT JOIN tbl_item_details i ON i.item_id = d.rtn_item_id
					   WHERE d.rtn_id = :id ORDER BY d.rtn_details_id", array(':id' => $id)) as $d) {
		$lines[] = app_line($d['item_desciption'], $d['item_purchase_code'], $d['rtn_rejected_qty'], bie_unit($d['rtn_unit']), null, null);
	}
	$head = array(app_kv('Branch', bie_branch($h['branch_id'])), app_kv('PO', $h['po_refno']), app_kv('GRN', $h['grn_refno']),
				  app_kv('Party DC No', $h['party_dc_no']), app_kv('Party Bill Date', api_date($h['party_bill_date'])));
	return bie_doc('Purchase Return', $h['rtn_refno'], $h['rtn_date'], 'Supplier', bie_party($h['supp_id']), $head, $lines, array(), $h['common_remarks']);
}

function bie_detail_supp($id)
{
	$s = api_row("SELECT s.*, c.city_name, st.state_name FROM mst_supplier_new s LEFT JOIN mst_city c ON c.city_id = s.city_id
				  LEFT JOIN mst_state st ON st.state_id = s.state_id WHERE s.supp_id = :id", array(':id' => $id));
	$head = array(app_kv('Code', $s['supp_code']), app_kv('Branch', bie_branch($s['company_branch_id'])), app_kv('Contact', $s['supp_contact_person1']),
				  app_kv('Mobile', $s['supp_mobile1']), app_kv('Email', $s['supp_email']), app_kv('GST', $s['supp_gst']), app_kv('PAN', $s['supp_pan']),
				  app_kv('Address', trim(implode(', ', array_filter(array($s['supp_add1'], $s['supp_add2'], $s['city_name'], $s['state_name'], $s['supp_pincode']))))),
				  app_kv('Bank', trim($s['supp_bank_name'] . ' ' . $s['supp_bank_branch'])), app_kv('Account No', $s['supp_account_no']),
				  app_kv('IFSC', $s['supp_ifsc_code']), app_kv('Credit Days', $s['supp_credit_days']), app_kv('Created', api_dtm($s['created_dtm'])));
	return bie_doc('Supplier', $s['supp_code'], null, 'Supplier', array('name' => $s['supp_name'], 'address' => '', 'gst' => $s['supp_gst'], 'mobile' => $s['supp_mobile1']),
				   $head, array(), array());
}

function bie_detail_repair($id)
{
	$h = api_row("SELECT * FROM tbl_sales_repair WHERE sal_repair_id = :id", array(':id' => $id));
	$lines = array();
	foreach (api_rows("SELECT d.*, i.item_code, i.item_desciption, sp.item_desciption AS spare_name FROM tbl_sales_repair_details d
					   LEFT JOIN tbl_item_details i ON i.item_id = d.repair_item_id LEFT JOIN tbl_item_details sp ON sp.item_id = d.spare_item_id
					   WHERE d.sal_repair_id = :id ORDER BY d.repair_details_id", array(':id' => $id)) as $d) {
		$lines[] = app_line($d['spare_name'] ? $d['spare_name'] : $d['item_desciption'], trim(($d['spare_name'] ? 'For ' . $d['item_desciption'] : '') . ($d['repair_remarks'] ? '  ·  ' . $d['repair_remarks'] : '')),
							$d['repair_qty'], bie_unit($d['repair_unit']), $d['repair_selling_price'], $d['repair_net_val']);
	}
	return bie_doc('Sales Repair', 'SR/' . $h['sal_repair_slno'] . '/' . $h['sal_repair_finyr'], $h['sal_repair_date'], 'Customer', bie_party($h['supp_id']),
				   array(app_kv('Branch', bie_branch($h['company_id']))), $lines, array(app_kv('Repair Value', app_money($h['sal_repair_value']))));
}

function bie_detail_gdn($id)
{
	$h = api_row("SELECT a.*, g.grn_refno, g.grn_date FROM tbl_grn_debit_note a LEFT JOIN tbl_grn g ON g.grn_id = a.grn_id WHERE a.gdn_id = :id", array(':id' => $id));
	$head = array(app_kv('Branch', bie_branch($h['branch_id'])), app_kv('GRN', $h['grn_refno'] . ' (' . api_date($h['grn_date']) . ')'),
				  app_kv('Sent By', app_user_name($h['gdn_verify_by']) . ' ' . api_dtm($h['gdn_verify_dtm'])));
	return bie_doc('GRN Debit Note', $h['gdn_refno'], $h['gdn_date'], 'Supplier', bie_party($h['supp_id']), $head, array(),
				   array(app_kv('Bill Amount', app_money($h['bill_amount'])), app_kv('Paid', app_money($h['paid_amount'])), app_kv('Debit Note Amount', app_money($h['gdn_amount']))),
				   $h['gdn_remarks']);
}

function bie_detail_pt($id)
{
	$h = api_row("SELECT a.*, pf.po_refno AS from_po, pt.po_refno AS to_po, sf.supp_name AS from_supp FROM tbl_po_transfer a
				  LEFT JOIN tbl_purchase_order pf ON pf.po_id = a.from_po_id LEFT JOIN tbl_purchase_order pt ON pt.po_id = a.to_po_id
				  LEFT JOIN mst_supplier_new sf ON sf.supp_id = a.from_supp_id WHERE a.pt_id = :id", array(':id' => $id));
	$lines = array();
	foreach (api_rows("SELECT d.*, i.item_purchase_code, i.item_desciption FROM tbl_po_transfer_details d LEFT JOIN tbl_item_details i ON i.item_id = d.item_id
					   WHERE d.pt_id = :id ORDER BY d.ptd_id", array(':id' => $id)) as $d) {
		$lines[] = app_line($d['item_desciption'], trim($d['item_purchase_code'] . ((float)$d['req_discount'] > 0 ? '  ·  Disc ' . app_qty($d['req_discount']) . '%' : '')),
							$d['move_qty'], bie_unit($d['po_unit']), $d['req_price'], null);
	}
	$head = array(app_kv('Branch', bie_branch($h['branch_id'])), app_kv('From PO', $h['from_po'] . ' - ' . $h['from_supp']), app_kv('To PO', $h['to_po']));
	return bie_doc('PO Transfer', $h['pt_refno'], $h['pt_date'], 'To Supplier', bie_party($h['to_supp_id']), $head, $lines,
				   array(app_kv('From PO Value', app_money($h['from_value_before']) . ' → ' . app_money($h['from_value_after'])),
						 app_kv('To PO Value', app_money($h['to_value_before']) . ' → ' . app_money($h['to_value_after']))), $h['pt_notes']);
}

function bie_detail_item($id)
{
	$i = api_row("SELECT * FROM tbl_item_details WHERE item_id = :id", array(':id' => $id));
	$head = array(app_kv('Branch', bie_branch($i['branch_id'])), app_kv('Purchase Code', $i['item_purchase_code']), app_kv('UOM', bie_unit($i['item_uom'])),
				  app_kv('HSN', $i['item_hsn']), app_kv('Price', app_money($i['item_price'])), app_kv('Discount', app_qty($i['item_discount']) . '%'),
				  app_kv('Cost Price', app_money($i['item_cost_price'])), app_kv('Selling Price', app_money($i['item_selling_price'])), app_kv('Remarks', $i['item_remarks']));
	return bie_doc('New Item', $i['item_code'], null, 'Item', array('name' => $i['item_desciption'], 'address' => '', 'gst' => '', 'mobile' => ''), $head, array(), array());
}

function bie_detail_grn($id)
{
	$h = api_row("SELECT a.*, p.po_refno FROM tbl_grn a LEFT JOIN tbl_purchase_order p ON p.po_id = a.po_id WHERE a.grn_id = :id", array(':id' => $id));
	$paid = api_value("SELECT IFNULL(SUM(pay_amount), 0) FROM tbl_grn_pay_receipt WHERE grn_id = :g", array(':g' => $id));
	$head = array(app_kv('Branch', bie_branch($h['branch_id'])), app_kv('PO', $h['po_refno']), app_kv('Party DC No', $h['party_dc_no']),
				  app_kv('Party Bill Date', api_date($h['party_bill_date'])));
	return bie_doc('GRN Payment', $h['grn_refno'], $h['grn_date'], 'Supplier', bie_party($h['supp_id']), $head, array(),
				   array(app_kv('Bill Amount', app_money($h['grn_pay_amount'])), app_kv('Paid', app_money($paid)), app_kv('Balance', app_money($h['grn_bal_value']))));
}
