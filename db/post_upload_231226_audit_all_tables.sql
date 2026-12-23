-- 2026-12-23 created by / created dtm / modified by / modified dtm on the tables left out of db/post_upload_111126_audit.sql:
-- the item lines of every document, item stock, stock flow, price history, user rights and the small masters.
-- Same columns (created_by, created_dtm, modify_by, modify_dtm) and the same two triggers per table, so no form changes.
-- Old item lines take created by / on from their document; other old rows stay empty where nothing was kept.
-- A document's lines are written again each time it is edited, so on lines "created" is the last save of the document.
-- Old backup copies are not included (tbl_..._16062023, _22092023, _bkp_051026, tbl_item_details_old, mst_supplier_new_02).
-- Run once in phpMyAdmin on the bie database, after the scripts up to 17-12-26; safe to run again.

DROP TRIGGER IF EXISTS audit_tbl_quotation_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_quotation_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_quo_pack_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_quo_pack_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_sales_order_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_sales_order_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_sales_order_pack_dts_bi;
DROP TRIGGER IF EXISTS audit_tbl_sales_order_pack_dts_bu;
DROP TRIGGER IF EXISTS audit_tbl_proforma_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_proforma_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_proforma_pack_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_proforma_pack_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_store_indent_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_store_indent_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_po_prepare_dets_bi;
DROP TRIGGER IF EXISTS audit_tbl_po_prepare_dets_bu;
DROP TRIGGER IF EXISTS audit_tbl_purchase_order_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_purchase_order_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_purchase_order_others_bi;
DROP TRIGGER IF EXISTS audit_tbl_purchase_order_others_bu;
DROP TRIGGER IF EXISTS audit_tbl_po_print_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_po_print_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_grn_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_grn_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_purchase_return_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_purchase_return_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_dc_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_dc_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_package_box_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_package_box_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_invoice_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_invoice_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_invoice_pack_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_invoice_pack_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_invoice_credit_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_invoice_credit_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_invoice_denomination_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_invoice_denomination_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_receipt_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_receipt_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_sales_repair_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_sales_repair_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_sc_complaint_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_sc_complaint_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_item_group_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_item_group_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_item_stock_bi;
DROP TRIGGER IF EXISTS audit_tbl_item_stock_bu;
DROP TRIGGER IF EXISTS audit_tbl_stock_flow_bi;
DROP TRIGGER IF EXISTS audit_tbl_stock_flow_bu;
DROP TRIGGER IF EXISTS audit_tbl_itemprice_history_bi;
DROP TRIGGER IF EXISTS audit_tbl_itemprice_history_bu;
DROP TRIGGER IF EXISTS audit_tbl_multiuom_itemprice_history_bi;
DROP TRIGGER IF EXISTS audit_tbl_multiuom_itemprice_history_bu;
DROP TRIGGER IF EXISTS audit_tbl_attendance_import_new_bi;
DROP TRIGGER IF EXISTS audit_tbl_attendance_import_new_bu;
DROP TRIGGER IF EXISTS audit_tbl_cash_details_bi;
DROP TRIGGER IF EXISTS audit_tbl_cash_details_bu;
DROP TRIGGER IF EXISTS audit_tbl_user_rights_bi;
DROP TRIGGER IF EXISTS audit_tbl_user_rights_bu;
DROP TRIGGER IF EXISTS audit_tbl_task_user_bi;
DROP TRIGGER IF EXISTS audit_tbl_task_user_bu;
DROP TRIGGER IF EXISTS audit_tbl_revoke_log_bi;
DROP TRIGGER IF EXISTS audit_tbl_revoke_log_bu;
DROP TRIGGER IF EXISTS audit_tbl_app_device_bi;
DROP TRIGGER IF EXISTS audit_tbl_app_device_bu;
DROP TRIGGER IF EXISTS audit_tbl_app_push_seen_bi;
DROP TRIGGER IF EXISTS audit_tbl_app_push_seen_bu;
DROP TRIGGER IF EXISTS audit_item_type_bi;
DROP TRIGGER IF EXISTS audit_item_type_bu;
DROP TRIGGER IF EXISTS audit_mst_accounts_group_bi;
DROP TRIGGER IF EXISTS audit_mst_accounts_group_bu;
DROP TRIGGER IF EXISTS audit_mst_application_bi;
DROP TRIGGER IF EXISTS audit_mst_application_bu;
DROP TRIGGER IF EXISTS audit_mst_atten_month_bi;
DROP TRIGGER IF EXISTS audit_mst_atten_month_bu;
DROP TRIGGER IF EXISTS audit_mst_cash_details_bi;
DROP TRIGGER IF EXISTS audit_mst_cash_details_bu;
DROP TRIGGER IF EXISTS audit_mst_company_asset_bi;
DROP TRIGGER IF EXISTS audit_mst_company_asset_bu;
DROP TRIGGER IF EXISTS audit_mst_country_bi;
DROP TRIGGER IF EXISTS audit_mst_country_bu;
DROP TRIGGER IF EXISTS audit_mst_finyear_bi;
DROP TRIGGER IF EXISTS audit_mst_finyear_bu;
DROP TRIGGER IF EXISTS audit_mst_main_menu_bi;
DROP TRIGGER IF EXISTS audit_mst_main_menu_bu;
DROP TRIGGER IF EXISTS audit_mst_pay_method_bi;
DROP TRIGGER IF EXISTS audit_mst_pay_method_bu;
DROP TRIGGER IF EXISTS audit_mst_po_print_bi;
DROP TRIGGER IF EXISTS audit_mst_po_print_bu;
DROP TRIGGER IF EXISTS audit_mst_po_settings_bi;
DROP TRIGGER IF EXISTS audit_mst_po_settings_bu;
DROP TRIGGER IF EXISTS audit_mst_quo_details_bi;
DROP TRIGGER IF EXISTS audit_mst_quo_details_bu;
DROP TRIGGER IF EXISTS audit_mst_sub_menu_bi;
DROP TRIGGER IF EXISTS audit_mst_sub_menu_bu;
DROP TRIGGER IF EXISTS audit_mst_terms_condition_bi;
DROP TRIGGER IF EXISTS audit_mst_terms_condition_bu;

