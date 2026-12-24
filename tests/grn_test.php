<?php
// GRN entry: grn_add.php, GRN cancel, the GRN link on the PO list
require 'lib.php';

// an approved PO with these lines: item => qty
function makePo($branch, $lines, $approved = 1)
{
	global $db;
	$db->exec("INSERT INTO tbl_purchase_order (po_slno, po_finyr, po_refno, po_date, supp_id, branch_id, po_approve_status, po_status, grn_status)
		VALUES (9999, '2627', 'PO/TEST/" . uniqid() . "', CURDATE(), " . SUPP . ", $branch, $approved, " . ($approved ? 5 : 0) . ", 0)");
	$po = $db->lastInsertId();
	foreach ($lines as $item => $qty) {
		$db->exec("INSERT INTO tbl_purchase_order_details (po_id, item_id, po_qty, po_unit, cost_price) VALUES ($po, $item, $qty, 'NOS', 100)");
	}
	return $po;
}

function stock($item, $field = 'ho_stock')
{
	return (float)val("SELECT $field FROM tbl_item_stock WHERE item_id = ?", array($item));
}

// fill the form as the user does: $rec / $rej per line, pending and accepted worked out as the page does
function fill($f, $rec, $rej = array())
{
	foreach ($rec as $i => $q) {
		$r = isset($rej[$i]) ? $rej[$i] : 0;
		$f['grn_recived_qty'][$i] = $q;
		$f['grn_rejected_qty'][$i] = $r;
		$f['grn_accepted_qty'][$i] = $q - $r;
		$f['grn_pending_qty'][$i] = $f['act_pending_qty'][$i] - $q + $r;
	}
	return array_merge($f, array('supp_id' => SUPP, 'grn_date' => date('Y-m-d'), 'grn_refno' => 'TB1', 'party_dc_no' => 'TD1', 'party_bill_date' => date('Y-m-d'), 'common_remarks' => 'test'));
}

function grns($po, $where = '1')
{
	return (int)val("SELECT COUNT(*) FROM tbl_grn WHERE po_id = ? AND $where", array($po));
}

function poStatus($po)
{
	return (int)val("SELECT grn_status FROM tbl_purchase_order WHERE po_id = ?", array($po));
}

// two items in NOS with one stock row, any supplier
$items = $db->query("SELECT i.item_id FROM tbl_item_details i JOIN mst_uom u ON u.uom_id = i.item_uom AND u.uom_code = 'NOS' JOIN tbl_item_stock s ON s.item_id = i.item_id
	WHERE i.item_status = 1 GROUP BY i.item_id HAVING COUNT(*) = 1 ORDER BY i.item_id LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
list($a, $b, $other) = $items;
define('SUPP', (int)val("SELECT supp_id FROM mst_supplier_new WHERE supp_status = 1 AND supp_type = 'S' AND supp_approve_status = 1 ORDER BY supp_id LIMIT 1"));

$ho = new Browser('stores');
$kl = new Browser('kerala@bie.com');

echo "Normal GRN\n";
$po = makePo(1, array($a => 10, $b => 5));
$s = stock($a);
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(4, 5), array(1)) + array('FINALIZE' => '1'));
check('part receipt: saved, PO Partial', grns($po, 'grn_status = 2') == 1 && poStatus($po) == 1);
check('part receipt: accepted qty (4 less 1 rejected) added to stock', stock($a) == $s + 3, stock($a) - $s);
check('part receipt: created by the logged-in user', val("SELECT created_by FROM tbl_grn WHERE po_id = ?", array($po)) == 6);
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(7)) + array('FINALIZE' => '1'));
check('rest received: PO Completed', poStatus($po) == 2, poStatus($po));
check('rest received: stock is the PO qty', stock($a) == $s + 10, stock($a) - $s);

