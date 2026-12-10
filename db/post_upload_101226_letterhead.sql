-- 2026-12-10 Letterhead templates (Masters > Letterhead Templates) and letters (Masters > Letters), the same flow as
-- Benzear, with the BIE letterhead only. Run once in phpMyAdmin on the bie database; safe to run again.
-- Upload first: img/letterheads/lh_bie_new.jpg, and the 4 CKEditor plugin folders js/plugins/editors/ckeditor/plugins/
-- justify, font, colorbutton, panelbutton (alignment, font, size and colour buttons).
-- img/letterheads/ must be writable by the web server so a template can upload its own picture.
--
-- A template: a full A4 letterhead picture behind the page (optional), header and footer text made in CKEditor
-- (optional), and the margins that leave room for them. The picture, header and footer print on every page.
-- A letter: on a template, ref no. LTR/0001/<template code>/<fin year>, numbered per code and year.

CREATE TABLE IF NOT EXISTS mst_letterhead (
  lh_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lh_name VARCHAR(100) NOT NULL,
  lh_code VARCHAR(10) NOT NULL DEFAULT '' COMMENT 'short code in the letter ref no, e.g. BIE',
  lh_bg_image VARCHAR(150) NOT NULL DEFAULT '' COMMENT 'file in img/letterheads/, full A4 page',
  lh_header MEDIUMTEXT NULL COMMENT 'CKEditor html, printed inside the top margin',
  lh_footer MEDIUMTEXT NULL COMMENT 'CKEditor html, printed inside the bottom margin',
  lh_margin_top DECIMAL(5,1) NOT NULL DEFAULT 40.0 COMMENT 'mm',
  lh_margin_bottom DECIMAL(5,1) NOT NULL DEFAULT 25.0 COMMENT 'mm',
  lh_margin_left DECIMAL(5,1) NOT NULL DEFAULT 20.0 COMMENT 'mm',
  lh_margin_right DECIMAL(5,1) NOT NULL DEFAULT 20.0 COMMENT 'mm',
  lh_font_size DECIMAL(4,1) NOT NULL DEFAULT 11.0 COMMENT 'pt, body text',
  lh_status TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 active, 2 inactive',
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (lh_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS tbl_letter (
  letter_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lh_id INT UNSIGNED NOT NULL,
  letter_finyr VARCHAR(10) NOT NULL DEFAULT '',
  letter_code VARCHAR(10) NOT NULL DEFAULT '',
  letter_slno INT NOT NULL DEFAULT 0,
  letter_refno VARCHAR(60) NOT NULL DEFAULT '',
  show_refno TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = ref no. printed on the letter',
  letter_date DATE NULL,
  letter_to TEXT NULL,
  letter_subject VARCHAR(255) NOT NULL DEFAULT '',
  letter_content MEDIUMTEXT NULL,
  letter_status TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 active, 0 deleted',
  branch_id INT NOT NULL DEFAULT 0,
  created_by INT NOT NULL DEFAULT 0,
  created_dtm DATETIME NULL,
  modify_by INT NOT NULL DEFAULT 0,
  modify_dtm DATETIME NULL,
  PRIMARY KEY (letter_id),
  KEY idx_letter_lh (lh_id),
  KEY idx_letter_code_year (letter_code, letter_finyr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- created / modified by and time, as on the other tables (db/post_upload_111126_audit.sql)
DROP TRIGGER IF EXISTS audit_mst_letterhead_bi;
DROP TRIGGER IF EXISTS audit_mst_letterhead_bu;
DROP TRIGGER IF EXISTS audit_tbl_letter_bi;
DROP TRIGGER IF EXISTS audit_tbl_letter_bu;
CREATE TRIGGER audit_mst_letterhead_bi BEFORE INSERT ON mst_letterhead FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_letterhead_bu BEFORE UPDATE ON mst_letterhead FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_letter_bi BEFORE INSERT ON tbl_letter FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_letter_bu BEFORE UPDATE ON tbl_letter FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');

-- the BIE letterhead (from BIE Letterhead.dotx, as in Benzear): logo, address and footer are in the picture, so header
-- and footer are empty; the bottom margin keeps the letter clear of the footer line
INSERT INTO mst_letterhead (lh_name, lh_code, lh_bg_image, lh_header, lh_footer, lh_margin_top, lh_margin_bottom, lh_margin_left,
                            lh_margin_right, lh_font_size, lh_status, created_by)
SELECT 'Benzear Industrial Enterprises', 'BIE', 'lh_bie_new.jpg', '', '', 55.0, 60.0, 20.0, 20.0, 11.0, 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_letterhead WHERE lh_bg_image = 'lh_bie_new.jpg');

-- menu under Masters (admins see them; give other users in User Rights)
INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 2, 20, 'Letterhead Templates', 'mst_letterhead.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'mst_letterhead.php');
INSERT INTO mst_sub_menu (mm_id, sm_index, sm_name, sm_url, sm_show, sm_class)
SELECT 2, 21, 'Letters', 'letter_list.php', 1, '' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM mst_sub_menu WHERE sm_url = 'letter_list.php');

-- check
SELECT lh_id, lh_name, lh_code, lh_bg_image, lh_margin_top, lh_margin_bottom FROM mst_letterhead;
SELECT sm_id, mm_id, sm_name, sm_url FROM mst_sub_menu WHERE sm_url IN ('mst_letterhead.php', 'letter_list.php');
