<?php
// 2026-12-17 quotation discount rules, checked again on the server when a quotation is saved (quotation.php)
//            and by the screen before it posts (inc/cis_ajax/jquery_quotation_disc_check.php):
// - admin (user type A) can give any discount, up to 100%
// - a customer flagged "any discount" (mst_supplier_new.discount_apply = 1) can get any discount, up to 100%
// - everyone else: 0, or between the item's Min and Max Discount of the user's branch (Item master)
// The rule was only in the browser before, so picking a flagged customer, adding a 50% row and then switching
// the customer, or editing / requoting a saved quotation as a staff user, saved any discount.

// is the logged in user an admin
function fnQdIsAdmin()
{
	return isset($_SESSION['_user_type']) && $_SESSION['_user_type'] == 'A';
}

// is the customer flagged "any discount"
function fnQdAnyDiscount($conn, $supp_id)
{
	$st = $conn->prepare("SELECT discount_apply FROM mst_supplier_new WHERE supp_id = :s");
	$st->execute(array(':s' => (int)$supp_id));
	return (int)$st->fetchColumn() == 1;
}

// item id => array(min, max, code) for the given items, from the branch's stock columns
function fnQdLimits($conn, $branch_id, $item_ids)
{
	$out = array();
	$ids = array_values(array_unique(array_filter(array_map('intval', $item_ids))));
	if (!$ids) {
		return $out;
	}
	$st = $conn->prepare("SELECT branch_item_min_discount, branch_item_max_discount FROM mst_branch WHERE branch_id = :b");
	$st->execute(array(':b' => (int)$branch_id));
	$b = $st->fetch(PDO::FETCH_ASSOC);

	$cols = array();
	foreach ($conn->query("SHOW COLUMNS FROM tbl_item_stock") as $c) {
		$cols[] = is_object($c) ? $c->Field : $c['Field'];
	}
	$min = ($b && in_array($b['branch_item_min_discount'], $cols, true)) ? $b['branch_item_min_discount'] : '';
	$max = ($b && in_array($b['branch_item_max_discount'], $cols, true)) ? $b['branch_item_max_discount'] : '';

	foreach ($ids as $id) {
		$out[$id] = array('min' => 0, 'max' => 0, 'code' => '');
	}
	foreach ($conn->query("SELECT item_id, item_code FROM tbl_item_details WHERE item_id IN (" . implode(',', $ids) . ")", PDO::FETCH_ASSOC) as $r) {
		$out[$r['item_id']]['code'] = $r['item_code'];
	}
	if ($min != '' && $max != '') {
		// first stock row per item, as the item search gives
		$seen = array();
		foreach ($conn->query("SELECT item_id, `$min` AS mn, `$max` AS mx FROM tbl_item_stock WHERE item_id IN (" . implode(',', $ids) . ") ORDER BY stock_id", PDO::FETCH_ASSOC) as $r) {
			if (isset($seen[$r['item_id']])) {
				continue;
			}
			$seen[$r['item_id']] = 1;
			$out[$r['item_id']]['min'] = (float)$r['mn'];
			$out[$r['item_id']]['max'] = (float)$r['mx'];
		}
	}
	return $out;
}

// list of problems with the posted rows, empty when the discounts are allowed
// $item_ids / $discounts are the posted temp_item_id[] / temp_discount_per[] (same order)
function fnQdErrors($conn, $supp_id, $branch_id, $item_ids, $discounts)
{
	$errors = array();
	$item_ids = is_array($item_ids) ? array_values($item_ids) : array();
	$discounts = is_array($discounts) ? array_values($discounts) : array();
	$free = fnQdIsAdmin() || fnQdAnyDiscount($conn, $supp_id);
	$limits = $free ? array() : fnQdLimits($conn, $branch_id, $item_ids);

	foreach ($item_ids as $n => $id) {
		$raw = isset($discounts[$n]) ? trim((string)$discounts[$n]) : '';
		if ($raw === '') {
			continue;
		}
		if (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 100) {
			$errors[] = "Discount " . $raw . "% is not valid";
			continue;
		}
		$d = (float)$raw;
		if ($free || $d == 0) {
			continue;
		}
		$l = isset($limits[(int)$id]) ? $limits[(int)$id] : array('min' => 0, 'max' => 0, 'code' => '');
		if ($d < $l['min'] || $d > $l['max']) {
			$errors[] = ($l['code'] != '' ? $l['code'] : 'Item ' . (int)$id) . ": " . fnQdNum($d) . "% given, allowed " . fnQdNum($l['min']) . "% to " . fnQdNum($l['max']) . "%";
		}
	}
	return $errors;
}

function fnQdNum($v)
{
	return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
}