echo "Draft, then Save GRN\n";
$po = makePo(1, array($a => 10));
$s = stock($a);
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(10)) + array('Draft' => '1'));
$g = (int)val("SELECT grn_id FROM tbl_grn WHERE po_id = ?", array($po));
check('draft: no stock yet', $g > 0 && stock($a) == $s);
$f = $ho->form("grn_add.php?grn_id=$g");
check('draft reopened: pending shows 0', (float)$f['grn_pending_qty'][0] == 0, $f['grn_pending_qty'][0]);
$f['FINALIZE'] = '1';
$ho->post("grn_add.php?grn_id=$g", $f);
check('draft saved: stock added once', stock($a) == $s + 10, stock($a) - $s);
check('draft saved: PO Completed, not Partial', poStatus($po) == 2, poStatus($po));
check('draft saved: line pending is 0', (float)val("SELECT grn_pending_qty FROM tbl_grn_details WHERE grn_id = ?", array($g)) == 0);

echo "Wrong values sent to the server\n";
$bad = function ($name, $change, $button = 'FINALIZE') use ($ho, $a, $b, $other) {
	$po = makePo(1, array($a => 10, $b => 5));
	$s = array(stock($a), stock($other));
	$f = $change(fill($ho->form("grn_add.php?po_id=$po"), array(2, 1)));
	$ho->post("grn_add.php?po_id=$po", $f + array($button => '1'));
	check($name, grns($po) == 0 && $s == array(stock($a), stock($other)), grns($po));
};
$bad('more than the PO qty refused', function ($f) { $f['grn_recived_qty'][0] = $f['grn_accepted_qty'][0] = 11; return $f; });
$bad('item that is not on the PO refused', function ($f) use ($other) { $f['temp_item_id'][0] = $other; return $f; });
$bad('minus qty refused', function ($f) { $f['grn_recived_qty'][0] = $f['grn_accepted_qty'][0] = -2; return $f; });
$bad('rejected above received refused', function ($f) { $f['grn_rejected_qty'][0] = 3; return $f; });
$bad('nothing received refused', function ($f) { foreach (array(0, 1) as $i) { $f['grn_recived_qty'][$i] = $f['grn_accepted_qty'][$i] = '0.000'; } return $f; });
$bad('no GRN date refused', function ($f) { $f['grn_date'] = ''; return $f; });
$bad('GRN date in the future refused', function ($f) { $f['grn_date'] = date('Y-m-d', strtotime('+3 days')); return $f; });
$bad('no party bill date refused', function ($f) { $f['party_bill_date'] = ''; return $f; });
$bad('no bill no. and no DC no. refused', function ($f) { $f['grn_refno'] = $f['party_dc_no'] = ''; return $f; });
$bad('no supplier refused', function ($f) { $f['supp_id'] = ''; return $f; });
$bad('draft with a wrong qty refused', function ($f) { $f['grn_recived_qty'][0] = -2; return $f; }, 'Draft');
$bad('draft without the form token refused', function ($f) { unset($f['csrf_token'], $f['form_token']); return $f; }, 'Draft');

$po = makePo(1, array($a => 10));
$f = fill($ho->form("grn_add.php?po_id=$po"), array(4));
$f['grn_accepted_qty'][0] = 9;
$f['grn_pending_qty'][0] = 0;
$s = stock($a);
$ho->post("grn_add.php?po_id=$po", $f + array('FINALIZE' => '1'));
check('accepted / pending worked out by the server, not taken from the page', stock($a) == $s + 4 && poStatus($po) == 1, array(stock($a) - $s, poStatus($po)));

$po = makePo(1, array($a => 10), 0);
$f = $ho->form("grn_add.php?po_id=$po");
if (isset($f['act_pending_qty'])) {
	$ho->post("grn_add.php?po_id=$po", fill($f, array(10)) + array('FINALIZE' => '1'));
}
check('PO that is not approved: no GRN', grns($po) == 0);

