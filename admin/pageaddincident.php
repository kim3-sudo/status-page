<?php if (!defined('ADMIN_PORTAL')) { http_response_code(404); exit; } ?>
<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Permission is hereby granted, free of charge, to any person obtaining a copy of 
  this software and associated documentation files (the “Software”), to deal in 
  the Software without restriction, including without limitation the rights to 
  use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies 
  of the Software, and to permit persons to whom the Software is furnished to do 
  so, subject to the following conditions:

  The above copyright notice and this permission notice shall be included in all 
  copies or substantial portions of the Software.

  THE SOFTWARE IS PROVIDED “AS IS”, WITHOUT WARRANTY OF ANY KIND, EXPRESS OR 
  IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, 
  FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE 
  AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER 
  LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, 
  OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE 
  SOFTWARE.
*/
?>
<?php require('_guard.php');
adminRequirePermission($db, $adminActor, 'incidents:write'); ?>
  <div class="container collapse show notransition" id="addincident" data-bs-parent="#adminpanels">
    <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
    <h1 class="my-3">Add an incident</h1>
    <button type="button" class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#messagestylemodal">View Style Guide and Examples</button>
    <form action="addincident.php" method="post">
      <div class="mb-3">
        <label for="addincidentdescription" class="form-label">Incident Description<span class="required">*</span></label>
        <input type="text" class="form-control" id="addincidentdescription" name="addincidentdescription" aria-describedby="addincidentdescriptionhelp" maxlength="255" required placeholder="Wireless Connectivity Issue">
        <p id="addincidentdescriptionhelp" class="form-text">This is the incident's headline.</p>
      </div>
      <div class="mb-3">
        <label for="addincidentupdatedescription" class="form-label">Incident Update<span class="required">*</span></label>
        <textarea class="form-control quill d-none" id="addincidentupdatedescription" name="addincidentupdatedescription" aria-describedby="addincidentupdatehelp" maxlength="2000" required placeholder="We have identified an issue with...">We have identified an issue with [what?]. When trying to [action?], users may experience [symptoms?]. We are working to identify and recify the issue as quickly as possible. We have not identified a workaround yet but are working to diagnose the issue. We will leave updates here when we learn more information and as we implement fixes.</textarea>
        <p id="addincidentupdatehelp" class="form-text">This is a description of symptoms and resolutions.</p>
        <div class="alert alert-warning d-none" role="alert" id="addincidentplaceholderwarning">
          <b>WARNING: It appears you might have a placeholder in your incident description.</b><br>Placeholders are marked with square brackets and question marks, like [this?]. Did you replace all of the placeholders yet?
        </div>
      </div>
      <fieldset class="mb-3" aria-describedby="addincidentaffectedhint">
        <legend class="form-label fs-6">Affected Services<span class="required">*</span></legend>
        <p class="form-text" id="addincidentaffectedhint">Choose at least one service.</p>
<?php
$servicegroupsql = 'SELECT servicegroups.servicegroup_id, servicegroups.servicegroup_name FROM servicegroups ORDER BY servicegroup_name ASC';
$servicegroupresult = $db->all($servicegroupsql);
if ($servicegroupresult !== []) {
  echo '<div class="accordion" id="addincidentservices">';
  foreach ($servicegroupresult as $servicegrouprow) {
    echo '<div class="accordion-item">';
    echo '<h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#sg' . e($servicegrouprow['servicegroup_id']) . '-collapse" aria-expanded="true" aria-controls="sg' . e($servicegrouprow['servicegroup_id']) . '-collapse">';
    echo e($servicegrouprow['servicegroup_name']);
    echo '</button></h2>';
    echo '<div id="sg' . e($servicegrouprow['servicegroup_id']) . '-collapse" class="accordion-collapse collapse show">';
    echo '<div class="accordion-body">';
    $servicesql = 'SELECT service_id, servicegroups.servicegroup_name, service_name FROM services INNER JOIN servicegroups ON services.servicegroup_id = servicegroups.servicegroup_id WHERE servicegroups.servicegroup_id = ' . e($servicegrouprow['servicegroup_id']) . ' ORDER BY servicegroups.servicegroup_name ASC';
    $serviceresult = $db->all($servicesql);
    if ($serviceresult !== []) {
      foreach ($serviceresult as $servicerow) {
        echo '<div class="form-check"><input class="form-check-input" type="checkbox" value="' . e($servicerow['service_id']) . '" id="servicecheck' . e($servicerow['service_id']) . '" name="affectedservices[]"><label class="form-check-label" for="servicecheck' . e($servicerow['service_id']) . '">' . e($servicerow['service_name']) . '</label></div>';
      }
    } else {
      echo '<p class="text-muted mb-0">No services in this group</p>';
    }
    echo '</div>';
    echo '</div>';
    echo '</div>';
  }
  echo '</div>';
}
?>
      </fieldset>
      <div class="mb-3">
        <label for="outageseverity" name="outageseverity" class="form-label">Outage Severity<span class="required">*</span></label>
        <select id="outageseverity" name="outageseverity" class="form-control" required>
          <option disabled selected>Select one...</option>
<?php
$severitysql = 'SELECT service_status_code, service_status_description FROM service_status';
$severityresult = $db->all($severitysql);
if ($severityresult !== []) {
  foreach ($severityresult as $severityrow) {
    if ($severityrow['service_status_code'] != 'PLA') {
      echo '<option value="' . e($severityrow['service_status_code']) . '">' . e($severityrow['service_status_description']) . '</option>';
    }
  }
} else {
  echo '<option disabled>No severity status codes fetched</option>';
}
?>
        </select>
      </div>
      <div class="mb-3">
        <label for="addincidentstatus" class="form-label">Incident Status<span class="required">*</span></label>
        <select id="addincidentstatus" name="addincidentstatus" class="form-control" required>
          <option disabled selected>Select one...</option>
<?php
$statussql = 'SELECT incident_status_code, incident_status_description FROM incident_status';
$statusresult = $db->all($statussql);
if ($statusresult !== []) {
  foreach ($statusresult as $statusrow) {
    if ($statusrow['incident_status_code'] != 'PLA') {
      echo '<option value="' . e($statusrow['incident_status_code']) . '">' . e($statusrow['incident_status_description']) . '</option>';
    }
  }
} else {
  echo '<option disabled>No status codes fetched</option>';
}
?>
        </select>
      </div>
      <div class="mb-3">
        <label for="starttimestamp" class="form-label">Start Timestamp</label>
        <input type="datetime-local" id="starttimestamp" name="starttimestamp" class="form-control">
        <p class="text-muted"><small>Optional. If no timestamp is provided, the current timestamp will be used.</small></p>
      </div>
      <button type="submit" class="btn btn-primary">Submit</button>
    </form>
  </div>
