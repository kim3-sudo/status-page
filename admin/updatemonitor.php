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
include('../templates/_header.php');
?>
<div class="d-flex flex-row">
  <div class="container">
    <div class="row">
      <div class="col">
<?php
try {
  updateMonitor($db, (int)($_POST['monitor_id'] ?? 0), $_POST, (int)$_SESSION['id'], time());
  echo '<p>Saved the monitor. The new settings apply from the next check.</p>';
} catch (MonitorValidationException $e) {
  echo '<p class="text-danger">' . e($e->getMessage()) . '</p>';
}
?>
      <a href="./" class="btn btn-primary">Admin Portal</a>
      <button class="btn btn-secondary" data-history-back>Go Back</button>
      </div>
    </div>
  </div>
</div>
<?php
include('../templates/_footer.php');
?>
