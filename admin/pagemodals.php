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
<?php require('_guard.php'); ?>
<?php if (adminCan($adminActor, 'services:write')): ?>
<?php
$servicesql = 'SELECT service_id, service_name FROM services';
$serviceresult = $db->all($servicesql);
if ($serviceresult !== []) {
  foreach ($serviceresult as $servicerow) {
?>
<div class="modal fade" id="servicemodal<?=e($servicerow['service_id'])?>delete" tabindex="-1" aria-labelledby="servicemodal<?=e($servicerow['service_id'])?>deletehelp" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="servicemodal<?=e($servicerow['service_id'])?>deletehelp">Delete Confirmation</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="deleteservice.php" method="post">
          <input type="hidden" name="deleteserviceid" value="<?=e($servicerow['service_id'])?>">
          <p>Delete the service <?=e($servicerow['service_name'])?>?</p>
          <button type="submit" class="btn btn-danger">Delete</button>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
    $subservicerow = $db->one('SELECT service_id, service_name, servicegroup_id, service_description, service_link FROM services WHERE service_id = ?', [(int)$servicerow['service_id']]);
    if ($subservicerow !== null) {
?>
<div class="modal fade" id="servicemodal<?=e($servicerow['service_id'])?>" tabindex="-1" aria-labelledby="servicemodal<?=e($servicerow['service_id'])?>label" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="servicemodal<?=e($servicerow['service_id'])?>label"><?=e($subservicerow['service_name'])?> Details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="updateservice.php" method="post">
          <input type="hidden" id="update<?=e($servicerow['service_id'])?>id" name="updateid" value="<?=e($servicerow['service_id'])?>">
          <div class="mb-3">
            <label for="update<?=e($servicerow['service_id'])?>name" class="form-label">Update Name<span class="required">*</span></label>
            <input type="text" class="form-control" id="update<?=e($servicerow['service_id'])?>name" name="updatename" value="<?=e($subservicerow['service_name'])?>">
          </div>
          <div class="mb-3">
            <label for="update<?=e($servicerow['service_id'])?>group" class="form-label">Update Group<span class="required">*</span></label>
            <select class="form-control" id="update<?=e($servicerow['service_id'])?>group" name="updategroup">
<?php
      $subservicegroupsql = 'SELECT servicegroup_id, servicegroup_name FROM servicegroups ORDER BY servicegroup_name ASC';
      $subservicegroupresult = $db->all($subservicegroupsql);
      if ($subservicegroupresult !== []) {
        foreach ($subservicegroupresult as $subservicegrouprow) {
          if ($subservicegrouprow['servicegroup_id'] == $subservicerow['servicegroup_id']) {
            echo '<option selected value="' . e($subservicegrouprow['servicegroup_id']) . '">' . e($subservicegrouprow['servicegroup_name']) . '</option>';
          } else {
            echo '<option value="' . e($subservicegrouprow['servicegroup_id']) . '">' . e($subservicegrouprow['servicegroup_name']) . '</option>';
          }
        }
      }
?>
            </select>
          </div>
          <div class="mb-3">
            <label for="update<?=e($servicerow['service_id'])?>description" class="form-label">Update Description</label>
            <textarea maxlength="144" name="updatedescription" id="update<?=e($servicerow['service_id'])?>description" class="form-control"><?=e($subservicerow['service_description'])?></textarea>
          </div>
          <div class="mb-3">
            <label for="update<?=e($servicerow['service_id'])?>link" class="form-label">Update Link</label>
            <input type="url" maxlength="120" name="updatelink" id="update<?=e($servicerow['service_id'])?>link" class="form-control" value="<?=e($subservicerow['service_link'])?>">
          </div>
          <button type="submit" class="btn btn-primary">Submit</button>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
    } else {
?>
<div class="modal fade" id="servicemodal<?=e($subservicerow['service_id'])?>" tabindex="-1" aria-labelledby="servicemodal<?=e($subservicerow['service_id'])?>label" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="servicemodal<?=e($subservicerow['service_id'])?>label">Service detail error</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>Error: details for service with ID <?=e($subservicerow['service_id'])?> are unavailable or could not be fetched.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
    }
  }
} else {
  echo '';
}
$servicegroupsql = 'SELECT servicegroup_id, servicegroup_name FROM servicegroups';
$servicegroupresult = $db->all($servicegroupsql);
if ($servicegroupresult !== []) {
  foreach ($servicegroupresult as $servicegrouprow) {
?>
<div class="modal fade" id="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>delete" tabindex="-1" aria-labelledby="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>deletelabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>deletelabel">Delete Confirmation</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="deleteservicegroup.php" method="post">
          <input type="hidden" name="deleteservicegroupid" value="<?=e($servicegrouprow['servicegroup_id'])?>">
          <p>Delete the service group <?=e($servicegrouprow['servicegroup_name'])?>?</p>
          <button type="submit" class="btn btn-danger">Delete</button>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
    $subsgrow = $db->one('SELECT servicegroup_id, servicegroup_name FROM servicegroups WHERE servicegroup_id = ?', [(int)$servicegrouprow['servicegroup_id']]);
    if ($subsgrow !== null) {
?>
<div class="modal fade" id="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>modal" tabindex="-1" aria-labelledby="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>modallabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>modallabel"><?=e($subsgrow['servicegroup_name'])?> Details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="updateservicegroup.php" method="post">
          <input type="hidden" id="updateservicegroup<?=e($servicegrouprow['servicegroup_id'])?>id" name="updateservicegroupid" value="<?=e($servicegrouprow['servicegroup_id'])?>">
          <div class="mb-3">
            <label for="updateservicegroup<?=e($servicegrouprow['servicegroup_id'])?>name" class="form-label">Update Service Group Name<span class="required">*</span></label>
            <input class="form-control" id="updateservicegroup<?=e($servicegrouprow['servicegroup_id'])?>name" name="updateservicegroupname" value="<?=e($servicegrouprow['servicegroup_name'])?>" type="text">
          </div>
          <button type="submit" class="btn btn-primary">Submit</button>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
    } else {
?>
<div class="modal fade" id="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>modal" tabindex="-1" aria-labelledby="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>modallabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="servicegroup<?=e($servicegrouprow['servicegroup_id'])?>modallabel">Service group detail error</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>Error: details for service group with ID <?=e($servicegrouprow['servicegroup_id'])?> are unavailable or could not be fetched.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
    }
  }
} else {
  echo '';
}
?>
<?php endif; ?>
<?php if (adminCan($adminActor, 'users:manage')): ?>
<?php
$usersql = 'SELECT user_id, user_last_name, user_first_name, user_email FROM users';
$userresult = $db->all($usersql);
foreach ($userresult as $userrow) {
?>
<div class="modal fade" id="user<?=e($userrow['user_id'])?>modal" tabindex="-1" aria-labelledby="user<?=e($userrow['user_id'])?>modallabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="user<?=e($userrow['user_id'])?>modallabel"><?=e($userrow['user_first_name'])?>&nbsp;<?=e($userrow['user_last_name'])?>'s Details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="updateuser.php" method="post">
          <input type="hidden" id="updateuser<?=e($userrow['user_id'])?>id" name="updateuserid" value="<?=e($userrow['user_id'])?>">
          <div class="mb-3">
            <label for="updateuser<?=e($userrow['user_id'])?>firstname" class="form-label">Update First Name<span class="required">*</span></label>
            <input class="form-control" id="updateuser<?=e($userrow['user_id'])?>firstname" name="updateuserfirstname" type="text" value="<?=e($userrow['user_first_name'])?>">
          </div>
          <div class="mb-3">
            <label for="updateuser<?=e($userrow['user_id'])?>lastname" class="form-label">Update Last Name<span class="required">*</span></label>
            <input class="form-control" id="updateuser<?=e($userrow['user_id'])?>lastname" name="updateuserlastname" type="text" value="<?=e($userrow['user_last_name'])?>">
          </div>
          <div class="mb-3">
            <label for="updateuser<?=e($userrow['user_id'])?>email" class="form-label">Update Email Address<span class="required">*</span></label>
            <input class="form-control" id="updateuser<?=e($userrow['user_id'])?>email" name="updateuseremail" type="email" value="<?=e($userrow['user_email'])?>">
          </div>
<?php
if (adminCan($adminActor, 'users:credentials')) {
?>
          <div class="mb-3">
            <label for="updateuser<?=e($userrow['user_id'])?>password" class="form-label">Update Password</label>
            <input class="form-control" id="updateuser<?=e($userrow['user_id'])?>password" name="updateuserpassword" type="password" autocomplete="new-password" placeholder="Leave blank to leave unchanged">
          </div>
<?php
}
?>
          <button type="submit" class="btn btn-primary">Submit</button>
        </form>
<?php
$grantee = loadPrincipal($db, (int)$userrow['user_id']);
if (adminCan($adminActor, 'users:grant') && $grantee !== null && !$grantee->superuser):
?>
        <form action="updateuserpermissions.php" method="post" class="mt-3">
          <input type="hidden" name="updateuserid" value="<?=e($userrow['user_id'])?>">
          <fieldset>
            <legend class="form-label fs-6">Permissions</legend>
<?php foreach (authzGrantablePermissions() as $permission): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="permissions[]" value="<?=e($permission)?>" id="user<?=e($userrow['user_id'])?>perm<?=e(str_replace(':', '-', $permission))?>"<?=isset($grantee->grants[$permission]) ? ' checked' : ''?>>
              <label class="form-check-label" for="user<?=e($userrow['user_id'])?>perm<?=e(str_replace(':', '-', $permission))?>"><?=e(AUTHZ_CATALOGUE[$permission]['label'])?></label>
            </div>
<?php endforeach; ?>
          </fieldset>
          <p class="small text-muted mt-2">Every account can already read the status, services and incidents through the API. Superusers always hold every permission.</p>
          <button type="submit" class="btn btn-primary">Save Permissions</button>
        </form>
<?php endif; ?>
<?php
if (adminCan($adminActor, 'users:credentials')) {
  $enrollment = $db->value('SELECT user_totpenabled FROM users WHERE user_id = ?', [(int)$userrow['user_id']]);
  if ($enrollment == 1) {
?>
        <form action="updatetotpadmin.php" method="post" class="mt-3">
          <input type="hidden" name="totpuserid" value="<?=e($userrow['user_id'])?>">
          <label class="form-label">Resetting 2FA configuration will immediately disable two-factor authentication for this user! The user must re-enroll in two-factor authentication themselves.</label>
          <button type="submit" class="btn btn-danger">Reset 2FA For User</button>
        </form>
<?php
  } else {
    echo '<p class="form-label mt-3">This user is not enrolled in two-factor authentication.</p>';
  }
}
?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="user<?=e($userrow['user_id'])?>delete" tabindex="-1" aria-labelledby="user<?=e($userrow['user_id'])?>deletelabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="user<?=e($userrow['user_id'])?>deletelabel">Delete Confirmation</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="deleteuser.php" method="post">
          <input type="hidden" name="deleteuserid" value="<?=e($userrow['user_id'])?>">
          <p>Delete the user <?=e($userrow['user_first_name'])?> <?=e($userrow['user_last_name'])?>?</p>
          <button type="submit" class="btn btn-danger">Delete</button>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
}
?>
<?php endif; ?>
<?php if (adminCan($adminActor, 'apikeys:manage')): ?>
<?php
$result = $db->all('SELECT apikeys_id, apikeys_nickname FROM apikeys WHERE apikeys_is_personal = ?', [0]);
if ($result !== []) {
  foreach ($result as $row) {
?>
<div class="modal fade" id="serviceapi<?=e($row['apikeys_id'])?>delete" tabindex="-1" aria-labelledby="serviceapi<?=e($row['apikeys_id'])?>deletelabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="serviceapi<?=e($row['apikeys_id'])?>deletelabel">Delete Confirmation</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form action="deleteserviceapikey.php" method="post">
          <input type="hidden" name="keyid" value="<?=e($row['apikeys_id'])?>">
          <p>Delete the API key <?=e($row['apikeys_nickname'] ?? 'with no nickname')?>?</p>
          <button type="submit" class="btn btn-danger">Delete</button>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<?php
  }
}
?>
<?php endif; ?>
<div class="modal fade" id="messagestylemodal" tabindex="-1" aria-labelledby="messagestylelabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-fullscreen-lg-down modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="messagestylelabel">Message Style Guide and Examples</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" tabindex="0" role="region" aria-labelledby="messagestylelabel">
        <p class="mb-3">This style guide is provided to keep the messaging for incidents consistent, regardless of who is writing the message. Examples are also provided as part of this style guide.</p>
