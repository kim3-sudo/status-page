<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Ends an email subscription. The page asks for a button press: a GET request alone
// does not unsubscribe, so an email scanner that opens the link cannot end the
// subscription by accident.
include('templates/_header.php');
$token = (string)($_REQUEST['token'] ?? '');
$method = $_SERVER['REQUEST_METHOD'];
?>
<div class="container my-5">
  <div class="row">
    <div class="col">
<?php
if ($method === 'POST') {
  if (unsubscribeSubscription($db, $token, time())) {
    echo '<h1>You are unsubscribed</h1><p>You will not receive any more status emails.</p>';
  } else {
    echo '<h1>This link has expired</h1><p>There is no active subscription for this link.</p>';
  }
} elseif (isSubscriberToken($token)) {
  echo '<h1>Unsubscribe from status emails?</h1>'
    . '<form method="post" action="unsubscribe.php">'
    . '<input type="hidden" name="token" value="' . e($token) . '">'
    . '<button class="btn btn-danger" type="submit">Unsubscribe</button>'
    . '</form>';
} else {
  echo '<h1>This link is not valid</h1><p>Use the unsubscribe link from a status email.</p>';
}
?>
      <p><a href="./" class="btn btn-secondary">Back to the status page</a></p>
    </div>
  </div>
</div>
<?php include('templates/_footer.php'); ?>
