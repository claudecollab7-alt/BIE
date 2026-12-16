<?php
// MD approvals app - pending queue engine (same file in BIE and Benzear app_api/lib/engine.php)
// A queue (lib/queues.php) gives its tables, the waiting rule and the columns for the list; the count,
// the list and the "still waiting?" check all use the same rule, so the dashboard number and the list match.
// 2026-12-11 new

class ApiRefused extends Exception {}

function app_queue($key)
{
	$all = app_queues();
	if (!isset($all[$key])) {
		api_fail('Unknown module.', 404);
	}
	return $all[$key];
}

// waiting rule + company + current financial year, as sql with its params
function app_queue_where($key, $company)
{
	$q = app_queue($key);
	$w = '(' . $q['where'] . ')';
	$p = array();
	if (!empty($q['company']) && $company['company_id'] !== null) {
		$w .= ' AND ' . $q['company'] . ' = :company';
		$p[':company'] = (int)$company['company_id'];
	}
	if (!empty($q['fy'])) {
		$fy = api_finyear();
		$w .= ' AND ' . $q['fy'] . ' = :finyr';
		$p[':finyr'] = $fy['finyr'];
	}
	return array($w, $p);
}

function app_queue_count($key, $company)
{
	$q = app_queue($key);
	list($w, $p) = app_queue_where($key, $company);
	try {
		return (int)api_value("SELECT COUNT(*) FROM " . $q['from'] . " WHERE " . $w, $p);
	} catch (Exception $e) {
		api_log($e, 'count ' . $key);	// a table not there yet (its db script not run)
		return 0;
	}
}

function app_queue_list($key, $company, $search = '', $offset = 0)
{
	$q = app_queue($key);
	list($w, $p) = app_queue_where($key, $company);
	if ($search != '') {
		$w .= ' AND (' . $q['ref'] . ' LIKE :s1 OR ' . $q['party'] . ' LIKE :s2)';
		$p[':s1'] = '%' . $search . '%';
		$p[':s2'] = '%' . $search . '%';
	}
	$sql = "SELECT " . $q['id'] . " AS id, " . $q['ref'] . " AS ref, " . ($q['date'] ? $q['date'] : "NULL") . " AS doc_date, "
		. $q['party'] . " AS party, " . ($q['value'] ? $q['value'] : "NULL") . " AS value, "
		. (!empty($q['branch']) ? $q['branch'] : "''") . " AS branch"
		. " FROM " . $q['from'] . " WHERE " . $w
		. " ORDER BY " . ($q['date'] ? $q['date'] . " DESC, " : "") . $q['id'] . " DESC LIMIT " . max(0, (int)$offset) . ", 50";
	$out = array();
	foreach (api_rows($sql, $p) as $r) {
		$out[] = array('id' => (int)$r['id'], 'ref' => api_txt($r['ref']), 'date' => api_date($r['doc_date']), 'party' => api_txt($r['party']),
					   'value' => $r['value'] === null ? null : api_num($r['value']), 'branch' => api_txt($r['branch']));
	}
	return $out;
}

// is this document still in the queue (for this company and year)
function app_queue_has($key, $company, $id)
{
	$q = app_queue($key);
	list($w, $p) = app_queue_where($key, $company);
	$p[':id'] = (int)$id;
	return (int)api_value("SELECT COUNT(*) FROM " . $q['from'] . " WHERE " . $w . " AND " . $q['id'] . " = :id", $p) > 0;
}

// ---------- detail helpers ----------

function app_kv($label, $value)
{
	return array('label' => $label, 'value' => api_txt($value));
}

function app_money($v)
{
	return 'Rs. ' . number_format((float)$v, 2);
}

function app_qty($v)
{
	return rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.');
}