echo "Saved twice\n";
$po = makePo(1, array($a => 10));
$s = stock($a);
$f = fill($ho->form("grn_add.php?po_id=$po"), array(5)) + array('FINALIZE' => '1');
$ho->post("grn_add.php?po_id=$po", $f);
$ho->post("grn_add.php?po_id=$po", $f);
check('same form sent twice: one GRN, stock once', grns($po) == 1 && stock($a) == $s + 5, grns($po));

$pos = array();
$m = curl_multi_init();
$hs = array();
foreach (array('stores', 'purchase', 'accounts', 'sales') as $u) {
	$w = new Browser($u);
	$p = makePo(1, array($a => 1));
	$pos[] = $p;
	$h = $w->handle("grn_add.php?po_id=$p", fill($w->form("grn_add.php?po_id=$p"), array(1)) + array('FINALIZE' => '1'));
	curl_multi_add_handle($m, $h);
	$hs[] = $h;
}
do {
	curl_multi_exec($m, $run);
	curl_multi_select($m, 0.1);
} while ($run);
$r = $db->query("SELECT COUNT(*) n, COUNT(DISTINCT grn_ref_code) d FROM tbl_grn WHERE po_id IN (" . implode(',', $pos) . ")")->fetch(PDO::FETCH_ASSOC);
check('four users save at the same moment: four GRNs with four numbers', $r['n'] == 4 && $r['d'] == 4, $r);

echo "Branches\n";
$po = makePo(2, array($a => 10));
$kl->post("grn_add.php?po_id=$po", fill($kl->form("grn_add.php?po_id=$po"), array(10)) + array('Draft' => '1'));
$g = (int)val("SELECT grn_id FROM tbl_grn WHERE po_id = ?", array($po));
$k = stock($a, 'kl_stock');
$h = stock($a);
$ho->post("grn_add.php?grn_id=$g", array('FINALIZE' => '1') + $ho->form("grn_add.php?grn_id=$g"));
check('Kerala draft saved by a Head Office user: stock goes to Kerala', stock($a, 'kl_stock') == $k + 10 && stock($a) == $h, array(stock($a, 'kl_stock') - $k, stock($a) - $h));
check('Kerala draft saved by a Head Office user: the GRN stays Kerala', val("SELECT branch_id FROM tbl_grn WHERE grn_id = ?", array($g)) == 2);
$po = makePo(1, array($a => 10));
$f = $kl->form("grn_add.php?po_id=$po");
if (isset($f['act_pending_qty'])) {
	$kl->post("grn_add.php?po_id=$po", fill($f, array(10)) + array('FINALIZE' => '1'));
}
check('Kerala user cannot receive a Head Office PO', grns($po) == 0);

