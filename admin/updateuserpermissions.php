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
writeToLog($db, 'Updating a user\'s permissions', $adminActor->userId);
$targetid = (int)($_POST['updateuserid'] ?? 0);
$target = loadPrincipal($db, $targetid);
$requested = is_array($_POST['permissions'] ?? null) ? $_POST['permissions'] : [];
if ($target === null) {
  adminFlash($_SESSION, 'danger', 'That user does not exist.');
} elseif ($target->superuser) {
  adminFlash($_SESSION, 'danger', 'A superuser holds every permission, so their grants cannot be changed.');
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
    adminFlash($_SESSION, 'success', 'Updated the permissions for this user.');
  } catch (AuditException $e) {
    throw $e;
  } catch (Throwable $e) {
    error_log('status-page: permission update failed: ' . $e->getMessage());
    writeToLog($db, 'Failed to update permissions for user ' . $targetid, $adminActor->userId, 'WARN');
    adminFlash($_SESSION, 'danger', 'The permissions could not be saved.');
  }
}
adminFinish('adminuser');
