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
<?php
require('_guard.php');
adminRequirePermission($db, $adminActor, 'services:write');
include('../templates/_header.php');
writeToLog($db, 'Deleting service', $_SESSION['id']);
?>
<div class="d-flex flex-row">
  <div class="container">
    <div class="row">
      <div class="col">
<?php
$deleteserviceid = (int)($_POST['deleteserviceid'] ?? 0);
writeToLog($db, 'Deleting service ' . $deleteserviceid, $_SESSION['id']);
// Incident history refers to the service. Deleting it would lose that history, so refuse.
if ((int)$db->value('SELECT COUNT(*) FROM monitors WHERE monitor_service_id = ?', [$deleteserviceid]) > 0) {
  writeToLog($db, 'Refused to delete service ' . $deleteserviceid . ': a monitor reports on it', $_SESSION['id'], 'WARN');
  echo '<p class="text-danger">A monitor reports on this service, so it cannot be deleted. Delete or change the monitor first.</p>';
} elseif ((int)$db->value('SELECT COUNT(*) FROM incident_service WHERE service_id = ?', [$deleteserviceid]) > 0) {
  writeToLog($db, 'Refused to delete service ' . $deleteserviceid . ': it has incident history', $_SESSION['id'], 'WARN');
  echo '<p class="text-danger">This service appears in incident history, so it cannot be deleted. Its history would lose its meaning.</p>';
} else {
  $db->execute('DELETE FROM services WHERE service_id = ?', [$deleteserviceid]);
  writeToLog($db, 'Deleted the service', $_SESSION['id']);
  echo '<p>Deleted service</p>';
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
