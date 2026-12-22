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
  $incidentid = scheduleMaintenance($db, [
    'title' => str_replace('<p>&nbsp;</p>', '', (string)($_POST['plannedmaintenancedescription'] ?? '')),
    'message' => str_replace('<p>&nbsp;</p>', '', (string)($_POST['plannedmaintenancemessage'] ?? '')),
    'start' => $_POST['plannedmaintenancestart'] ?? '',
    'end' => $_POST['plannedmaintenanceend'] ?? '',
    'services' => $_POST['plannedmaintenanceaffectedservices'] ?? [],
  ], $siteZone, (int)$_SESSION['id']);
  adminFlash($_SESSION, 'success', 'Scheduled planned maintenance ' . $incidentid . ' and set the affected services.');
  adminFinish('overview');
} catch (IncidentValidationException $e) {
  adminKeepInput($_SESSION, 'addplannedmaintenance.php', $_POST);
  adminFlash($_SESSION, 'danger', $e->getMessage());
  adminFinish('plannedmaintenance');
}
