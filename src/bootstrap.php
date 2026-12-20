<?php
/**
 * 应用引导：类自动加载 + 配置加载函数。
 * 本文件只做定义，不产生副作用，便于测试直接复用。
 */
declare(strict_types=1);

if (!defined('TL_BASE')) {
    define('TL_BASE', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/**
 * 加载 .env 文件到进程环境变量（已存在的环境变量优先，不会被覆盖）。
 */
function tl_env_load(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2 && (
            ($value[0] === '"' && $value[-1] === '"') ||
            ($value[0] === "'" && $value[-1] === "'")
        )) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

/**
 * 加载配置：默认值(config.example.php) ← config.local.php ← .env ← 真实环境变量（优先级最高）。
 */
function tl_config(string $base): array
{
    $config = require $base . '/config/config.example.php';

    tl_env_load($base . '/.env');

    $localFile = $base . '/config/config.local.php';
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            $config = array_replace_recursive($config, $local);
        }
    }

    $env = static function (string $key): string|false {
        return getenv($key);
    };

    if (($v = $env('APP_ENV')) !== false && $v !== '') {
        $config['app']['env'] = $v;
    }
    if (($v = $env('APP_DEBUG')) !== false && $v !== '') {
        $config['app']['debug'] = filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }
    if (($v = $env('SETUP_TOKEN')) !== false && $v !== '') {
        $config['app']['setup_token'] = $v;
    }
    if (($v = $env('DB_DRIVER')) !== false && $v !== '') {
        $config['db']['driver'] = $v;
    }
    foreach (['DB_HOST' => 'host', 'DB_NAME' => 'name', 'DB_USER' => 'user', 'DB_PASS' => 'pass'] as $envKey => $cfgKey) {
        if (($v = $env($envKey)) !== false && $v !== '') {
            $config['db'][$cfgKey] = $v;
        }
    }
    if (($v = $env('DB_PORT')) !== false && $v !== '') {
        $config['db']['port'] = (int) $v;
    }
    if (($v = $env('SQLITE_PATH')) !== false && $v !== '') {
        $config['db']['sqlite_path'] = $v;
    }
    foreach (['DEEPSEEK_API_KEY' => 'api_key', 'DEEPSEEK_API_BASE' => 'api_base', 'DEEPSEEK_MODEL' => 'model'] as $envKey => $cfgKey) {
        if (($v = $env($envKey)) !== false && $v !== '') {
            $config['deepseek'][$cfgKey] = $v;
        }
    }
    if (($v = $env('DEEPSEEK_TIMEOUT')) !== false && $v !== '') {
        $config['deepseek']['timeout'] = max(1, (int) $v);
    }

    return $config;
}