-- 2026-12-17 PO Close (po_close.php list, po_close_add.php form, po_close_view.php approve) - same flow as Benzear's PO Close.
-- Closes an approved PO that still has qty to come (some received, or nothing received) when it is no longer needed.
-- Run once in phpMyAdmin on the bie database, after db/post_upload_091226_debit_note_po_transfer_approval.sql. Safe to run again.
--
-- Task Settings "PO Close" (PO_CLOSE):
--   V  pick the PO, enter the reason and send for approval; edit / delete a draft   - seeded with the Purchase and Stores users
--   A  approve: the PO is closed - it reads Completed with an orange "Closed" badge   - no users = admin only
--   R  revoke a close waiting for approval back to draft. An approved close is final (no reopen).
-- Nothing changes on the PO until the close is approved. On approval no new GRN can be made on the PO (a draft GRN
-- already entered can still be finished) and PO transfers from / to it waiting for approval go back to draft.
-- The PO qty and value are not changed; tbl_po_close_details keeps each line's ordered / received / open qty when closed.

CREATE TABLE IF NOT EXISTS tbl_po_close (
  pc_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pc_refno VARCHAR(30) NOT NULL DEFAULT '',
  pc_slno INT UNSIGNED NOT NULL DEFAULT 0,
  pc_finyr VARCHAR(10) NOT NULL DEFAULT '',
  pc_date DATE NOT NULL,
  branch_id INT NOT NULL DEFAULT 0,
  po_id INT NOT NULL,
  supp_id INT NOT NULL DEFAULT 0,
  pc_reason VARCHAR(500) NOT NULL DEFAULT '',
  po_value DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'PO value when sent / approved',
  open_value DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'value of the qty not received, incl. GST',
  pending_steps VARCHAR(1000) NOT NULL DEFAULT '' COMMENT 'steps still open on the PO when sent',
  pc_status TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 active, 0 deleted',
  verify_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = sent for approval',
  verify_by INT NOT NULL DEFAULT 0,
  verify_dtm DATETIME NULL,
  approve_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = approved, the PO is closed',
  approve_by INT NOT NULL DEFAULT 0,
  approve_dtm DATETIME NULL,
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (pc_id),
  KEY idx_pc_po (po_id, pc_status),
  KEY idx_pc_branch (branch_id, pc_finyr),
  KEY idx_pc_date (pc_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS tbl_po_close_details (
  pcd_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pc_id INT UNSIGNED NOT NULL,
  details_id INT NOT NULL DEFAULT 0 COMMENT 'tbl_purchase_order_details line',
  item_id INT NOT NULL,
  po_unit VARCHAR(10) NOT NULL DEFAULT '',
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  po_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
  received_qty DECIMAL(12,3) NOT NULL DEFAULT 0 COMMENT 'accepted on saved GRNs',
  closed_qty DECIMAL(12,3) NOT NULL DEFAULT 0 COMMENT 'left open - no longer to come',
  closed_value DECIMAL(12,2) NOT NULL DEFAULT 0,
  line_status VARCHAR(15) NOT NULL DEFAULT '' COMMENT 'Pending / Partial / Received when sent',
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (pcd_id),
  KEY idx_pcd_pc (pc_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- the PO: 1 = closed by an approved PO Close (reads Completed with a Closed badge), and which close
ALTER TABLE tbl_purchase_order
  ADD COLUMN IF NOT EXISTS po_closed_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = closed by PO Close',
  ADD COLUMN IF NOT EXISTS po_close_id INT NOT NULL DEFAULT 0 COMMENT 'tbl_po_close.pc_id';

-- created / modified by and time, as on the other tables (db/post_upload_111126_audit.sql)
DROP TRIGGER IF EXISTS audit_tbl_po_close_bi;
DROP TRIGGER IF EXISTS audit_tbl_po_close_bu;
DROP TRIGGER IF EXISTS audit_tbl_po_close_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_po_close_details_bu;
CREATE TRIGGER audit_tbl_po_close_bi BEFORE INSERT ON tbl_po_close FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_po_close_bu BEFORE UPDATE ON tbl_po_close FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_po_close_details_bi BEFORE INSERT ON tbl_po_close_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_po_close_details_bu BEFORE UPDATE ON tbl_po_close_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');

-- Task Settings: PO Close
INSERT INTO mst_task (task_code, task_name, task_module, task_roles, task_note, task_status)
SELECT 'PO_CLOSE', 'PO Close', 'Purchase', 'VAR',
       'Verifier: close an approved PO that is no longer needed (reason, sent for approval), edit / delete a draft. Approver: approve - the PO is closed and reads Completed (Closed). Revoker: revoke a close waiting for approval back to draft.', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM mst_task WHERE task_code = 'PO_CLOSE');

-- send for approval: the Purchase and Stores users - only while the task has no users yet
INSERT INTO tbl_task_assign (task_id, task_role, usr_id, branch_id)
SELECT t.task_id, 'V', u.usr_id, 0 FROM mst_task t JOIN tbl_user u ON u.usr_logname IN ('purchase', 'stores') AND u.usr_status = 1
WHERE t.task_code = 'PO_CLOSE' AND NOT EXISTS (SELECT 1 FROM tbl_task_assign a WHERE a.task_id = t.task_id);

-- menu: Purchase > PO Close, next to PO Transfer (admins see every menu)
INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 19, 4, 'PO Close', 'po_close.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'po_close.php');

-- the PO Close menu for the users given the task
INSERT INTO tbl_user_rights (usr_id, mm_id, sm_id)
SELECT DISTINCT a.usr_id, m.mm_id, m.sm_id FROM tbl_task_assign a JOIN mst_task t ON t.task_id = a.task_id AND t.task_code = 'PO_CLOSE'
JOIN mst_sub_menu m ON m.sm_url = 'po_close.php'
WHERE NOT EXISTS (SELECT 1 FROM tbl_user_rights x WHERE x.usr_id = a.usr_id AND x.sm_id = m.sm_id);

-- check
SHOW TABLES LIKE 'tbl_po_close%';
SHOW COLUMNS FROM tbl_purchase_order LIKE 'po_close%';
SELECT t.task_code, a.task_role, u.usr_name FROM mst_task t LEFT JOIN tbl_task_assign a ON a.task_id = t.task_id
LEFT JOIN tbl_user u ON u.usr_id = a.usr_id WHERE t.task_code = 'PO_CLOSE';
SELECT sm_id, mm_id, sm_name, sm_url FROM mst_sub_menu WHERE sm_url = 'po_close.php';
