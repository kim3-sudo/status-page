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
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
require_once __DIR__ . '/../lib/bootstrap.php';
$static_base_url = $_SERVER['DOCUMENT_ROOT'];

date_default_timezone_set($siteZone->getName());

// Sanitized on display as well as on write, so rows saved before sanitizing existed are safe too.
// Browser titles for pages other than the status page, keyed by the end of the script
// path. The second value is true when the page has no heading of its own, so the
// header supplies one for screen readers. A page can set $pageTitle instead.
$pageTitles = [
  '/login.php' => ['Sign in', false],
  '/authenticate.php' => ['Sign in', true],
  '/twofactorauth.php' => ['Two-factor authentication', true],
  '/pes/index.php' => ['Post-Event Summaries', false],
  '/admin/admin.php' => ['Admin portal', false],
  '/admin/addincident.php' => ['Add incident', true],
  '/admin/updateincident.php' => ['Update incident', true],
  '/admin/addplannedmaintenance.php' => ['Planned maintenance', true],
  '/admin/addservice.php' => ['Add service', true],
  '/admin/updateservice.php' => ['Update service', true],
  '/admin/deleteservice.php' => ['Delete service', true],
  '/admin/addservicegroup.php' => ['Add service group', true],
  '/admin/updateservicegroup.php' => ['Update service group', true],
  '/admin/deleteservicegroup.php' => ['Delete service group', true],
  '/admin/addpes.php' => ['Add post-event summary', true],
  '/admin/adduser.php' => ['Add user', false],
  '/admin/updateuser.php' => ['Update user', true],
  '/admin/deleteuser.php' => ['Delete user', true],
  '/admin/updateownpassword.php' => ['Change password', true],
  '/admin/verifytotpenrollment.php' => ['Two-factor enrollment', false],
  '/admin/updatetotp.php' => ['Two-factor enrollment', true],
  '/admin/updatetotpadmin.php' => ['Reset two-factor authentication', true],
  '/admin/newserviceapikey.php' => ['New service API key', false],
  '/admin/deleteserviceapikey.php' => ['Delete service API key', true],
  '/admin/updateapikeys.php' => ['Rotate API key', false],
  '/admin/updatesettings.php' => ['Update setting', true],
  '/admin/logout.php' => ['Log out', true],
];
$pageHeading = null;
foreach ($pageTitles as $suffix => [$title, $needsHeading]) {
  if (str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', $suffix)) {
    $pageTitle = $title;
    $pageHeading = $needsHeading ? $title : null;
    break;
  }
}

function renderUpdateContent($description) {
  echo sanitizeUpdateBody((string)$description);
}
?>
<!doctype html>
<html lang="en">
<head>
<!-- Well hello there. If you're reading this, perhaps you want a copy of this software? -->
<!-- Find it on GitHub at https://github.com/kim3-sudo/status-page -->
<!-- Made with <3 in Gambier, Ohio -->
<!-- Software version <?=getSetting($db, 'software_version')?> -->
<!-- Database version <?=getSetting($db, 'database_version')?> -->
<?php
// The tag is configured in assets/js/script.js from the data-ga-id attribute on <body>.
$ga_id = getSetting($db, 'ga_measurement_id');
if ($ga_id != ''):
?>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?=e($ga_id)?>"></script>
<?php else: ?>
<!-- No Google tag detected in system configuration -->
<?php endif; ?>
  <title><?=isset($pageTitle) ? e($pageTitle) . ' - ' : ''?><?=e(getSetting($db, 'footer_org'))?> Service Status</title>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
<?php
$meta_desc = getSetting($db, 'meta_description');
if ($meta_desc != ''):
?>
  <meta name="description" content="<?=e($meta_desc)?>">
<?php endif; ?>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="/assets/fontawesome/css/fontawesome.css">
  <link rel="stylesheet" href="/assets/fontawesome/css/brands.css">
  <link rel="stylesheet" href="/assets/fontawesome/css/solid.css">
  <link rel="stylesheet" href="/assets/css/styles.css">
</head>
<body class="d-flex flex-column min-vh-100 bg-light"<?php if (!empty($ga_id)): ?> data-ga-id="<?=e($ga_id)?>"<?php endif; ?>>
  <a class="visually-hidden-focusable p-2" href="<?=str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/admin/admin.php') ? '#adminpanels' : '#main-content'?>">Skip to main content</a>
  <header class="bg-dark p-5 d-flex gap-3 flex-wrap align-items-center justify-content-center justify-content-md-between">
    <?php $org_name = getSetting($db, 'footer_org'); ?>
    <a href="/">
      <img class="d-flex align-items-center mb-2 mb-lg-0" src="<?=e(getSetting($db, 'header_image_location'))?>" alt="<?=e($org_name)?> home" width="102">
    </a>
    <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-md-start">
      <ul class="col nav text-end">
        <li class="nav-item">
          <a href="<?=safeUrl(getSetting($db, 'get_help_destination')) ?? '#'?>" class="btn btn-secondary me-2">Get Help</a>
        </li>
      </ul>
    </div>
  </header>
  <main class="flex-shrink-0" id="main-content" tabindex="-1">
<?php if ($pageHeading !== null): ?>
    <h1 class="visually-hidden"><?=e($pageHeading)?></h1>
<?php endif; ?>
