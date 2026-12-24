<?PHP
ob_start();
session_start();
ini_set('max_execution_time', '0');
require_once("inc/common/userclass.php");
require_once("inc/common/save_guard.php");
require_once("inc/common/invoice.php");
require_once("inc/common/dc.php");

isAdmin();
$conn = new dbconnect();
$dbconn = new dbhandler();

// 2026-12-24 the three saves are one now (inc/common/dc.php): sales order, qty left, free stock and packing checked on the server, edit lock, same-time edit warning
// 2026-09-24 csrf token check + transaction rollback on all post handlers
// 2026-10-01 item rows moved off tbl_dc_details_temp - built in php, posted back as arrays
// 2026-10-01 packing moved off tbl_package_box_details_temp - rides on the item row, box counts done in javascript
// 2026-10-06 packing keeps its own box type and dispatch qty - editing a completed dc was zeroing them and the box counts
// 2026-10-07 posted row counts via fnRowCount() - count() on a single value is fatal on php 8
// 2026-10-13 _userid (never set at login) replaced by _user_id

// 2026-11-03 dispatch qty can be a part qty (0.5, 1.25 - up to 3 decimals): box takes a dot, checks rounded to 3 places, shown via fnQty
// 2026-11-24 save asks before leaving out lines with This DC 0 (they are not printed)
// 2026-11-24 item name / code / HSN read by id for a deleted item too - a document holding an item deleted later showed it blank
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);
fnDcPost($conn);

list($dc, $so) = fnDcOpen($conn);
$dc_id = $dc ? (int)$dc->dc_id : 0;
$dc_rows = fnDcFormRows($conn, $so->so_id, $dc_id, $_SESSION['_user_branch']);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0" />
    <title><?php echo PAGE_TITLE; ?> - Delivery Challan</title>
    <link href="css/main.css" rel="stylesheet" type="text/css" />

    <?php include_once("inc/common/css-js.php"); ?>

    <!-- AUTO COMPLETE -->
    <script type='text/javascript' src='js/auto/jquery.autocomplete.js'></script>
    <link rel="stylesheet" type="text/css" href="js/auto/jquery.autocomplete.css" />
</head>

