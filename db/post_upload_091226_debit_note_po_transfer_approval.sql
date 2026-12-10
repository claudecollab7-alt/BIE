-- 2026-12-09 (1) GRN Payment Debit Note and (2) approval flow for PO Transfer - the same flows as Benzear.
-- Run once in phpMyAdmin on the bie database, after db/post_upload_011226_po_transfer.sql. Safe to run again.
--
-- (1) GRN Payment Debit Note (grn_pay_receipt.php): closes the whole remaining balance of a Pending / Partial GRN bill
--     that will not be paid in full. Task Settings "GRN Payment Debit Note" (GRN_DN):
--       V  enter it and send for approval   - seeded with the Accounts and Purchase users
--       A  approve: the GRN is closed as Completed with a "Debit Note" badge   - no users = admin only
--       R  revoke with a reason: approved -> waiting for approval (the GRN reopens) -> draft (corrected and sent
--          again, or deleted)   - no users = admin only
--     While it waits or is approved no payment can be added and the bill amount cannot change. Not a payment.
-- (2) PO Transfer (po_transfer.php): saving sends the transfer for approval - nothing changes on the POs until it is
--     approved, then it is checked again and applied. Task Settings "PO Transfer" (PO_TRANSFER):
--       V  save / send for approval, edit or delete a draft   - seeded with the Purchase and Stores users
--       A  approve - applies it to both POs   - no users = admin only
--       R  revoke: waiting for approval -> draft. An approved transfer is not revoked - make a transfer back.
--     Qty asked for by a transfer waiting for approval is held - another transfer cannot ask for it too.

-- ---------- (1) GRN Payment Debit Note ----------
CREATE TABLE IF NOT EXISTS tbl_grn_debit_note (
  gdn_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  gdn_refno VARCHAR(30) NOT NULL DEFAULT '',
  gdn_slno INT UNSIGNED NOT NULL DEFAULT 0,
  gdn_finyr VARCHAR(10) NOT NULL DEFAULT '',
  gdn_date DATE NOT NULL,
  grn_id INT NOT NULL,
  supp_id INT NOT NULL DEFAULT 0,
  branch_id INT NOT NULL DEFAULT 0,
  bill_amount DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'GRN bill amount when sent',
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'paid on the GRN when sent',
  gdn_amount DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'balance written off',
  gdn_remarks VARCHAR(500) NOT NULL DEFAULT '',
  prev_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'grn_pay_finished_status when sent: 1 Pending, 2 Partial',
  gdn_status TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 active, 0 deleted',
  gdn_verify_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = sent for approval',
  gdn_verify_by INT NOT NULL DEFAULT 0,
  gdn_verify_dtm DATETIME NULL,
  gdn_approve_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = approved, the GRN is closed',
  gdn_approve_by INT NOT NULL DEFAULT 0,
  gdn_approve_dtm DATETIME NULL,
  cancel_by INT NOT NULL DEFAULT 0,
  cancel_dtm DATETIME NULL,
  cancel_remarks VARCHAR(250) NOT NULL DEFAULT '',
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (gdn_id),
  KEY idx_gdn_grn (grn_id, gdn_status),
  KEY idx_gdn_date (gdn_date),
  KEY idx_gdn_branch (branch_id, gdn_finyr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- amount written off on the GRN by its approved debit note (0 = none): paid + grn_dn_amount = bill means Completed
ALTER TABLE tbl_grn ADD COLUMN IF NOT EXISTS grn_dn_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER grn_bal_value;

DROP TRIGGER IF EXISTS audit_tbl_grn_debit_note_bi;
DROP TRIGGER IF EXISTS audit_tbl_grn_debit_note_bu;
CREATE TRIGGER audit_tbl_grn_debit_note_bi BEFORE INSERT ON tbl_grn_debit_note FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_grn_debit_note_bu BEFORE UPDATE ON tbl_grn_debit_note FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');

INSERT INTO mst_task (task_code, task_name, task_module, task_roles, task_note, task_status)
SELECT 'GRN_DN', 'GRN Payment Debit Note', 'Accounts', 'VAR',
       'Verifier: enter a debit note for the balance of a GRN bill and send it for approval (GRN payment screen). Approver: approve - the GRN closes as Completed. Revoker: revoke - approved -> waiting -> draft.', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM mst_task WHERE task_code = 'GRN_DN');

-- send for approval: the Accounts and Purchase users - only while the task has no users yet
INSERT INTO tbl_task_assign (task_id, task_role, usr_id, branch_id)
SELECT t.task_id, 'V', u.usr_id, 0 FROM mst_task t JOIN tbl_user u ON u.usr_logname IN ('accounts', 'purchase') AND u.usr_status = 1
WHERE t.task_code = 'GRN_DN' AND NOT EXISTS (SELECT 1 FROM tbl_task_assign a WHERE a.task_id = t.task_id);

-- menu: Report > Debit Note Report (admins see it; give other users in User Rights)
INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 22, 13, 'GRN Debit Note Report', 'rpt_grn_debit_note.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'rpt_grn_debit_note.php');

-- ---------- (2) PO Transfer approval ----------
ALTER TABLE tbl_po_transfer
  ADD COLUMN IF NOT EXISTS verify_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = sent for approval' AFTER pt_status,
  ADD COLUMN IF NOT EXISTS verify_by INT NOT NULL DEFAULT 0 AFTER verify_status,
  ADD COLUMN IF NOT EXISTS verify_dtm DATETIME NULL AFTER verify_by,
  ADD COLUMN IF NOT EXISTS approve_status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = approved and applied to the POs' AFTER verify_dtm,
  ADD COLUMN IF NOT EXISTS approve_by INT NOT NULL DEFAULT 0 AFTER approve_status,
  ADD COLUMN IF NOT EXISTS approve_dtm DATETIME NULL AFTER approve_by;

-- the request: qty, price and discount asked for, kept until approval fills the before / after
ALTER TABLE tbl_po_transfer_details
  ADD COLUMN IF NOT EXISTS req_price DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER move_qty,
  ADD COLUMN IF NOT EXISTS req_discount DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER req_price;

-- transfers made before this were applied straight away by a PO approver: approved by who made them.
-- A transfer waiting for approval has no values after yet, so it is not touched when this is run again.
UPDATE tbl_po_transfer SET verify_status = 1, verify_by = created_by, verify_dtm = created_dtm,
       approve_status = 1, approve_by = created_by, approve_dtm = created_dtm
WHERE approve_status = 0 AND verify_status = 0 AND pt_status = 1 AND (from_value_before > 0 OR to_value_before > 0);
UPDATE tbl_po_transfer_details SET req_price = new_price, req_discount = new_discount WHERE req_price = 0 AND new_price > 0;

INSERT INTO mst_task (task_code, task_name, task_module, task_roles, task_note, task_status)
SELECT 'PO_TRANSFER', 'PO Transfer', 'Purchase', 'VAR',
       'Verifier: save a PO transfer (sent for approval), edit / delete a draft. Approver: approve - applied to both POs. Revoker: revoke a transfer waiting for approval back to draft.', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM mst_task WHERE task_code = 'PO_TRANSFER');

