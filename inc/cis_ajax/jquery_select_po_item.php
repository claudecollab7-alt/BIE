<?php
// 2026-11-17 items of the supplier or of the item's current supplier (the current supplier part was on live only); search term bound
ob_start();

session_start();
require_once("../common/dbconnect.php");
require_once("../common/functions.php");
require_once("../common/dbhandler.php");

$conn = new dbconnect();
$dbconn= new dbhandler();

// ini_set('display_errors', '1');ini_set('display_startup_errors', '1');error_reporting(E_ALL);

	if(isset($_POST['supp_id']) && $_POST['mode'] == 'supp_item')
	{
		$supp_id = $_POST["supp_id"];
		$stmt = null;
		// 2026-11-17 items of the supplier, or whose current supplier is this one (was on live only); term bound
		// 2026-12-24 the list came empty: a bound name can be used only once; and supplier 12 also listed the items of supplier 120, 412, ...
		$stmt = $conn->prepare("SELECT * FROM tbl_item_details WHERE (FIND_IN_SET(:s, supp_id) OR FIND_IN_SET(:c, current_supp_id)) ");
		$stmt->execute(array(':s' => $supp_id, ':c' => $supp_id));
		$string = "";
		$string .= "" . "~" . "-- Select Item --" . "#";
		$count = $stmt->rowCount();
		if($count > 0)
		{
			while($row = $stmt->fetch(PDO::FETCH_ASSOC))
			{
				$string .= $row['item_id'] . "~<b>" .$row['item_purchase_code']."</b> | ".$row['item_desciption'] . "#";
			}
		}
		echo $string;
	}	

    if(isset($_POST['item_id']) && $_POST['mode'] == 'item_val')
	{
		$item_id = (int)$_POST["item_id"];
		// 2026-12-24 prices of the PO's own branch when a PO of another branch is edited
		$price_branch = $_SESSION['_user_branch'];
		if (!empty($_POST['po_id'])) {
			$price_branch = (int)$dbconn->GetSingleReconrd("tbl_purchase_order", "branch_id", "po_id", (int)$_POST['po_id']);
		}
		$stmt = null;
		$stmt = $conn->prepare("SELECT * FROM tbl_item_details as a  WHERE a.item_id = ".$item_id);
		$stmt->execute();
		$string = "";
		$count = $stmt->rowCount();
		if($count > 0)
		{
			while($row = $stmt->fetch(PDO::FETCH_ASSOC))
			{
                $gst  = $dbconn->GetSingleReconrd("mst_hsn","igst","hsn_status = '1' AND hsn_id",$row['item_hsn']);
                $cgst  = $dbconn->GetSingleReconrd("mst_hsn","cgst","hsn_status = '1' AND hsn_id",$row['item_hsn']);
                $sgst  = $dbconn->GetSingleReconrd("mst_hsn","sgst","hsn_status = '1' AND hsn_id",$row['item_hsn']);

                $field_name = $dbconn->GetSingleReconrd("mst_branch","branch_stock_field","branch_id",$price_branch);
                $branch_item_maq = $dbconn->GetSingleReconrd("mst_branch","branch_item_maq","branch_id",$price_branch);
                $branch_item_discount = $dbconn->GetSingleReconrd("mst_branch","branch_item_discount","branch_id",$price_branch);
                $branch_item_price = $dbconn->GetSingleReconrd("mst_branch","branch_item_price","branch_id",$price_branch);
                $branch_item_selling_price = $dbconn->GetSingleReconrd("mst_branch","branch_item_selling_price","branch_id",$price_branch);
                $branch_item_cost_price = $dbconn->GetSingleReconrd("mst_branch","branch_item_cost_price","branch_id",$price_branch);
                $curr_stock = $dbconn->GetSingleReconrd("tbl_item_stock", "$field_name", "item_id", $item_id);
                $item_order_min_qty = $dbconn->GetSingleReconrd("tbl_item_stock", "$branch_item_maq", "item_id", $item_id);
                $item_discount = $dbconn->GetSingleReconrd("tbl_item_stock", "$branch_item_discount", "item_id", $item_id);
                $item_price = $dbconn->GetSingleReconrd("tbl_item_stock", "$branch_item_price", "item_id", $item_id);
                $item_selling_price = $dbconn->GetSingleReconrd("tbl_item_stock", "$branch_item_selling_price", "item_id", $item_id);
                $item_cost_price = $dbconn->GetSingleReconrd("tbl_item_stock", "$branch_item_cost_price", "item_id", $item_id);
                
                $cost_price = $item_cost_price;
                $sname = $row['item_desciption'];
                $scode = $row['item_code'];
                $sid = $row['item_id'];
                $qty = $curr_stock;
                $item_order_min_qty = $item_order_min_qty;
                $item_discount = $item_discount;
                $item_price = $item_price;
                $item_selling_price = $item_selling_price;
                $uom = $dbconn->GetSingleReconrd("mst_uom","uom_code","uom_status='1' AND uom_id",$row['item_uom']);
                //echo "$sname - $scode | $qty ~ $sid ~ $cost_price ~ $gst ~ $uom\n";
				$string .= "$sname - $scode | $qty ~ $sid ~ $cost_price ~ $gst ~ $uom\n ~ $item_order_min_qty ~ $item_discount ~ $item_price ~ $item_selling_price ~ $cgst ~ $sgst ~ $qty";
			}
		}
		echo $string;
	}	

	if(isset($_POST['supp_id']) && $_POST['mode'] == 'cus_branch')
	{

		$supp_id = $_POST["supp_id"];
		$stmt = null;
		$stmt = $conn->prepare("SELECT * FROM mst_customer_branch as a WHERE a.supp_id = ".$supp_id);
		$stmt->execute();
		$string = "";
		$string .= "" . "~" . "-- Select Branch --" . "#";
		$count = $stmt->rowCount();
		if($count > 0)
		{
			while($row = $stmt->fetch(PDO::FETCH_ASSOC))
			{
				$string .= $row['branch_id'] . "~" .$row['branch_name']." | ".$row['branch_add1']." | ".$row['branch_add2']. "#";
			}
		}
		echo $string;
	}	

?>