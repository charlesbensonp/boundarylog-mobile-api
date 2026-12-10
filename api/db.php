
<?php

date_default_timezone_set('Asia/Manila');

// Use the hosted database when deployed.
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $databaseUrl = getenv('DATABASE_URL');

    if ($databaseUrl) {
        $config = parse_url($databaseUrl);

        if ($config === false) {
            throw new RuntimeException('Invalid database connection URL.');
        }

        $host = $config['host'];
        $port = $config['port'] ?? 3306;
        $dbname = ltrim($config['path'], '/');
        $username = rawurldecode($config['user']);
        $password = rawurldecode($config['pass']);

        $pdo = new PDO(
            "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        return $pdo;
    }

    // Keep local XAMPP development working.
    require_once __DIR__ . '/../../it304-3c-pacana-charles-benson/api/_db.php';

    return db();
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function json_in(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

set_exception_handler(function (Throwable $e) {
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_out(['error' => 'Server error'], 500);
});
