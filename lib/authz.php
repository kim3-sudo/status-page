<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Authorization: what an authenticated caller may do.
//
// Authentication answers "who is this?": a login session (login.php) or an API key
// (lib/apikeys.php). This file answers "may they do this?". It is deliberately small
// and deny-by-default.
//
// Vocabulary
//   permission  A "resource:action" string from the catalogue below. Unknown strings
//               are always denied.
//   grant       A permission stored for a user in user_permissions.
//   baseline    A permission every non-superuser account holds without a grant. These
//               are the read permissions behind the public status page.
//   scopes      The permissions an API key was issued with. NULL means "no narrowing":
//               the key carries its owner's permissions. A list can only narrow them,
//               never widen them.
//   principal   The caller, as this file sees it (see Principal below).
//
// Decision order (authzDecide), first match wins:
//   1. Unknown permission                      -> deny
//   2. Key scopes present, permission not in them -> deny
//   3. Superuser                               -> allow
//   4. Superuser-only permission               -> deny
//   5. Baseline permission, or a stored grant  -> allow
//   6. Anything else                           -> deny
//
// Pure functions take their data as arguments. loadPrincipal() is the only place that
// reads authorization data from the database, and it is read on every request, so a
// revoked grant takes effect on the next request rather than at the next login.

/**
 * The permission catalogue.
 *   label            Shown in the admin portal.
 *   api              May be used as an API key scope.
 *   superuser_only   Only a superuser holds it. It cannot be granted to anyone else.
 *   baseline         Held by every non-superuser account without a grant.
 */
const AUTHZ_CATALOGUE = [
  'status:read' => ['label' => 'Read the overall status', 'api' => true, 'superuser_only' => false, 'baseline' => true],
  'services:read' => ['label' => 'Read services and service groups', 'api' => true, 'superuser_only' => false, 'baseline' => true],
  'incidents:read' => ['label' => 'Read incidents and their updates', 'api' => true, 'superuser_only' => false, 'baseline' => true],
  'incidents:write' => ['label' => 'Create incidents, add updates, schedule maintenance', 'api' => true, 'superuser_only' => false, 'baseline' => false],
  'services:write' => ['label' => 'Add, edit and delete services and service groups', 'api' => false, 'superuser_only' => false, 'baseline' => false],
  'pes:write' => ['label' => 'Write post-event summaries', 'api' => false, 'superuser_only' => false, 'baseline' => false],
  'apikeys:manage' => ['label' => 'Create and revoke service API keys', 'api' => false, 'superuser_only' => false, 'baseline' => false],
  'settings:manage' => ['label' => 'Change site settings', 'api' => false, 'superuser_only' => false, 'baseline' => false],
  'users:manage' => ['label' => 'Add, edit and delete admin users', 'api' => false, 'superuser_only' => false, 'baseline' => false],
  'monitors:manage' => ['label' => 'Add, edit and delete monitors that check other applications', 'api' => false, 'superuser_only' => false, 'baseline' => false],
  'users:credentials' => ['label' => "Set other users' passwords and reset their two-factor sign-in", 'api' => false, 'superuser_only' => true, 'baseline' => false],
  'users:grant' => ['label' => "Change other users' permissions", 'api' => false, 'superuser_only' => true, 'baseline' => false],
  'audit:policy' => ['label' => 'Change the audit logging policy', 'api' => false, 'superuser_only' => true, 'baseline' => false],
];

// Permissions the admin portal grants to existing non-superuser accounts when
// migration 0.3.3 runs. These match what every admin could already do, so an upgrade
// changes nothing until a superuser narrows someone's grants.
const AUTHZ_UPGRADE_GRANTS = [
  'incidents:write',
  'services:write',
  'pes:write',
  'apikeys:manage',
  'settings:manage',
  'users:manage',
];

/** True when $permission is in the catalogue. */
function authzIsKnown(string $permission): bool
{
    return isset(AUTHZ_CATALOGUE[$permission]);
}

/** True when only a superuser may hold $permission. Unknown permissions are not superuser-only. */
function authzIsSuperuserOnly(string $permission): bool
{
    return authzIsKnown($permission) && AUTHZ_CATALOGUE[$permission]['superuser_only'];
}

/** True when every non-superuser account holds $permission without a grant. */
function authzIsBaseline(string $permission): bool
{
    return authzIsKnown($permission) && AUTHZ_CATALOGUE[$permission]['baseline'];
}

/** The permissions an API key may be scoped to, in catalogue order. @return list<string> */
function authzApiPermissions(): array
{
    return array_values(array_keys(array_filter(AUTHZ_CATALOGUE, fn (array $p): bool => $p['api'])));
}

/**
 * The permissions a superuser may grant to a non-superuser account, in catalogue
 * order. Superuser-only permissions are excluded. Baseline permissions are excluded,
 * because every account holds them already and they are never stored.
 * @return list<string>
 */
function authzGrantablePermissions(): array
{
    return array_values(array_keys(array_filter(
        AUTHZ_CATALOGUE,
        fn (array $p): bool => !$p['superuser_only'] && !$p['baseline']
    )));
}