<body>
    <?php include("modal_supp_dets.php") ?>
    <?php include("inc/common/header.php") ?>
    <!-- /main navbar -->
    <!-- Page content -->
    <div class="page-content">
        <!-- Main sidebar -->
        <?php include("inc/common/sidebar.php") ?>
        <!-- Main content -->
        <div class="content-wrapper">
            <!-- Page header -->
            <div class="page-header">
                <div class="breadcrumb-line breadcrumb-line-light header-elements-md-inline">
                    <div class="d-flex">
                        <div class="breadcrumb">
                            <a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i>Home</a>
                            <a href="#" class="breadcrumb-item"> Sales</a>
                            <span class="breadcrumb-item active">Delivery Challan</span>
                        </div>
                        <a href="#" class="header-elements-toggle text-default d-md-none"><i class="icon-more"></i></a>
                    </div>
                </div>
            </div>
            <!-- This Form UI Starts here --->
            <div class="content pt-0">
                <div class="row">
                    <div class="col-md-12">
                        <form name='thisForm' id="validate" class="form-horizontal" method='post' action="dc_add.php" onSubmit="return fnValidate();" enctype="multipart/form-data">
                        	<?php csrf_fields('dc_add'); ?>
                            <fieldset>
                                <?php fnEditStampField($conn, 'DC', $dc_id); ?>
                                <input type="hidden" name="so_id" id="so_id" value="<?php echo (int)$so->so_id; ?>">
                                <div class="card">
                                    <div class="card-header bg-pgheader text-white header-elements-inline">
                                        <h6 class="card-title"><?php echo $dc ? 'Edit' : 'New'; ?> Delivery Challan</h6>
                                        <div class="header-elements">
                                            <div class="list-icons">
                                                <a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a>
                                                <a class="list-icons-item" href="lst_sales_order.php" title="Sales Order List"><i class="icon-arrow-left52 mr-2"></i></a>
                                                <a class="list-icons-item" data-action="fullscreen"></a>
                                            </div>
                                        </div>
                                        

                                    </div>
                                    <?php
                                        $dc_no = leadingZeros($dc ? $dc->dc_slno : 1 + (int)db_value($conn, "SELECT MAX(dc_slno) FROM tbl_dc WHERE branch_id = :b AND dc_finyr = (SELECT finyr FROM mst_finyear WHERE finyr_active = 1)", array(':b' => (int)$_SESSION['_user_branch'])), 4);
                                        $cus_name = $dbconn->GetSingleReconrd("mst_supplier_new", "supp_name", "supp_id", $so->supp_id);
                                    ?>
                                    <div class="card-body">
                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">DC No <span class="text-mandatory"> *</span></label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" name="pur_no" readonly id="pur_no" value="<?php echo fnV($dc_no); ?>" />
                                            </div>

                                            <label class="col-lg-2 col-form-label">DC Date <span class="text-mandatory"> *</span></label>
                                            <div class="col-lg-4">

                                                <input type="date" name="dc_date" id="dc_date" class="form-control" maxlength="75" min="<?php echo $so->so_date; ?>" max="<?php echo date('Y-m-d'); ?>" value="<?php echo $dc ? $dc->dc_date : date('Y-m-d'); ?>" placeholder="Date" />
                                            </div>
                                        </div>

                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">SO No <span class="text-mandatory"> *</span></label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" name="so_no" id="so_no" readonly value="<?php echo htmlspecialchars($so->so_refno); ?>" />
                                            </div>

                                            <label class="col-lg-2 col-form-label">Customer Name </label>
                                            <div class="col-lg-4">
                                                <input type="text" name="supp_name" id="supp_name" class="form-control" readonly value="<?php echo htmlspecialchars($cus_name); ?>" />
                                            </div>
                                        </div>

                                        <legend class="font-weight-semibold "><i class='fas fa-box'></i>&nbsp; DC Details</legend>
                                        <div class="form-group row">
                                            <div id="quo_table" class="col-md-12">
                                                <table class="table table-xs table-bordered" style="font-size: small !important;">
                                                    <thead>
                                                        <tr class="bg-teal">
                                                            <th>S.No</th>
                                                            <th>Description</th>
                                                            <th>Unit</th>
                                                            <th title="Stock that is not on another DC">Free Stock</th>
                                                            <th>So Qty </th>
                                                            <th>Despatched </th>
                                                            <th>This DC </th>
                                                            <th>To Follow</th>
                                                            <th>Type of Box</th>
                                                            <th width="12%">Box Count</th>
                                                            <th>Remarks</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>
                                                        <?php
                                                        $boxes = $dbconn->fnFillComboFromTable_Where("box_id", "box_name", "tbl_dc_package_box", "box_id", " WHERE box_status = '1'");
                                                        $iSno = 1;
                                                        foreach ($dc_rows as $i => $r) {
                                                            $item = $conn->query("SELECT item_code, item_desciption FROM tbl_item_details WHERE item_id = " . (int)$i)->fetch(PDO::FETCH_OBJ);
                                                            $full = $r->left <= 0;  // nothing left to despatch
                                                        ?>
                                                        <tr>
                                                            <td><?php echo $iSno; ?></td>
                                                            <td style="text-align:left;"><?php echo $item ? $item->item_desciption . ' - <b>' . $item->item_code . '</b>' : ''; ?></td>
                                                            <td style="text-align:center;"><?php echo $r->unit; ?></td>
                                                            <td style="text-align:center;"><?php echo $r->labour ? '-' : fnQty($r->free); ?></td>
                                                            <td style="text-align:center;"><?php echo fnQty($r->so_qty); ?></td>
                                                            <td style="text-align:center;"><?php echo $r->done > 0 ? fnQty($r->done) : ''; ?></td>
                                                            <td><input type="text" name="dc_dispatch_qty[]" <?php echo $full ? 'readonly tabindex="-1"' : 'onKeyPress="return isNumberKey_With_Dot(event)"'; ?> style="width:75px;" class="form-control dc_dispatch_qty" value="<?php echo fnQty($r->qty); ?>" data-left="<?php echo $r->left; ?>" data-free="<?php echo $r->labour ? '' : $r->free; ?>"></td>
                                                            <td><input type="text" readonly tabindex="-1" class="form-control bal_qty" style="width:75px;" value="<?php echo fnQty(round($r->left - $r->qty, 3)); ?>"></td>
                                                            <td>
                                                                <select name="box_id[]" class="select box_id" id="box_id_<?php echo $iSno; ?>">
                                                                    <option value="0">Select Box Type</option>
                                                                    <?php echo $full ? '' : $boxes; ?>
                                                                </select>
                                                                <script>document.thisForm.box_id_<?php echo $iSno; ?>.value = "<?php echo $r->box_id; ?>";</script>
                                                            </td>
                                                            <td><div class="input-append"><input type="text" name="no_of_box[]" <?php echo $full ? 'readonly tabindex="-1"' : 'onKeyPress="return isNumberKey(event)"'; ?> style="width:85px;" maxlength="3" class="no_of_box" id="no_of_box_<?php echo $iSno; ?>" value="<?php echo $r->boxes; ?>">
                                                                <a data-toggle="modal" data-target="#modalDCPack" href="" class="btn btn-success fancybox">Box</a></div></td>
                                                            <td><input type="text" class="form-control" tabindex="-1" name="dc_remarks[]" maxlength="250" <?php echo $full ? 'readonly' : ''; ?> value="<?php echo htmlspecialchars($r->remarks); ?>">
                                                                <input type="hidden" name="dc_item_id[]" class="hide_item_id" value="<?php echo (int)$i; ?>">
                                                                <input type="hidden" name="pack_box_no_csv[]" class="pack_box_no_csv" value="<?php echo htmlspecialchars($r->pack_no); ?>">
                                                                <input type="hidden" name="pack_item_qty_csv[]" class="pack_item_qty_csv" value="<?php echo htmlspecialchars($r->pack_qty); ?>">
                                                                <input type="hidden" class="pack_total_qty" value="<?php echo $r->pack_total; ?>"></td>
                                                        </tr>
                                                        <?php
                                                            $iSno++;
                                                        }
                                                        ?>
                                                    </tbody>
                                                    <tfoot>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                        <legend class="font-weight-semibold"></legend>
                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">Corrugated Box <span class="text-mandatory"></span></label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" name="corrugated_box" id="corrugated_box" readonly readonly value="0" />
                                            </div>
                                            <label class="col-lg-2 col-form-label">Wooden Box </label>
                                            <div class="col-lg-4">
                                                <input type="text" name="wooden_box" id="wooden_box" class="form-control" readonly value="0" />
                                            </div>
                                        </div>
                                        <div class="form-group row">
                                            <label class="col-lg-2 col-form-label">Gunny Bags <span class="text-mandatory"></span></label>
                                            <div class="col-lg-4">
                                                <input type="text" class="form-control" name="gunny_bags" id="gunny_bags" readonly value="0" />
                                            </div>
                                            <label class="col-lg-2 col-form-label">Poly Bags </label>
                                            <div class="col-lg-4">
                                                <input type="text" name="poly_bags" id="poly_bags" class="form-control" readonly value="0" />
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer text-center">
                                        <?php if ($dc) { ?>
                                            <INPUT class="btn btn-info" type="submit" name="UPDATE" value="UPDATE">
                                            <INPUT class="btn btn-warning mr-2" type="submit" name="FINALIZE" value="Send for Approval" >
                                            <INPUT class="btn btn-light mr-2" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
                                            <input type="hidden" name="txtHid" id="txtHid" value="<?php echo $dc_id; ?>">
                                        <?php } else { ?>
                                            <INPUT class="btn btn-custom mr-2" type="submit" name="SAVE" value="SAVE">
                                            <INPUT class="btn btn-light mr-2" type="button" name="cancel" value="Cancel" onClick="javascript:history.go(-1);">
                                        <?php } ?>
                                    </div>
                                </div>
                    </div>
                </div>

                </fieldset>
                </form>

            </div>
            <!-- Footer -->
            <?php include("inc/common/footer.php") ?>
            <!-- /footer -->
        </div>
    </div>
    </div>
    </div>
