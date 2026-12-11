-- 2026-12-11 MD approvals mobile app (app_api): phones registered for push notifications, and the
-- pending documents already notified (so each new one is notified once). Safe to run more than once.

CREATE TABLE IF NOT EXISTS `tbl_app_device` (
  `device_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `fcm_token` varchar(255) NOT NULL COMMENT 'Firebase messaging token of the phone',
  `platform` varchar(10) NOT NULL DEFAULT 'android',
  `login_src` varchar(5) NOT NULL DEFAULT '' COMMENT 'BIE or BZ - the app the MD signed in with',
  `login_uid` int(11) NOT NULL DEFAULT 0 COMMENT 'tbl_user of that app',
  `usr_name` varchar(100) NOT NULL DEFAULT '',
  `created_dtm` datetime DEFAULT NULL,
  `last_seen_dtm` datetime DEFAULT NULL,
  PRIMARY KEY (`device_id`),
  UNIQUE KEY `uq_app_device_token` (`fcm_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tbl_app_push_seen` (
  `queue_key` varchar(30) NOT NULL,
  `doc_id` int(11) NOT NULL,
  `seen_dtm` datetime NOT NULL,
  PRIMARY KEY (`queue_key`, `doc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
