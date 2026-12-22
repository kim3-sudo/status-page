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
require_once('../vendor/autoload.php');
use OTPHP\TOTP;
writeToLog($db, 'TOTP settings were changed', $_SESSION['id']);
if (!($_POST['verifytotp'] && TOTP::createFromSecret($_POST['otpsecret'])->verify($_POST['verifytotp']))) {
  adminFlash($_SESSION, 'danger', 'Two-factor authentication was not enabled, because the code could not be verified. Try again with a new code.', 'updatepassword');
  adminFinish('updatepassword');
}
writeToLog($db, 'TOTP enrollment event, TOTP verified', $_SESSION['id']);
writeToLog($db, 'Setting the TOTP flag true in the user ledger', $_SESSION['id']);
$flagSet = $db->tryExecute('UPDATE users SET user_totpenabled = ? WHERE user_id = ?', [1, (int)$_SESSION['id']]);
writeToLog($db, $flagSet ? 'TOTP flag was set' : 'Failed to set TOTP flag', $_SESSION['id'], $flagSet ? 'INFO' : 'WARN');
writeToLog($db, 'Writing the TOTP client secret to the user ledger', $_SESSION['id']);
$otpsecret = $_POST['otpsecret'];
try {
  $stored = secretStoreValue($otpsecret, secretContextTotp((int)$_SESSION['id']));
} catch (SecretException $e) {
  error_log('status-page: TOTP secret not saved: ' . $e->getMessage());
  $stored = null;
}
$secretSaved = $stored !== null && $db->tryExecute('UPDATE users SET user_totpsecret = ? WHERE user_id = ?', [$stored, (int)$_SESSION['id']]);
if ($flagSet && $secretSaved) {
  writeToLog($db, 'TOTP client secret was written', $_SESSION['id']);
  adminFlash($_SESSION, 'success', 'Verification was successful. You are now enrolled in two-factor authentication.');
} else {
  writeToLog($db, 'Failed to finish two-factor enrollment', $_SESSION['id'], 'WARN');
  adminFlash($_SESSION, 'danger', 'Two-factor authentication could not be turned on. Your client secret could not be saved, so try enrolling again.');
}
adminFinish('updatepassword');
