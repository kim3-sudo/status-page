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
if (deleteMonitor($db, (int)($_POST['monitor_id'] ?? 0), (int)$_SESSION['id'], $siteZone, time())) {
  adminFlash($_SESSION, 'success', 'Deleted the monitor. Any open incident it created stays open, with a note that monitoring has stopped.');
} else {
  adminFlash($_SESSION, 'danger', 'That monitor does not exist, so nothing was deleted.');
}
adminFinish('monitors');
