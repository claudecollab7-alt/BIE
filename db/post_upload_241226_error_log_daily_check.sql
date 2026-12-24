-- 2026-12-24 menu: Settings > Error Log (error_log_view.php) and Settings > Daily Check (daily_check.php). Admins see every menu;
-- both pages open for an admin only, so no user rights are given. Safe to run again.
INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 1, 6, 'Daily Check', 'daily_check.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'daily_check.php');

INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 1, 7, 'Error Log', 'error_log_view.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'error_log_view.php');

-- check
SELECT sm_id, mm_id, sm_name, sm_url FROM mst_sub_menu WHERE sm_url IN ('daily_check.php', 'error_log_view.php');
