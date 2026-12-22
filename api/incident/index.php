<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php
include('../../lib/api.php');
require_once __DIR__ . '/../../lib/incidents.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $principal = apiAuthenticatePrincipal($db, 'incident API');
  if ($principal === null) {
    apiUnauthorized();
    exit;
  }
  if (!apiAllows($db, $principal, 'incidents:read')) {
    apiForbidden();
    exit;
  }
  $userid = $principal->userId;

  header('Content-Type: application/json; charset=utf-8');
  if (isset($_GET['incident_id'])) {
    $incidentid = (int)$_GET['incident_id'];
    $rows = $db->all('SELECT incident_update_id, incident_update_timestamp, incident_update_status_short, incident_update_description FROM incident_update WHERE incident_update_incident_id = ?', [$incidentid]);
    if ($rows !== []) {
      $data = [];
      foreach ($rows as $row) {
        $data[] = ['incident_id' => $_GET['incident_id'], 'incident_update_id' => $row['incident_update_id'], 'incident_update_timestamp' => $row['incident_update_timestamp'], 'incident_update_status_short' => $row['incident_update_status_short'], 'incident_update_description' => $row['incident_update_description']];
      }
    } else {
      $data = ['responsecode' => 'Success', 'message' => 'No data'];
    }
    echo json_encode($data);
  } else {
    $rows = $db->all('SELECT incident_id, incident_date, incident_description, incident_status_short FROM incident');
    // incident_describes_ids was a comma-separated column. Clients still read it,
    // so it is rebuilt from incident_service.
    $services = [];
    foreach ($db->all('SELECT incident_id, service_id FROM incident_service ORDER BY incident_id, service_id') as $membership) {
      $services[(int)$membership['incident_id']][] = (int)$membership['service_id'];
    }
    if ($rows !== []) {
      $data = [];
      foreach ($rows as $row) {
        $ids = $services[(int)$row['incident_id']] ?? [];
        $data[] = ['incident_id' => $row['incident_id'], 'incident_date' => $row['incident_date'], 'incident_description' => $row['incident_description'], 'incident_status_short' => $row['incident_status_short'], 'incident_describes_ids' => implode(',', $ids)];
      }
    } else {
      $data = ['responsecode' => 'Success', 'message' => 'No data'];
    }
    echo json_encode($data);
  }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $principal = apiAuthenticatePrincipal($db, 'incident API');
  if ($principal === null) {
    apiUnauthorized();
    exit;
  }
  if (!apiAllows($db, $principal, 'incidents:write')) {
    apiForbidden();
    exit;
  }
  $userid = $principal->userId;

  header('Content-Type: application/json; charset=utf-8');
  if (!isset($_POST['type'])) {
    writeToLog($db, 'Bad request (missing type) when POSTing to /api/incident endpoint', $userid);
    http_response_code(400);
    echo json_encode(['responsecode' => 'Bad Request', 'message' => 'Missing type']);
  } elseif ($_POST['type'] !== 'incident') {
    writeToLog($db, 'Bad request (wrong type) when POSTing to /api/incident endpoint', $userid);
    http_response_code(400);
    echo json_encode(['responsecode' => 'Bad Request', 'message' => 'Wrong or unexpected type']);
  } else {
    try {
      $incidentid = createIncident($db, [
        'title' => $_POST['incident_description'] ?? '',
        'status' => $_POST['incident_status'] ?? '',
        'update' => $_POST['incident_update'] ?? '',
        'severity' => $_POST['outage_severity'] ?? '',
        'services' => $_POST['affected_services'] ?? [],
      ], $siteZone, $userid);
      $data = ['incident_id' => $incidentid, 'incident_description' => $_POST['incident_description'], 'incident_status' => $_POST['incident_status'], 'outage_severity' => $_POST['outage_severity'], 'affected_services' => implode(',', array_map('intval', (array)$_POST['affected_services']))];
      echo json_encode($data);
    } catch (IncidentValidationException $e) {
      http_response_code(400);
      echo json_encode(['responsecode' => 'Bad Request', 'message' => $e->getMessage()]);
    }
  }
} else {
  http_response_code(405);
  die('Method Not Allowed');
}
