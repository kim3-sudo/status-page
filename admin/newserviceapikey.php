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
adminRequirePermission($db, $adminActor, 'apikeys:manage');
writeToLog($db, 'New service API keys are being generated', $_SESSION['id']);
$requestedscopes = is_array($_POST['scopes'] ?? null) ? $_POST['scopes'] : [];
[$keyscopes, $scopeproblems] = authzValidateKeyScopes($requestedscopes, $adminActor);
if (!isset($_POST['newapikeyname'])) {
  writeToLog($db, 'No API key nickname', $_SESSION['id']);
  adminFlash($_SESSION, 'danger', 'Give the new key a name.');
  adminFinish('serviceapikeys');
}
if ($scopeproblems !== []) {
  writeToLog($db, 'New service API key refused: requested permissions not allowed', $adminActor->userId, 'WARN');
  adminKeepInput($_SESSION, 'newserviceapikey.php', $_POST);
  adminFlash($_SESSION, 'danger', implode(' ', $scopeproblems));
  adminFinish('serviceapikeys');
}

$characters = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
$charactersLength = strlen($characters);
$randomString = '';
for ($i = 0; $i < 128; $i++) {
  $randomString .= $characters[random_int(0, $charactersLength - 1)];
}
$newapikeyname = $_POST['newapikeyname'];
if (!$db->tryExecute('INSERT INTO apikeys (apikeys_user_id, apikeys_key_hash, apikeys_is_personal, apikeys_nickname, apikeys_scopes) VALUES (?, ?, ?, ?, ?)', [(int)$_SESSION['id'], apiKeyHash($randomString), 0, $newapikeyname, apiKeyScopesToColumn($keyscopes)])) {
  writeToLog($db, 'Failed to generate and save new API key', $_SESSION['id'], 'WARN');
  adminKeepInput($_SESSION, 'newserviceapikey.php', $_POST);
  adminFlash($_SESSION, 'danger', 'The new API key could not be saved.');
  adminFinish('serviceapikeys');
}
writeToLog($db, 'New service API key scopes: ' . implode(',', $keyscopes), $_SESSION['id']);
writeToLog($db, 'New service API key was generated, new key starts with', $_SESSION['id']);
writeToLog($db, apiKeyFingerprint($randomString), $_SESSION['id']);

// The key is shown once, on this page only. It is not stored in the session, so it is not
// kept for a later page load.
include('../templates/_header.php');
?>
<div class="container my-3">
  <h1 class="my-3">Save your new service API key</h1>
  <p>Your new service API key is <code><?=htmlspecialchars($randomString)?></code>.</p>
  <p>Save this key now, as you will not be able to see it again later.</p>
  <a href="./admin.php#serviceapikeys" class="btn btn-primary">Back to service API keys</a>
</div>
<?php
include('../templates/_footer.php');
?>
