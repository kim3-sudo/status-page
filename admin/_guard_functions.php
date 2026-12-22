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

if (!function_exists('adminPanelLabels')) {
  /** Panel id => label. Used to name the panel a message is about, with a link to it. */
  function adminPanelLabels(): array {
    return [
      'overview' => 'Overview',
      'addincident' => 'Add incident',
      'updateincident' => 'Update incident',
      'plannedmaintenance' => 'Planned maintenance',
      'manageservices' => 'Manage services',
      'managegroups' => 'Manage service groups',
      'pes' => 'Post-event summaries',
      'monitors' => 'Monitors',
      'systemsettings' => 'System settings',
      'emailsettings' => 'Email settings',
      'adminuser' => 'Admin users',
      'serviceapikeys' => 'Service API keys',
      'updatepassword' => 'Your account',
      'apikeys' => 'Your API keys',
    ];
  }
}

if (!function_exists('adminFlash')) {
  /**
   * Queues a message for the admin portal. The handler then ends with adminFinish(), and
   * admin.php shows the queued messages above the panels. $linkPanel adds a link to that panel.
   */
  function adminFlash(array &$session, string $kind, string $message, ?string $linkPanel = null): void {
    $session['admin_flash'][] = [
      'kind' => in_array($kind, ['success', 'warning'], true) ? $kind : 'danger',
      'message' => $message,
      'link' => $linkPanel !== null && isset(adminPanelLabels()[$linkPanel]) ? $linkPanel : null,
    ];
  }
}

if (!function_exists('adminKeepInput')) {
  /**
   * Keeps what was typed in a form that was refused, so admin.php can fill it in again. Fields
   * that hold secrets are never kept. Use this only for refusals: a successful save clears the form.
   */
  function adminKeepInput(array &$session, string $formAction, array $input): void {
    $kept = [];
    foreach ($input as $name => $value) {
      if (!is_string($name) || preg_match('/pass|secret|token|totp|verify|confirm/i', $name)) {
        continue;
      }
      if (is_string($value)) {
        $kept[$name] = mb_substr($value, 0, 5000);
      } elseif (is_array($value)) {
        $kept[$name] = array_values(array_map(
            fn ($item): string => mb_substr((string)$item, 0, 255),
            array_filter($value, 'is_scalar')
        ));
      }
    }
    $session['admin_keep'] = ['form' => $formAction, 'fields' => $kept];
  }
}

if (!function_exists('adminTakeFlash')) {
  /**
   * Reads and clears what a handler queued. Returns ['messages' => [...], 'keep' => ?array].
   * Each message has kind (success or danger), message and link (a panel id or null).
   */
  function adminTakeFlash(array &$session): array {
    $messages = $session['admin_flash'] ?? [];
    $keep = $session['admin_keep'] ?? null;
    unset($session['admin_flash'], $session['admin_keep']);
    return ['messages' => $messages, 'keep' => $keep];
  }
}

if (!function_exists('adminFinish')) {
  /**
   * Sends the browser back to the admin portal, open at $panel. Use this instead of printing a
   * result page. Nothing may be output before it, so do not include the header template first.
   */
  function adminFinish(string $panel): void {
    $safe = isset(adminPanelLabels()[$panel]) ? $panel : 'overview';
    header('Location: admin.php#' . $safe, true, 303);
    exit;
  }
}