/**
 * The caller, with everything the decision needs. Built once per request.
 *
 * @param array<string, true>  $grants  Stored grants: permission => true.
 * @param list<string>|null    $scopes  API key scopes, or null for no narrowing.
 * @param string               $via     'session' or 'key'. Used for messages and logs.
 */
final class Principal
{
    public function __construct(
        public readonly int $userId,
        public readonly bool $superuser,
        public readonly array $grants = [],
        public readonly ?array $scopes = null,
        public readonly string $via = 'session',
    ) {
    }
}

/** A decision and the reason for it. The reason goes to the audit log, never to the caller. */
function authzDecide(Principal $principal, string $permission): array
{
    if (!authzIsKnown($permission)) {
        return ['allowed' => false, 'reason' => 'unknown permission'];
    }
    if ($principal->scopes !== null && !in_array($permission, $principal->scopes, true)) {
        return ['allowed' => false, 'reason' => 'not in the key scopes'];
    }
    if ($principal->superuser) {
        return ['allowed' => true, 'reason' => 'superuser'];
    }
    if (authzIsSuperuserOnly($permission)) {
        return ['allowed' => false, 'reason' => 'superuser only'];
    }
    if (authzIsBaseline($permission)) {
        return ['allowed' => true, 'reason' => 'baseline'];
    }
    if (isset($principal->grants[$permission])) {
        return ['allowed' => true, 'reason' => 'granted'];
    }
    return ['allowed' => false, 'reason' => 'not granted'];
}

/** True when $principal may perform $permission. */
function authzCan(Principal $principal, string $permission): bool
{
    return authzDecide($principal, $permission)['allowed'];
}

/** Every catalogue permission $principal may use right now. @return list<string> */
function authzEffectivePermissions(Principal $principal): array
{
    return array_values(array_filter(
        array_keys(AUTHZ_CATALOGUE),
        fn (string $permission): bool => authzCan($principal, $permission)
    ));
}

/**
 * Checks the scopes requested for a new API key against its owner.
 *
 * A key may only ask for API permissions the owner holds. Returns the scopes as a
 * de-duplicated list in catalogue order, and a list of problems. The key is created
 * only when the problem list is empty.
 *
 * @param list<mixed> $requested
 * @return array{0: list<string>, 1: list<string>}
 */
function authzValidateKeyScopes(array $requested, Principal $owner): array
{
    $problems = [];
    $wanted = [];
    foreach ($requested as $permission) {
        if (!is_string($permission) || !authzIsKnown($permission) || !AUTHZ_CATALOGUE[$permission]['api']) {
            $problems[] = 'Unknown or unsupported API permission: ' . (is_string($permission) ? $permission : 'invalid');
            continue;
        }
        if (!authzCan($owner, $permission)) {
            $problems[] = "Your account does not hold $permission, so a key cannot have it.";
            continue;
        }
        $wanted[$permission] = true;
    }

    $scopes = array_values(array_filter(authzApiPermissions(), fn (string $p): bool => isset($wanted[$p])));
    if ($scopes === [] && $problems === []) {
        $problems[] = 'Choose at least one API permission for the key.';
    }
    return [$scopes, array_values(array_unique($problems))];
}

/** Reads the scopes column of apikeys. NULL or blank means no narrowing (the key carries its owner's permissions). */
function apiKeyScopesFromColumn(?string $column): ?array
{
    if ($column === null || trim($column) === '') {
        return null;
    }
    $names = array_map('trim', explode(',', $column));
    return array_values(array_filter($names, fn (string $name): bool => $name !== ''));
}

/** Writes a scope list to the scopes column. A null list stays null (no narrowing). */
function apiKeyScopesToColumn(?array $scopes): ?string
{
    return $scopes === null ? null : implode(',', $scopes);
}

/**
 * Builds the principal for a user from the database. Returns null when the user does
 * not exist, so a deleted account loses access on its next request.
 *
 * @param list<string>|null $scopes
 */
function loadPrincipal(Db $db, int $userId, ?array $scopes = null, string $via = 'session'): ?Principal
{
    $user = $db->one('SELECT user_issuperuser FROM users WHERE user_id = ?', [$userId]);
    if ($user === null) {
        return null;
    }
    $superuser = in_array($user['user_issuperuser'], [1, '1', true, 't', 'true'], true);

    $grants = [];
    foreach ($db->all('SELECT permission FROM user_permissions WHERE user_id = ?', [$userId]) as $row) {
        $grants[(string)$row['permission']] = true;
    }
    return new Principal($userId, $superuser, $grants, $scopes, $via);
}

/**
 * Accepts a Principal, or the legacy session array, which only carries the superuser
 * flag. An array gives superuser rights when suflag is 1 and nothing else. Code that
 * has a Principal should always pass it.
 *
 * @param Principal|array<string, mixed> $actor
 */
function authzActor(Principal|array $actor): Principal
{
    if ($actor instanceof Principal) {
        return $actor;
    }
    return new Principal((int)($actor['id'] ?? 0), (int)($actor['suflag'] ?? 0) === 1);
}
