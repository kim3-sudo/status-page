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
?>
<div class="d-flex flex-row">
  <div class="container">
    <div class="row">
      <div class="col">
<?php
$updateuserid = $_POST['updateuserid'];
$updateuserfirstname = $_POST['updateuserfirstname'];
$updateuserlastname = $_POST['updateuserlastname'];
$updateuseremail = $_POST['updateuseremail'];

$refusal = adminUserActionError($db, $adminActor, (int)$updateuserid, false);
if ($refusal !== null) {
  writeToLog($db, 'Refused user update for ID ' . $updateuserid . ': ' . $refusal, $adminActor->userId, 'WARN');
  echo '<p>Error: ' . e($refusal) . '</p>';
  echo '<a href="./" class="btn btn-primary">Admin Portal</a> <button class="btn btn-secondary" data-history-back>Go Back</button>';
  echo '</div></div></div></div>';
  include('../templates/_footer.php');
  exit;
}

writeToLog($db, 'Updating user first name for ID ' . $updateuserid, $_SESSION['id']);
if ($db->tryExecute('UPDATE users SET user_first_name = ? WHERE user_id = ?', [$updateuserfirstname, (int)$updateuserid])) {
  echo '<p>Updated first name</p>';
  writeToLog($db, 'Updated ' . $updateuserid . ' first name to ' . $updateuserfirstname, $_SESSION['id']);
} else {
  echo '<p>Error: ' . e($db->lastError()) . '</p>';
  writeToLog($db, 'Failed to update ' . $updateuserid . ' first name to ' . $updateuserfirstname, $_SESSION['id']);
}
?>
<?php
writeToLog($db, 'Updating user last name for ID ' . $updateuserid, $_SESSION['id']);
if ($db->tryExecute('UPDATE users SET user_last_name = ? WHERE user_id = ?', [$updateuserlastname, (int)$updateuserid])) {
  echo '<p>Updated last name</p>';
  writeToLog($db, 'Updated ' . $updateuserid . ' last name to ' . $updateuserlastname, $_SESSION['id']);
} else {
  echo '<p>Error: ' . e($db->lastError()) . '</p>';
  writeToLog($db, 'Failed to update ' . $updateuserid . ' last name to ' . $updateuserlastname, $_SESSION['id']);
}
?>
<?php
writeToLog($db, 'Updating user email name for ID ' . $updateuserid, $_SESSION['id']);
if ($db->tryExecute('UPDATE users SET user_email = ? WHERE user_id = ?', [$updateuseremail, (int)$updateuserid])) {
  echo '<p>Updated email address</p>';
  writeToLog($db, 'Updated ' . $updateuserid . ' email to ' . $updateuseremail, $_SESSION['id']);
} else {
  echo '<p>Error: ' . e($db->lastError()) . '</p>';
  writeToLog($db, 'Failed to update ' . $updateuserid . ' email to ' . $updateuseremail, $_SESSION['id']);
}
?>
<?php
if (adminCan($adminActor, 'users:credentials')) {
  writeToLog($db, 'Credentials permission is held, so a password may be set', $_SESSION['id']);
  if (($_POST['updateuserpassword'] ?? '') !== '') {
    writeToLog($db, 'Password update by admin is not blank, so setting new one', $_SESSION['id']);
    $newhash = password_hash($_POST['updateuserpassword'], PASSWORD_DEFAULT);
    if ($db->tryExecute('UPDATE users SET user_password = ? WHERE user_id = ?', [$newhash, (int)$updateuserid])) {
      writeToLog($db, 'Password for user ' . $updateuserid . ' was updated', $_SESSION['id']);
      echo '<p>Updated password as administrator</p>';
    } else {
      echo '<p>Error: ' . e($db->lastError()) . '</p>';
      writeToLog($db, 'Failed to update ' . $updateuserid . ' password', $_SESSION['id']);
    }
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
