<?php if (!defined('ADMIN_PORTAL')) { http_response_code(404); exit; } ?>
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
<?php require('_guard.php'); ?>
  <div class="container collapse notransition" id="updatepassword" data-bs-parent="#adminpanels">
    <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
    <h1 class="my-3">Change Your Password</h1>
    <form action="updateownpassword.php" method="post">
      <div class="mb-3">
        <label for="oldpassword" class="form-label">Old Password<span class="required">*</span></label>
        <input type="password" class="form-control" id="oldpassword" name="oldpassword" autocomplete="current-password" required>
      </div>
      <div class="mb-3">
        <label for="updateownpassword" class="form-label">New Password<span class="required">*</span></label>
        <input type="password" class="form-control" id="updateownpassword" name="updateownpassword" autocomplete="new-password" required>
      </div>
      <div class="mb-3">
        <label for="updateownpasswordconfirm" class="form-label">New Password Confirm<span class="required">*</span></label>
        <input type="password" class="form-control" id="updateownpasswordconfirm" name="updateownpasswordconfirm" autocomplete="new-password" required>
      </div>
      <button type="submit" class="btn btn-primary">Submit Password Change</button>
    </form>
    <hr class="my-3">
    <form action="verifytotpenrollment.php" method="post" class="mt-3">
      <div class="mb-3">
        <h2 class="my-3">Time-Based One Time Passcode 2FA</h2>
        <fieldset>
        <legend class="fs-6">Two-factor authentication setting</legend>
<?php
$row = $db->one('SELECT user_totpenabled FROM users WHERE user_id = ?', [(int)$_SESSION['id']]);
$isenrolled = $row['user_totpenabled'];
if ($isenrolled == 1) {
?>
        <input type="radio" name="totpenabled" value="1" id="totptrue" checked>
        <label for="totptrue">TOTP Enabled</label>
        <br>
        <input type="radio" name="totpenabled" value="0" id="totpfalse">
        <label for="totpfalse">TOTP Disabled</label>
<?php
} else {
?>
        <input type="radio" name="totpenabled" value="1" id="totptrue">
        <label for="totptrue">TOTP Enabled</label>
        <br>
        <input type="radio" name="totpenabled" value="0" id="totpfalse" checked>
        <label for="totpfalse">TOTP Disabled</label>
<?php
}
?>
        </fieldset>
      </div>
      <button type="submit" class="btn btn-primary">Submit TOTP 2FA Settings</button>
      <p>If you need a new client secret, disable, then reenable TOTP 2FA.</p>
    </form>
  </div>