// one detail line: title, sub text, qty + unit, rate, amount
function app_line($title, $sub, $qty, $unit, $rate, $amount)
{
	return array('title' => api_txt($title), 'sub' => api_txt($sub), 'qty' => $qty === null ? '' : app_qty($qty), 'unit' => (string)$unit,
				 'rate' => $rate === null ? null : api_num($rate), 'amount' => $amount === null ? null : api_num($amount));
}

function app_user_name($uid)
{
	if (!$uid) {
		return '';
	}
	return (string)api_value("SELECT usr_name FROM tbl_user WHERE usr_id = :u", array(':u' => (int)$uid));
}

// ---------- devices for push ----------

function app_device_save($me, $fcm, $platform, $remove)
{
	if ($fcm == '') {
		api_fail('No device token.');
	}
	if ($remove) {
		api_db()->prepare("DELETE FROM tbl_app_device WHERE fcm_token = :t")->execute(array(':t' => $fcm));
		return;
	}
	api_db()->prepare("INSERT INTO tbl_app_device (fcm_token, platform, login_src, login_uid, usr_name, created_dtm, last_seen_dtm)
					   VALUES (:t, :pf, :src, :uid, :name, NOW(), NOW())
					   ON DUPLICATE KEY UPDATE platform = VALUES(platform), login_src = VALUES(login_src), login_uid = VALUES(login_uid),
					   usr_name = VALUES(usr_name), last_seen_dtm = NOW()")
		->execute(array(':t' => $fcm, ':pf' => substr($platform, 0, 10), ':src' => $me['src'], ':uid' => $me['login_uid'], ':name' => $me['name']));
}

// other charges (packing, courier ...) of a quotation / sales order: lines + their taxable value and tax
function app_charges($sql, $id, $prefix)
{
	$out = array('lines' => array(), 'taxable' => 0.0, 'tax' => 0.0);
	foreach (api_rows($sql, array(':id' => $id)) as $c) {
		$total = (float)$c[$prefix . 'total'];
		if ($total <= 0) {
			continue;
		}
		// some rows keep the taxable amount only in the total (taxable_val 0), so it is worked out from total - tax
		$taxable = (float)$c[$prefix . 'taxable_val'] > 0 ? (float)$c[$prefix . 'taxable_val'] : $total - (float)$c[$prefix . 'value'];
		$name = (string)api_value("SELECT quo_pack_decp FROM mst_quo_details WHERE quo_id = :d", array(':d' => (int)$c[$prefix . 'decp']));
		if ($name === '') {
			$name = 'Other Charges';
		}
		if ((int)$c[$prefix . 'percent'] == 1) {
			$name .= ' (' . app_qty($c[$prefix . 'text']) . '%)';
		}
		$out['lines'][] = app_kv($name, app_money($taxable));
		$out['taxable'] += $taxable;
		$out['tax'] += max(0, $total - $taxable);	// tax as saved on the charge
	}
	return $out;
}

// totals block: taxable, charges, CGST/SGST or IGST (one GST line when $same_state is null), round off, document value
function app_tax_totals($items_taxable, $items_tax, $charges, $same_state, $value_label, $value)
{
	$t = array(app_kv('Taxable Value', app_money($items_taxable)));
	foreach ($charges['lines'] as $c) {
		$t[] = $c;
	}
	$tax = round($items_tax + $charges['tax'], 2);
	if ($same_state === null) {
		$t[] = app_kv('GST', app_money($tax));
	} elseif ($same_state) {
		$t[] = app_kv('CGST', app_money($tax / 2));
		$t[] = app_kv('SGST', app_money($tax / 2));
	} else {
		$t[] = app_kv('IGST', app_money($tax));
	}
	$round = round((float)$value - ($items_taxable + $charges['taxable'] + $tax), 2);
	if (abs($round) >= 0.01 && abs($round) < 1) {
		$t[] = app_kv('Round Off', ($round > 0 ? '+' : '-') . ' ' . app_money(abs($round)));
	}
	$t[] = app_kv($value_label, app_money($value));
	return $t;
}
