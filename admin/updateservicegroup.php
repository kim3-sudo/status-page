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
writeToLog($db, 'Updating service group', $_SESSION['id']);
$updateservicegroupid = $_POST['updateservicegroupid'];
$updateservicegroupname = $_POST['updateservicegroupname'];
writeToLog($db, 'Updating service group ' . $updateservicegroupid, $_SESSION['id']);
if ($db->tryExecute('UPDATE servicegroups SET servicegroup_name = ? WHERE servicegroup_id = ?', [$updateservicegroupname, (int)$updateservicegroupid])) {
  writeToLog($db, 'Updated service group name to ' . $updateservicegroupname, $_SESSION['id']);
  adminFlash($_SESSION, 'success', 'Saved the service group.');
} else {
  writeToLog($db, 'Failed to update service group name', $_SESSION['id'], 'NERR');
  adminFlash($_SESSION, 'danger', 'Could not save the service group: ' . $db->lastError());
}
adminFinish('managegroups');
