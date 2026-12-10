<?php

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $header, $matches)) {
    json_out([
        'success' => false,
        'message' => 'Invalid token.'
    ], 401);
}

$tokenHash = hash('sha256', $matches[1]);

$stmt = db()->prepare(
    'DELETE FROM user_tokens WHERE token_hash = ?'
);

$stmt->execute([$tokenHash]);

json_out([
    'success' => true,
    'message' => 'Logged out successfully.'
]);
