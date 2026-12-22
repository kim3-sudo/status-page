<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Shared bootstrap for the JSON API endpoints (api/*). Emits no HTML.
//
// Two steps for every request:
//   1. Authentication (this file): which key was presented, and whose is it?
//   2. Authorization (lib/authz.php): does that key, on behalf of its owner, hold the
//      permission this endpoint needs?
// Both steps write to the audit log, and a denial always comes from the server side.
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/authz.php';

/**
 * Authenticates the current API request and returns its principal, or null when the
 * request has no key or the key does not match. Callers respond with apiUnauthorized()
 * on null.
 *
 * With $bearerOnly, a key sent in a form field or URL is refused. The v1 API uses this.
 * The request arrays default to the superglobals. Pass them in to test without a request.
 */
function apiAuthenticatePrincipal(Db $db, string $context, bool $bearerOnly = false, ?array $server = null, ?array $get = null, ?array $post = null): ?Principal {
  $presented = apiKeyFromRequest($server ?? $_SERVER, $get ?? $_GET, $post ?? $_POST);
  if ($presented === null) {
    writeToLog($db, 'No authentication key provided', -1);
    return null;
  }
  if ($bearerOnly && $presented['source'] !== 'bearer') {
    writeToLog($db, "Refused: $context accepts the key only in the Authorization header", -1, 'WARN');
    return null;
  }
  if ($presented['source'] === 'query') {
    writeToLog($db, "Deprecated: $context received its key in the URL. Send it in the Authorization header instead.", -1, 'WARN');
  }
  return authenticateApiKeyPrincipal($db, $presented['key'], $context);
}

/**
 * Authenticates the current API request and returns the owning user id, or null.
 * Kept for callers that only need the id. New code should use apiAuthenticatePrincipal().
 */
function apiAuthenticateRequest(Db $db, string $context): ?int {
  return apiAuthenticatePrincipal($db, $context)?->userId;
}

/**
 * Looks up a key by its hash. Returns the key's principal when exactly one key
 * matches, or null otherwise. The principal carries the owner's current grants and the
 * key's scopes, read from the database on this request.
 */
function authenticateApiKeyPrincipal(Db $db, string $authkey, string $context): ?Principal {
  writeToLog($db, "Matching authentication keys for $context", -1);
  $rows = $db->all('SELECT apikeys_user_id, apikeys_scopes FROM apikeys WHERE apikeys_key_hash = ?', [apiKeyHash($authkey)]);

  if (count($rows) !== 1) {
    writeToLog($db, count($rows) > 1 ? 'Ambiguous authentication keys' : 'No matching authentication key', -1);
    writeToLog($db, 'Rejected ' . apiKeyFingerprint($authkey), -1);
    return null;
  }

  $userid = (int)$rows[0]['apikeys_user_id'];
  $principal = loadPrincipal($db, $userid, apiKeyScopesFromColumn($rows[0]['apikeys_scopes']), 'key');
  if ($principal === null) {
    writeToLog($db, 'Rejected ' . apiKeyFingerprint($authkey) . ': the key owner no longer exists', -1);
    return null;
  }
  writeToLog($db, 'Matched authentication key for user', $userid);
  return $principal;
}

/** Looks up a key by its hash and returns the owning user id, or null. See authenticateApiKeyPrincipal(). */
function authenticateApiKey(Db $db, string $authkey, string $context): ?int {
  return authenticateApiKeyPrincipal($db, $authkey, $context)?->userId;
}

/**
 * Authorization check for an API request. Returns true when the principal may use
 * $permission. A denial is written to the audit log with the reason. The caller
 * responds with apiForbidden() on false.
 */
function apiAllows(Db $db, Principal $principal, string $permission): bool {
  $decision = authzDecide($principal, $permission);
  if ($decision['allowed']) {
    return true;
  }
  writeToLog($db, "Denied $permission for user {$principal->userId}: {$decision['reason']}", $principal->userId, 'WARN');
  return false;
}

/** Sends the standard 401 response for a rejected API request. */
function apiUnauthorized(): void {
  http_response_code(401);
  echo 'Unauthorized';
}

/** Sends the standard 403 response for a key that lacks the permission an endpoint needs. */
function apiForbidden(): void {
  http_response_code(403);
  echo 'Forbidden';
}
