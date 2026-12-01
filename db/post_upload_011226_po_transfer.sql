-- 2026-12-01 PO Transfer screen (po_transfer.php): move the not-yet-received qty of PO lines from one PO to another
-- existing PO of the same branch (any stage except rejected), price / discount can be set for the target line.
-- Every transfer is kept here with its number PT/0001/BIE/<branch>/<finyr>, notes and each line's before / after.
-- Run once in phpMyAdmin on the bie database; safe to run again.

CREATE TABLE IF NOT EXISTS tbl_po_transfer (
  pt_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pt_refno VARCHAR(30) NOT NULL,
  pt_slno INT UNSIGNED NOT NULL DEFAULT 0,
  pt_finyr VARCHAR(10) NOT NULL DEFAULT '',
  pt_date DATE NOT NULL,
  branch_id INT NOT NULL,
  from_po_id INT NOT NULL,
  to_po_id INT NOT NULL,
  from_supp_id INT NOT NULL DEFAULT 0,
  to_supp_id INT NOT NULL DEFAULT 0,
  from_value_before DECIMAL(12,2) NOT NULL DEFAULT 0,
  from_value_after DECIMAL(12,2) NOT NULL DEFAULT 0,
  to_value_before DECIMAL(12,2) NOT NULL DEFAULT 0,
  to_value_after DECIMAL(12,2) NOT NULL DEFAULT 0,
  pt_notes VARCHAR(500) NOT NULL DEFAULT '',
  pt_status TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (pt_id),
  KEY idx_pt_from (from_po_id),
  KEY idx_pt_to (to_po_id),
  KEY idx_pt_branch (branch_id, pt_finyr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS tbl_po_transfer_details (
  ptd_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pt_id INT UNSIGNED NOT NULL,
  item_id INT NOT NULL,
  po_unit VARCHAR(10) NOT NULL DEFAULT '',
  move_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
  from_details_id INT NOT NULL DEFAULT 0,
  from_qty_before DECIMAL(12,3) NOT NULL DEFAULT 0,
  from_qty_after DECIMAL(12,3) NOT NULL DEFAULT 0,
  to_details_id INT NOT NULL DEFAULT 0,
  to_qty_before DECIMAL(12,3) NOT NULL DEFAULT 0,
  to_qty_after DECIMAL(12,3) NOT NULL DEFAULT 0,
  old_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  old_discount DECIMAL(5,2) NOT NULL DEFAULT 0,
  new_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  new_discount DECIMAL(5,2) NOT NULL DEFAULT 0,
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (ptd_id),
  KEY idx_ptd_pt (pt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- created / modified by and time, as on the other tables (db/post_upload_111126_audit.sql)
DROP TRIGGER IF EXISTS audit_tbl_po_transfer_bi;
DROP TRIGGER IF EXISTS audit_tbl_po_transfer_bu;
DROP TRIGGER IF EXISTS audit_tbl_po_transfer_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_po_transfer_details_bu;
CREATE TRIGGER audit_tbl_po_transfer_bi BEFORE INSERT ON tbl_po_transfer FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_po_transfer_bu BEFORE UPDATE ON tbl_po_transfer FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_po_transfer_details_bi BEFORE INSERT ON tbl_po_transfer_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_po_transfer_details_bu BEFORE UPDATE ON tbl_po_transfer_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');

-- menu: Purchase > PO Transfer (admins see it; give other users in User Rights - only PO approvers can transfer)
INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 19, 3, 'PO Transfer', 'po_transfer.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'po_transfer.php');

-- Task Settings note: PO approvers use the transfer screen
UPDATE mst_task SET task_note = CONCAT(task_note, ' Approver also: PO Transfer screen (move qty / price between POs).')
WHERE task_code = 'PURCHASE_ORDER' AND task_note NOT LIKE '%PO Transfer%';

-- check
SHOW TABLES LIKE 'tbl_po_transfer%';
SELECT sm_id, mm_id, sm_name, sm_url FROM mst_sub_menu WHERE sm_url = 'po_transfer.php';
