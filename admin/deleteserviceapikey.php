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
adminRequirePermission($db, $adminActor, 'apikeys:manage');
writeToLog($db, 'Existing service API key is being deleted', $_SESSION['id']);
if (!isset($_POST['keyid'])) {
  writeToLog($db, 'No API key was given to delete', $_SESSION['id']);
  adminFlash($_SESSION, 'danger', 'No API key was chosen, so nothing was deleted.');
  adminFinish('serviceapikeys');
}
$keyid = $_POST['keyid'];
if ($db->tryExecute('DELETE FROM apikeys WHERE apikeys_id = ?', [(int)$keyid])) {
  writeToLog($db, 'Old service API key was deleted', $_SESSION['id']);
  adminFlash($_SESSION, 'success', 'The service API key was deleted.');
} else {
  writeToLog($db, 'Failed to delete existing API key', $_SESSION['id'], 'WARN');
  adminFlash($_SESSION, 'danger', 'The service API key could not be deleted.');
}
adminFinish('serviceapikeys');
