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
writeToLog($db, 'Adding a new user by admin', $_SESSION['id']);
writeToLog($db, 'Generating new password', $_SESSION['id']);
$words = [];
$fp = @fopen('words.txt', 'r');
if ($fp) {
  $words = explode("\n", fread($fp, filesize('words.txt')));
  fclose($fp);
}
if (count($words) < 4) {
  writeToLog($db, 'Could not generate a password: the word list is missing', $_SESSION['id'], 'WARN');
  adminKeepInput($_SESSION, 'adduser.php', $_POST);
  adminFlash($_SESSION, 'danger', 'The user was not created, because the word list for temporary passwords is missing.', 'adminuser');
  adminFinish('adminuser');
}
$autogenpassword = '';
$counter = 0;
while ($counter < 4) {
  $rand_key = array_rand($words, 1);
  if (strlen($words[$rand_key]) > 5) {
    $autogenpassword .= $words[$rand_key];
    if ($counter < 3) {
      $autogenpassword .= '-';
    }
    $counter++;
  }
}
$adduserfirst = $_POST['adduserfirst'];
$adduserlast = $_POST['adduserlast'];
$adduseremail = $_POST['adduseremail'];
$hashedpassword = password_hash($autogenpassword, PASSWORD_DEFAULT);
writeToLog($db, 'Inserting the new user with email ' . $adduseremail . ' to user ledger', $_SESSION['id']);
if (!$db->tryExecute('INSERT INTO users (user_first_name, user_last_name, user_email, user_password) VALUES (?, ?, ?, ?)', [$adduserfirst, $adduserlast, $adduseremail, $hashedpassword])) {
  writeToLog($db, 'Failed to create new user', $_SESSION['id']);
  adminKeepInput($_SESSION, 'adduser.php', $_POST);
  adminFlash($_SESSION, 'danger', 'The user could not be created: ' . $db->lastError());
  adminFinish('adminuser');
}
writeToLog($db, 'Created new user ' . $adduseremail, $_SESSION['id']);

// The temporary password is shown once, on this page only. It is not stored in the session.
include('../templates/_header.php');
?>
<div class="container my-3">
  <h1 class="my-3">New user created</h1>
  <p>Created new user: <?=htmlspecialchars($adduserfirst)?>&nbsp;<?=htmlspecialchars($adduserlast)?>.</p>
  <p><?=htmlspecialchars($adduserfirst)?>'s temporary password is <code><?=htmlspecialchars($autogenpassword)?></code>. Make sure you record this temporary password now, as you cannot get it later.</p>
  <a href="./admin.php#adminuser" class="btn btn-primary">Back to admin users</a>
</div>
<?php
include('../templates/_footer.php');
?>
