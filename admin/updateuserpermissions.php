<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/
?>
<?php
require('_guard.php');
adminRequirePermission($db, $adminActor, 'users:grant');
include('../templates/_header.php');
writeToLog($db, 'Updating a user\'s permissions', $adminActor->userId);
?>
<div class="d-flex flex-row">
  <div class="container">
    <div class="row">
      <div class="col">
<?php
$targetid = (int)($_POST['updateuserid'] ?? 0);
$target = loadPrincipal($db, $targetid);
$requested = is_array($_POST['permissions'] ?? null) ? $_POST['permissions'] : [];

if ($target === null) {
  echo '<p>Error: that user does not exist.</p>';
} elseif ($target->superuser) {
  echo '<p>Error: a superuser holds every permission, so their grants cannot be changed.</p>';
} else {
  // Only permissions a superuser may grant are stored. Anything else in the request is ignored.
  $wanted = array_values(array_filter(
      authzGrantablePermissions(),
      fn (string $permission): bool => in_array($permission, $requested, true)
  ));
  try {
    $db->transaction(function (Db $db) use ($targetid, $wanted, $adminActor): void {
      $db->execute('DELETE FROM user_permissions WHERE user_id = ?', [$targetid]);
      foreach ($wanted as $permission) {
        $db->upsert('user_permissions', ['user_id' => $targetid, 'permission' => $permission], ['user_id', 'permission'], false);
      }
      writeToLog($db, "Permissions for user $targetid set to: " . ($wanted === [] ? 'none' : implode(',', $wanted)), $adminActor->userId);
    });
    echo '<p>Updated the permissions for this user.</p>';
  } catch (AuditException $e) {
    throw $e;
  } catch (Throwable $e) {
    error_log('status-page: permission update failed: ' . $e->getMessage());
    writeToLog($db, 'Failed to update permissions for user ' . $targetid, $adminActor->userId, 'WARN');
    echo '<p>Error: the permissions could not be saved.</p>';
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
