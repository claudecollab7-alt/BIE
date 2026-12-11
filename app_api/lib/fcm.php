<?php
// MD approvals app - Firebase Cloud Messaging (HTTP v1) sender (same file in BIE and Benzear)
// The service account key (APP_FCM_KEY_FILE) signs a short-lived Google access token; no SDK needed.
// 2026-12-11 new

function fcm_access_token()
{
	static $tok = null;
	if ($tok !== null) {
		return $tok;
	}
	if (!APP_FCM_PROJECT_ID || !is_file(APP_FCM_KEY_FILE)) {
		throw new Exception('Push is not set up: APP_FCM_PROJECT_ID / APP_FCM_KEY_FILE in app_config.php');
	}
	$key = json_decode(file_get_contents(APP_FCM_KEY_FILE), true);
	$now = time();
	$head = api_b64e(json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
	$claim = api_b64e(json_encode(array('iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
		'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600)));
	$sig = '';
	if (!openssl_sign($head . '.' . $claim, $sig, $key['private_key'], 'sha256WithRSAEncryption')) {
		throw new Exception('Could not sign the Firebase token - check the service account key file.');
	}
	$res = fcm_http('https://oauth2.googleapis.com/token', array('Content-Type: application/x-www-form-urlencoded'),
		http_build_query(array('grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $head . '.' . $claim . '.' . api_b64e($sig))));
	if ($res['code'] != 200 || empty($res['json']['access_token'])) {
		throw new Exception('Firebase sign-in failed: ' . $res['body']);
	}
	$tok = $res['json']['access_token'];
	return $tok;
}

function fcm_http($url, $headers, $body)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
		CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20));
	$body = curl_exec($ch);
	$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	if ($body === false) {
		$body = curl_error($ch);
	}
	curl_close($ch);
	return array('code' => $code, 'body' => $body, 'json' => json_decode($body, true));
}

// one message to one phone; false when the phone's token is no longer valid (app removed / signed out)
function fcm_send($fcm_token, $title, $body, $data)
{
	$msg = array('message' => array(
		'token' => $fcm_token,
		'notification' => array('title' => $title, 'body' => $body),
		'data' => array_map('strval', $data),
		'android' => array('priority' => 'high', 'notification' => array('channel_id' => 'approvals', 'sound' => 'default')),
	));
	$res = fcm_http('https://fcm.googleapis.com/v1/projects/' . APP_FCM_PROJECT_ID . '/messages:send',
		array('Authorization: Bearer ' . fcm_access_token(), 'Content-Type: application/json'), json_encode($msg));
	if ($res['code'] == 404 || ($res['code'] == 400 && strpos($res['body'], 'registration token') !== false)) {
		return false;
	}
	if ($res['code'] != 200) {
		api_log('FCM ' . $res['code'] . ' ' . $res['body'], 'push');
	}
	return true;
}
