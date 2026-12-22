<?php
/*
  Status Page
  Copyright 2026 Sejin Kim

  Licensed under the MIT License. See LICENSE.
*/

// Front controller for the REST API, version 1. Every request under /api/v1 reaches this
// file (see .htaccess here for Apache, and the README for nginx). The routing, the
// authorization and the handlers are in lib/api_v1.php.
require_once __DIR__ . '/../../lib/api.php';
require_once __DIR__ . '/../../lib/api_v1.php';

apiV1Send(apiV1Handle(
    $db,
    $siteZone,
    $_SERVER,
    $_GET,
    $_POST,
    (string)file_get_contents('php://input'),
    time()
));
