<?php if (!defined('ADMIN_PORTAL')) { http_response_code(404); exit; } ?>
<?php require('_guard.php'); ?>
<?php
// The overview is the default panel. It shows what needs attention now, so the admin does
// not have to open each panel to find out.
$openIncidents = $db->all(
  "SELECT i.incident_id, i.incident_description, st.incident_status_description
   FROM incident i
   LEFT JOIN incident_status st ON st.incident_status_code = i.incident_status_short
   WHERE i.incident_status_short IS NULL OR i.incident_status_short <> 'RES'
   ORDER BY i.incident_id DESC
   LIMIT 10"
);
?>
<div class="container collapse show notransition" id="overview" data-bs-parent="#adminpanels">
  <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
  <h1 class="my-3">Overview</h1>

  <section aria-labelledby="overview-incidents" class="mb-4">
    <h2 class="h5" id="overview-incidents">Open incidents and planned maintenance</h2>
<?php if ($openIncidents === []): ?>
    <p class="text-muted">None. No incident or planned maintenance is open.</p>
<?php else: ?>
    <ul class="list-unstyled">
<?php foreach ($openIncidents as $openIncident): ?>
      <li class="mb-2">
        <strong><?=e((string)$openIncident['incident_description'])?></strong>
        <span class="text-muted">· <?=e((string)($openIncident['incident_status_description'] ?? 'Unknown status'))?></span>
        <a class="ms-2" href="#updateincident">Post an update</a>
      </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
  </section>

<?php if (adminCan($adminActor, 'monitors:manage')):
  // A monitor is overdue when its next check is more than five minutes past. Cron runs
  // monitor-run.php every minute, so a long gap means cron is not running it.
  $enabledMonitors = (int)$db->value('SELECT COUNT(*) FROM monitors WHERE monitor_enabled');
  $overdueMonitors = (int)$db->value('SELECT COUNT(*) FROM monitors WHERE monitor_enabled AND monitor_next_check <= ?', [time() - 300]);
  $troubledMonitors = $db->all(
    "SELECT m.monitor_name, m.monitor_state, s.service_name
     FROM monitors m
     INNER JOIN services s ON s.service_id = m.monitor_service_id
     WHERE m.monitor_enabled AND m.monitor_state IN ('DEG', 'MAJ')
     ORDER BY m.monitor_state, m.monitor_name"
  );
?>
  <section aria-labelledby="overview-monitors" class="mb-4">
    <h2 class="h5" id="overview-monitors">Monitoring</h2>
<?php if ($overdueMonitors > 0): ?>
    <div class="alert alert-warning" role="alert">
      <strong><?=$overdueMonitors?> <?=$overdueMonitors === 1 ? 'monitor is' : 'monitors are'?> overdue for a check.</strong>
      Cron may not be running <code>monitor-run.php</code>, so the status page will not update itself. See the README for the cron line.
    </div>
<?php endif; ?>
<?php if ($enabledMonitors === 0): ?>
    <p class="text-muted">No monitor is checking a service. <a href="#monitors">Add a monitor</a> to have the status page update itself.</p>
<?php elseif ($troubledMonitors === []): ?>
    <p><?=$enabledMonitors === 1 ? 'The checking monitor is not failing.' : 'None of the ' . $enabledMonitors . ' checking monitors is failing.'?></p>
<?php else: ?>
    <p>These monitors are not passing:</p>
    <ul class="list-unstyled">
<?php foreach ($troubledMonitors as $troubled): ?>
      <li class="mb-1 <?=$troubled['monitor_state'] === 'MAJ' ? 'text-danger' : 'text-warning'?>">
        <strong><?=e((string)$troubled['monitor_name'])?></strong>:
        <?=e(monitorStateLabel((string)$troubled['monitor_state']))?> on <?=e((string)$troubled['service_name'])?>
      </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <p class="small mb-0"><a href="#monitors">Open the monitor list</a></p>
  </section>
<?php endif; ?>
</div>
