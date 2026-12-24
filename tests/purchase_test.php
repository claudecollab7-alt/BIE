<?php
// Purchase Return, Stock Adjustment, PO Transfer, PO Close
require 'lib.php';

define('TODAY', date('Y-m-d'));
$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN mst_uom u ON u.uom_id = i.item_uom AND u.uom_code = 'NOS' JOIN tbl_item_stock s ON s.item_id = i.item_id
	WHERE i.item_status = 1 AND s.ho_stock >= 5 GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b, $c) = $items;
define('SUPP', (int)val("SELECT supp_id FROM mst_supplier_new WHERE supp_status = 1 AND supp_type = 'S' AND supp_approve_status = 1 ORDER BY supp_id LIMIT 1"));

// an approved PO: item => qty, price 100, 18 % GST
function makePo($branch, $lines, $status = 5)
{
	global $db;
	$db->exec("INSERT INTO tbl_purchase_order (po_slno, po_finyr, po_refno, po_date, supp_id, branch_id, po_approve_status, po_status, grn_status)
		VALUES (9999, '2627', 'PO/TEST/" . uniqid() . "', CURDATE(), " . SUPP . ", $branch, " . ($status == 5 ? 1 : 0) . ", $status, 0)");
	$po = $db->lastInsertId();
	foreach ($lines as $item => $qty) {
		$db->exec("INSERT INTO tbl_purchase_order_details (po_id, item_id, po_qty, po_unit, item_price, cost_price, vat, cgst_per, sgst_per, cgst_val, sgst_val, po_value, tax_value, net_value)
			VALUES ($po, $item, $qty, 'NOS', 100, 100, 18, 9, 9, $qty * 9, $qty * 9, $qty * 100, $qty * 18, $qty * 118)");
	}
	$db->exec("UPDATE tbl_purchase_order SET po_value = (SELECT SUM(net_value) FROM tbl_purchase_order_details WHERE po_id = $po) WHERE po_id = $po");
	return $po;
}

// a saved GRN with received and rejected qty: item => array(received, rejected)
function makeGrn($po, $lines, $status = 2)
{
	global $db;
	$b = val("SELECT branch_id FROM tbl_purchase_order WHERE po_id = $po");
	$db->exec("INSERT INTO tbl_grn (grn_slno, grn_finyr, grn_refno, grn_ref_code, grn_date, supp_id, party_dc_no, party_bill_date, po_id, branch_id, grn_status)
		VALUES (9999, '2627', 'BILL7', 'GRN/TEST/" . uniqid() . "', CURDATE(), " . SUPP . ", 'DC7', CURDATE(), $po, $b, $status)");
	$g = $db->lastInsertId();
	foreach ($lines as $i => $q) {
		$db->exec("INSERT INTO tbl_grn_details (grn_id, grn_item_id, grn_unit, po_qty, grn_recived_qty, grn_accepted_qty, grn_rejected_qty) VALUES ($g, $i, 'NOS', 10, $q[0], $q[0] - $q[1], $q[1])");
	}
	return $g;
}

function told($html, $text)
{
	return strpos($html, $text) !== false;
}

$admin = new Browser('admin@bie.com');
$st = new Browser('stores');
$pu = new Browser('purchase');
$kl = new Browser('kerala@bie.com');

echo "Purchase return\n";
$po = makePo(1, array($a => 10, $b => 5));
$g = makeGrn($po, array($a => array(10, 3), $b => array(5, 0)));
$other = makeGrn(makePo(1, array($c => 9)), array($c => array(9, 9)));
$html = $st->get("purchase_return_add.php?grn_id=$g");
$name = val("SELECT item_code FROM tbl_item_details WHERE item_id = $c");
check('the form shows the rejected goods of this GRN only', told($html, '3.000') && !told($html, '<b>' . $name . '</b>'));
$f = $st->form("purchase_return_add.php?grn_id=$g") + array('SAVE' => 'Draft');
$tomorrow = date('Y-m-d', time() + 86400);
check('return date after today refused', told($st->post('purchase_return_add.php', array('rtn_date' => $tomorrow) + $f), 'Return Date must be') && val("SELECT COUNT(*) FROM tbl_purchase_return") == 0);
$f = $st->form("purchase_return_add.php?grn_id=$g") + array('SAVE' => 'Draft');
$f2 = $pu->form("purchase_return_add.php?grn_id=$g") + array('SAVE' => 'Draft');
Browser::together(array($st->handle('purchase_return_add.php', $f), $pu->handle('purchase_return_add.php', $f2)));
$r = $db->query("SELECT * FROM tbl_purchase_return ORDER BY rtn_id DESC LIMIT 1")->fetch(PDO::FETCH_OBJ);
check('two users at once: one return', val("SELECT COUNT(*) FROM tbl_purchase_return WHERE grn_id = $g") == 1);
check('PO, supplier, party DC and branch come from the GRN', $r->po_id == $po && $r->supp_id == SUPP && $r->party_dc_no == 'DC7' && $r->branch_id == 1);
check('one line with the rejected qty', val("SELECT GROUP_CONCAT(rtn_item_id, ':', rtn_rejected_qty) FROM tbl_purchase_return_details WHERE rtn_id = $r->rtn_id") == "$a:3.000");
check('a second return for the GRN is not opened', told($st->get("purchase_return_add.php?grn_id=$g"), 'made for this GRN already'));
check('GRN without rejected goods refused', told($st->get("purchase_return_add.php?grn_id=" . makeGrn($po, array($a => array(1, 0)))), 'no rejected goods'));
check('another branch cannot open it', told($kl->get("purchase_return_view.php?rtn_id=$r->rtn_id"), 'of another branch') && told($kl->get("purchase_return_add.php?rtn_id=$r->rtn_id"), 'of another branch'));
check('no such return: message, no error page', told($st->get('purchase_return_view.php?rtn_id=99999'), 'not found') && told($st->get('purchase_return_view.php'), 'not found') && told($st->get('purchase_return_add.php'), 'not found'));
$f1 = $st->form("purchase_return_add.php?rtn_id=$r->rtn_id");
$f2 = $pu->form("purchase_return_add.php?rtn_id=$r->rtn_id");
$st->post('purchase_return_add.php', array('common_remarks' => 'Broken "seal"', 'UPDATE' => 'UPDATE') + $f1);
check('draft changed', val("SELECT common_remarks FROM tbl_purchase_return WHERE rtn_id = $r->rtn_id") == 'Broken "seal"');
check('second user with the old form is refused', told($pu->post('purchase_return_add.php', array('common_remarks' => 'old', 'UPDATE' => 'UPDATE') + $f2), 'was changed by'));
$list = json_decode($st->post('inc/datatable/ajaxPurchaseReturnList.php', array('draw' => 1, 'start' => 0, 'length' => 10, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'grn_id')), 'search' => array('value' => ''))));
check('list: draft with one item, no GRN cancel icon', told($list->aaData[0]->rtn_status, 'Draft') && $list->aaData[0]->itm_grn_items == 1 && !told($list->aaData[0]->action, 'icon-bin'));
$st->post('purchase_return_add.php', $st->form("purchase_return_add.php?rtn_id=$r->rtn_id") + array('FINALIZE' => 'Send'));
check('sent for approval', val("SELECT rtn_verify_status FROM tbl_purchase_return WHERE rtn_id = $r->rtn_id") == 1);
check('not editable after sending', told($st->get("purchase_return_add.php?rtn_id=$r->rtn_id"), 'sent for approval already'));
$html = $admin->get("purchase_return_view.php?rtn_id=$r->rtn_id");
check('view: number, bill no., note, approve button', told($html, "<td>$r->rtn_refno</td>") && told($html, '<td>BILL7</td>') && told($html, 'Broken &quot;seal&quot;') && told($html, 'id="APPROVE"'));
preg_match('/name="csrf-token" content="([^"]+)"/', $html, $m);
$tok = isset($m[1]) ? $m[1] : '';
$stok = $st->form('stock_adjustment.php', 'adjForm');
$st->post('inc/cis_ajax/jquery_purchase_return_approval.php', array('id' => $r->rtn_id, 'task' => 'PR_APP', 'remarks' => '', 'csrf_token' => $stok['csrf_token']));
check('staff cannot approve', val("SELECT rtn_approve_status FROM tbl_purchase_return WHERE rtn_id = $r->rtn_id") == 0);
$atok = $admin->form('stock_adjustment.php', 'adjForm');
$admin->post('inc/cis_ajax/jquery_purchase_return_approval.php', array('id' => $r->rtn_id, 'task' => 'PR_APP', 'remarks' => 'ok', 'csrf_token' => $atok['csrf_token']));
check('approved by the admin', val("SELECT rtn_approve_status FROM tbl_purchase_return WHERE rtn_id = $r->rtn_id") == 1);
check('the PO item status shows the return', told($st->post('inc/cis_ajax/jquery_po_item_status.php', array('po_id' => $po, 'id' => $po, 'csrf_token' => $stok['csrf_token'])), $r->rtn_refno));

echo "Stock adjustment\n";
$adj = function ($u, $data) {
	$f = $u->form('stock_adjustment.php', 'adjForm');
	return $u->post('stock_adjustment.php', $data + array('adj_type' => 'I', 'adj_reason' => 'test', 'SAVE' => 1) + $f);
};
$s = (float)val("SELECT ho_stock FROM tbl_item_stock WHERE item_id = $a");
$k = (float)val("SELECT " . val("SELECT branch_stock_field FROM mst_branch WHERE branch_id = 2") . " FROM tbl_item_stock WHERE item_id = $a");
$now = function () use ($a) { return (float)val("SELECT ho_stock FROM tbl_item_stock WHERE item_id = $a"); };
$adj($st, array('item_id' => $a, 'adj_qty' => '2.5'));
check('increase', $now() == $s + 2.5, $now());
check('ledger row and before / after', val("SELECT after_qty - before_qty FROM tbl_stock_adjustment ORDER BY adj_id DESC LIMIT 1") == 2.5
	&& val("SELECT trans_qty FROM tbl_stock_flow ORDER BY auto_id DESC LIMIT 1") == 2.5);
$adj($st, array('item_id' => $a, 'adj_qty' => '2.5', 'adj_type' => 'D'));
check('decrease', $now() == $s, $now());
$n = val("SELECT COUNT(*) FROM tbl_stock_adjustment");
foreach (array('5abc', '-2', '0', '', '1e9') as $q) {
	$adj($st, array('item_id' => $a, 'adj_qty' => $q));
}
check('wrong qty refused, not read as another number', $now() == $s && val("SELECT COUNT(*) FROM tbl_stock_adjustment") == $n, $now());
check('more than the stock refused', told($adj($st, array('item_id' => $a, 'adj_qty' => $s + 1, 'adj_type' => 'D')), 'Cannot decrease'));
$adj($st, array('item_id' => $a, 'adj_qty' => 1, 'adj_reason' => ' '));
$adj($st, array('item_id' => $a, 'adj_qty' => 1, 'adj_date' => $tomorrow));
$adj($st, array('item_id' => $a, 'adj_qty' => 1, 'adj_date' => 'xx'));
$adj($st, array('item_id' => 999999, 'adj_qty' => 1));
$adj($st, array('item_id' => $a, 'adj_qty' => 1, 'adj_type' => 'X'));
check('no reason, wrong date, wrong item or type refused', $now() == $s && val("SELECT COUNT(*) FROM tbl_stock_adjustment") == $n, $now());
$f1 = array('item_id' => $a, 'adj_qty' => $s, 'adj_type' => 'D', 'adj_reason' => 'both', 'SAVE' => 1) + $st->form('stock_adjustment.php', 'adjForm');
$f2 = array('item_id' => $a, 'adj_qty' => $s, 'adj_type' => 'D', 'adj_reason' => 'both', 'SAVE' => 1) + $admin->form('stock_adjustment.php', 'adjForm');
Browser::together(array($st->handle('stock_adjustment.php', $f1), $admin->handle('stock_adjustment.php', $f2)));
check('two users taking the whole stock at once: only one does', $now() == 0, $now());
$adj($st, array('item_id' => $a, 'adj_qty' => $s));
$adj($kl, array('item_id' => $a, 'adj_qty' => 4));
check('Kerala changes its own stock only', $now() == $s && (float)val("SELECT " . val("SELECT branch_stock_field FROM mst_branch WHERE branch_id = 2") . " FROM tbl_item_stock WHERE item_id = $a") == $k + 4);
$adj($kl, array('item_id' => $a, 'adj_qty' => 4, 'adj_type' => 'D'));

echo "PO transfer\n";
$from = makePo(1, array($a => 10, $b => 5));
$to = makePo(1, array($a => 2));
makeGrn($from, array($a => array(4, 1)));
$line = val("SELECT details_id FROM tbl_purchase_order_details WHERE po_id = $from AND item_id = $a");
$send = function ($u, $qty, $x = array()) use ($from, $to) {
	$p = isset($x['page']) ? $x['page'] : "po_transfer_add.php?from=$from&to=$to";
	unset($x['page']);
	$f = $u->form($p, 'ptForm');
	$f['move_qty'][0] = $qty;
	return $u->post('po_transfer_add.php', $x + array('TRANSFER' => 1, 'pt_notes' => 'test') + $f);
};
$pts = function () use ($from) { return val("SELECT COUNT(*) FROM tbl_po_transfer WHERE from_po_id = $from AND pt_status = 1"); };
check('more than what is still to come refused', told($send($pu, 7.5), 'only 7 can be moved') && $pts() == 0);
$send($pu, -1);
$send($pu, 'abc');
$send($pu, 2, array('pt_notes' => ' '));
$send($pu, 2, array('new_price' => array(0)));
$send($pu, 2, array('to_po_id' => $from));
$send($pu, 2, array('to_po_id' => makePo(2, array($a => 1))));
check('wrong qty, no notes, price 0, same PO, PO of another branch refused', $pts() == 0);
check('refusals are in the error log', told(file_get_contents(dirname(__DIR__) . '/logs/error_' . date('Y-m') . '.log'), 'Both POs must be of the same branch'));
$sales = new Browser('sales');
check('user without the task cannot open the form', told($sales->get("po_transfer_add.php?from=$from&to=$to"), 'Verifier for this branch'));
$f1 = $pu->form("po_transfer_add.php?from=$from&to=$to", 'ptForm');
$f2 = $st->form("po_transfer_add.php?from=$from&to=$to", 'ptForm');
$f1['move_qty'][0] = $f2['move_qty'][0] = 5;
Browser::together(array($pu->handle('po_transfer_add.php', array('TRANSFER' => 1, 'pt_notes' => 'one') + $f1), $st->handle('po_transfer_add.php', array('TRANSFER' => 1, 'pt_notes' => 'two') + $f2)));
check('two users moving the same goods at once: one goes', $pts() == 1, $pts());
$pt = val("SELECT MAX(pt_id) FROM tbl_po_transfer");
check('nothing changes on the POs before approval', val("SELECT po_qty FROM tbl_purchase_order_details WHERE details_id = $line") == 10);
// a post of a view page: its forms have no name, so the token is read from the page
$act = function ($u, $page, $btn, $html = null) {
	$html = $html === null ? $u->get($page) : $html;
	$f = array($btn => 1);
	foreach (array('csrf_token', 'form_token') as $n) {
		preg_match('/<form method="post"[^>]*_view.php".*?name="' . $n . '" value="([^"]*)"/s', $html, $m);
		$f[$n] = isset($m[1]) ? $m[1] : '';
	}
	parse_str(parse_url($page, PHP_URL_QUERY), $q);
	return $u->post($page, $f + $q);
};
$act($pu, "po_transfer_view.php?pt_id=$pt", 'APPROVE');
check('verifier cannot approve', val("SELECT approve_status FROM tbl_po_transfer WHERE pt_id = $pt") == 0);
$act($admin, "po_transfer_view.php?pt_id=$pt", 'APPROVE');
check('approved: 5 moved, values 1180 and 826', val("SELECT approve_status FROM tbl_po_transfer WHERE pt_id = $pt") == 1
	&& val("SELECT GROUP_CONCAT(ROUND(po_qty) ORDER BY item_id = $a DESC) FROM tbl_purchase_order_details WHERE po_id = $from") == '5,5'
	&& val("SELECT po_value FROM tbl_purchase_order WHERE po_id = $from") == 1180 && val("SELECT po_value FROM tbl_purchase_order WHERE po_id = $to") == 826);
check('GST split follows', val("SELECT CONCAT(cgst_val, '/', sgst_val, '/', tax_value) FROM tbl_purchase_order_details WHERE po_id = $to") == '63.00/63.00/126.00');

echo "PO close\n";
$cl = makePo(1, array($a => 10));
$draft = makePo(1, array($a => 10), 0);
$close = function ($u, $po, $why = 'not needed') { return $u->post('po_close_add.php', array('CLOSE_PO' => 1, 'po_id' => $po, 'pc_reason' => $why) + $u->form("po_close_add.php?po_id=$po", 'pcForm')); };
$html = $pu->get("po_close_add.php?po_id=$cl");
check('form opens with the item', told($html, 'name="pcForm"'));
$close($pu, $cl, ' ');
$close($pu, $draft);
check('no reason or a PO not approved refused', val("SELECT COUNT(*) FROM tbl_po_close WHERE po_id IN ($cl, $draft)") == 0);
$f1 = $pu->form("po_close_add.php?po_id=$cl", 'pcForm');
$f2 = $st->form("po_close_add.php?po_id=$cl", 'pcForm');
$x = array('CLOSE_PO' => 1, 'po_id' => $cl, 'pc_reason' => 'both');
Browser::together(array($pu->handle('po_close_add.php', $x + $f1), $st->handle('po_close_add.php', $x + $f2)));
check('two users at once: one close', val("SELECT COUNT(*) FROM tbl_po_close WHERE po_id = $cl") == 1);
$pc = val("SELECT MAX(pc_id) FROM tbl_po_close");
$act($pu, "po_close_view.php?pc_id=$pc", 'APPROVE');
check('verifier cannot approve', val("SELECT po_closed_status FROM tbl_purchase_order WHERE po_id = $cl") == 0);
$act($admin, "po_close_view.php?pc_id=$pc", 'APPROVE');
check('approved: PO closed', val("SELECT po_closed_status FROM tbl_purchase_order WHERE po_id = $cl") == 1);
check('no GRN on a closed PO', !told($st->get("grn_add.php?po_id=$cl"), 'name="grn_recived_qty[]"'));
check('no transfer from a closed PO', !told($pu->get("po_transfer_add.php?from=$cl&to=$to"), 'name="move_qty[]"'));

finish();
