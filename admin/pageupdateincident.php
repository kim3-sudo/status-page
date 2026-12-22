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
  <div class="container collapse notransition" id="updateincident" data-bs-parent="#adminpanels">
    <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
    <h1 class="my-3">Update an incident</h1>
    <button type="button" class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#messagestylemodal">View Style Guide and Examples</button>
    <form action="updateincident.php" method="post">
      <div class="mb-3">
        <label for="existingincident" class="form-label">Existing Incident<span class="required">*</span></label>
        <select id="existingincident" name="existingincident" class="form-control" required>
          <option selected disabled>Select one...</option>
<?php
$incidentsql = "SELECT incident_id, incident_date, incident_description FROM incident WHERE incident_status_short != 'RES'";
$incidentresult = $db->all($incidentsql);
if ($incidentresult !== []) {
  foreach ($incidentresult as $incidentrow) {
    echo '<option value="' . e($incidentrow['incident_id']) . '">' . e($incidentrow['incident_date']) . ' - ' . e($incidentrow['incident_description']) . '</option>';
  }
} else {
  echo '<option disabled>No open incidents</option>';
}
?>
        </select>
      </div>
      <div class="mb-3">
        <label for="existingincidentupdate" class="form-label">Incident Update<span class="required">*</span></label>
        <textarea maxlength="2000" class="form-control quill d-none" id="existingincidentupdate" name="existingincidentupdate" placeholder="We are investigating the issue with...">We have implemented a fix and have determined that the [issue?] has been resolved. Users who continue to have issues should contact the help desk for further assistance. We apologize for this disruption in service, and we appreciate your patience and understanding. We will continue to work and improve to make sure this doesn't happen again.</textarea>
        <div class="alert alert-warning d-none" role="alert" id="existingincidentplaceholderwarning">
          <b>WARNING: It appears you might have a placeholder in your incident description.</b><br>Placeholders are marked with square brackets and question marks, like [this?]. Did you replace all of the placeholders yet?
        </div>
      </div>
      <div class="mb-3">
        <label for="existingincidentstatus" class="form-label">Incident Status<span class="required">*</span></label>
        <select id="existingincidentstatus" name="existingincidentstatus" class="form-control" required>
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
        <p class="text-muted"><small>The incident will remain open and will count against uptime until marked as resolved.</small></p>
      </div>
      <div class="mb-3">
        <label for="updatetimestamp" class="form-label">Update Timestamp</label>
        <input type="datetime-local" id="updatetimestamp" name="updatetimestamp" class="form-control">
        <p class="text-muted"><small>Optional. If no timestamp is provided, the current timestamp will be used.</small></p>
      </div>
      <button type="submit" class="btn btn-primary">Submit</button>
    </form>
    <p class="form-text">On submit, an incident update will be issued. If the incident is resolved, the incident itself will also be marked as resolved, all affected services will be marked as operational, and uptime will be marked back as <em>up</em>.</p>
  </div>
