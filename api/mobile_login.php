
<?php

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out([
        'success' => false,
        'message' => 'Method not allowed'
    ], 405);
}

$input = json_in();

$username = trim((string)($input['username'] ?? ''));
$password = (string)($input['password'] ?? '');

if ($username === '' || $password === '') {
    json_out([
        'success' => false,
        'message' => 'Username and password are required.'
    ], 422);
}

// Find the user and their driver information.
$stmt = db()->prepare(
    'SELECT u.id, u.username, u.password, u.role,
            d.id AS driver_id, d.full_name
     FROM users u
     LEFT JOIN drivers d ON d.user_id = u.id
     WHERE u.username = ?
     LIMIT 1'
);

$stmt->execute([$username]);
$user = $stmt->fetch();

// Verify username and password.
if (!$user || !password_verify($password, $user['password'])) {
    json_out([
        'success' => false,
        'message' => 'Wrong username or password.'
    ], 401);
}

// Generate a secure authentication token.
$token = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $token);

$expiresAt = date(
    'Y-m-d H:i:s',
    time() + (30 * 24 * 60 * 60)
);

// Store only the hashed token.
$stmt = db()->prepare(
    'INSERT INTO user_tokens (user_id, token_hash, expires_at)
     VALUES (?, ?, ?)'
);

$stmt->execute([
    $user['id'],
    $tokenHash,
    $expiresAt
]);

unset($user['password']);

$user['id'] = (int)$user['id'];
$user['driver_id'] = $user['driver_id'] !== null
    ? (int)$user['driver_id']
    : null;

json_out([
    'success' => true,
    'message' => 'Login successful.',
    'token' => $token,
    'user' => $user
]);
