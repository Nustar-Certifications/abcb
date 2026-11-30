<?php

/**
 * Project root: folder that contains index.php and .env (parent of admin/).
 */
function projectRoot(): string
{
    static $root = null;
    if ($root !== null) {
        return $root;
    }

    $candidates = [
        dirname(__DIR__, 2),
    ];

    $dir = __DIR__;
    for ($i = 0; $i < 6; $i++) {
        $candidates[] = $dir;
        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }

    foreach (array_unique($candidates) as $candidate) {
        $resolved = realpath($candidate);
        if ($resolved === false) {
            continue;
        }
        if (is_file($resolved . DIRECTORY_SEPARATOR . '.env')
            || is_file($resolved . DIRECTORY_SEPARATOR . 'index.php')) {
            $root = $resolved;
            return $root;
        }
    }

    $root = dirname(__DIR__, 2);
    return $root;
}

function parseEnvLineValue(string $raw): string
{
    $value = trim($raw);
    $value = preg_replace("/\r$/", '', $value) ?? $value;

    if ($value === '') {
        return '';
    }

    $quote = $value[0];
    if (($quote === '"' || $quote === "'") && substr($value, -1) === $quote && strlen($value) >= 2) {
        $inner = substr($value, 1, -1);
        if ($quote === '"') {
            return stripcslashes($inner);
        }
        return $inner;
    }

    if ($quote !== '"' && $quote !== "'") {
        $hashPos = strpos($value, ' #');
        if ($hashPos !== false) {
            $value = rtrim(substr($value, 0, $hashPos));
        }
    }

    return $value;
}

function loadEnvFile(?string $path = null): void
{
    static $loadedPaths = [];

    if ($path === null) {
        $root = projectRoot();
        loadEnvFile($root . DIRECTORY_SEPARATOR . '.env');
        loadEnvFile($root . DIRECTORY_SEPARATOR . '.env.local');
        return;
    }

    if (isset($loadedPaths[$path])) {
        return;
    }

    if (!is_readable($path)) {
        $loadedPaths[$path] = true;
        return;
    }

    $content = file_get_contents($path);
    if ($content === false) {
        $loadedPaths[$path] = true;
        return;
    }

    if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
        $content = substr($content, 3);
    }

    $lines = preg_split('/\R/', $content) ?: [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || (isset($line[0]) && $line[0] === '#')) {
            continue;
        }
        if (stripos($line, 'export ') === 0) {
            $line = trim(substr($line, 7));
        }
        if (strpos($line, '=') === false) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        if ($name === '') {
            continue;
        }
        $value = parseEnvLineValue($value);
        $_ENV[$name] = $value;
        if (strpbrk($value, " \t\n\r\0\x0B=") === false) {
            putenv($name . '=' . $value);
        }
    }

    $loadedPaths[$path] = true;
}

/** Paths used when loading .env (for diagnostics only). */
function envFilePaths(): array
{
    $root = projectRoot();
    return [
        'root' => $root,
        'env' => $root . DIRECTORY_SEPARATOR . '.env',
        'env_local' => $root . DIRECTORY_SEPARATOR . '.env.local',
    ];
}

function env(string $key, $default = null)
{
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    $value = getenv($key);
    if ($value !== false) {
        return $value;
    }
    return $default;
}

/**
 * Build site base URL from the current request (for live hosting when .env still says localhost).
 */
function detectAppBaseUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $projectRoot = realpath(dirname(__DIR__, 2));

    if ($docRoot && $projectRoot && strncmp($projectRoot, $docRoot, strlen($docRoot)) === 0) {
        $relative = substr($projectRoot, strlen($docRoot));
        $relative = str_replace('\\', '/', $relative);
        $relative = '/' . trim($relative, '/');
        if ($relative === '/') {
            return $scheme . '://' . $host . '/';
        }
        return $scheme . '://' . $host . $relative . '/';
    }

    $script = $_SERVER['SCRIPT_NAME'] ?? '/';
    $dir = str_replace('\\', '/', dirname($script));
    while ($dir !== '/' && $dir !== '' && $dir !== '.') {
        $base = dirname($dir);
        if (in_array(basename($dir), ['admin', 'process'], true)) {
            $path = $base === '/' || $base === '.' ? '/' : $base . '/';
            return $scheme . '://' . $host . ($path === '/' ? '/' : rtrim($path, '/') . '/');
        }
        $dir = $base;
    }

    return $scheme . '://' . $host . '/';
}

function resolveAppBaseUrl(): string
{
    $configured = trim((string) env('APP_URL', ''));
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $requestIsLocal = $host === ''
        || strpos($host, 'localhost') !== false
        || strpos($host, '127.0.0.1') !== false;
    $configuredIsLocal = $configured === ''
        || stripos($configured, 'localhost') !== false
        || stripos($configured, '127.0.0.1') !== false
        || stripos($configured, 'yourdomain.com') !== false;

    if ($configured !== '' && !($configuredIsLocal && !$requestIsLocal)) {
        return rtrim($configured, '/') . '/';
    }

    return detectAppBaseUrl();
}