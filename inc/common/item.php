<?php
// 2026-12-25 Item master (mst_item_details.php): what a new or changed item must have

// '' when the item can be saved, else the message
function fnItemError($conn, $p, $id)
{
	$v = function ($k) use ($p) {
		return isset($p[$k]) && !is_array($p[$k]) ? trim($p[$k]) : '';
	};
	$need = array('item_type' => 'Item Type', 'item_principal' => 'Principal', 'item_division' => 'Division', 'item_desciption' => 'Description',
		'item_purchase_code' => 'Purchase Code', 'item_code' => 'Sales Item Code', 'item_category' => 'Category');
	if ($id == 0) {	// unit, HSN and prices are given once here, later on the price screen
		$need += array('item_uom' => 'UOM', 'item_hsn' => 'HSN');
	}
	foreach ($need as $k => $name) {
		if ($v($k) === '' || $v($k) === '0') {
			return $name . ' is needed..!';
		}
	}
	if ($id == 0) {
		foreach (array('item_price' => 'Item Price', 'item_discount' => 'Item Discount', 'item_min_discount' => 'Min Discount', 'item_max_discount' => 'Max Discount',
			'item_selling_price' => 'Selling Price', 'item_min_qty' => 'MSQ', 'item_order_min_qty' => 'MOQ', 'item_max_qty' => 'MAQ') as $k => $name) {
			if ($v($k) !== '' && !preg_match('/^\d*\.?\d+$|^\d+\.$/', $v($k))) {
				return $name . ' - numbers only..!';
			}
		}
		foreach (array('item_discount', 'item_min_discount', 'item_max_discount') as $k) {
			if ((float)$v($k) > 100) {
				return 'A discount cannot be more than 100 %..!';
			}
		}
		if ($v('item_min_discount') !== '' && $v('item_max_discount') !== '' && (float)$v('item_min_discount') > (float)$v('item_max_discount')) {
			return 'Min Discount cannot be more than Max Discount..!';
		}
	} else {
		$old = $conn->query("SELECT item_code, item_purchase_code, item_status FROM tbl_item_details WHERE item_id = " . (int)$id)->fetch(PDO::FETCH_OBJ);
		if (!$old || $old->item_status != 1) {
			return 'This item is deleted, it cannot be changed..!';
		}
		if (strcasecmp(trim($old->item_code), $v('item_code')) == 0 && strcasecmp(trim($old->item_purchase_code), $v('item_purchase_code')) == 0) {
			return '';
		}
	}
	// the same item typed in twice: both codes the same
	$st = $conn->prepare("SELECT item_desciption FROM tbl_item_details WHERE item_status = 1 AND item_code = ? AND item_purchase_code = ? AND item_id <> " . (int)$id . " LIMIT 1");
	$st->execute(array($v('item_code'), $v('item_purchase_code')));
	$name = $st->fetchColumn();
	return $name !== false ? 'An item with these codes is already there: ' . $name . '..!' : '';
}

// picture of the item: jpg, png, gif or webp only
function fnItemImage($code)
{
	$ext = strtolower(pathinfo($_FILES['item_image']['name'], PATHINFO_EXTENSION));
	if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp')) || !@getimagesize($_FILES['item_image']['tmp_name'])) {
		throw new SaveRefused('The image must be a picture file (jpg, png, gif)..!');
	}
	return post_img(str_replace('/', '-', $code) . '.' . $ext, $_FILES['item_image']['tmp_name'], 'project_img/item_image/');
}
