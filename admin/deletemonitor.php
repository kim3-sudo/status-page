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
if (deleteMonitor($db, (int)($_POST['monitor_id'] ?? 0), (int)$_SESSION['id'], $siteZone, time())) {
  echo '<p>Deleted the monitor. Any open incident it created stays open, with a note that monitoring has stopped.</p>';
} else {
  echo '<p class="text-danger">That monitor does not exist.</p>';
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
