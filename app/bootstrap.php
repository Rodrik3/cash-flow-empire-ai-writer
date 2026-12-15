<?php
declare(strict_types=1);

$config = require dirname(__DIR__) . '/config/config.example.php';

$databaseUrl = getenv('DATABASE_URL');

if (!$databaseUrl) {
    http_response_code(500);
    exit('DATABASE_URL is missing.');
}

$db = parse_url($databaseUrl);

if (!$db || !isset($db['host'], $db['path'], $db['user'], $db['pass'])) {
    http_response_code(500);
    exit('Invalid database configuration.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('cfe_session');
    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

require_once __DIR__ . '/functions.php';

try {
    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s;sslmode=require',
        $db['host'],
        $db['port'] ?? 5432,
        ltrim($db['path'], '/')
    );

    $pdo = new PDO(
        $dsn,
        rawurldecode($db['user']),
        rawurldecode($db['pass']),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (Throwable $e) {
    http_response_code(500);
    exit('Database connection failed. Check Render configuration.');
}