echo "Saved GRN\n";
$po = makePo(1, array($a => 10));
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(10)) + array('FINALIZE' => '1'));
$g = (int)val("SELECT grn_id FROM tbl_grn WHERE po_id = ?", array($po));
$f = $ho->form("grn_add.php?grn_id=$g");
$f['grn_refno'] = 'NEWBILL "7"';
$ho->post("grn_add.php?grn_id=$g", $f + array('UPDATE' => '1'));
check('bill no. can be entered later, qty stays', val("SELECT grn_refno FROM tbl_grn WHERE grn_id = ?", array($g)) == 'NEWBILL "7"' && val("SELECT SUM(grn_accepted_qty) FROM tbl_grn_details WHERE grn_id = ?", array($g)) == 10);
$f = $ho->form("grn_add.php?grn_id=$g");
check('bill no. with a " shows in full', $f['grn_refno'] == 'NEWBILL "7"', $f['grn_refno']);
$f['grn_date'] = '';
$ho->post("grn_add.php?grn_id=$g", $f + array('UPDATE' => '1'));
check('Update with no GRN date refused', val("SELECT grn_date FROM tbl_grn WHERE grn_id = ?", array($g)) == date('Y-m-d'));
$db->exec("UPDATE tbl_grn SET supp_id = (SELECT MAX(supp_id) FROM mst_supplier_new WHERE supp_status = 1 AND supp_type = 'S' AND supp_approve_status = 1) WHERE grn_id = $g");
$f = $ho->form("grn_add.php?grn_id=$g");
check('GRN with another supplier than the PO shows its own supplier', $f['supp_id'] == val("SELECT supp_id FROM tbl_grn WHERE grn_id = ?", array($g)), $f['supp_id']);
$db->exec("UPDATE tbl_grn SET supp_id = " . SUPP . ", grn_pay_amount = 100 WHERE grn_id = $g");
$f = $ho->form("grn_add.php?grn_id=$g");
$f['supp_id'] = (int)val("SELECT supp_id FROM mst_supplier_new WHERE supp_status = 1 AND supp_type = 'S' AND supp_approve_status = 1 AND supp_id <> ? LIMIT 1", array(SUPP));
$ho->post("grn_add.php?grn_id=$g", $f + array('UPDATE' => '1'));
check('supplier cannot change once the bill amount is entered', val("SELECT supp_id FROM tbl_grn WHERE grn_id = ?", array($g)) == SUPP);
preg_match_all('/name="(csrf_token|form_token)" value="([^"]+)"/', substr($h = $ho->get('grn_list.php'), strpos($h, 'modalRejectGrnDets')), $t);
$ho->post('modal_grn_reject_dets.php', array_combine($t[1], $t[2]) + array('grn_id' => $g, 'grn_cancel_reason' => 'test', 'CONFIRM' => '1'));
check('saved GRN cannot be cancelled while its stock is in', val("SELECT grn_status FROM tbl_grn WHERE grn_id = ?", array($g)) == 2);

$n = (int)val("SELECT COUNT(*) FROM tbl_grn_details WHERE grn_id = 0");
$f = $ho->form("grn_add.php?po_id=" . makePo(1, array($a => 10)));
$ho->post("grn_add.php", fill($f, array(5)) + array('UPDATE' => '1'));
check('Update without a GRN refused', (int)val("SELECT COUNT(*) FROM tbl_grn_details WHERE grn_id = 0") == $n);

echo "Two users on the same GRN\n";
$po = makePo(1, array($a => 10));
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(3)) + array('Draft' => '1'));
$g = (int)val("SELECT grn_id FROM tbl_grn WHERE po_id = ?", array($po));
$u2 = new Browser('stores');
$f1 = $ho->form("grn_add.php?grn_id=$g");
$f2 = $u2->form("grn_add.php?grn_id=$g");
$ho->post("grn_add.php?grn_id=$g", array('common_remarks' => 'first') + $f1 + array('UPDATE' => '1'));
sleep(1);
$was = stock($a);
$r = $u2->post("grn_add.php?grn_id=$g", array('common_remarks' => 'second') + $f2 + array('FINALIZE' => '1'));
check('the second save is refused with a warning', strpos($r, 'after you opened it') !== false && stock($a) == $was);
check('the first save stays', val("SELECT common_remarks FROM tbl_grn WHERE grn_id = ?", array($g)) === 'first', val("SELECT common_remarks FROM tbl_grn WHERE grn_id = ?", array($g)));

echo "PO list\n";
$po = makePo(1, array($a => 10));
$ref = val("SELECT po_refno FROM tbl_purchase_order WHERE po_id = ?", array($po));
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(3)) + array('Draft' => '1'));
$g = (int)val("SELECT grn_id FROM tbl_grn WHERE po_id = ?", array($po));
$ho->post("grn_add.php?po_id=$po", fill($ho->form("grn_add.php?po_id=$po"), array(4)) + array('FINALIZE' => '1'));
$list = $ho->post('inc/datatable/ajaxPoList.php', array('draw' => 1, 'start' => 0, 'length' => 5, 'order' => array(array('column' => 0, 'dir' => 'desc')), 'columns' => array(array('data' => 'po_id')), 'search' => array('value' => ''), 'searchByCode' => $ref));
check('GRN link opens the draft GRN, not the later saved one', strpos(stripslashes($list), "grn_add.php?grn_id=$g\"") !== false);

finish();