</body>
<?php include("modal_dc_pack.php") ?>
</html>
<!---------Script-------->

<!-- AUTO COMPLETE -->
<script type='text/javascript' src='js/auto/jquery.autocomplete.js'></script>
<link rel="stylesheet" type="text/css" href="js/auto/jquery.autocomplete.css" />


<script type="text/javascript">
	var wasSubmitted = false;
    function fnValidate() {
		// 2026-11-24 a line with This DC 0 is not on the DC print - name them before saving (stock short at this branch)
		if (!wasSubmitted) {
			var left = [];
			$('input.dc_dispatch_qty').not('[readonly]').each(function() {
				if ((parseFloat($(this).val()) || 0) <= 0) {
					left.push($.trim($(this).closest('tr').children('td').eq(1).text()));
				}
			});
			if (left.length > 0 && !confirm('These items are not in this DC (This DC is 0), so they will not be printed on it:\n\n- ' + left.join('\n- ') + '\n\nSave the DC anyway?')) {
				return false;
			}
		}
		if (!wasSubmitted) {
			// the packing entered must be the same as This DC and the Box Count
			var wrong = '';
			$('#quo_table tbody tr').each(function() {
				var qty = parseFloat($(this).find('.dc_dispatch_qty').val()) || 0, csv = $(this).find('.pack_box_no_csv').val();
				if (qty > 0 && $(this).find('.box_id').val() > 0 && csv != '' && wrong == ''
					&& (Math.abs(qty - (parseFloat($(this).find('.pack_total_qty').val()) || 0)) > 0.0005 || csv.split(',').length != (parseInt($(this).find('.no_of_box').val(), 10) || 0))) {
					wrong = $.trim($(this).children('td').eq(1).text());
				}
			});
			if (wrong != '') {
				alert('This DC or the Box Count was changed after packing. Click Box and enter the packing again for:\n\n' + wrong);
				return false;
			}
            wasSubmitted = true;
            return true;
        }
        return false;
    }
    $(function() {


        $(".dc_dispatch_qty").change(function(){
            // alert();
            // part qty allowed (0.5, 1.25): at most 3 decimals, sums rounded to 3 places
            var q3 = function(v) { return Math.round((parseFloat(v) || 0) * 1000) / 1000; };
            if ($(this).val() !== '' && !/^(\d+(\.\d{1,3})?|\.\d{1,3})$/.test($(this).val())) {
                alert('Dispatch Qty: a number with at most 3 decimals (e.g. 2, 0.5, 1.25)');
                $(this).val('');
                $(this).closest('tr').find('.bal_qty').val('');
                return false;
            }
            var qty = q3($(this).val()), left = q3($(this).data('left')), free = $(this).data('free');
            if (qty > left) {
                alert('Only ' + left + ' is left on the sales order');
                $(this).val('');
                qty = 0;
            } else if (free !== '' && qty > q3(free)) {
                alert('Current Stock not Available for this DC Item (free stock ' + Math.max(0, q3(free)) + ')');
                $(this).val(0);
                qty = 0;
            }
            var bal_qty = q3(left - qty);
            $(this).closest('tr').find('.bal_qty').val(bal_qty);
            
        });
        $(".dc_dispatch_qty,.no_of_box,.box_id").change(function(){
            var row = $(this).closest('tr');
            var pack = row.find('.dc_dispatch_qty').val() > 0 && row.find('.no_of_box').val() > 0 && row.find('.box_id').val() > 0;
            row.find('.fancybox')[pack ? 'fadeIn' : 'fadeOut']('slow');
            fnCountBoxTypes();
        }).trigger('change');


        // the row being packed, so SAVE knows where to write back
        var packRow = null;

        $('#modalDCPack').on('show.bs.modal', function(e) {
            packRow = $(e.relatedTarget).closest('tr');

            $.ajax({
                type: 'post',
                url: 'inc/cis_ajax/jquery_modal_dc_pack_dets.php',
                data: {
                    'item_id':        packRow.find('.hide_item_id').val(),
                    'box_count':      packRow.find('.no_of_box').val(),
                    'dispatch_qty':   packRow.find('.dc_dispatch_qty').val(),
                    'pack_box_no':    packRow.find('.pack_box_no_csv').val(),
                    'pack_item_qty':  packRow.find('.pack_item_qty_csv').val(),
                    'pack_total_qty': packRow.find('.pack_total_qty').val()
                },
                success: function(data) {
                    var string = data.split("~");
                    $('#m_sales_rec').html(string[0]);
                    $('#m_sales_code').html(string[1]);
                }
            });
        });

        // running total inside the modal
        $(document).on('change', '#modalDCPack .qty', function() {
            var sum = 0;
            $('#modalDCPack .qty').each(function() {
                if ($(this).val() === '') { $(this).val(0); }
                sum += parseFloat($(this).val()) || 0;
            });
            sum = Math.round(sum * 1000) / 1000;   // part qty per box (0.1 + 0.2 = 0.3)
            $('#total').val(sum);

            if (sum > parseFloat($('#pack_dispatch_qty').val() || 0)) {
                alert("Qty must be less equal to dispatch qty");
                $('#total').val('');
            }
        });

        // SAVE writes back into the row, nothing goes to the database here
        $(document).on('click', '#modalDCPack #SAVE', function() {
            var count = parseInt($('#pack_box_count').val() || 0, 10);
            var box_no = [], qty = [];

            for (var i = 1; i <= count; i++) {
                var bn = $.trim($('#pack_box_no' + i).val());
                var bq = $.trim($('#pack_item_qty' + i).val());
                if (bn === '') { alert("One or more Box Number Missing.."); return false; }
                if (bq === '') { alert("One or more Box Qty Missing..");    return false; }
                box_no.push(bn);
                qty.push(bq);
            }

            var total = parseFloat($('#total').val() || 0);
            if (Math.round(total * 1000) !== Math.round(parseFloat($('#pack_dispatch_qty').val() || 0) * 1000)) {
                alert("Total qty and dispatch qty must be same");
                return false;
            }

            if (packRow) {
                packRow.find('.pack_box_no_csv').val(box_no.join(','));
                packRow.find('.pack_item_qty_csv').val(qty.join(','));
                packRow.find('.pack_total_qty').val(total);
            }

            fnCountBoxTypes();
            $("#modalDCPack .close").click();
        });

        // distinct box numbers per box type, across every row of this DC
        // 1 corrugated, 2 wooden, 3 gunny, 4 poly
        function fnCountBoxTypes() {
            var seen = {1: {}, 2: {}, 3: {}, 4: {}};

            $('#quo_table tbody tr').each(function() {
                var type = parseInt($(this).find('.box_id').val() || 0, 10);
                var csv = $(this).find('.pack_box_no_csv').val() || '';
                if (!seen[type] || csv === '') { return; }

                $.each(csv.split(','), function(i, n) {
                    n = $.trim(n);
                    if (n !== '') { seen[type][n] = true; }
                });
            });

            $('#corrugated_box').val(Object.keys(seen[1]).length);
            $('#wooden_box').val(Object.keys(seen[2]).length);
            $('#gunny_bags').val(Object.keys(seen[3]).length);
            $('#poly_bags').val(Object.keys(seen[4]).length);
        }

    });


   
</script>