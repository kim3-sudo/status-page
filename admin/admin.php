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
require('_guard.php');
include('../templates/_header.php');
writeToLog($db, 'Admin page accessed', $_SESSION['id']);
require_once('../vendor/autoload.php');
use OTPHP\TOTP;
?>
<link href="../assets/quill/quill.snow.css" rel="stylesheet">
<script src="../assets/quill/quill.js"></script>
<div class="d-flex flex-column flex-md-row" style="margin-bottom: 40px;" id="actions">
  <button class="btn btn-outline-secondary d-md-none mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#adminmenu" aria-controls="adminmenu" aria-expanded="false">Menu</button>
  <nav class="admin-sidebar collapse d-md-flex flex-column flex-shrink-0 p-3 bg-light" id="adminmenu" aria-label="Admin">
    <ul class="list-unstyled ps-0">
      <li class="mb-1">
        <button type="button" class="btn btn-toggle btn-toggle-flat d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#overview" aria-controls="overview" aria-expanded="true">Overview</button>
      </li>
<?php if (adminCan($adminActor, 'incidents:write')): ?>
      <li class="mb-1">
        <button class="btn btn-toggle d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#incident-collapse" aria-expanded="true">Incidents and Maintenance</button>
        <div class="collapse show" id="incident-collapse">
          <ul class="btn-toggle-nav list-unstyled fw-normal pb-1 small">
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#addincident" aria-controls="addincident" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Add Incident</button></li>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#updateincident" aria-controls="updateincident" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Update Incident</button></li>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#plannedmaintenance" aria-controls="plannedmaintenance" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Planned Maintenance</button></li>
          </ul>
        </div>
      </li>
<?php endif; ?>
<?php if (adminCan($adminActor, 'services:write')): ?>
      <li class="mb-1">
        <button class="btn btn-toggle d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#service-collapse" aria-expanded="false">Services</button>
        <div class="collapse" id="service-collapse">
          <ul class="btn-toggle-nav list-unstyled fw-normal pb-1 small">
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#manageservices" aria-controls="manageservices" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Manage Services</button></li>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#managegroups" aria-controls="managegroups" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Manage Service Groups</button></li>
          </ul>
        </div>
      </li>
<?php endif; ?>
<?php if (adminCan($adminActor, 'pes:write')): ?>
      <li class="mb-1">
        <button type="button" class="btn btn-toggle btn-toggle-flat d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#pes" aria-controls="pes" aria-expanded="false">Post-Event Summaries</button>
      </li>
<?php endif; ?>
<?php if (adminCan($adminActor, 'monitors:manage')): ?>
      <li class="mb-1">
        <button type="button" class="btn btn-toggle btn-toggle-flat d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#monitors" aria-controls="monitors" aria-expanded="false">Monitors</button>
      </li>
<?php endif; ?>
<?php if (adminCan($adminActor, 'settings:manage') || adminCan($adminActor, 'users:manage') || adminCan($adminActor, 'apikeys:manage')): ?>
      <li class="mb-1">
        <button class="btn btn-toggle d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#system-collapse" aria-expanded="false">System</button>
        <div class="collapse" id="system-collapse">
          <ul class="btn-toggle-nav list-unstyled fw-normal pb-1 small">
<?php if (adminCan($adminActor, 'settings:manage')): ?>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#systemsettings" aria-controls="systemsettings" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">System Settings</button></li>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#emailsettings" aria-controls="emailsettings" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Email settings</button></li>
<?php endif; ?>
<?php if (adminCan($adminActor, 'users:manage')): ?>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#adminuser" aria-controls="adminuser" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Admin Users</button></li>
<?php endif; ?>
<?php if (adminCan($adminActor, 'apikeys:manage')): ?>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#serviceapikeys" aria-controls="serviceapikeys" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Service API Keys</button></li>
<?php endif; ?>
          </ul>
        </div>
      </li>
<?php endif; ?>
      <li class="border-top my-3" aria-hidden="true"></li>
      <li class="mb-1">
        <button class="btn btn-toggle d-inline-flex align-items-center rounded border-0" data-bs-toggle="collapse" data-bs-target="#account-collapse" aria-expanded="true">Account</button>
        <div class="collapse show" id="account-collapse">
          <ul class="btn-toggle-nav list-unstyled fw-normal pb-1 small">
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#updatepassword" aria-controls="updatepassword" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Update Password</button></li>
            <li><button type="button" data-bs-toggle="collapse" data-bs-target="#apikeys" aria-controls="apikeys" aria-expanded="false" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">My API keys</button></li>
            <li><a href="logout.php" class="btn btn-sm border-0 link-body-emphasis d-inline-flex rounded">Log out</a></li>
          </ul>
        </div>
      </li>
      <li class="nav-item">
        <p class="small text-muted"><em><?=strtolower(getSetting($db, 'software_version'))?>/<?=strtolower(getSetting($db, 'database_version'))?>/<?=strtolower(gethostname())?></em></p>
      </li>
    </ul>
  </nav>
  <div class="flex-grow-1" id="adminpanels" tabindex="-1">
