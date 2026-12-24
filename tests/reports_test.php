<?php
// Reports, lists and prints: filters, totals, sorting, a print opened with a number that is not there
require 'lib.php';

$admin = new Browser('admin@bie.com');
function rows($html, $mark)
{
	return substr_count($html, $mark);
}
$range = array('Report' => 'Report', 'from_date' => '2023-04-01', 'to_date' => date('Y-m-d'), 'from_dt' => '2023-04-01', 'to_dt' => date('Y-m-d'), 'keyword' => '', 'branch_id' => '', 'supp_id' => '', 'pay_id' => '');

echo "Sales order report\n";
$n = array();
foreach (array('' => '', 1 => 'pending', 2 => 'Completed', 4 => 'Partial') as $by => $label) {
	$html = $admin->post('rpt_sales_order.php', array('sch_by' => $by) + $range);
	$n[$by] = rows($html, 'print_sales_order.php?so_id=');
	if ($by == '') {
		$all = $html;
	}
}
check('Pending + Partial + Completed = all', $n[''] > 0 && $n[1] + $n[2] + $n[4] == $n[''], implode(' ', $n));
check('each filter as many as the status shown', $n[1] == rows($all, '>pending<') && $n[4] == rows($all, '> Partial<'), rows($all, '>pending<') . ' ' . rows($all, '> Partial<'));

echo "Invoices\n";
$html = $admin->post('rpt_sales_list.php', $range);
$sum = val("SELECT SUM(inv_tot_value) FROM tbl_invoice WHERE inv_status = 1 AND inv_date BETWEEN '2023-04-01' AND CURDATE()");
check('sales list: the total is the total of the invoices', strpos($html, 'Rs. ' . number_format($sum, 2, '.', '')) !== false, $sum);
$i = $db->query("SELECT inv_refno, inv_tot_value FROM tbl_invoice i WHERE pay_id = 7 AND inv_status = 1 AND (SELECT COUNT(*) FROM tbl_invoice_details d WHERE d.inv_id = i.inv_id) > 3 ORDER BY inv_id DESC LIMIT 1")->fetch(PDO::FETCH_OBJ);
$html = $admin->post('rpt_credit_list.php', $range);
check('credit list: invoice amount is the whole invoice', preg_match('#' . preg_quote($i->inv_refno, '#') . '</td>.{0,900}?' . preg_quote($i->inv_tot_value, '#') . '#s', $html), $i->inv_refno);
$html = $admin->post('invoice_report.php', array('keyword' => $i->inv_refno) + $range);
check('invoice report finds the full number', rows($html, 'invoice_print.php?inv_id=') == 1);
$html = $admin->post('invoice_report.php', array('keyword' => '<b id="x1">') + $range);
check('what is typed is not run as page code', strpos($html, '<b id="x1">') === false);

echo "Stock history\n";
$item = val("SELECT item_id FROM tbl_stock_flow GROUP BY item_id HAVING COUNT(DISTINCT branch_id) > 1 ORDER BY COUNT(*) DESC LIMIT 1");
$html = $admin->post('rpt-item-stock-history.php', array('item_id' => $item) + $range);
check('shows the branch of each line', strpos($html, '<b>Branch</b>') !== false && strpos($html, val("SELECT branch_name FROM mst_branch WHERE branch_id = 2")) !== false);

echo "Lists\n";
$bad = array();
foreach (array('ajaxPoList', 'ajax_SiList', 'ajaxDclist', 'ajaxSaleslist', 'ajaxCustomerList', 'ajaxSupplierList', 'ajaxGrnPaymentList', 'ajaxEmployeelist') as $l) {
	$r = json_decode($admin->post("inc/datatable/$l.php", array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'asc')), 'columns' => array(array('data' => 'sno')), 'search' => array('value' => ''))));
	if (!$r || !isset($r->aaData) || count($r->aaData) == 0) {
		$bad[] = $l;
	}
}
check('open when the S.No heading is clicked', !$bad, implode(' ', $bad));
$html = $admin->post('inc/datatable/ajaxStaffList.php', array('draw' => 1, 'start' => 0, 'length' => 10, 'searchByBranch' => '0) OR (1=1', 'columns' => array(array('data' => 'emp_name')), 'order' => array(array('column' => 0, 'dir' => 'asc'))));
check('a changed branch filter is refused', strpos($html, 'Not a valid') !== false, substr($html, 0, 60));

echo "Prints\n";
$bad = array();
foreach (array('po_print.php?po_id=' => 'PO', 'po_prepare_print.php?po_prepare_id=' => 'PO Prepare', 'invoice_print.php?inv_id=' => 'Invoice', 'quo_invoice_print.php?inv_id=' => 'Invoice', 'quo_proforma_invoice_print.php?pro_id=' => 'Proforma', 'grn_view.php?grn_id=' => 'GRN') as $p => $name) {
	foreach (array('', '0', '99999999') as $id) {
		if (strpos($admin->get($p . $id), $name . ' not found..!') === false) {
			$bad[] = $p . $id;
		}
	}
}
check('a number that is not there goes back to the list', !$bad, implode(' ', $bad));
finish();