-- ---------- columns
ALTER TABLE tbl_quotation_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_quo_pack_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_sales_order_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_sales_order_pack_dts ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_proforma_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_proforma_pack_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_store_indent_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_po_prepare_dets ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_purchase_order_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_purchase_order_others ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_po_print_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_grn_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_purchase_return_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_dc_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_package_box_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_invoice_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_invoice_pack_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_invoice_credit_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_invoice_denomination_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_receipt_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_sales_repair_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_sc_complaint_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_item_group_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_item_stock ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_stock_flow ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_itemprice_history ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_multiuom_itemprice_history ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_attendance_import_new ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_cash_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_user_rights ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_task_user ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_revoke_log ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_app_device ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE tbl_app_push_seen ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE item_type ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_accounts_group ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_application ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_atten_month ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_cash_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_company_asset ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_country ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_finyear ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_main_menu ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_pay_method ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_po_print ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_po_settings ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_quo_details ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_sub_menu ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;
ALTER TABLE mst_terms_condition ADD COLUMN IF NOT EXISTS created_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS created_dtm DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS modify_by INT(11) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS modify_dtm DATETIME NULL DEFAULT NULL;

-- ---------- old rows
UPDATE tbl_quotation_details d JOIN tbl_quotation h ON h.quo_id = d.quo_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_quo_pack_details d JOIN tbl_quotation h ON h.quo_id = d.quo_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_sales_order_details d JOIN tbl_sales_order h ON h.so_id = d.so_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_sales_order_pack_dts d JOIN tbl_sales_order h ON h.so_id = d.so_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_proforma_details d JOIN tbl_proforma h ON h.pro_id = d.pro_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_proforma_pack_details d JOIN tbl_proforma h ON h.pro_id = d.pro_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_store_indent_details d JOIN tbl_store_indent h ON h.si_id = d.si_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_po_prepare_dets d JOIN tbl_po_prepare h ON h.po_prepare_id = d.po_prepare_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_purchase_order_details d JOIN tbl_purchase_order h ON h.po_id = d.po_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_purchase_order_others d JOIN tbl_purchase_order h ON h.po_id = d.po_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_po_print_details d JOIN tbl_purchase_order h ON h.po_id = d.po_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_grn_details d JOIN tbl_grn h ON h.grn_id = d.grn_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_purchase_return_details d JOIN tbl_purchase_return h ON h.rtn_id = d.rtn_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_dc_details d JOIN tbl_dc h ON h.dc_id = d.dc_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_package_box_details d JOIN tbl_dc h ON h.dc_id = d.dc_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_invoice_details d JOIN tbl_invoice h ON h.inv_id = d.inv_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_invoice_pack_details d JOIN tbl_invoice h ON h.inv_id = d.inv_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_invoice_credit_details d JOIN tbl_invoice h ON h.inv_id = d.inv_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_invoice_denomination_details d JOIN tbl_invoice h ON h.inv_id = d.inv_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_receipt_details d JOIN tbl_receipt h ON h.receipt_id = d.receipt_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_sales_repair_details d JOIN tbl_sales_repair h ON h.sal_repair_id = d.sal_repair_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_sc_complaint_details d JOIN tbl_sc_complaints h ON h.complaint_id = d.complaint_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_item_group_details d JOIN tbl_item_group h ON h.item_group_id = d.item_group_id SET d.created_by = h.created_by, d.created_dtm = h.created_dtm WHERE d.created_dtm IS NULL;
UPDATE tbl_stock_flow SET created_by = modify_by, created_dtm = modify_date_time WHERE created_dtm IS NULL AND modify_date_time >= '2000-01-01';

