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
$updateuserid = $_POST['updateuserid'];
$updateuserfirstname = $_POST['updateuserfirstname'];
$updateuserlastname = $_POST['updateuserlastname'];
$updateuseremail = $_POST['updateuseremail'];

$refusal = adminUserActionError($db, $adminActor, (int)$updateuserid, false);
if ($refusal !== null) {
  writeToLog($db, 'Refused user update for ID ' . $updateuserid . ': ' . $refusal, $adminActor->userId, 'WARN');
  adminFlash($_SESSION, 'danger', $refusal);
  adminFinish('adminuser');
}

// Each detail is saved separately, as before. Any that fail are named in the message.
$details = [
  ['first name', 'UPDATE users SET user_first_name = ? WHERE user_id = ?', [$updateuserfirstname, (int)$updateuserid]],
  ['last name', 'UPDATE users SET user_last_name = ? WHERE user_id = ?', [$updateuserlastname, (int)$updateuserid]],
  ['email address', 'UPDATE users SET user_email = ? WHERE user_id = ?', [$updateuseremail, (int)$updateuserid]],
];
$failures = [];
foreach ($details as [$what, $sql, $params]) {
  writeToLog($db, 'Updating user ' . $what . ' for ID ' . $updateuserid, $_SESSION['id']);
  if ($db->tryExecute($sql, $params)) {
    writeToLog($db, 'Updated ' . $what . ' for user ' . $updateuserid, $_SESSION['id']);
  } else {
    writeToLog($db, 'Failed to update ' . $what . ' for user ' . $updateuserid, $_SESSION['id'], 'WARN');
    $failures[] = $what . ' (' . $db->lastError() . ')';
  }
}

if (adminCan($adminActor, 'users:credentials') && ($_POST['updateuserpassword'] ?? '') !== '') {
  // The new password is never written to the log or shown back.
  writeToLog($db, 'Setting a new password for user ' . $updateuserid . ' as administrator', $_SESSION['id']);
  $newhash = password_hash($_POST['updateuserpassword'], PASSWORD_DEFAULT);
  if ($db->tryExecute('UPDATE users SET user_password = ? WHERE user_id = ?', [$newhash, (int)$updateuserid])) {
    writeToLog($db, 'Password for user ' . $updateuserid . ' was updated', $_SESSION['id']);
  } else {
    writeToLog($db, 'Failed to update password for user ' . $updateuserid, $_SESSION['id'], 'WARN');
    $failures[] = 'password (' . $db->lastError() . ')';
  }
}

if ($failures === []) {
  adminFlash($_SESSION, 'success', 'Saved the changes to the user.');
} else {
  adminKeepInput($_SESSION, 'updateuser.php', $_POST);
  adminFlash($_SESSION, 'danger', 'Some changes were not saved: ' . implode('; ', $failures) . '.');
}
adminFinish('adminuser');
