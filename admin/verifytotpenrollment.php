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
use chillerlan\QRCode\QRCode;
writeToLog($db, 'TOTP settings were changed', $_SESSION['id']);

if ($_POST['totpenabled'] != 1) {
  // Turning two-factor authentication off needs no page: record it and go back.
  writeToLog($db, 'TOTP was disabled', $_SESSION['id']);
  writeToLog($db, 'Setting the TOTP flag false in the user ledger', $_SESSION['id']);
  $failures = [];
  if ($db->tryExecute('UPDATE users SET user_totpenabled = ? WHERE user_id = ?', [0, (int)$_SESSION['id']])) {
    writeToLog($db, 'TOTP flag was unset', $_SESSION['id']);
  } else {
    writeToLog($db, 'Failed to unset TOTP flag', $_SESSION['id'], 'WARN');
    $failures[] = 'the two-factor flag';
  }
  writeToLog($db, 'Removing old TOTP secrets', $_SESSION['id']);
  if ($db->tryExecute('UPDATE users SET user_totpsecret = NULL WHERE user_id = ?', [(int)$_SESSION['id']])) {
    writeToLog($db, 'Removed old TOTP secrets', $_SESSION['id']);
  } else {
    writeToLog($db, 'Failed to remove old TOTP secrets', $_SESSION['id'], 'WARN');
    $failures[] = 'the old secret';
  }
  if ($failures === []) {
    adminFlash($_SESSION, 'success', 'Two-factor authentication was turned off.');
  } else {
    adminFlash($_SESSION, 'danger', 'Two-factor authentication could not be fully turned off. Could not clear ' . implode(' or ', $failures) . '.');
  }
  adminFinish('updatepassword');
}

// Turning it on: the secret is shown once, on this page only, so the page is not kept in the session.
$otp = TOTP::generate();
writeToLog($db, 'TOTP enrollment request', $_SESSION['id']);
$qrdata = 'otpauth://totp/Status Page:Status Page ' . $_SESSION['email'] . '?secret=' . $otp->getSecret() . '&issuer=Status Page';
include('../templates/_header.php');
?>
<div class="container my-3">
  <h1 class="my-3">Turn on two-factor authentication</h1>
  <p>The OTP secret is <code><?=$otp->getSecret()?></code>.</p>
  <img style="width: 30%" src="<?=(new QRCode)->render($qrdata)?>" alt="QR code with OTP secret" />
  <p>Use this OTP secret to set up your authenticator app now. You will not be able to see this secret again!</p>
  <p>If you need to reset this secret, disable TOTP, then reenable it to generate a new secret.</p>
  <p>Administrative users can also disable TOTP for you, but you must re-enroll yourself.</p>
  <form action="updatetotp.php" method="post">
    <input type="hidden" name="otpsecret" value="<?=$otp->getSecret()?>">
    <label for="verifytotp" class="form-label">Verify TOTP to finish enrollment</label>
    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="7" autocomplete="one-time-code" class="form-control" id="verifytotp" name="verifytotp">
    <button type="submit" class="btn btn-primary mt-3">Verify TOTP</button>
    <a href="./admin.php#updatepassword" class="btn btn-secondary mt-3">Cancel</a>
  </form>
</div>
<?php
include('../templates/_footer.php');
?>
