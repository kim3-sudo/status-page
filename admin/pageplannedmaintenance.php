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
  <div class="container collapse notransition" id="plannedmaintenance" data-bs-parent="#adminpanels">
    <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
    <h1 class="my-3">Planned Maintenance</h1>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#messagestylemodal">View Style Guide and Examples</button>
    <form action="addplannedmaintenance.php" method="post">
      <div class="mb-3">
        <label for="plannedmaintenancestart" class="form-label">Planned Maintenance Start<span class="required">*</span></label>
        <input type="datetime-local" id="plannedmaintenancestart" name="plannedmaintenancestart" class="form-control" required>
      </div>
      <div class="mb-3">
        <label for="plannedmaintenanceend" class="form-label">Planned Maintenance End<span class="required">*</span></label>
        <input type="datetime-local" id="plannedmaintenanceend" name="plannedmaintenanceend" class="form-control" required>
      </div>
      <div class="mb-3">
        <label for="plannedmaintenancedescription" class="form-label">Planned Maintenance Description<span class="required">*</span></label>
        <input type="text" id="plannedmaintenancedescription" name="plannedmaintenancedescription" maxlength="255" class="form-control" placeholder="Planned Maintenance: Network Maintenance..." required>
      </div>
      <div class="mb-3">
        <label for="plannedmaintenancemessage" class="form-label">Planned Maintenance Message<span class="required">*</span></label>
        <textarea id="plannedmaintenancemessage" name="plannedmaintenancemessage" maxlength="2000" class="form-control quill d-none" required>A maintenance window has been planned for [month?] [day?], [year?] between [hour?]:[min?] [AM/PM]? and [hour?]:[min?] [AM/PM?]. During this time, [some?] services may be unavailable as we [what?]. If you have any questions about this maintenance, please contact <a href="mailto:">[who?]</a>.</textarea>
        <div class="alert alert-warning d-none" role="alert" id="plannedmaintenanceplaceholderwarning">
          <b>WARNING: It appears you might have a placeholder in your incident description.</b><br>Placeholders are marked with square brackets and question marks, like [this?]. Did you replace all of the placeholders yet?
        </div>
      </div>
      <fieldset class="mb-3" aria-describedby="plannedmaintenanceaffectedhint">
        <legend class="form-label fs-6">Affected Services<span class="required">*</span></legend>
        <p class="form-text" id="plannedmaintenanceaffectedhint">Choose at least one service.</p>
<?php
$servicegroupsql = 'SELECT servicegroups.servicegroup_id, servicegroups.servicegroup_name FROM servicegroups ORDER BY servicegroup_name ASC';
$servicegroupresult = $db->all($servicegroupsql);
if ($servicegroupresult !== []) {
  echo '<div class="accordion" id="addpmservices">';
  foreach ($servicegroupresult as $servicegrouprow) {
    echo '<div class="accordion-item">';
    echo '<h2 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#sgp' . e($servicegrouprow['servicegroup_id']) . '-collapse" aria-expanded="true" aria-controls="sgp' . e($servicegrouprow['servicegroup_id']) . '-collapse">';
    echo e($servicegrouprow['servicegroup_name']);
    echo '</button></h2>';
    echo '<div id="sgp' . e($servicegrouprow['servicegroup_id']) . '-collapse" class="accordion-collapse collapse show">';
    echo '<div class="accordion-body">';
    $servicesql = 'SELECT service_id, servicegroups.servicegroup_name, service_name FROM services INNER JOIN servicegroups ON services.servicegroup_id = servicegroups.servicegroup_id WHERE servicegroups.servicegroup_id = ' . e($servicegrouprow['servicegroup_id']) . ' ORDER BY servicegroups.servicegroup_name ASC';
    $serviceresult = $db->all($servicesql);
    if ($serviceresult !== []) {
      foreach ($serviceresult as $servicerow) {
        echo '<div class="form-check"><input class="form-check-input" type="checkbox" value="' . e($servicerow['service_id']) . '" id="serviceupdatecheck' . e($servicerow['service_id']) . '" name="plannedmaintenanceaffectedservices[]"><label class="form-check-label" for="serviceupdatecheck' . e($servicerow['service_id']) . '">' . e($servicerow['service_name']) . '</label></div>';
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
      <button class="btn btn-primary" type="submit">Submit</button>
    </form>
  </div>