<?php
include('_incidentstyleguide.php');
?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="pesstyle" tabindex="-1" aria-labelledby="pesmodallabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-fullscreen-lg-down modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="pesmodallabel">Post-Event Summary Style Guide</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" tabindex="0" role="region" aria-labelledby="pesmodallabel">
        <p class="mb-3">This style guide is provided to keep the style of post-event summaries consistent, regardless of who is writing or publishing them.</p>
<?php
include('_pesstyleguide.php');
?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="twofactorwarning" tabindex="-1" aria-labelledby="twofactorwarninglabel" aria-hidden="true" data-show-on-load="<?=(isset($_SESSION['twofactornotenrolled']) && $_SESSION['twofactornotenrolled'] == 1) ? 'true' : 'false'?>">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="twofactorwarninglabel">Two-Factor Warning</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3">This account is not enrolled in two-factor authentication. Enroll on the <b>Update Password</b> page, then log out and back in.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Acknowledge</button>
      </div>
    </div>
  </div>
</div>
<div class="modal fade" id="apiguide" tabindex="-1" aria-labelledby="apiguidelabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-5" id="apiguidelabel">API Programming Guide</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3">This RESTful API programming guide will go over the endpoints and their uses. All API endpoints return JSON data.</p>
        <hr class="my-3">
        <h3 class="h5">Authentication</h3>
        <p>To start using any API endpoints, you'll need to generate an API key for your account or a service account. API keys are widely scoped and cannot be fine-grained (yet).</p>
        <p>To authenticate, send your API key in an <code>Authorization: Bearer &lt;key&gt;</code> header. Include the entire API key and nothing more. The older <code>authkey</code> URL parameter still works for now, but it is deprecated because URLs are written to web server logs.</p>
        <p>API keys are 128 characters long and consist of uppercase letters, lowercase letters, and numbers. The API key is case-sensitive, and should not contain any ambiguous letters or numbers.</p>
        <hr class="my-3">
        <h3 class="h5">Service Endpoint&nbsp;<span class="badge badge-get">GET</span></h3>
        <code>/api/service</code>
        <h4 class="h6 mt-3">Service Status Overview</h4>
        <p>Place a <span class="badge badge-get">GET</span> request to the endpoint with only the authentication parameter. The returned JSON object looks like:</p>
        <code>
{
  "service_status_short": A three-character code for overall service status,
  "service_status_brief": A one or two word description for overall service status,
  "service_status_description": An English sentence for overall service status
}
        </code>
        <h4 class="h6 mt-3">Specific Service Status</h4>
        <p>Place a <span class="badge badge-get">GET</span> request to the endpoint with authentication (your Bearer header) and a specific service ID (<code>service_id</code>) as parameters. The returned JSON object looks like:</p>
        <code>
{
  "service_id": The ID of the service, which can be safely typecast to int,
  "service_name": The name of the service,
  "service_description": An optional service description,
  "service_link": An optional link that goes to the service,
  "service_status_short": The three-character code for the service's status,
  "service_status": A one or two word description for the service's status
}
        </code>
        <hr class="my-3">
        <h3 class="h5">Incident Endpoint&nbsp;<span class="badge badge-get">GET</span>&nbsp;<span class="badge badge-post">POST</span></h3>
        <code>/api/incident</code>
        <h4 class="h6 mt-3">Get Incidents</h4>
        <p>Place a <span class="badge badge-get">GET</span> request to the endpoint with only the authentication parameter. The returned JSON object contains incident information.
        <h4 class="h6 mt-3">Get Incident Updates</h4>
        <p>Place a <span class="badge badge-get">GET</span> request to the endpoint with authentication (your Bearer header) and an incident ID (<code>incident_id</code>). The returned JSON object contains all incident updates for the incident ID provided.</p>
        <h4 class="h6 mt-3">Post New Incident</h4>
        <p>Place a <span class="badge badge-post">POST</span> request to the endpoint with authentication (your Bearer header), the <code>type</code> set to <code>incident</code>, an incident description (<code>incident_description</code>), incident update HTML text (<code>incident_update</code>), the three-character coded incident status (<code>IDE</code> for identified, <code>INV</code> for investigating, <code>MON</code> for monitoring, and <code>RES</code> for resolved in <code>incident_status</code>), a comma-separated list of affected service IDs (<code>affected_services</code>), and the three-character coded outage severity (<code>MAJ</code> for major outage, <code>MIN</code> for minor outage, <code>DEG</code> for degraded performance in <code>outage_severity</code>). The returned JSON object contains the inserted information, along with the incident ID.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
