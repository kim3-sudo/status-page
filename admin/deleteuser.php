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
include('../templates/_header.php');
writeToLog($db, 'Deleting user', $_SESSION['id']);
?>
<div class="d-flex flex-row">
  <div class="container">
    <div class="row">
      <div class="col">
<?php
$deleteuserid = $_POST['deleteuserid'];
$refusal = adminUserActionError($db, $adminActor, (int)$deleteuserid, true);
if ($refusal !== null) {
  writeToLog($db, 'Refused to delete user ' . $deleteuserid . ': ' . $refusal, $adminActor->userId, 'WARN');
  echo '<p>Error: ' . e($refusal) . '</p>';
} else {
  writeToLog($db, 'Deleting user ' . $deleteuserid, $_SESSION['id']);
  if ($db->tryExecute('DELETE FROM users WHERE user_id = ?', [(int)$deleteuserid])) {
    writeToLog($db, 'Deleted the user', $_SESSION['id']);
    echo '<p>Deleted user ' . htmlspecialchars($deleteuserid) . '</p>';
  } else {
    writeToLog($db, 'Failed to delete the user', $_SESSION['id']);
    echo '<p>Error: ' . e($db->lastError()) . '</p>';
  }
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
