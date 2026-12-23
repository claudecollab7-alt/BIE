<?php
// MD approvals app - API entry: app_api/index.php?r=<route>
// routes: ping, login, companies, dashboard, list, detail, action, device, logout
// 2026-12-11 new
// 2026-12-23 login: admin users only
require_once __DIR__ . '/lib/core.php';
require_once __DIR__ . '/lib/engine.php';
require_once __DIR__ . '/lib/queues.php';
require_once __DIR__ . '/lib/actions.php';

api_cors();
set_exception_handler(function ($e) {
	api_log($e, 'uncaught');
	api_fail('Something went wrong on the server. Please try again.', 500);
});

$r = api_param('r');

try {
	switch ($r) {
		case 'ping':
			api_out(array('source' => APP_SOURCE, 'time' => date('c')));

		case 'login':
			$u = api_param('username');
			$p = api_input();
			$p = isset($p['password']) ? (string)$p['password'] : '';
			if ($u == '' || $p == '') {
				api_fail('Enter the user name and password.');
			}
			$rows = api_rows("SELECT usr_id, usr_name, usr_type FROM tbl_user WHERE usr_status = 1 AND usr_logname = :u AND usr_logpwd LIKE BINARY :p ORDER BY usr_id",
				array(':u' => $u, ':p' => api_hash_password($p)));
			if (!$rows) {
				api_fail('Invalid user name or password.', 401);
			}
			$row = null;
			foreach ($rows as $u_row) {		// a user name can be there twice
				if (!$row && api_is_admin_type($u_row['usr_type'])) {
					$row = $u_row;
				}
			}
			if (!$row) {
				api_fail('This login cannot use the approvals app. Please use an admin login.', 403);
			}
			api_out(array('token' => api_make_token($row['usr_id'], $row['usr_name']), 'name' => $row['usr_name'], 'source' => APP_SOURCE, 'days' => APP_TOKEN_DAYS));

		case 'companies':
			api_auth();
			api_out(array('companies' => app_companies()));

		case 'dashboard':
			api_auth();
			$c = app_company(api_param('company'));
			$out = array();
			$total = 0;
			foreach (app_queues() as $key => $q) {
				$n = app_queue_count($key, $c);
				if (!empty($q['actions'])) {
					$total += $n;	// view-only lists (done on the web) are shown but not added to the pending total
				}
				$out[] = array('key' => $key, 'label' => $q['label'], 'module' => $q['module'], 'icon' => $q['icon'], 'count' => $n,
							   'can_act' => !empty($q['actions']));
			}
			$fy = api_finyear();
			api_out(array('company' => $c, 'finyear' => $fy['finyr_name'], 'total' => $total, 'queues' => $out));

		case 'list':
			api_auth();
			$c = app_company(api_param('company'));
			$key = api_param('queue');
			$q = app_queue($key);
			$rows = app_queue_list($key, $c, api_param('search'), (int)api_param('offset', '0'));
			api_out(array('queue' => array('key' => $key, 'label' => $q['label'], 'party_label' => $q['party_label'], 'can_act' => !empty($q['actions'])), 'rows' => $rows));

		case 'detail':
			api_auth();
			$c = app_company(api_param('company'));
			$key = api_param('queue');
			$q = app_queue($key);
			$id = (int)api_param('id');
			if (!app_queue_has($key, $c, $id)) {
				api_fail('This document is no longer waiting for approval.', 409);
			}
			$d = call_user_func($q['detail'], $id);
			$acts = array();
			foreach ($q['actions'] as $name => $a) {
				$acts[] = array('name' => $name, 'label' => $a['label'], 'remarks' => $a['remarks'], 'fields' => isset($a['fields']) ? $a['fields'] : array(),
								'confirm' => $a['confirm']);
			}
			$d['actions'] = $acts;
			$d['note'] = isset($q['note']) ? $q['note'] : '';
			api_out($d);

		case 'action':
			$me = api_auth();
			$c = app_company(api_param('company'));
			$key = api_param('queue');
			$q = app_queue($key);
			$id = (int)api_param('id');
			$name = api_param('action');
			if (!isset($q['actions'][$name])) {
				api_fail('This action is not available here.');
			}
			$a = $q['actions'][$name];
			$remarks = api_param('remarks');
			if ($a['remarks'] == 'required' && $remarks == '') {
				api_fail('Please enter the remarks.');
			}
			if (!app_queue_has($key, $c, $id)) {
				api_fail('Not waiting for approval - it may already be approved or rejected.', 409);
			}
			$msg = call_user_func($a['run'], $id, $remarks, api_input(), $me, $c, $a, $key);
			api_out(array('message' => $msg));

		case 'device':
			$me = api_auth();
			app_device_save($me, api_param('fcm_token'), api_param('platform', 'android'), api_param('remove') == '1');
			api_out(array('message' => 'saved'));

		default:
			api_fail('Unknown request.', 404);
	}
} catch (ApiRefused $e) {
	api_fail($e->getMessage(), 409);
} catch (Exception $e) {
	api_log($e, $r);
	api_fail('Something went wrong on the server. Please try again.', 500);
}
