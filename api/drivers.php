
<?php

require_once __DIR__ . '/_mobile_auth.php';

$user = require_mobile_user();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

function mobile_driver_input(array $in): array
{

    $fullName = trim((string)($in['full_name'] ?? ''));
    $contact = trim((string)($in['contact_number'] ?? ''));
    $unitId = isset($in['unit_id']) && $in['unit_id'] !== ''
        ? (int)$in['unit_id']
        : null;
    $status = $in['status'] ?? 'active';

    if ($fullName === '' || strlen($fullName) > 100) {
        json_out(['success' => false, 'message' => 'Invalid full name.'], 422);
    }

    if (strlen($contact) > 20 ||
        ($contact !== '' && !preg_match('/^[0-9+\-\s]+$/', $contact))) {
        json_out(['success' => false, 'message' => 'Invalid contact number.'], 422);
    }

    if (!in_array($status, ['active', 'inactive'], true)) {
        json_out(['success' => false, 'message' => 'Invalid driver status.'], 422);
    }

    if ($unitId !== null) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM units WHERE id = ?');
        $stmt->execute([$unitId]);

        if ((int)$stmt->fetchColumn() === 0) {
            json_out(['success' => false, 'message' => 'Unit not found.'], 422);
        }
    }

    return [$fullName, $contact, $unitId, $status];
}

switch ($method) {
    case 'GET':
        if ($user['role'] === 'driver') {
            if (!$user['driver_id']) {
                json_out(['success' => false, 'message' => 'No driver profile found.'], 403);
            }

            $stmt = db()->prepare(
                'SELECT d.id, d.user_id, u.username, d.unit_id,
                        un.body_number, un.daily_boundary,
                        d.full_name, d.contact_number, d.status
                 FROM drivers d
                 JOIN users u ON u.id = d.user_id
                 LEFT JOIN units un ON un.id = d.unit_id
                 WHERE d.id = ?'
            );
            $stmt->execute([$user['driver_id']]);
        } else {
            $stmt = db()->query(
                'SELECT d.id, d.user_id, u.username, d.unit_id,
                        un.body_number, un.daily_boundary,
                        d.full_name, d.contact_number, d.status
                 FROM drivers d
                 JOIN users u ON u.id = d.user_id
                 LEFT JOIN units un ON un.id = d.unit_id
                 ORDER BY d.full_name'
            );
        }

        json_out([
            'success' => true,
            'drivers' => $stmt->fetchAll()
        ]);

    case 'POST':
        require_mobile_role('operator');

        $in = json_in();

        [$fullName, $contact, $unitId, $status] = mobile_driver_input($in);

        $username = trim((string)($in['username'] ?? ''));
        $password = (string)($in['password'] ?? '');

        if ($username === '' || strlen($username) > 50) {
            json_out(['success' => false, 'message' => 'Invalid username.'], 422);
        }

        if (strlen($password) < 8 || strlen($password) > 72) {
            json_out(['success' => false, 'message' => 'Password must be 8 to 72 characters.'], 422);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $stmt->execute([$username]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'Username already exists.'], 409);
        }

        db()->beginTransaction();

        try {
            $stmt = db()->prepare(
                'INSERT INTO users (username, password, role)
                 VALUES (?, ?, "driver")'
            );
            $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);

            $userId = (int)db()->lastInsertId();

            $stmt = db()->prepare(
                'INSERT INTO drivers (user_id, unit_id, full_name, contact_number, status)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $unitId, $fullName, $contact, $status]);

            $driverId = (int)db()->lastInsertId();

            db()->commit();

            json_out([
                'success' => true,
                'message' => 'Driver added successfully.',
                'id' => $driverId
            ], 201);

        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }

    case 'PUT':
        require_mobile_role('operator');

        if (!$id) {
            json_out(['success' => false, 'message' => 'Missing driver ID.'], 400);
        }

        $in = json_in();

        [$fullName, $contact, $unitId, $status] = mobile_driver_input($in);

        $stmt = db()->prepare('SELECT user_id FROM drivers WHERE id = ?');
        $stmt->execute([$id]);
        $driver = $stmt->fetch();

        if (!$driver) {
            json_out(['success' => false, 'message' => 'Driver not found.'], 404);
        }

        $username = trim((string)($in['username'] ?? ''));
        if ($username === '' || strlen($username) > 50) {
            json_out(['success' => false, 'message' => 'Invalid username.'], 422);
        }

        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?'
        );
        $stmt->execute([$username, $driver['user_id']]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'Username already exists.'], 409);
        }

        db()->beginTransaction();

        try {
            db()->prepare(
                'UPDATE users SET username = ? WHERE id = ?'
            )->execute([$username, $driver['user_id']]);

            db()->prepare(
                'UPDATE drivers
                 SET full_name = ?, contact_number = ?, unit_id = ?, status = ?
                 WHERE id = ?'
            )->execute([$fullName, $contact, $unitId, $status, $id]);

            $password = (string)($in['password'] ?? '');

            if ($password !== '') {
                if (strlen($password) < 8 || strlen($password) > 72) {
                    json_out(['success' => false, 'message' => 'Password must be 8 to 72 characters.'], 422);
                }

                db()->prepare(
                    'UPDATE users SET password = ? WHERE id = ?'
                )->execute([password_hash($password, PASSWORD_DEFAULT), $driver['user_id']]);
            }

            db()->commit();

            json_out(['success' => true, 'message' => 'Driver updated successfully.']);

        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }

    case 'DELETE':
        require_mobile_role('operator');

        if (!$id) {
            json_out(['success' => false, 'message' => 'Missing driver ID.'], 400);
        }

        $stmt = db()->prepare('SELECT user_id FROM drivers WHERE id = ?');
        $stmt->execute([$id]);
        $driver = $stmt->fetch();

        if (!$driver) {
            json_out(['success' => false, 'message' => 'Driver not found.'], 404);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM remittances WHERE driver_id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'This driver has remittance records and cannot be deleted.'], 409);
        }

        db()->beginTransaction();

        try {
            db()->prepare('DELETE FROM drivers WHERE id = ?')->execute([$id]);
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$driver['user_id']]);

            db()->commit();

            json_out(['success' => true, 'message' => 'Driver deleted successfully.']);

        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }

    default:
        json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
