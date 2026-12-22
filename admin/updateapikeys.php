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
writeToLog($db, 'API keys are being rotated', $_SESSION['id']);
if (($_POST['confirmation'] ?? '') !== 'ROTATE MY KEYS') {
  writeToLog($db, 'Failed to confirm API key rotation phrase', $_SESSION['id']);
  adminFlash($_SESSION, 'danger', 'The confirmation phrase did not match, so nothing was rotated. Your old key, if you have one, is still active.', 'apikeys');
  adminFinish('apikeys');
}
$characters = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
$charactersLength = strlen($characters);
$randomString = '';
for ($i = 0; $i < 128; $i++) {
  $randomString .= $characters[random_int(0, $charactersLength - 1)];
}
if (!$db->tryExecute('DELETE FROM apikeys WHERE apikeys_is_personal = ? AND apikeys_user_id = ?', [1, (int)$_SESSION['id']])) {
  writeToLog($db, 'Failed to remove old API keys', $_SESSION['id'], 'FERR');
  adminFlash($_SESSION, 'danger', 'The old API keys could not be removed, so nothing was rotated.');
  adminFinish('apikeys');
}
writeToLog($db, 'Old API keys were removed', $_SESSION['id']);
if (!$db->tryExecute('INSERT INTO apikeys (apikeys_user_id, apikeys_key_hash, apikeys_is_personal) VALUES (?, ?, ?)', [(int)$_SESSION['id'], apiKeyHash($randomString), 1])) {
  writeToLog($db, 'Failed to generate and save new API key', $_SESSION['id'], 'WARN');
  adminFlash($_SESSION, 'danger', 'The old key was removed, but the new key could not be saved. Rotate again to create a new key.');
  adminFinish('apikeys');
}
writeToLog($db, 'API keys were rotated, new key fingerprint', $_SESSION['id']);
writeToLog($db, apiKeyFingerprint($randomString), $_SESSION['id']);

// The new key is shown once, on this page only. It is not stored in the session.
include('../templates/_header.php');
?>
<div class="container my-3">
  <h1 class="my-3">Save your new API key</h1>
  <p>Your API keys were rotated. Your new API key is <code><?=htmlspecialchars($randomString)?></code>.</p>
  <p>Save this key now, as you will not be able to see it again later.</p>
  <a href="./admin.php#apikeys" class="btn btn-primary">Back to your API keys</a>
</div>
<?php
include('../templates/_footer.php');
?>
