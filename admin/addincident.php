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
  $incidentid = createIncident($db, [
    'title' => $_POST['addincidentdescription'] ?? '',
    'status' => $_POST['addincidentstatus'] ?? '',
    'update' => str_replace('<p>&nbsp;</p>', '', (string)($_POST['addincidentupdatedescription'] ?? '')),
    'severity' => $_POST['outageseverity'] ?? '',
    'services' => $_POST['affectedservices'] ?? [],
    'start' => $_POST['starttimestamp'] ?? '',
  ], $siteZone, (int)$_SESSION['id']);
  adminFlash($_SESSION, 'success', 'Created incident ' . $incidentid . ' and set the affected services.');
  adminFinish('overview');
} catch (IncidentValidationException $e) {
  adminKeepInput($_SESSION, 'addincident.php', $_POST);
  adminFlash($_SESSION, 'danger', $e->getMessage());
  adminFinish('addincident');
}
