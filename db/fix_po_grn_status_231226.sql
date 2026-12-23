-- 2026-12-23 POs that stayed "Partial" (or had no GRN status) although every item is received in full.
-- Cause: a GRN saved from a draft sent its whole qty as pending (corrected in grn_add.php, 2026-12-23).
-- Only the GRN status of the PO is changed; no stock, qty or amount. The first list shows the POs before the change.
-- Run once in phpMyAdmin on the bie database, after uploading the new files. Safe to run again.

SET @bie_user_id = 1;

DROP TEMPORARY TABLE IF EXISTS fix_po;
CREATE TEMPORARY TABLE fix_po AS
SELECT p.po_id, p.po_refno, p.grn_status
FROM tbl_purchase_order p
WHERE p.grn_status < 2 AND p.po_approve_status = 1
  AND EXISTS (SELECT 1 FROM tbl_purchase_order_details d WHERE d.po_id = p.po_id)
  AND NOT EXISTS (
    SELECT 1 FROM (SELECT po_id, item_id, SUM(po_qty) AS q FROM tbl_purchase_order_details GROUP BY po_id, item_id) o
    LEFT JOIN (SELECT g.po_id, gd.grn_item_id, SUM(gd.grn_accepted_qty) AS q FROM tbl_grn g JOIN tbl_grn_details gd ON gd.grn_id = g.grn_id
               WHERE g.grn_status = 2 GROUP BY g.po_id, gd.grn_item_id) r ON r.po_id = o.po_id AND r.grn_item_id = o.item_id
    WHERE o.po_id = p.po_id AND o.q - IFNULL(r.q, 0) > 0.0005);

SELECT * FROM fix_po ORDER BY po_id;

UPDATE tbl_purchase_order p JOIN fix_po f ON f.po_id = p.po_id SET p.grn_status = 2;