INSERT INTO tbl_task_assign (task_id, task_role, usr_id, branch_id)
SELECT t.task_id, 'V', u.usr_id, 0 FROM mst_task t JOIN tbl_user u ON u.usr_logname IN ('purchase', 'stores') AND u.usr_status = 1
WHERE t.task_code = 'PO_TRANSFER' AND NOT EXISTS (SELECT 1 FROM tbl_task_assign a WHERE a.task_id = t.task_id);

-- the PO Transfer menu for those users (admins see every menu)
INSERT INTO tbl_user_rights (usr_id, mm_id, sm_id)
SELECT DISTINCT a.usr_id, m.mm_id, m.sm_id FROM tbl_task_assign a JOIN mst_task t ON t.task_id = a.task_id AND t.task_code = 'PO_TRANSFER'
JOIN mst_sub_menu m ON m.sm_url = 'po_transfer.php'
WHERE NOT EXISTS (SELECT 1 FROM tbl_user_rights x WHERE x.usr_id = a.usr_id AND x.sm_id = m.sm_id);

-- the old note on Purchase Order said approvers use PO Transfer - now it has its own task
UPDATE mst_task SET task_note = REPLACE(task_note, ' Approver also: PO Transfer screen (move qty / price between POs).', '')
WHERE task_code = 'PURCHASE_ORDER';

-- check
SELECT t.task_code, a.task_role, u.usr_name FROM mst_task t LEFT JOIN tbl_task_assign a ON a.task_id = t.task_id
LEFT JOIN tbl_user u ON u.usr_id = a.usr_id WHERE t.task_code IN ('GRN_DN', 'PO_TRANSFER');
SHOW COLUMNS FROM tbl_grn LIKE 'grn_dn_amount';