<?php
// Page fragments refuse direct requests unless this is defined.
define('ADMIN_PORTAL', true);

// Messages from the last action, shown above the panels. A refused form also sends back
// what was typed, so admin.js can fill it in again without retyping.
$adminFlash = adminTakeFlash($_SESSION);
foreach ($adminFlash['messages'] as $adminMessage) {
  $adminKind = $adminMessage['kind'];
  $adminClass = $adminKind === 'danger' ? 'danger' : $adminKind;
  $adminRole = $adminKind === 'danger' ? 'alert' : 'status';
  echo '<div class="alert alert-' . $adminClass . ' admin-flash" role="' . $adminRole . '">';
  echo '<span>' . e($adminMessage['message']) . '</span>';
  if ($adminMessage['link'] !== null) {
    echo ' <a class="alert-link" href="#' . e($adminMessage['link']) . '">Go to ' . e(adminPanelLabels()[$adminMessage['link']]) . '</a>';
  }
  echo '</div>';
}
if ($adminFlash['keep'] !== null) {
  echo '<script type="application/json" id="admin-keep">'
    . json_encode($adminFlash['keep'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)
    . '</script>';
}

include('pageoverview.php');
if (adminCan($adminActor, 'incidents:write')) { include('pageaddincident.php'); }
if (adminCan($adminActor, 'incidents:write')) { include('pageupdateincident.php'); }
if (adminCan($adminActor, 'services:write')) { include('pagemanageservices.php'); }
if (adminCan($adminActor, 'services:write')) { include('pagemanageservicegroups.php'); }
if (adminCan($adminActor, 'pes:write')) { include('pagepes.php'); }
if (adminCan($adminActor, 'incidents:write')) { include('pageplannedmaintenance.php'); }
if (adminCan($adminActor, 'monitors:manage')) { include('pagemonitors.php'); }
if (adminCan($adminActor, 'settings:manage')) { include('pagesystemsettings.php'); }
if (adminCan($adminActor, 'settings:manage')) { include('pagemail.php'); }
if (adminCan($adminActor, 'users:manage')) { include('pageadminuser.php'); }
include('pageownpassword.php');
if (adminCan($adminActor, 'apikeys:manage')) { include('pageadminapikeys.php'); }
include('pageapikeys.php');
?>
  </div>
<?php
include('pagemodals.php');
?>
</div>
<style>
.dropdown-toggle { outline: 0; }

.btn-toggle {
  padding: .25rem .5rem;
  font-weight: 600;
  color: var(--bs-emphasis-color);
  background-color: transparent;
}
.btn-toggle:hover,
.btn-toggle:focus {
  color: rgba(var(--bs-emphasis-color-rgb), .85);
  background-color: var(--bs-tertiary-bg);
}

.btn-toggle::before {
  width: 1.25em;
  line-height: 0;
  content: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='rgba%280,0,0,.5%29' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M5 14l6-6-6-6'/%3e%3c/svg%3e");
  transition: transform .35s ease;
  transform-origin: .5em 50%;
}

[data-bs-theme="dark"] .btn-toggle::before {
  content: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='rgba%28255,255,255,.5%29' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M5 14l6-6-6-6'/%3e%3c/svg%3e");
}

.btn-toggle[aria-expanded="true"] {
  color: rgba(var(--bs-emphasis-color-rgb), .85);
}
.btn-toggle[aria-expanded="true"]::before {
  transform: rotate(90deg);
}

.btn-toggle-nav a,
.btn-toggle-nav button {
  padding: .1875rem .5rem;
  margin-top: .125rem;
  margin-left: 1.25rem;
}
.btn-toggle-nav a:hover,
.btn-toggle-nav a:focus,
.btn-toggle-nav button:hover,
.btn-toggle-nav button:focus {
  background-color: var(--bs-tertiary-bg);
}

.btn-toggle-nav button[aria-current="page"] {
  font-weight: 600;
  text-decoration: underline;
}

.scrollarea {
  overflow-y: auto;
}

/* A top-level item opens a panel directly, so it has no disclosure arrow. */
.btn-toggle-flat::before,
[data-bs-theme="dark"] .btn-toggle-flat::before {
  content: none;
}

.admin-flash {
  margin-top: 1rem;
}
.admin-flash:focus {
  outline: 2px solid var(--bs-focus-ring-color, #86b7fe);
  outline-offset: 2px;
}

</style>
<?php
include('../templates/_footer.php');
?>
<script src="/assets/js/admin.js"></script>
