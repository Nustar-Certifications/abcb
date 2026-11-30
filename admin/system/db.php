<?php

require_once __DIR__ . '/env.php';
loadEnvFile();

$hostname = env('DB_HOST', 'localhost');
$username = env('DB_USER', 'root');
$dbname = env('DB_NAME', 'abcb_db');
$password = env('DB_PASSWORD', '');
$port = (int) env('DB_PORT', 3306);

mysqli_report(MYSQLI_REPORT_OFF);

$con = false;
try {
    $con = mysqli_connect($hostname, $username, $password, $dbname, $port);
} catch (Throwable $e) {
    error_log('ABCB database connection: ' . $e->getMessage());
}

if ($con === false || mysqli_connect_errno()) {
    $detail = mysqli_connect_error();
    if ($detail !== '') {
        error_log('ABCB database connection: ' . $detail);
    }
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
    }
    $showDetails = env('APP_ENV', 'local') !== 'production';
    if ($showDetails) {
        echo 'Failed to connect to MySQL: ' . ($detail !== '' ? $detail : 'connection error');
        $paths = envFilePaths();
        echo "\n\n--- .env check ---\n";
        echo '.env path: ' . $paths['env'] . ' (' . (is_readable($paths['env']) ? 'found' : 'MISSING') . ")\n";
        if (is_readable($paths['env_local'])) {
            echo ".env.local found (overrides .env) — update or remove it if the password is old.\n";
        }
        echo 'Using DB_HOST=' . $hostname . ' DB_PORT=' . $port . ' DB_NAME=' . $dbname . ' DB_USER=' . $username . "\n";
        echo 'DB_PASSWORD length: ' . strlen($password) . " (0 = empty / not loaded)\n";
        echo "Hostinger: DB_NAME and DB_USER are usually the same (u123456_name). Wrap passwords with # or spaces in quotes, e.g. DB_PASSWORD=\"your pass\".\n";
    } else {
        echo 'Database connection failed. Check DB settings in .env on the server (Hostinger hPanel → Databases).';
    }
    exit();
}