-- 2026-12-24 OPTIONAL: GST amounts of old invoice lines (tbl_invoice_details). They were worked out before the discount,
-- or left 0. Taxable value, net amount, printed bill and invoice total are right and are not touched.
-- Lines whose net amount does not agree with taxable value + GST are left alone. Safe to run again. Take a backup first.
SELECT COUNT(*) AS lines_to_correct, SUM(tax_value) AS gst_now, SUM(ROUND(inv_value * vat / 100, 2)) AS gst_after
FROM tbl_invoice_details
WHERE ABS(tax_value - inv_value * vat / 100) > 0.05 AND ABS(net_value - inv_value - inv_value * vat / 100) <= 1;

UPDATE tbl_invoice_details
SET tax_value = ROUND(inv_value * vat / 100, 2),
	igst_val = ROUND(inv_value * vat / 100, 2),
	cgst_val = ROUND(inv_value * vat / 200, 2),
	sgst_val = ROUND(inv_value * vat / 200, 2)
WHERE ABS(tax_value - inv_value * vat / 100) > 0.05 AND ABS(net_value - inv_value - inv_value * vat / 100) <= 1;

-- check: lines still different (left alone, look at them by hand)
SELECT i.inv_refno, d.item_id, d.inv_value, d.vat, d.tax_value, d.net_value
FROM tbl_invoice_details d INNER JOIN tbl_invoice i ON i.inv_id = d.inv_id
WHERE ABS(d.tax_value - d.inv_value * d.vat / 100) > 0.05;
