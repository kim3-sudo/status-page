<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php
require('_guard.php');
adminRequirePermission($db, $adminActor, 'monitors:manage');
try {
  $monitorid = createMonitor($db, $_POST, (int)$_SESSION['id'], time());
  adminFlash($_SESSION, 'success', 'Added monitor ' . $monitorid . '. It will be checked on the next cron run.');
} catch (MonitorValidationException $e) {
  adminKeepInput($_SESSION, 'addmonitor.php', $_POST);
  adminFlash($_SESSION, 'danger', $e->getMessage());
}
adminFinish('monitors');
