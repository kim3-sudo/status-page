<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Confirms an email subscription from the link in the confirmation email.
include('templates/_header.php');
?>
<div class="container my-5">
  <div class="row">
    <div class="col">
<?php
$token = (string)($_GET['token'] ?? '');
if (confirmSubscription($db, $token, time())) {
  echo '<h1>Subscription confirmed</h1><p>You will receive email when the status of this site changes. Each email has a link to unsubscribe.</p>';
} else {
  echo '<h1>This link has expired</h1><p>The link is not valid any more. Subscribe again from the status page to get a new one.</p>';
}
?>
      <p><a href="./" class="btn btn-primary">Back to the status page</a></p>
    </div>
  </div>
</div>
<?php include('templates/_footer.php'); ?>
