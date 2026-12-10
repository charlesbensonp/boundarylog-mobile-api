
<?php

require_once __DIR__ . '/_mobile_auth.php';

// Reuse the original BoundaryLog shortage calculation.
require_once __DIR__ . '/../../it304-3c-pacana-charles-benson/api/_rules.php';

$user = require_mobile_user();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$view = $_GET['view'] ?? '';

function mobile_remittance_input(): array
{
    $in = json_in();

    $driverId = (int)($in['driver_id'] ?? 0);

    $stmt = db()->prepare('SELECT unit_id FROM drivers WHERE id = ?');
    $stmt->execute([$driverId]);
    $driver = $stmt->fetch();

    if (!$driver) {
        json_out(['success' => false, 'message' => 'Driver not found.'], 422);
    }

    if ($driver['unit_id'] === null) {
        json_out(['success' => false, 'message' => 'This driver has no assigned unit.'], 422);
    }

    $date = $in['date'] ?? '';
    $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date);

    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        json_out(['success' => false, 'message' => 'Invalid date. Use YYYY-MM-DD.'], 422);
    }

    if ($date > date('Y-m-d')) {
        json_out(['success' => false, 'message' => 'Date cannot be in the future.'], 422);
    }

    $amount = $in['amount'] ?? null;

    if (!is_numeric($amount) || (float)$amount <= 0 || (float)$amount > MAX_AMOUNT) {
        json_out(['success' => false, 'message' => 'Invalid remittance amount.'], 422);
    }

    return [
        $driverId,
        (int)$driver['unit_id'],
        $date,
        round((float)$amount, 2)
    ];
}

function mobile_driver_scope(array $user): ?int
{
    $asked = isset($_GET['driver_id']) ? (int)$_GET['driver_id'] : null;

    if ($user['role'] === 'driver') {
        $own = $user['driver_id'] ?? null;

        if (!$own) {
            json_out(['success' => false, 'message' => 'No driver profile found.'], 403);
        }

        if ($asked !== null && $asked !== (int)$own) {
            json_out(['success' => false, 'message' => 'Not allowed.'], 403);
        }

        return (int)$own;
    }

    return $asked;
}

switch ($method) {

    case 'GET':

        if ($view === 'shortage') {
            $scope = mobile_driver_scope($user);

            if ($scope !== null) {
                $result = driver_shortage($scope);

                if (!$result) {
                    json_out(['success' => false, 'message' => 'Driver not found.'], 404);
                }

                json_out([
                    'success' => true,
                    'shortage' => $result
                ]);
            }

            $all = [];

            foreach (db()->query('SELECT id FROM drivers ORDER BY full_name')->fetchAll() as $driver) {
                $all[] = driver_shortage((int)$driver['id'], false);
            }

            json_out([
                'success' => true,
                'shortages' => $all
            ]);
        }

        if ($view === 'audit') {
            require_mobile_role('operator');

            json_out([
                'success' => true,
                'audit' => remittances_not_by_operator()
            ]);
        }

        $scope = mobile_driver_scope($user);

        $sql = 'SELECT r.id, r.driver_id, d.full_name,
                       r.unit_id, un.body_number,
                       r.date, r.amount,
                       r.recorded_by, u.username AS recorded_by_username
                FROM remittances r
                JOIN drivers d ON d.id = r.driver_id
                JOIN units un ON un.id = r.unit_id
                JOIN users u ON u.id = r.recorded_by';

        $params = [];

        if ($scope !== null) {
            $sql .= ' WHERE r.driver_id = ?';
            $params[] = $scope;
        }

        $stmt = db()->prepare($sql . ' ORDER BY r.date DESC, r.id DESC');
        $stmt->execute($params);

        json_out([
            'success' => true,
            'remittances' => $stmt->fetchAll()
        ]);

    case 'POST':

        $operator = require_mobile_role('operator');

        [$driverId, $unitId, $date, $amount] = mobile_remittance_input();

        $stmt = db()->prepare(
            'INSERT INTO remittances
             (driver_id, unit_id, date, amount, recorded_by)
             VALUES (?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $driverId,
            $unitId,
            $date,
            $amount,
            $operator['id']
        ]);

        json_out([
            'success' => true,
            'message' => 'Remittance recorded successfully.',
            'id' => (int)db()->lastInsertId()
        ], 201);

    case 'PUT':

        require_mobile_role('operator');

        if (!$id) {
            json_out(['success' => false, 'message' => 'Missing remittance ID.'], 400);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM remittances WHERE id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() === 0) {
            json_out(['success' => false, 'message' => 'Remittance not found.'], 404);
        }

        [$driverId, $unitId, $date, $amount] = mobile_remittance_input();

        db()->prepare(
            'UPDATE remittances
             SET driver_id = ?, unit_id = ?, date = ?, amount = ?
             WHERE id = ?'
        )->execute([$driverId, $unitId, $date, $amount, $id]);

        json_out([
            'success' => true,
            'message' => 'Remittance updated successfully.'
        ]);

    case 'DELETE':

        require_mobile_role('operator');

        if (!$id) {
            json_out(['success' => false, 'message' => 'Missing remittance ID.'], 400);
        }

        $stmt = db()->prepare('SELECT COUNT(*) FROM remittances WHERE id = ?');
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() === 0) {
            json_out(['success' => false, 'message' => 'Remittance not found.'], 404);
        }

        db()->prepare('DELETE FROM remittances WHERE id = ?')->execute([$id]);

        json_out([
            'success' => true,
            'message' => 'Remittance deleted successfully.'
        ]);

    default:

        json_out([
            'success' => false,
            'message' => 'Method not allowed.'
        ], 405);
}
