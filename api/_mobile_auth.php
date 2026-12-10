
<?php

require_once __DIR__ . '/db.php';

function get_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $header, $matches)) {
        return null;
    }

    return $matches[1];
}

function require_mobile_user(): array
{
    $token = get_bearer_token();

    if (!$token) {
        json_out([
            'success' => false,
            'message' => 'Please log in.'
        ], 401);
    }

    $tokenHash = hash('sha256', $token);

    $stmt = db()->prepare(
        'SELECT u.id, u.username, u.role,
                d.id AS driver_id, d.full_name
         FROM user_tokens t
         JOIN users u ON u.id = t.user_id
         LEFT JOIN drivers d ON d.user_id = u.id
         WHERE t.token_hash = ?
           AND t.expires_at > NOW()
         LIMIT 1'
    );

    $stmt->execute([$tokenHash]);
    $user = $stmt->fetch();

    if (!$user) {
        json_out([
            'success' => false,
            'message' => 'Invalid or expired token.'
        ], 401);
    }

    $user['id'] = (int)$user['id'];
    $user['driver_id'] = $user['driver_id'] !== null
        ? (int)$user['driver_id']
        : null;

    return $user;
}

function require_mobile_role(string $role): array
{
    $user = require_mobile_user();

    if ($user['role'] !== $role) {
        json_out([
            'success' => false,
            'message' => 'Not allowed.'
        ], 403);
    }

    return $user;
}
