<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php require('_guard.php');
adminRequirePermission($db, $adminActor, 'monitors:manage');
require_once __DIR__ . '/../templates/_monitor_form.php';
$monitorrows = monitorListRows($db);
$servicechoices = $db->all('SELECT service_id, service_name FROM services ORDER BY service_name');
$ownerchoices = monitorOwnerChoices($db);
$monitorlastrun = (int)$db->value('SELECT COUNT(*) FROM monitors WHERE monitor_last_checked IS NOT NULL');
?>
<div class="container collapse notransition" id="monitors" data-bs-parent="#adminpanels">
  <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
  <h1 class="my-3">Monitors</h1>
  <p>A monitor checks an address over HTTP(S) on a schedule. When it fails, or answers slowly, the service it reports on is marked degraded or down, and the monitor's owner gets an email.</p>

<?php if ($monitorlastrun === 0): ?>
  <div class="alert alert-info" role="status">No monitor has run a check yet. If cron is not set up, nothing will be checked. See <a href="#monitorcron">how checks run</a>.</div>
<?php endif; ?>

  <details class="mb-3" id="monitorcron">
    <summary class="fw-semibold">How checks run</summary>
    <div class="mt-2">
      <p>Checks run from cron. Add this line to the crontab:</p>
      <p><code>* * * * *  php /var/www/html/monitor-run.php</code></p>
      <p class="small text-muted mb-0">Each monitor is checked at its own interval, not on every run. The README has more detail.</p>
    </div>
  </details>

  <details class="rounded border p-3 my-3">
    <summary class="fw-semibold">Add a monitor</summary>
    <div class="mt-3">
<?php
echo renderMonitorForm('addmonitor.php', 'add-', [], $servicechoices, $ownerchoices, (int)$_SESSION['id']);
?>
    </div>
  </details>

  <div class="table-responsive">
  <table class="table table-striped table-hover align-middle">
    <caption class="visually-hidden">Monitors, with their state, last check and actions</caption>
    <thead>
      <tr>
        <th scope="col">Monitor</th>
        <th scope="col">Service</th>
        <th scope="col">State</th>
        <th scope="col">Last checked</th>
        <th scope="col">Result</th>
        <th scope="col"><span class="visually-hidden">Actions</span></th>
      </tr>
    </thead>
    <tbody>
<?php
if ($monitorrows === []) {
  echo '<tr><td colspan="6">No monitors yet.</td></tr>';
}
foreach ($monitorrows as $monitor) {
  $id = (int)$monitor['monitor_id'];
  $name = (string)$monitor['monitor_name'];
  $state = (string)$monitor['monitor_state'];
  $stateclass = $state === 'MAJ' ? 'text-danger' : ($state === 'DEG' ? 'text-warning' : '');
  $owner = trim((string)$monitor['user_first_name'] . ' ' . (string)$monitor['user_last_name']);
  $checked = $monitor['monitor_last_checked'] !== null
    ? epochToSiteLocal((int)$monitor['monitor_last_checked'], $siteZone)->format('Y-m-d H:i T')
    : 'Not checked yet';
  if ($monitor['monitor_last_checked'] === null) {
    $result = '<span class="text-muted">None</span>';
  } elseif ($monitor['monitor_last_error'] !== null) {
    $result = '<span class="text-danger">' . e((string)$monitor['monitor_last_error']) . '</span>';
  } else {
    $result = 'Passed';
  }
  if ($monitor['monitor_last_latency_ms'] !== null) {
    $result .= ' <span class="text-muted small">· ' . (int)$monitor['monitor_last_latency_ms'] . ' ms</span>';
  }
?>
      <tr>
        <td>
          <strong><?=e($name)?></strong><br>
          <small class="text-muted text-break"><?=e((string)$monitor['monitor_url'])?></small><br>
          <small class="text-muted">Alerts: <?=$owner !== '' ? e($owner) : 'nobody'?><?=dbBool($monitor['monitor_enabled']) ? '' : ' · checking is off'?><?=$monitor['monitor_incident_mode'] === 'auto' ? ' · marks the status page' : ' · notify only'?></small>
        </td>
        <td><?=e((string)$monitor['service_name'])?></td>
        <td class="<?=$stateclass?>"><?=e(monitorStateLabel($state))?></td>
        <td><small><?=e($checked)?></small></td>
        <td><small><?=$result?></small></td>
        <td class="text-nowrap">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editmonitor<?=$id?>" aria-label="Edit monitor <?=e($name)?>">Edit</button>
          <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deletemonitor<?=$id?>" aria-label="Delete monitor <?=e($name)?>">Delete</button>
        </td>
      </tr>
<?php } ?>
    </tbody>
  </table>
  </div>
<?php
// The edit and delete dialogs sit after the table, one pair per monitor.
foreach ($monitorrows as $monitor) {
  $id = (int)$monitor['monitor_id'];
  $name = (string)$monitor['monitor_name'];
?>
  <div class="modal fade" id="editmonitor<?=$id?>" tabindex="-1" aria-labelledby="editmonitor<?=$id?>label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="editmonitor<?=$id?>label">Edit monitor: <?=e($name)?></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
<?php echo renderMonitorForm('updatemonitor.php', 'edit' . $id . '-', $monitor, $servicechoices, $ownerchoices, (int)$_SESSION['id']); ?>
        </div>
      </div>
    </div>
  </div>
  <div class="modal fade" id="deletemonitor<?=$id?>" tabindex="-1" aria-labelledby="deletemonitor<?=$id?>label" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <form action="deletemonitor.php" method="post">
          <div class="modal-header">
            <h2 class="modal-title fs-5" id="deletemonitor<?=$id?>label">Delete monitor?</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <p>Delete the monitor <strong><?=e($name)?></strong>? Checks stop straight away. Any incident it opened stays open, with a note that monitoring has stopped.</p>
            <input type="hidden" name="monitor_id" value="<?=$id?>">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-danger">Delete monitor</button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php } ?>
</div>
