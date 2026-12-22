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
<?php require('_guard.php');
adminRequirePermission($db, $adminActor, 'apikeys:manage'); ?>
  <div class="container collapse notransition" id="serviceapikeys" data-bs-parent="#adminpanels">
    <p class="h6 my-3">Welcome, <?=e($_SESSION['firstname'])?>!</p>
    <h1 class="my-3">Manage Service API Keys</h1>
    <form action="newserviceapikey.php" method="post">
      <label for="newapikeyname" class="form-label mb-3">New Key Nickname</label>
      <input type="text" name="newapikeyname" id="newapikeyname" class="form-control mb-3" maxlength="128" required>
      <fieldset class="mb-3">
        <legend class="form-label fs-6">Permissions for the new key</legend>
        <p class="small text-muted">A key can only use the permissions your account holds. Clear the ones it does not need.</p>
<?php foreach (authzApiPermissions() as $permission): ?>
<?php if (adminCan($adminActor, $permission)): ?>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="scopes[]" value="<?=e($permission)?>" id="newkeyscope-<?=e(str_replace(':', '-', $permission))?>" checked>
          <label class="form-check-label" for="newkeyscope-<?=e(str_replace(':', '-', $permission))?>"><?=e(AUTHZ_CATALOGUE[$permission]['label'])?> <code><?=e($permission)?></code></label>
        </div>
<?php endif; ?>
<?php endforeach; ?>
      </fieldset>
      <button type="submit" class="btn btn-primary">Generate New Service API Key</button>
    </form>
    <a class="btn btn-primary mt-3" href="../docs/api/index.html" target="_blank" rel="noopener">API Reference <span class="visually-hidden">(opens in a new tab)</span></a>
    <hr class="my-3">
    <h2 class="my-3">Service API Keys</h2>
    <div class="table-responsive">
    <table class="table table-striped table-hover">
      <thead>
        <tr>
          <th>Nickname</th>
          <th>User</th>
          <th>Permissions</th>
          <th>Revoke Key</th>
        </tr>
      </thead>
      <tbody>
<?php
$serviceapi = 'SELECT apikeys_nickname, apikeys_id, apikeys_scopes, users.user_first_name, users.user_last_name FROM apikeys INNER JOIN users ON users.user_id = apikeys.apikeys_user_id WHERE apikeys_is_personal = ?';
$serviceapiresult = $db->all($serviceapi, [0]);
if ($serviceapiresult !== []) {
  foreach ($serviceapiresult as $serviceapirow) {
?>
        <tr>
          <td>
            <p><?=e($serviceapirow['apikeys_nickname'])?></p>
          </td>
          <td>
            <p><?=e($serviceapirow['user_first_name'])?>&nbsp;<?=e($serviceapirow['user_last_name'])?></p>
          </td>
          <td>
            <?php $keyscopes = apiKeyScopesFromColumn($serviceapirow['apikeys_scopes']); ?>
            <p class="small"><?=$keyscopes === null ? 'All of the owner&rsquo;s API permissions' : e(implode(', ', $keyscopes))?></p>
          </td>
          <td>
            <button type="button" class="btn btn-link p-0" data-bs-toggle="modal" data-bs-target="#serviceapi<?=e($serviceapirow['apikeys_id'])?>delete" aria-label="Revoke key <?=e($serviceapirow['apikeys_nickname'])?>"><i class="fa-solid fa-xmark text-danger" aria-hidden="true"></i></button>
          </td>
        </tr>
<?php
  }
} else {
  echo '<tr><td>No service API keys</td></tr>';
}
?>
      </tbody>
    </table>
    </div>
  </div>
