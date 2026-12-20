<?php
/**
 * 命令行种子脚本：php database/seed.php
 * 建表并写入演示账号（demo / demo1234）与示例学生、课时数据（幂等，可重复执行）。
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许命令行执行\n");
}

define('TL_BASE', dirname(__DIR__));
require TL_BASE . '/src/bootstrap.php';

$config = tl_config(TL_BASE);
date_default_timezone_set((string) ($config['app']['timezone'] ?? 'Asia/Shanghai'));

try {
    $driver = (string) ($config['db']['driver'] ?? 'sqlite');
    $db = App\Database::connect($config['db'], TL_BASE);
    $result = App\Seeder::run($db, $driver, TL_BASE . '/database');
} catch (Throwable $e) {
    fwrite(STDERR, '初始化失败：' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo '[课时账本] ' . $result['message'] . PHP_EOL;
if ($result['seeded']) {
    echo '演示账号：' . $result['demo_username'] . ' / ' . $result['demo_password'] . PHP_EOL;
    echo '示例学生：' . $result['students'] . ' 名，示例课时：' . $result['lessons'] . ' 条' . PHP_EOL;
}