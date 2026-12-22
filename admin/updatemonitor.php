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
  updateMonitor($db, (int)($_POST['monitor_id'] ?? 0), $_POST, (int)$_SESSION['id'], time());
  adminFlash($_SESSION, 'success', 'Saved the monitor. The new settings apply from the next check.');
} catch (MonitorValidationException $e) {
  // The edit form stays open with what was typed, so the admin can correct it.
  adminKeepInput($_SESSION, 'updatemonitor.php', $_POST);
  adminFlash($_SESSION, 'danger', $e->getMessage());
}
adminFinish('monitors');
