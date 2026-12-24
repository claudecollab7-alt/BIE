<?php
// 2026-12-24 the checks of the Daily Check page (daily_check.php). To add one, add an entry here:
// title, note (what it means / what to do), sql. :from and :to are the dates chosen on the page, when the sql uses them.
// the first column is shown as a link when the sql also gives a column named url
function fnDailyChecks()
{
	// document total = its lines + its packing / freight lines, rounded to the rupee
	$total = function ($title, $t, $id, $ref, $date, $value, $lines, $net, $pack, $pack_net, $url, $where) {
		return array(
			'title' => $title,
			'note' => 'The total saved on the document is not the sum of its lines. Open it and check the amounts.',
			'sql' => "SELECT * FROM (SELECT t.$ref AS `Number`, DATE_FORMAT(t.$date, '%d-%m-%Y') AS `Date`, t.$value AS `Total saved`,
					ROUND((SELECT IFNULL(SUM(l.$net), 0) FROM $lines l WHERE l.$id = t.$id)" . ($pack ? " + (SELECT IFNULL(SUM(k.$pack_net), 0) FROM $pack k WHERE k.$id = t.$id)" : "") . ", 2) AS `Total of lines`,
					CONCAT('$url', t.$id) AS url FROM $t t WHERE t.$date BETWEEN :from AND :to AND $where) x WHERE ABS(x.`Total saved` - x.`Total of lines`) > 1.5",
		);
	};
	$twice = function ($title, $t, $ref, $date, $where) {
		return array(
			'title' => $title,
			'note' => 'Two documents have the same number.',
			'sql' => "SELECT $ref AS `Number`, COUNT(*) AS `Times`, DATE_FORMAT(MAX($date), '%d-%m-%Y') AS `Last date` FROM $t WHERE $where GROUP BY $ref" . ($t == 'tbl_quotation' ? ", quo_version" : "") . "
					  HAVING COUNT(*) > 1 AND MAX($date) BETWEEN :from AND :to",
		);
	};

	return array(
		array(
			'title' => 'Stock below zero',
			'note' => 'More was sold than was in stock, or a GRN is not entered yet. As of now, for every date. Labour is left out.',
			'sql' => "SELECT i.item_purchase_code AS `Item code`, i.item_desciption AS `Description`, s.ho_stock AS `HO`, s.kl_stock AS `Kerala`, s.rjpm_stock AS `Rajapalayam`
					  FROM tbl_item_stock s JOIN tbl_item_details i ON i.item_id = s.item_id WHERE i.item_type <> 8 AND (s.ho_stock < 0 OR s.kl_stock < 0 OR s.rjpm_stock < 0) ORDER BY i.item_purchase_code",
		),
		array(
			'title' => 'Stock not matching its last movement',
			'note' => 'The stock of the item is not what the last GRN / invoice / adjustment left. It was changed in another way.',
			'sql' => "SELECT i.item_purchase_code AS `Item code`, i.item_desciption AS `Description`, b.branch_name AS `Branch`, f.after_qty AS `After last movement`,
						CASE f.stock_field WHEN 'ho_stock' THEN s.ho_stock WHEN 'kl_stock' THEN s.kl_stock ELSE s.rjpm_stock END AS `Stock now`, f.trans_type AS `Last movement`, DATE_FORMAT(f.trans_date, '%d-%m-%Y') AS `Date`
					  FROM tbl_stock_flow f JOIN (SELECT MAX(auto_id) AS id FROM tbl_stock_flow GROUP BY item_id, stock_field) m ON m.id = f.auto_id
					  JOIN (SELECT item_id, SUM(ho_stock) AS ho_stock, SUM(kl_stock) AS kl_stock, SUM(rjpm_stock) AS rjpm_stock FROM tbl_item_stock GROUP BY item_id) s ON s.item_id = f.item_id
					  JOIN tbl_item_details i ON i.item_id = f.item_id LEFT JOIN mst_branch b ON b.branch_stock_field = f.stock_field
					  WHERE f.trans_date BETWEEN :from AND :to AND f.after_qty <> CASE f.stock_field WHEN 'ho_stock' THEN s.ho_stock WHEN 'kl_stock' THEN s.kl_stock ELSE s.rjpm_stock END",
		),
		array(
			'title' => 'Invoice line without a stock entry',
			'note' => 'The saved invoice did not reduce the stock of this item.',
			'sql' => "SELECT v.inv_refno AS `Invoice`, DATE_FORMAT(v.inv_date, '%d-%m-%Y') AS `Date`, i.item_purchase_code AS `Item code`, d.inv_qty AS `Qty`, CONCAT('invoice_print.php?inv_id=', v.inv_id) AS url
					  FROM tbl_invoice v JOIN tbl_invoice_details d ON d.inv_id = v.inv_id JOIN tbl_item_details i ON i.item_id = d.item_id
					  WHERE v.inv_status = 1 AND v.inv_date BETWEEN :from AND :to AND d.inv_qty > 0 AND NOT EXISTS (SELECT 1 FROM tbl_stock_flow f WHERE f.item_id = d.item_id AND f.trans_type = 'INV' AND f.trans_id = v.inv_id)",
		),
		array(
			'title' => 'Invoice and stock not the same quantity',
			'note' => 'The stock went down more or less than the invoice says, for example twice. Count the item and correct it by a stock adjustment.',
			'sql' => "SELECT v.inv_refno AS `Invoice`, DATE_FORMAT(v.inv_date, '%d-%m-%Y') AS `Date`, i.item_purchase_code AS `Item code`, x.moved AS `Stock reduced`,
						(SELECT IFNULL(SUM(d.inv_qty), 0) FROM tbl_invoice_details d WHERE d.inv_id = x.trans_id AND d.item_id = x.item_id) AS `Invoice qty`, CONCAT('invoice_print.php?inv_id=', v.inv_id) AS url
					  FROM (SELECT trans_id, item_id, SUM(trans_qty) AS moved FROM tbl_stock_flow WHERE trans_type = 'INV' GROUP BY trans_id, item_id) x
					  JOIN tbl_invoice v ON v.inv_id = x.trans_id JOIN tbl_item_details i ON i.item_id = x.item_id WHERE v.inv_date BETWEEN :from AND :to HAVING `Stock reduced` <> `Invoice qty`",
		),
		array(
			'title' => 'Sales order left waiting',
			'note' => 'Not approved for more than 7 days. Send it on, approve it, or cancel it when the customer does not want it.',
			'sql' => "SELECT o.so_refno AS `Sales order`, DATE_FORMAT(o.so_date, '%d-%m-%Y') AS `Date`, s.supp_name AS `Customer`, o.item_net_val AS `Value`,
						CASE WHEN o.so_status = 4 THEN 'Rejected' WHEN o.accounts_status = 0 THEN 'Not sent to accounts' WHEN o.so_verify_status = 0 THEN 'In accounts' WHEN o.pay_status = 3 THEN 'Credit approval' ELSE 'In approval' END AS `Waiting at`,
						CONCAT('print_sales_order.php?so_id=', o.so_id) AS url
					  FROM tbl_sales_order o LEFT JOIN mst_supplier_new s ON s.supp_id = o.supp_id
					  WHERE o.so_cancel_status = 0 AND o.so_status IN (1, 4) AND NOT (o.so_approve_status = 3 AND o.pay_status = 4) AND o.so_date < DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY o.so_date DESC",
		),
		array(
			'title' => 'Received more than the sales order',
			'note' => 'The receipts are more than Rs. 10 above the value of the sales order. The same payment may be entered twice.',
			'sql' => "SELECT o.so_refno AS `Sales order`, s.supp_name AS `Customer`, o.item_net_val AS `Value`, SUM(r.pay_amount) AS `Received`, DATE_FORMAT(MAX(r.pay_date), '%d-%m-%Y') AS `Last receipt`,
						CONCAT('pay_receipt.php?so_id=', o.so_id) AS url
					  FROM tbl_sales_order o JOIN tbl_receipt r ON r.so_id = o.so_id AND r.pay_status = 0 LEFT JOIN mst_supplier_new s ON s.supp_id = o.supp_id
					  GROUP BY o.so_id HAVING `Received` > `Value` + 10 AND MAX(r.pay_date) BETWEEN :from AND :to ORDER BY MAX(r.pay_date) DESC",
		),
		array(
			'title' => 'Credit sales past the due date',
			'note' => 'The credit days are over and no full receipt is entered. Ask for the money, or enter the receipt when it is paid. As of now, for every date.',
			'sql' => "SELECT o.so_refno AS `Sales order`, s.supp_name AS `Customer`, o.item_net_val AS `Value`, o.bal_value AS `Balance`, DATE_FORMAT(o.so_credit_due_date, '%d-%m-%Y') AS `Due date`,
						CONCAT('pay_receipt.php?so_id=', o.so_id) AS url
					  FROM tbl_sales_order o LEFT JOIN mst_supplier_new s ON s.supp_id = o.supp_id
					  WHERE o.so_cancel_status = 0 AND o.pay_status = 4 AND o.bal_value > 10 AND o.so_credit_due_date BETWEEN '2000-01-01' AND DATE_SUB(CURDATE(), INTERVAL 1 DAY) ORDER BY o.so_credit_due_date DESC",
		),
		array(
			'title' => 'Delivery challan not invoiced',
			'note' => 'Not invoiced for more than 3 days. The goods are still in stock here, they go out when the invoice is saved.',
			'sql' => "SELECT c.dc_refno AS `DC`, DATE_FORMAT(c.dc_date, '%d-%m-%Y') AS `Date`, s.supp_name AS `Customer`,
						CASE WHEN c.dc_approve_status = 1 THEN 'Approved' WHEN c.dc_approve_status = 2 THEN 'Rejected' WHEN c.dc_verify_status = 1 THEN 'In approval' ELSE 'Draft' END AS `Status`, CONCAT('dc_print.php?dc_id=', c.dc_id) AS url
					  FROM tbl_dc c LEFT JOIN mst_supplier_new s ON s.supp_id = c.supp_id WHERE c.dc_status = 1 AND c.dc_inv_status = 0 AND c.dc_date < DATE_SUB(CURDATE(), INTERVAL 3 DAY) ORDER BY c.dc_date DESC",
		),
		array(
			'title' => 'Invoice left as draft',
			'note' => 'Draft for more than 3 days: its goods are still in stock. Open it and click Save Invoice.',
			'sql' => "SELECT v.inv_refno AS `Invoice`, DATE_FORMAT(v.inv_date, '%d-%m-%Y') AS `Date`, c.supp_name AS `Customer`, v.inv_tot_value AS `Value`,
						CONCAT(CASE v.invoice_type WHEN 'Q' THEN 'quo_invoice' WHEN 'D' THEN 'dc_invoice' ELSE 'mng_invoice' END, '.php?inv_id=', v.inv_id) AS url
					  FROM tbl_invoice v LEFT JOIN mst_supplier_new c ON c.supp_id = v.supp_id WHERE v.inv_status = 0 AND v.inv_date < DATE_SUB(CURDATE(), INTERVAL 3 DAY) ORDER BY v.inv_date DESC",
		),
		array(
			'title' => 'Discount above the limit - quotation',
			'note' => 'More than the Max Discount of the item, for a customer who is not flagged "any discount". Correct if an admin gave it. The limit is the one set today.',
			'sql' => "SELECT q.quo_refno AS `Quotation`, DATE_FORMAT(q.quo_date, '%d-%m-%Y') AS `Date`, c.supp_name AS `Customer`, i.item_purchase_code AS `Item code`, d.quo_discount AS `Discount %`,
						CASE q.bie_branch_id WHEN 2 THEN s.kl_item_max_discount WHEN 3 THEN s.rjpm_item_max_discount ELSE s.ho_item_max_discount END AS `Max %`, u.usr_name AS `By`, CONCAT('print_quotation.php?quo_id=', q.quo_id) AS url
					  FROM tbl_quotation q JOIN tbl_quotation_details d ON d.quo_id = q.quo_id JOIN tbl_item_details i ON i.item_id = d.item_id JOIN tbl_item_stock s ON s.item_id = d.item_id
					  LEFT JOIN mst_supplier_new c ON c.supp_id = q.supp_id LEFT JOIN tbl_user u ON u.usr_id = IF(q.modify_by > 0, q.modify_by, q.created_by)
					  WHERE q.quo_date BETWEEN :from AND :to AND q.rec_del_status = 0 AND IFNULL(c.discount_apply, 0) <> 1
					  AND d.quo_discount > CASE q.bie_branch_id WHEN 2 THEN s.kl_item_max_discount WHEN 3 THEN s.rjpm_item_max_discount ELSE s.ho_item_max_discount END",
		),
		array(
			'title' => 'Discount above the limit - invoice',
			'note' => 'More than the Max Discount of the item, for a customer who is not flagged "any discount". Correct if an admin gave it. The limit is the one set today.',
			'sql' => "SELECT v.inv_refno AS `Invoice`, DATE_FORMAT(v.inv_date, '%d-%m-%Y') AS `Date`, c.supp_name AS `Customer`, i.item_purchase_code AS `Item code`, d.inv_discount AS `Discount %`,
						CASE v.branch_id WHEN 2 THEN s.kl_item_max_discount WHEN 3 THEN s.rjpm_item_max_discount ELSE s.ho_item_max_discount END AS `Max %`, u.usr_name AS `By`, CONCAT('invoice_print.php?inv_id=', v.inv_id) AS url
					  FROM tbl_invoice v JOIN tbl_invoice_details d ON d.inv_id = v.inv_id JOIN tbl_item_details i ON i.item_id = d.item_id JOIN tbl_item_stock s ON s.item_id = d.item_id
					  LEFT JOIN mst_supplier_new c ON c.supp_id = v.supp_id LEFT JOIN tbl_user u ON u.usr_id = IF(v.modify_by > 0, v.modify_by, v.created_by)
					  WHERE v.inv_date BETWEEN :from AND :to AND IFNULL(c.discount_apply, 0) <> 1
					  AND d.inv_discount > CASE v.branch_id WHEN 2 THEN s.kl_item_max_discount WHEN 3 THEN s.rjpm_item_max_discount ELSE s.ho_item_max_discount END",
		),
		$total('Quotation total not matching', 'tbl_quotation', 'quo_id', 'quo_refno', 'quo_date', 'quo_value', 'tbl_quotation_details', 'net_value', 'tbl_quo_pack_details', 'quo_pack_total', 'print_quotation.php?quo_id=', 't.rec_del_status = 0'),
		$total('Sales order total not matching', 'tbl_sales_order', 'so_id', 'so_refno', 'so_date', 'item_net_val', 'tbl_sales_order_details', 'item_total', 'tbl_sales_order_pack_dts', 'pack_total', 'print_sales_order.php?so_id=', 't.so_cancel_status = 0'),
		$total('Invoice total not matching', 'tbl_invoice', 'inv_id', 'inv_refno', 'inv_date', 'inv_tot_value', 'tbl_invoice_details', 'net_value', 'tbl_invoice_pack_details', 'inv_pack_total', 'invoice_print.php?inv_id=', '1 = 1'),
		$total('PO total not matching', 'tbl_purchase_order', 'po_id', 'po_refno', 'po_date', 'po_value', 'tbl_purchase_order_details', 'net_value', '', '', 'po_print.php?po_id=', '1 = 1'),
		array(
			'title' => 'PO line without a price',
			'note' => 'Set the price on the Item Price screen, then correct the PO.',
			'sql' => "SELECT p.po_refno AS `PO`, DATE_FORMAT(p.po_date, '%d-%m-%Y') AS `Date`, i.item_purchase_code AS `Item code`, d.po_qty AS `Qty`, CONCAT('po_print.php?po_id=', p.po_id) AS url
					  FROM tbl_purchase_order p JOIN tbl_purchase_order_details d ON d.po_id = p.po_id JOIN tbl_item_details i ON i.item_id = d.item_id
					  WHERE p.po_date BETWEEN :from AND :to AND p.po_status <> 4 AND d.cost_price <= 0",
		),
		array(
			'title' => 'Ordered more than the store indent',
			'note' => 'The POs made from one PO Prepare have more than the indent asked for.',
			'sql' => "SELECT s.si_refno AS `Store indent`, GROUP_CONCAT(DISTINCT p.po_refno) AS `PO`, i.item_purchase_code AS `Item code`, SUM(d.po_qty) AS `Ordered`,
						(SELECT SUM(x.si_qty) FROM tbl_store_indent_details x WHERE x.si_id = r.si_id AND x.item_id = d.item_id) AS `Indent`, CONCAT('store_indent_print.php?si_id=', s.si_id) AS url
					  FROM tbl_purchase_order p JOIN tbl_purchase_order_details d ON d.po_id = p.po_id JOIN tbl_po_prepare r ON r.po_prepare_id = p.po_prepare_id
					  JOIN tbl_store_indent s ON s.si_id = r.si_id JOIN tbl_item_details i ON i.item_id = d.item_id WHERE p.po_status <> 4
					  GROUP BY r.si_id, d.item_id HAVING `Ordered` > `Indent` AND MAX(p.po_date) BETWEEN :from AND :to",
		),
		array(
			'title' => 'Received more than the PO',
			'note' => 'The saved GRNs of the PO accepted more than was ordered.',
			'sql' => "SELECT p.po_refno AS `PO`, i.item_purchase_code AS `Item code`, SUM(d.grn_accepted_qty) AS `Received`, (SELECT SUM(x.po_qty) FROM tbl_purchase_order_details x WHERE x.po_id = p.po_id AND x.item_id = d.grn_item_id) AS `Ordered`,
						CONCAT('po_print.php?po_id=', p.po_id) AS url
					  FROM tbl_grn g JOIN tbl_grn_details d ON d.grn_id = g.grn_id JOIN tbl_purchase_order p ON p.po_id = g.po_id JOIN tbl_item_details i ON i.item_id = d.grn_item_id
					  WHERE g.grn_status = 2 GROUP BY p.po_id, d.grn_item_id HAVING `Received` > `Ordered` AND MAX(g.grn_date) BETWEEN :from AND :to",
		),
		array(
			'title' => 'Sent to admin but no PO made',
			'note' => 'These indent lines wait for Generate PO for more than 3 days. Last 12 months.',
			'sql' => "SELECT s.si_refno AS `Store indent`, DATE_FORMAT(r.po_prepare_date, '%d-%m-%Y') AS `Prepared on`, COUNT(*) AS `Lines`, c.supp_name AS `Supplier`, CONCAT('po_prepare_print.php?po_prepare_id=', r.po_prepare_id) AS url
					  FROM tbl_po_prepare r JOIN tbl_po_prepare_dets d ON d.po_prepare_id = r.po_prepare_id JOIN tbl_store_indent s ON s.si_id = r.si_id LEFT JOIN mst_supplier_new c ON c.supp_id = d.supp_id
					  WHERE r.send_to_admin_status = 1 AND d.item_prepare_status = 3 AND d.si_qty > 0 AND d.gen_po_status = 0
					  AND r.po_prepare_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 1 YEAR) AND DATE_SUB(CURDATE(), INTERVAL 3 DAY) GROUP BY r.po_prepare_id, d.supp_id",
		),
		array(
			'title' => 'GRN left as draft',
			'note' => 'Draft for more than 3 days: its goods are not in stock. Save it or cancel it.',
			'sql' => "SELECT g.grn_ref_code AS `GRN`, DATE_FORMAT(g.grn_date, '%d-%m-%Y') AS `Date`, p.po_refno AS `PO`, CONCAT('grn_add.php?grn_id=', g.grn_id) AS url
					  FROM tbl_grn g LEFT JOIN tbl_purchase_order p ON p.po_id = g.po_id WHERE g.grn_status < 2 AND g.grn_cancel_status <> 1 AND g.grn_date < DATE_SUB(CURDATE(), INTERVAL 3 DAY) ORDER BY g.grn_date DESC",
		),
		array(
			'title' => 'Supplier bill entered on two GRNs',
			'note' => 'The bills of these GRNs, which have the same party bill no., come to more than their goods as per PO. The bill may be entered twice, or paid twice.',
			'sql' => "SELECT c.supp_name AS `Supplier`, g.grn_refno AS `Party bill`, GROUP_CONCAT(g.grn_ref_code, ': ', g.grn_pay_amount, IF(g.grn_pay_finished_status = 3, ' paid', '') ORDER BY g.grn_id SEPARATOR ', ') AS `GRN and bill`,
						SUM(g.grn_pay_amount) AS `Bills`, ROUND(SUM(v.goods), 2) AS `Goods as per PO`, CONCAT('grn_pay_receipt.php?grn_id=', MAX(g.grn_id)) AS url
					  FROM tbl_grn g JOIN mst_supplier_new c ON c.supp_id = g.supp_id
					  JOIN (SELECT d.grn_id, SUM(d.grn_accepted_qty * x.unit_net) AS goods FROM tbl_grn_details d JOIN tbl_grn h ON h.grn_id = d.grn_id
						JOIN (SELECT po_id, item_id, SUM(net_value) / NULLIF(SUM(po_qty), 0) AS unit_net FROM tbl_purchase_order_details GROUP BY po_id, item_id) x ON x.po_id = h.po_id AND x.item_id = d.grn_item_id
						GROUP BY d.grn_id) v ON v.grn_id = g.grn_id
					  WHERE g.grn_status = 2 AND g.grn_pay_amount > 1 AND TRIM(g.grn_refno) <> '' GROUP BY g.supp_id, TRIM(g.grn_refno)
					  HAVING COUNT(*) > 1 AND `Bills` > `Goods as per PO` * 1.05 + 100 AND MAX(g.grn_date) BETWEEN :from AND :to ORDER BY MAX(g.grn_date) DESC",
		),
		$twice('Same quotation number twice', 'tbl_quotation', 'quo_refno', 'quo_date', 'rec_del_status = 0'),
		$twice('Same sales order number twice', 'tbl_sales_order', 'so_refno', 'so_date', '1 = 1'),
		$twice('Same DC number twice', 'tbl_dc', 'dc_refno', 'dc_date', '1 = 1'),
		$twice('Same invoice number twice', 'tbl_invoice', 'inv_refno', 'inv_date', '1 = 1'),
		$twice('Same PO number twice', 'tbl_purchase_order', 'po_refno', 'po_date', '1 = 1'),
		$twice('Same GRN number twice', 'tbl_grn', 'grn_ref_code', 'grn_date', '1 = 1'),
		array(
			'title' => 'Item with two stock rows',
			'note' => 'Screens read the first row only, so its stock and price can differ from the second row.',
			'sql' => "SELECT i.item_purchase_code AS `Item code`, i.item_desciption AS `Description`, COUNT(*) AS `Rows`, GROUP_CONCAT(s.ho_item_cost_price ORDER BY s.stock_id SEPARATOR ' / ') AS `HO cost prices`
					  FROM tbl_item_stock s JOIN tbl_item_details i ON i.item_id = s.item_id GROUP BY s.item_id HAVING COUNT(*) > 1",
		),
	);
}
