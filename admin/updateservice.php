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
writeToLog($db, 'Updating service', $_SESSION['id']);
$updateid = $_POST['updateid'];
$updatename = $_POST['updatename'];
$updategroup = $_POST['updategroup'];
$updatedescription = $_POST['updatedescription'];
$updatelink = $_POST['updatelink'];
writeToLog($db, 'Updating service ' . $updateid, $_SESSION['id']);

// Each field is saved separately, as before. Any that fail are named in the message.
$changes = [
  'name' => ['service name', 'UPDATE services SET service_name = ? WHERE service_id = ?', [$updatename, (int)$updateid]],
  'group' => ['service group', 'UPDATE services SET servicegroup_id = ? WHERE service_id = ?', [(int)$updategroup, (int)$updateid]],
  'description' => ['service description', 'UPDATE services SET service_description = ? WHERE service_id = ?', [$updatedescription, (int)$updateid]],
  'link' => ['service link', 'UPDATE services SET service_link = ? WHERE service_id = ?', [$updatelink, (int)$updateid]],
];
$failures = [];
foreach ($changes as $change) {
  [$what, $sql, $params] = $change;
  writeToLog($db, 'Updating ' . $what . ' for service ' . $updateid, $_SESSION['id']);
  if ($db->tryExecute($sql, $params)) {
    writeToLog($db, 'Updated ' . $what . ' for service ' . $updateid, $_SESSION['id']);
  } else {
    writeToLog($db, 'Failed to update ' . $what . ' for service ' . $updateid, $_SESSION['id'], 'WARN');
    $failures[] = $what . ' (' . $db->lastError() . ')';
  }
}

if ($failures === []) {
  adminFlash($_SESSION, 'success', 'Saved the changes to the service.');
} else {
  adminFlash($_SESSION, 'danger', 'Some changes were not saved: ' . implode('; ', $failures) . '.');
}
adminFinish('manageservices');
