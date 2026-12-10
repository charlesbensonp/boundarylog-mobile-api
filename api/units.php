
<?php

require_once __DIR__ . '/_mobile_auth.php';

$user = require_mobile_user();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

function mobile_unit_input(): array
{
    $in = json_in();

    $body = strtoupper(trim((string)($in['body_number'] ?? '')));
    $daily = $in['daily_boundary'] ?? null;
    $status = $in['status'] ?? 'active';

    if ($body === '' || strlen($body) > 20) {
        json_out(['success' => false, 'message' => 'Invalid body number.'], 422);
    }

    if (!is_numeric($daily) || (float)$daily <= 0 || (float)$daily > 5000) {
        json_out(['success' => false, 'message' => 'Daily boundary must be above 0 and at most 5000.'], 422);
    }

    if (!in_array($status, ['active', 'maintenance', 'inactive'], true)) {
        json_out(['success' => false, 'message' => 'Invalid unit status.'], 422);
    }

    return [$body, round((float)$daily, 2), $status];
}

switch ($method) {
    case 'GET':
        if ($user['role'] === 'operator') {
            $stmt = db()->query(
                'SELECT id, body_number, daily_boundary, status
                 FROM units
                 ORDER BY body_number'
            );
        } else {
            $stmt = db()->prepare(
                'SELECT un.id, un.body_number, un.daily_boundary, un.status
                 FROM units un
                 JOIN drivers d ON d.unit_id = un.id
                 WHERE d.id = ?'
            );
            $stmt->execute([(int)($user['driver_id'] ?? 0)]);
        }

        json_out([
            'success' => true,
            'units' => $stmt->fetchAll()
        ]);

    case 'POST':
        require_mobile_role('operator');

        [$body, $daily, $status] = mobile_unit_input();

        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM units WHERE body_number = ?'
        );
        $stmt->execute([$body]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'Unit already exists.'], 409);
        }

        $stmt = db()->prepare(
            'INSERT INTO units (body_number, daily_boundary, status)
             VALUES (?, ?, ?)'
        );
        $stmt->execute([$body, $daily, $status]);

        json_out([
            'success' => true,
            'message' => 'Unit added successfully.',
            'id' => (int)db()->lastInsertId()
        ], 201);

    case 'PUT':
        require_mobile_role('operator');

        if (!$id) {
            json_out(['success' => false, 'message' => 'Missing unit ID.'], 400);
        }

        [$body, $daily, $status] = mobile_unit_input();

        $stmt = db()->prepare(
            'SELECT COUNT(*) FROM units WHERE body_number = ? AND id <> ?'
        );
        $stmt->execute([$body, $id]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'Unit already exists.'], 409);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM units WHERE id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() === 0) {
            json_out(['success' => false, 'message' => 'Unit not found.'], 404);
        }

        $stmt = db()->prepare(
            'UPDATE units
             SET body_number = ?, daily_boundary = ?, status = ?
             WHERE id = ?'
        );
        $stmt->execute([$body, $daily, $status, $id]);

        json_out(['success' => true, 'message' => 'Unit updated successfully.']);

    case 'DELETE':
        require_mobile_role('operator');

        if (!$id) {
            json_out(['success' => false, 'message' => 'Missing unit ID.'], 400);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM units WHERE id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() === 0) {
            json_out(['success' => false, 'message' => 'Unit not found.'], 404);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM drivers WHERE unit_id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'A driver is still assigned to this unit.'], 409);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM remittances WHERE unit_id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() > 0) {
            json_out(['success' => false, 'message' => 'This unit has remittance records. Set it to inactive instead.'], 409);
        }

        $stmt = db()->prepare('DELETE FROM units WHERE id = ?');
        $stmt->execute([$id]);

        json_out(['success' => true, 'message' => 'Unit deleted successfully.']);

    default:
        json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
