<?php
/**
 * 前端控制器（唯一入口）：
 * - 开发：php -S 127.0.0.1:8080 -t public public/index.php
 * - 生产：FTP 部署到虚拟主机网站根目录（与 src/ 同级）或项目 public/ 目录
 */
declare(strict_types=1);

// PHP 内置服务器：已存在的静态文件（assets 等）直接返回
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($path !== '/' && is_file(__DIR__ . $path)) {
        return false;
    }
}

define('TL_PUBLIC', __DIR__);
$base = is_dir(__DIR__ . '/src') ? __DIR__ : dirname(__DIR__);
define('TL_BASE', $base);

require $base . '/src/bootstrap.php';

$config = tl_config($base);
date_default_timezone_set((string) ($config['app']['timezone'] ?? 'Asia/Shanghai'));
error_reporting(E_ALL);
ini_set('display_errors', !empty($config['app']['debug']) && ($config['app']['env'] ?? 'development') !== 'production' ? '1' : '0');

try {
    $db = App\Database::connect($config['db'], $base);
    if (($config['db']['driver'] ?? 'sqlite') === 'sqlite') {
        // 本地 SQLite 自动建表（CREATE TABLE IF NOT EXISTS，可重复执行）
        App\Database::migrate($db, 'sqlite', $base . '/database');
    }
} catch (Throwable $e) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => ['code' => 'DB_UNAVAILABLE', 'message' => '数据库连接失败，请稍后再试']], JSON_UNESCAPED_UNICODE);
    exit;
}

$sessionConfig = $config['session'] ?? [];
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name((string) ($sessionConfig['name'] ?? 'tl_session'));
    session_set_cookie_params([
        'lifetime' => (int) ($sessionConfig['lifetime'] ?? 604800),
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (bool) ($sessionConfig['secure'] ?? false) || $https,
    ]);
    session_start();
}

$app = new App\App($config, $db, new App\Support\PhpSessionStore());
$app->handle(App\Http\Request::fromGlobals())->send();