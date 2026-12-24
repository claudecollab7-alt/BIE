<?php
// 2026-12-24 new screen - Settings > Daily Check: odd records in one place (stock below zero, wrong totals, discount above the limit, ...)
// admin only; it only reads. The checks are in inc/common/daily_check.php
ob_start();
session_start();

require_once("inc/common/userclass.php");
require_once("inc/common/daily_check.php");

isAdmin();
if (!fnTaskIsAdmin()) {
	fnAccessDenied(false);
}

$conn = new dbconnect();
$dbconn = new dbhandler();	// header.php uses it

$day = function ($k, $default) {
	$d = isset($_GET[$k]) ? DateTime::createFromFormat('!Y-m-d', (string)$_GET[$k]) : false;
	return $d ? $d->format('Y-m-d') : $default;
};
$from = $day('from_date', date('Y-m-d', strtotime('-7 days')));
$to = $day('to_date', date('Y-m-d'));

define('DC_ROWS', 200);	// rows shown per check
$checks = array();
foreach (fnDailyChecks() as $c) {
	$c['error'] = false;
	$c['rows'] = array();
	try {
		$args = array();
		if (strpos($c['sql'], ':from') !== false) {
			$args = array(':from' => $from, ':to' => $to);
		}
		$st = $conn->prepare($c['sql']);
		$st->execute($args);
		$c['rows'] = $st->fetchAll(PDO::FETCH_ASSOC);
	} catch (Exception $e) {
		fnLogError($e, 'daily check: ' . $c['title']);
		$c['error'] = true;
	}
	$checks[] = $c;
}
$errors = fnLogCount(date('Y-m-d', strtotime('-7 days')));
?>
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
	<title><?php echo PAGE_TITLE; ?> - Daily Check</title>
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
							<span class="breadcrumb-item active">Daily Check</span>
						</div>
					</div>
				</div>
			</div>

			<div class="content pt-0">
				<div class="card">
					<div class="card-header bg-pgheader text-white header-elements-inline">
						<h6 class="card-title">Daily Check</h6>
						<div class="header-elements">
							<div class="list-icons"><a class="list-icons-item" href="home.php" title="Home"><i class="icon-home2 mr-2"></i></a></div>
						</div>
					</div>
					<div class="card-body pt-2">
						<form method="get" action="daily_check.php">
							<div class="form-group row pl-2 mb-0">
								<div class="col-md-2">
									<div class="form-group">
										<label>From Date</label>
										<input type="date" name="from_date" class="form-control" value="<?php echo $from; ?>">
									</div>
								</div>
								<div class="col-md-2">
									<div class="form-group">
										<label>To Date</label>
										<input type="date" name="to_date" class="form-control" value="<?php echo $to; ?>">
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
						<table class="table table-xs table-hover table-bordered mt-0">
							<thead>
								<tr class="bg-table-header"><th>Check</th><th>What it means</th><th class="text-center">Found</th></tr>
							</thead>
							<tbody>
								<?php foreach ($checks as $i => $c) {
									$n = count($c['rows']);
									echo '<tr><td>' . ($n > 0 ? '<a href="#check' . $i . '">' . $c['title'] . '</a>' : $c['title']) . '</td><td class="text-muted">' . $c['note'] . '</td><td class="text-center">'
										. ($c['error'] ? '<span class="badge bg-grey">Could not run</span>' : '<span class="badge ' . ($n > 0 ? 'bg-danger' : 'bg-success') . '">' . $n . '</span>') . '</td></tr>';
								} ?>
								<tr>
									<td><a href="error_log_view.php">Errors in the last 7 days</a></td>
									<td class="text-muted">Pages that stopped and saves that failed. Refused saves are not counted.</td>
									<td class="text-center"><span class="badge <?php echo $errors > 0 ? 'bg-danger' : 'bg-success'; ?>"><?php echo $errors; ?></span></td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>

				<?php foreach ($checks as $i => $c) {
					if (count($c['rows']) == 0) {
						continue;
					}
					$cols = array_diff(array_keys($c['rows'][0]), array('url'));
				?>
					<div class="card" id="check<?php echo $i; ?>">
						<div class="card-header py-2"><h6 class="card-title mb-0"><?php echo $c['title']; ?> <span class="badge bg-danger ml-1"><?php echo count($c['rows']); ?></span></h6></div>
						<div class="card-body pt-0 table-responsive">
							<table class="table table-xs table-hover table-bordered">
								<thead>
									<tr class="bg-table-header"><?php foreach ($cols as $k) {
										echo '<th>' . $k . '</th>';
									} ?></tr>
								</thead>
								<tbody>
									<?php foreach (array_slice($c['rows'], 0, DC_ROWS) as $r) {
										echo '<tr>';
										foreach ($cols as $x => $k) {
											$v = htmlspecialchars((string)$r[$k]);
											echo '<td>' . ($x == 0 && !empty($r['url']) ? '<a target="_blank" href="' . htmlspecialchars($r['url']) . '">' . $v . '</a>' : $v) . '</td>';
										}
										echo '</tr>';
									} ?>
								</tbody>
							</table>
							<?php if (count($c['rows']) > DC_ROWS) { ?>
								<div class="small text-muted pt-1">First <?php echo DC_ROWS; ?> shown. Choose fewer days to see the rest.</div>
							<?php } ?>
						</div>
					</div>
				<?php } ?>
			</div>
			<?php include("inc/common/footer.php") ?>
		</div>
	</div>
</body>

</html>
