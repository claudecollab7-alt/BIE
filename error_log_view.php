<?php
// 2026-12-24 new screen - Settings > Error Log: pages that stopped, saves that failed or were refused, failed logins (admin only)
ob_start();
session_start();

require_once("inc/common/userclass.php");

isAdmin();
if (!fnTaskIsAdmin()) {
	fnAccessDenied(false);
}

$dbconn = new dbhandler();	// header.php uses it

$months = array(date('Y-m'));
foreach ((array)glob(BIE_LOG_DIR . '/error_*.log') as $f) {
	if (preg_match('/error_(\d{4}-\d{2})\.log$/', $f, $m)) {
		$months[] = $m[1];
	}
}
$months = array_unique($months);
rsort($months);

$month = isset($_GET['month']) && in_array($_GET['month'], $months, true) ? $_GET['month'] : $months[0];
$types = array('Error' => 'Errors', 'Refused' => 'Refused saves', 'Login' => 'Failed logins');
$type = isset($_GET['type']) && ($_GET['type'] === '' || isset($types[$_GET['type']])) ? $_GET['type'] : 'Error';
$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

define('LOG_ROWS', 500);
$all = fnLogRead($month);
$count = array('Error' => 0, 'Refused' => 0, 'Login' => 0);
$rows = array();
foreach ($all as $r) {
	$count[$r['type']]++;
	if (($type === '' || $r['type'] == $type) && ($q === '' || stripos(implode(' ', $r), $q) !== false)) {
		$rows[] = $r;
	}
}
$badge = array('Error' => 'bg-danger', 'Refused' => 'bg-warning', 'Login' => 'bg-grey');
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Error Log</title>
	<link rel="icon" href="favicon.ico" type="image/x-icon" />
	<?php include_once("inc/common/css-js.php"); ?>
</head>

<body>
	<?php include("inc/common/header.php") ?>
	<div class="page-content">
		<?php include("inc/common/sidebar.php") ?>
		<div class="content-wrapper">
			<div class="page-header">
				<div class="breadcrumb-line breadcrumb-line-light header-elements-md-inline">
					<div class="d-flex">
						<div class="breadcrumb">
							<a href="home.php" class="breadcrumb-item"><i class="icon-home2 mr-2"></i> Home</a>
							<a href="#" class="breadcrumb-item"> Settings</a>
							<span class="breadcrumb-item active">Error Log</span>
						</div>
					</div>
				</div>
			</div>

			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">Error Log</h6>
						<div class="header-elements">
							<div class="list-icons"><a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a></div>
						</div>
					</div>
					<div class="card-body pt-2">
						<form method="get" action="error_log_view.php">
							<div class="form-group row pl-2 mb-0">
								<div class="col-md-2">
									<div class="form-group">
										<label>Month</label>
										<select name="month" class="form-control">
											<?php foreach ($months as $m) {
												echo '<option value="' . $m . '"' . ($m == $month ? ' selected' : '') . '>' . date('M Y', strtotime($m . '-01')) . '</option>';
											} ?>
										</select>
									</div>
								</div>
								<div class="col-md-3">
									<div class="form-group">
										<label>Show</label>
										<select name="type" class="form-control">
											<option value="">All (<?php echo count($all); ?>)</option>
											<?php foreach ($types as $k => $v) {
												echo '<option value="' . $k . '"' . ($k === $type ? ' selected' : '') . '>' . $v . ' (' . $count[$k] . ')</option>';
											} ?>
										</select>
									</div>
								</div>
								<div class="col-md-4">
									<div class="form-group">
										<label>Search</label>
										<input type="text" class="form-control" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Page / User / Message">
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label class="d-block">&nbsp;</label>
										<button type="submit" class="btn btn-custom">Show</button>
									</div>
								</div>
							</div>
						</form>
						<hr class="mt-0 mb-1">
						<div class="table-responsive">
							<table class="table table-xs table-hover table-bordered mt-0">
								<thead>
									<tr class="bg-table-header"><th>#</th><th>Time</th><th>Type</th><th>Page</th><th>User</th><th>What happened</th><th>Place in the code</th></tr>
								</thead>
								<tbody>
									<?php
									foreach (array_slice($rows, 0, LOG_ROWS) as $n => $r) {
										echo '<tr><td>' . ($n + 1) . '</td><td class="text-nowrap">' . date('d-m-Y h:i:s A', strtotime($r['time'])) . '</td><td><span class="badge ' . $badge[$r['type']] . '">' . $r['type'] . '</span></td>
											<td>' . htmlspecialchars($r['page']) . '</td><td>' . htmlspecialchars(trim(preg_replace('/^user \S+/', '', $r['user'])) ?: '-') . '</td>
											<td style="word-break:break-word;">' . htmlspecialchars($r['text']) . '</td><td class="text-muted small">' . htmlspecialchars($r['where']) . '</td></tr>';
									}
									if (count($rows) == 0) {
										echo '<tr><td colspan="7" class="text-center">Nothing recorded for this search</td></tr>';
									}
									?>
								</tbody>
							</table>
						</div>
						<?php if (count($rows) > LOG_ROWS) { ?>
							<div class="small text-muted pt-1">Newest <?php echo LOG_ROWS; ?> of <?php echo count($rows); ?> shown.</div>
						<?php } ?>
					</div>
				</div>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

</html>
