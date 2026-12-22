<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php
require('_guard.php');
adminRequirePermission($db, $adminActor, 'incidents:write');
require_once __DIR__ . '/../lib/incidents.php';
try {
  addIncidentUpdate($db, (int)($_POST['existingincident'] ?? 0), [
    'status' => $_POST['existingincidentstatus'] ?? '',
    'update' => str_replace('<p>&nbsp;</p>', '', (string)($_POST['existingincidentupdate'] ?? '')),
    'timestamp' => $_POST['updatetimestamp'] ?? '',
  ], $siteZone, (int)$_SESSION['id']);
  adminFlash($_SESSION, 'success', 'Incident update added successfully.');
  adminFinish('overview');
} catch (IncidentValidationException $e) {
  adminKeepInput($_SESSION, 'updateincident.php', $_POST);
  adminFlash($_SESSION, 'danger', $e->getMessage());
  adminFinish('updateincident');
}
