
<?php

// Use the hosted MySQL database when deployed.
$databaseUrl = getenv('DATABASE_URL');

if ($databaseUrl) {
    $db = parse_url($databaseUrl);

    if ($db === false) {
        throw new RuntimeException('Invalid database connection URL.');
    }

    $host = $db['host'];
    $port = $db['port'] ?? 3306;
    $dbname = ltrim($db['path'], '/');
    $username = rawurldecode($db['user']);
    $password = rawurldecode($db['pass']);

    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

} else {
    // Keep local XAMPP development working.
    require_once __DIR__ . '/../../it304-3c-pacana-charles-benson/api/_db.php';
}
