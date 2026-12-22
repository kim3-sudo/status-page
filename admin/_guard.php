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

// Every admin/*.php entry point must include this before doing anything else.
// Unlike the old per-file "header('Location: ...')" checks, this actually
// halts execution — PHP does not stop running just because header() was
// called, so the old pattern let unauthenticated requests execute the full
// privileged body beneath it.

require_once __DIR__ . '/_guard_functions.php';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

if (!isAdminSessionValid($_SESSION)) {
  header('Location: ../login.php');
  exit;
}

// Authentication says who is signed in. The actor is then loaded from the database on
// every request, so a deleted account, or a grant that was just removed, takes effect
// immediately. The session is not trusted for permissions. Pages check the actor
// with adminRequirePermission() (admin/_guard_functions.php) or adminCan().
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/authz.php';
if (!isset($adminActor) || !($adminActor instanceof Principal)) {
  $adminActor = loadPrincipal($db, (int)$_SESSION['id']);
}
if ($adminActor === null) {
  header('Location: ../login.php');
  exit;
}

// Handlers that redirect back to the portal do not include the header template, which
// also sets the site timezone, so set it here.
if (isset($siteZone) && $siteZone instanceof DateTimeZone) {
  date_default_timezone_set($siteZone->getName());
}
