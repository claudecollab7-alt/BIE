<?php
// 2026-12-24 name of every type of box from its master (Wooden Crate was blank); the queries run once a sheet
// 2026-11-24 item name / code / HSN read by id for a deleted item too - a document holding an item deleted later showed it blank
function tbl_header($conn, $obj, $boxtype, $boxno)
{
	$supp_name = db_value($conn, "SELECT supp_name FROM mst_supplier_new WHERE supp_id = :s", array(':s' => (int)$obj->supp_id));
	$box_type = db_value($conn, "SELECT box_name FROM tbl_dc_package_box WHERE box_id = :b", array(':b' => (int)$boxtype));
	$dc_date = date("d-m-Y", strtotime($obj->dc_date));

	//--------------------- Table Started ---------------------//

	echo ' <table class="table table-xs border-collapse: collapse;">

			<thead>
				<tr>
				<td>
				<table class="table table-xs table-bordered" witdh="100%">
				<tbody>

				<tr>
				<td rowspan="5" style="width:200px; border: 1px solid black !important;" align="center" ><img src="img/BIE_logo.png" style="width:100px;" alt=""></td>
				</tr>

				<tr>
				<td width="40%" align="right" style="background-color: #bebebe; border: 1px solid black !important;"><b>CUSTOMER NAME : </b></td>
				<td style = "border: 1px solid black !important;">' . $supp_name . '</td>
				</tr>

				<tr>
				<td align="right" style="background-color: #bebebe; border: 1px solid black !important;"><b>DC. NO : </b></td>
				<td style = "border: 1px solid black !important;">' . $obj->dc_refno . '</td>
				</tr>

				<tr>
				<td align="right" style="background-color: #bebebe; border: 1px solid black !important;"><b>DC. DATE : </b></td>
				<td style = "border: 1px solid black !important;">' . $dc_date . '</td>
				</tr>

				<tr>
				<td align="right" style="background-color: #bebebe; border: 1px solid black !important;"><b>BOX : </b></td>
				<td style = "border: 1px solid black !important;">' . $box_type . ' - <b>' . $boxno . '</b></td>
				</tr>
				</tbody>
				</table>
				</td>
				</tr>
			</thead>


			 <tbody>
              <tr><td>
					<table class="table table-xs table-bordered mystyle" witdh="100%" >
                    	<thead>
                            <tr style="font-weight:bold; background-color: #bebebe;" align="center" >
                                <td width="3%" style = "border: 1px solid black !important;">#</td>
                                <td width="25%" style = "border: 1px solid black !important;">PARTICULARS</td>
                                <td width="10%" style = "border: 1px solid black !important;">DC QTY</td>
                                <td width="10%" style = "border: 1px solid black !important;">UNIT</td>
                                <td width="10%" style = "border: 1px solid black !important;">CHECKED QTY</td>
                            </tr>
                    	</thead>
                        <tbody>';
}

//------------------- tbl_body ---------------------//

function tbl_body($conn, $item_id, $qty, $sno)
{
	$it = $conn->query("SELECT i.item_code, i.item_desciption, u.uom_code FROM tbl_item_details i LEFT JOIN mst_uom u ON u.uom_id = i.item_uom WHERE i.item_id = " . (int)$item_id)->fetch(PDO::FETCH_OBJ);
	$item_code = $it ? $it->item_code : '';
	$item_name = $it ? $it->item_desciption : '';
	$unit = $it ? $it->uom_code : '';

	echo '<tr valign="top">
			<td align="center" style = "border: 1px solid black !important;">' . $sno . '</td>
			<td class="align-left" style = "border: 1px solid black !important;">' . $item_name . " - <b>" . $item_code . '</b></td>
            <td align="center" style = "border: 1px solid black !important;">' . $qty . '</td>
            <td align="center" style = "border: 1px solid black !important;">' . $unit . '</td>
            <td align="center" style = "border: 1px solid black !important;"></td>
        </tr>';
}


//----------------------tbl_foot----------------//

function tbl_foot()
{
	echo '</tbody>
			</table>
      </td></tr>
    </tbody>
    <tfoot>
    	<tr>
    		<td>
				<table class="table table-xs table-bordered">
    				<tbody>
    					<tr>
    						<td align="center" style = "border: 1px solid black !important;">
    							</br>
    							</br>
    							</br>
    							Prepared By
    						</td>
    						<td align="center" style = "border: 1px solid black !important;">
    							</br>
    							</br>
    							</br>
    							Checked By
    						</td>
    						<td align="center" style = "border: 1px solid black !important;">
    							</br>
    							</br>
    							</br>
    							Dispatch By
    						</td>
    					</tr>
    				</tbody>
    			</table>
    		</td>
    	</tr>
    </tfoot>     
</table>';
	echo '<br/>';
	echo '<br/>';
	echo '<br/>';
}
