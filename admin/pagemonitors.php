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
?>
<div class="container collapse notransition" id="monitors" data-bs-parent="#adminpanels">
  <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
  <h1 class="my-3">Monitors</h1>
  <p>A monitor checks an address over HTTP(S) on a schedule. When it fails, or answers slowly, the service it reports on is marked degraded or down, and the monitor's owner gets an email. A monitor needs cron to run: see the README for the <code>monitor-run.php</code> line.</p>
  <?php
  $monitorlastrun = (int)$db->value('SELECT COUNT(*) FROM monitors WHERE monitor_last_checked IS NOT NULL');
  ?>
  <p class="text-muted small"><?=$monitorlastrun > 0 ? 'Monitors have run checks on this site.' : 'No monitor has run a check yet. If cron is not set up, nothing will be checked.'?></p>

  <details class="rounded border p-3 my-3">
    <summary class="fw-semibold">Add a monitor</summary>
    <div class="mt-3">
<?php
echo renderMonitorForm(
  'addmonitor.php',
  'add-',
  [],
  $db->all('SELECT service_id, service_name FROM services ORDER BY service_name'),
  monitorOwnerChoices($db),
  (int)$_SESSION['id']
);
?>
    </div>
  </details>

  <div class="table-responsive">
  <table class="table table-striped table-hover align-middle">
    <thead>
      <tr>
        <th scope="col">Monitor</th>
        <th scope="col">Service</th>
        <th scope="col">State</th>
        <th scope="col">Last check</th>
        <th scope="col">Edit or delete</th>
      </tr>
    </thead>
    <tbody>
<?php
$monitorrows = monitorListRows($db);
$servicechoices = $db->all('SELECT service_id, service_name FROM services ORDER BY service_name');
$ownerchoices = monitorOwnerChoices($db);
if ($monitorrows === []) {
  echo '<tr><td colspan="5">No monitors yet.</td></tr>';
}
foreach ($monitorrows as $monitor) {
  $id = (int)$monitor['monitor_id'];
  $state = (string)$monitor['monitor_state'];
  $stateclass = $state === 'MAJ' ? 'text-danger' : ($state === 'DEG' ? 'text-warning' : '');
  $owner = trim((string)$monitor['user_first_name'] . ' ' . (string)$monitor['user_last_name']);
  $last = $monitor['monitor_last_checked'] !== null
    ? epochToSiteLocal((int)$monitor['monitor_last_checked'], $siteZone)->format('Y-m-d H:i T') . ' · ' . ($monitor['monitor_last_error'] !== null ? e((string)$monitor['monitor_last_error']) : 'passed') . ($monitor['monitor_last_latency_ms'] !== null ? ' · ' . (int)$monitor['monitor_last_latency_ms'] . ' ms' : '')
    : 'Not checked yet';
?>
      <tr>
        <td>
          <strong><?=e((string)$monitor['monitor_name'])?></strong><br>
          <small class="text-muted text-break"><?=e((string)$monitor['monitor_url'])?></small><br>
          <small class="text-muted">Alerts: <?=$owner !== '' ? e($owner) : 'nobody'?><?=dbBool($monitor['monitor_enabled']) ? '' : ' · checking is off'?><?=$monitor['monitor_incident_mode'] === 'auto' ? ' · marks the status page' : ' · notify only'?></small>
        </td>
        <td><?=e((string)$monitor['service_name'])?></td>
        <td class="<?=$stateclass?>"><?=e(monitorStateLabel($state))?></td>
        <td><small><?=$last?></small></td>
        <td>
          <details>
            <summary>Edit</summary>
            <div class="mt-2">
<?php
echo renderMonitorForm('updatemonitor.php', 'edit' . $id . '-', $monitor, $servicechoices, $ownerchoices, (int)$_SESSION['id']);
?>
            </div>
          </details>
          <form action="deletemonitor.php" method="post" class="mt-2">
            <input type="hidden" name="monitor_id" value="<?=$id?>">
            <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Delete monitor <?=e((string)$monitor['monitor_name'])?>">Delete</button>
          </form>
        </td>
      </tr>
<?php } ?>
    </tbody>
  </table>
  </div>
</div>