-- ---------- triggers
CREATE TRIGGER audit_tbl_quotation_details_bi BEFORE INSERT ON tbl_quotation_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_quotation_details_bu BEFORE UPDATE ON tbl_quotation_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_quo_pack_details_bi BEFORE INSERT ON tbl_quo_pack_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_quo_pack_details_bu BEFORE UPDATE ON tbl_quo_pack_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_sales_order_details_bi BEFORE INSERT ON tbl_sales_order_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_sales_order_details_bu BEFORE UPDATE ON tbl_sales_order_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_sales_order_pack_dts_bi BEFORE INSERT ON tbl_sales_order_pack_dts FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_sales_order_pack_dts_bu BEFORE UPDATE ON tbl_sales_order_pack_dts FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_proforma_details_bi BEFORE INSERT ON tbl_proforma_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_proforma_details_bu BEFORE UPDATE ON tbl_proforma_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_proforma_pack_details_bi BEFORE INSERT ON tbl_proforma_pack_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_proforma_pack_details_bu BEFORE UPDATE ON tbl_proforma_pack_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_store_indent_details_bi BEFORE INSERT ON tbl_store_indent_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_store_indent_details_bu BEFORE UPDATE ON tbl_store_indent_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_po_prepare_dets_bi BEFORE INSERT ON tbl_po_prepare_dets FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_po_prepare_dets_bu BEFORE UPDATE ON tbl_po_prepare_dets FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_purchase_order_details_bi BEFORE INSERT ON tbl_purchase_order_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_purchase_order_details_bu BEFORE UPDATE ON tbl_purchase_order_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_purchase_order_others_bi BEFORE INSERT ON tbl_purchase_order_others FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_purchase_order_others_bu BEFORE UPDATE ON tbl_purchase_order_others FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_po_print_details_bi BEFORE INSERT ON tbl_po_print_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_po_print_details_bu BEFORE UPDATE ON tbl_po_print_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_grn_details_bi BEFORE INSERT ON tbl_grn_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_grn_details_bu BEFORE UPDATE ON tbl_grn_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_purchase_return_details_bi BEFORE INSERT ON tbl_purchase_return_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_purchase_return_details_bu BEFORE UPDATE ON tbl_purchase_return_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_dc_details_bi BEFORE INSERT ON tbl_dc_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_dc_details_bu BEFORE UPDATE ON tbl_dc_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_package_box_details_bi BEFORE INSERT ON tbl_package_box_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_package_box_details_bu BEFORE UPDATE ON tbl_package_box_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_invoice_details_bi BEFORE INSERT ON tbl_invoice_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_invoice_details_bu BEFORE UPDATE ON tbl_invoice_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_invoice_pack_details_bi BEFORE INSERT ON tbl_invoice_pack_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_invoice_pack_details_bu BEFORE UPDATE ON tbl_invoice_pack_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_invoice_credit_details_bi BEFORE INSERT ON tbl_invoice_credit_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_invoice_credit_details_bu BEFORE UPDATE ON tbl_invoice_credit_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_invoice_denomination_details_bi BEFORE INSERT ON tbl_invoice_denomination_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_invoice_denomination_details_bu BEFORE UPDATE ON tbl_invoice_denomination_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_receipt_details_bi BEFORE INSERT ON tbl_receipt_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_receipt_details_bu BEFORE UPDATE ON tbl_receipt_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_sales_repair_details_bi BEFORE INSERT ON tbl_sales_repair_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_sales_repair_details_bu BEFORE UPDATE ON tbl_sales_repair_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_sc_complaint_details_bi BEFORE INSERT ON tbl_sc_complaint_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_sc_complaint_details_bu BEFORE UPDATE ON tbl_sc_complaint_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_item_group_details_bi BEFORE INSERT ON tbl_item_group_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_item_group_details_bu BEFORE UPDATE ON tbl_item_group_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_item_stock_bi BEFORE INSERT ON tbl_item_stock FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_item_stock_bu BEFORE UPDATE ON tbl_item_stock FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_stock_flow_bi BEFORE INSERT ON tbl_stock_flow FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_stock_flow_bu BEFORE UPDATE ON tbl_stock_flow FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_itemprice_history_bi BEFORE INSERT ON tbl_itemprice_history FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_itemprice_history_bu BEFORE UPDATE ON tbl_itemprice_history FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_multiuom_itemprice_history_bi BEFORE INSERT ON tbl_multiuom_itemprice_history FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_multiuom_itemprice_history_bu BEFORE UPDATE ON tbl_multiuom_itemprice_history FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_attendance_import_new_bi BEFORE INSERT ON tbl_attendance_import_new FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_attendance_import_new_bu BEFORE UPDATE ON tbl_attendance_import_new FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_cash_details_bi BEFORE INSERT ON tbl_cash_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_cash_details_bu BEFORE UPDATE ON tbl_cash_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_user_rights_bi BEFORE INSERT ON tbl_user_rights FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_user_rights_bu BEFORE UPDATE ON tbl_user_rights FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_task_user_bi BEFORE INSERT ON tbl_task_user FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_task_user_bu BEFORE UPDATE ON tbl_task_user FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_revoke_log_bi BEFORE INSERT ON tbl_revoke_log FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_revoke_log_bu BEFORE UPDATE ON tbl_revoke_log FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_app_device_bi BEFORE INSERT ON tbl_app_device FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_app_device_bu BEFORE UPDATE ON tbl_app_device FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_tbl_app_push_seen_bi BEFORE INSERT ON tbl_app_push_seen FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_tbl_app_push_seen_bu BEFORE UPDATE ON tbl_app_push_seen FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_item_type_bi BEFORE INSERT ON item_type FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_item_type_bu BEFORE UPDATE ON item_type FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_accounts_group_bi BEFORE INSERT ON mst_accounts_group FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_accounts_group_bu BEFORE UPDATE ON mst_accounts_group FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_application_bi BEFORE INSERT ON mst_application FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_application_bu BEFORE UPDATE ON mst_application FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_atten_month_bi BEFORE INSERT ON mst_atten_month FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_atten_month_bu BEFORE UPDATE ON mst_atten_month FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_cash_details_bi BEFORE INSERT ON mst_cash_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_cash_details_bu BEFORE UPDATE ON mst_cash_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_company_asset_bi BEFORE INSERT ON mst_company_asset FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_company_asset_bu BEFORE UPDATE ON mst_company_asset FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_country_bi BEFORE INSERT ON mst_country FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_country_bu BEFORE UPDATE ON mst_country FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_finyear_bi BEFORE INSERT ON mst_finyear FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_finyear_bu BEFORE UPDATE ON mst_finyear FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_main_menu_bi BEFORE INSERT ON mst_main_menu FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_main_menu_bu BEFORE UPDATE ON mst_main_menu FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_pay_method_bi BEFORE INSERT ON mst_pay_method FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_pay_method_bu BEFORE UPDATE ON mst_pay_method FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_po_print_bi BEFORE INSERT ON mst_po_print FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_po_print_bu BEFORE UPDATE ON mst_po_print FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_po_settings_bi BEFORE INSERT ON mst_po_settings FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_po_settings_bu BEFORE UPDATE ON mst_po_settings FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_quo_details_bi BEFORE INSERT ON mst_quo_details FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_quo_details_bu BEFORE UPDATE ON mst_quo_details FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_sub_menu_bi BEFORE INSERT ON mst_sub_menu FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_sub_menu_bu BEFORE UPDATE ON mst_sub_menu FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');
CREATE TRIGGER audit_mst_terms_condition_bi BEFORE INSERT ON mst_terms_condition FOR EACH ROW SET
  NEW.created_by = IF(NEW.created_by > 0, NEW.created_by, IFNULL(@bie_user_id, 0)),
  NEW.created_dtm = IF(NEW.created_dtm >= '2000-01-01', NEW.created_dtm, CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30'));
CREATE TRIGGER audit_mst_terms_condition_bu BEFORE UPDATE ON mst_terms_condition FOR EACH ROW SET
  NEW.created_by = IF(OLD.created_by > 0, OLD.created_by, NEW.created_by),
  NEW.created_dtm = IF(OLD.created_dtm >= '2000-01-01', OLD.created_dtm, NEW.created_dtm),
  NEW.modify_by = IF(@bie_user_id > 0, @bie_user_id, NEW.modify_by),
  NEW.modify_dtm = CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+05:30');

-- check: no row should be listed - tables still without the columns, other than the old backup copies
SELECT t.TABLE_NAME FROM information_schema.TABLES t WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
  AND t.TABLE_NAME NOT REGEXP '_[0-9]{8}$|_bkp_|_old$|_new_02$'
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
       AND c.COLUMN_NAME IN ('created_by', 'created_dtm', 'modify_by', 'modify_dtm')) < 4;
