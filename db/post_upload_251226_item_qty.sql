-- 2026-12-25 MSQ / MAQ / MOQ of an item could hold 127 at most: 500 typed was saved as 127
-- run once after the upload, safe to run again
ALTER TABLE tbl_item_stock
	MODIFY ho_item_min_qty INT NOT NULL, MODIFY ho_item_order_min_qty INT NOT NULL, MODIFY ho_item_max_qty INT NOT NULL,
	MODIFY kl_item_min_qty INT NOT NULL, MODIFY kl_item_order_min_qty INT NOT NULL, MODIFY kl_item_max_qty INT NOT NULL,
	MODIFY rjpm_item_min_qty INT NOT NULL, MODIFY rjpm_item_order_min_qty INT NOT NULL, MODIFY rjpm_item_max_qty INT NOT NULL;
ALTER TABLE tbl_item_details MODIFY item_min_qty INT NOT NULL, MODIFY item_order_min_qty INT NOT NULL;
ALTER TABLE tbl_itemprice_history
	MODIFY ho_new_msq INT NOT NULL, MODIFY ho_new_maq INT NOT NULL, MODIFY ho_old_msq INT NOT NULL, MODIFY ho_old_maq INT NOT NULL,
	MODIFY kl_new_msq INT NOT NULL, MODIFY kl_new_maq INT NOT NULL, MODIFY kl_old_msq INT NOT NULL, MODIFY kl_old_maq INT NOT NULL,
	MODIFY rjpm_new_msq INT NOT NULL, MODIFY rjpm_new_maq INT NOT NULL, MODIFY rjpm_old_msq INT NOT NULL, MODIFY rjpm_old_maq INT NOT NULL;
