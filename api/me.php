<?php

require_once __DIR__ . '/_mobile_auth.php';

$user = require_mobile_user();

json_out([
    'success' => true,
    'user' => $user
]);
