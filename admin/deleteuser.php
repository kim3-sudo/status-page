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
adminRequirePermission($db, $adminActor, 'users:manage');
writeToLog($db, 'Deleting user', $_SESSION['id']);
$deleteuserid = $_POST['deleteuserid'];
$refusal = adminUserActionError($db, $adminActor, (int)$deleteuserid, true);
if ($refusal !== null) {
  writeToLog($db, 'Refused to delete user ' . $deleteuserid . ': ' . $refusal, $adminActor->userId, 'WARN');
  adminFlash($_SESSION, 'danger', $refusal);
} elseif ($db->tryExecute('DELETE FROM users WHERE user_id = ?', [(int)$deleteuserid])) {
  writeToLog($db, 'Deleted the user', $_SESSION['id']);
  adminFlash($_SESSION, 'success', 'Deleted the user.');
} else {
  writeToLog($db, 'Failed to delete the user', $_SESSION['id']);
  adminFlash($_SESSION, 'danger', 'Could not delete the user: ' . $db->lastError());
}
adminFinish('adminuser');
