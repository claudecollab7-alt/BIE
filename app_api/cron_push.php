<?php
// MD approvals app - push job: run every 5 minutes by Windows Task Scheduler (cron_push.bat).
// Finds documents that newly came into an approval queue and notifies every registered phone, one
// message per company and module ("3 new Sales Orders waiting for approval").
// The first run only notes what is already waiting, so the MD is not flooded with old items.
// 2026-12-11 new
if (php_sapi_name() != 'cli') {
	http_response_code(403);
	exit;
}
require_once __DIR__ . '/lib/core.php';
require_once __DIR__ . '/lib/engine.php';
require_once __DIR__ . '/lib/queues.php';
require_once __DIR__ . '/lib/fcm.php';

$db = api_db();
$devices = api_rows("SELECT device_id, fcm_token FROM tbl_app_device");
$now = date('Y-m-d H:i:s');
$sent = 0;

foreach (app_companies() as $c) {
	foreach (app_queues() as $key => $q) {
		if (empty($q['actions'])) {
			continue;	// view-only lists (done on the web) are not notified
		}
		$seen_key = substr($key . ($c['company_id'] !== null ? '_' . $c['company_id'] : ''), 0, 30);
		list($w, $p) = app_queue_where($key, $c);
		try {
			$ids = array_map('intval', api_rows_col("SELECT " . $q['id'] . " AS id FROM " . $q['from'] . " WHERE " . $w, $p));
		} catch (Exception $e) {
			api_log($e, 'push ' . $key);
			continue;
		}
		$known = array_map('intval', api_rows_col("SELECT doc_id AS id FROM tbl_app_push_seen WHERE queue_key = :k", array(':k' => $seen_key)));
		$first_run = !api_value("SELECT COUNT(*) FROM tbl_app_push_seen WHERE queue_key = '_init_' AND doc_id = 0");
		$new = array_values(array_diff($ids, $known));
		$gone = array_values(array_diff($known, $ids));

		$ins = $db->prepare("INSERT IGNORE INTO tbl_app_push_seen (queue_key, doc_id, seen_dtm) VALUES (:k, :d, :t)");
		foreach ($new as $d) {
			$ins->execute(array(':k' => $seen_key, ':d' => $d, ':t' => $now));
		}
		// left the queue (approved / rejected): forget it, so it is notified again if it is sent back for approval
		if ($gone) {
			$db->prepare("DELETE FROM tbl_app_push_seen WHERE queue_key = :k AND doc_id IN (" . implode(',', array_map('intval', $gone)) . ")")->execute(array(':k' => $seen_key));
		}

		if ($new && !$first_run && $devices) {
			$n = count($new);
			$title = $c['short'] . ' - ' . $q['label'];
			$body = $n == 1 ? '1 new ' . $q['label'] . ' waiting for approval' : $n . ' new ' . $q['label'] . ' waiting for approval';
			foreach ($devices as $dev) {
				try {
					if (!fcm_send($dev['fcm_token'], $title, $body, array('source' => APP_SOURCE, 'company' => $c['key'], 'queue' => $key))) {
						$db->prepare("DELETE FROM tbl_app_device WHERE device_id = :d")->execute(array(':d' => $dev['device_id']));
					}
					$sent++;
				} catch (Exception $e) {
					api_log($e, 'push send');
					echo $e->getMessage() . "\n";
					exit(1);
				}
			}
		}
	}
}
$db->exec("INSERT IGNORE INTO tbl_app_push_seen (queue_key, doc_id, seen_dtm) VALUES ('_init_', 0, NOW())");
echo date('Y-m-d H:i:s') . " push job done, $sent message(s) sent\n";
