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

// Pure function only — no session_start/header/exit side effects — so this
// file is safe to require directly from tests. admin/_guard.php requires
// this file and then applies the side-effecting part (redirect + exit).

require_once __DIR__ . '/../lib/authz.php';

if (!function_exists('isAdminSessionValid')) {
  function isAdminSessionValid(array $session): bool {
    return isset($session['id']);
  }
}

if (!function_exists('adminCan')) {
  /** True when the signed-in actor may use $permission. Use it to decide what to show. */
  function adminCan(Principal $actor, string $permission): bool {
    return authzCan($actor, $permission);
  }
}

if (!function_exists('adminRequirePermission')) {
  /**
   * Ends the request with 403 unless $actor may use $permission. Every admin entry point
   * calls this, usually straight after require('_guard.php'). A denial is written to the
   * audit log with its reason.
   */
  function adminRequirePermission(Db $db, Principal $actor, string $permission): void {
    $decision = authzDecide($actor, $permission);
    if ($decision['allowed']) {
      return;
    }
    writeToLog($db, "Denied $permission for user {$actor->userId}: {$decision['reason']}", $actor->userId, 'WARN');
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Forbidden</title></head>'
      . '<body><h1>Forbidden</h1><p>Your account does not have permission to do this. Ask a superuser to grant it.</p>'
      . '<p><a href="./">Admin Portal</a></p></body></html>';
    exit;
  }
}

if (!function_exists('adminUserActionError')) {
  /**
   * Checks an action on another account. Returns the reason it is refused, or null when
   * it may go ahead. Two rules protect against lockout, whatever the actor's grants:
   *   - a non-superuser cannot change or delete a superuser account;
   *   - nobody can delete their own account.
   */
  function adminUserActionError(Db $db, Principal $actor, int $targetId, bool $delete): ?string {
    if ($delete && $targetId === $actor->userId) {
      return 'You cannot delete your own account.';
    }
    $target = loadPrincipal($db, $targetId);
    if ($target !== null && $target->superuser && !$actor->superuser) {
      return 'Only a superuser can change a superuser account.';
    }
    return null;
  }
}
