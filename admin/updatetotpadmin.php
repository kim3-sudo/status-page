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
adminRequirePermission($db, $adminActor, 'users:credentials');
require_once('../vendor/autoload.php');
use OTPHP\TOTP;
writeToLog($db, 'TOTP settings were changed', $_SESSION['id']);
if (!isset($_POST['totpuserid'])) {
  adminFlash($_SESSION, 'danger', 'No user was given, so nothing was changed.');
  adminFinish('adminuser');
}
$totpuserid = $_POST['totpuserid'];
writeToLog($db, 'TOTP was disabled by admin for user ID '. $totpuserid, $_SESSION['id']);
writeToLog($db, 'Setting the TOTP flag false in the user ledger', $_SESSION['id']);
$failures = [];
if ($db->tryExecute('UPDATE users SET user_totpenabled = ? WHERE user_id = ?', [0, (int)$totpuserid])) {
  writeToLog($db, 'TOTP flag was unset', $_SESSION['id']);
} else {
  writeToLog($db, 'Failed to unset TOTP flag', $_SESSION['id'], 'WARN');
  $failures[] = 'the two-factor flag';
}
writeToLog($db, 'Removing old TOTP secrets', $_SESSION['id']);
if ($db->tryExecute('UPDATE users SET user_totpsecret = NULL WHERE user_id = ?', [(int)$totpuserid])) {
  writeToLog($db, 'Removed old TOTP secrets', $_SESSION['id']);
} else {
  writeToLog($db, 'Failed to remove old TOTP secrets', $_SESSION['id'], 'WARN');
  $failures[] = 'the old secret';
}
if ($failures === []) {
  adminFlash($_SESSION, 'success', 'Two-factor authentication was reset for this user.');
} else {
  adminFlash($_SESSION, 'danger', 'Two-factor authentication was only partly reset. Could not clear ' . implode(' or ', $failures) . '.');
}
adminFinish('adminuser');
