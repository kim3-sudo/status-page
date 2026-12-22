<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Public sign-up for email updates. POST only. The reply does not say whether an
// address is already subscribed (see requestSubscription() in lib/notifications.php).
include('templates/_header.php');
?>
<div class="container my-5">
  <div class="row">
    <div class="col">
<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  header('Allow: POST');
  echo '<p>Use the subscribe form on the <a href="./">status page</a>.</p>';
} else {
  $result = requestSubscription($db, (string)($_POST['email'] ?? ''), time());
  echo '<p' . ($result['ok'] ? '' : ' class="text-danger"') . '>' . e($result['message']) . '</p>';
  echo '<p><a href="./" class="btn btn-primary">Back to the status page</a></p>';
}
?>
    </div>
  </div>
</div>
<?php include('templates/_footer.php'); ?>
