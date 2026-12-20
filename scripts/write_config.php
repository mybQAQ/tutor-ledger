<?php
/**
 * 部署阶段使用：根据环境变量（由 GitHub Secrets 注入）生成 config/config.local.php。
 * 生成的文件只存在于 CI 构建产物与服务器上，不会进入仓库。
 *
 * 用法：php scripts/write_config.php [输出路径]
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许命令行执行\n");
}

$target = $argv[1] ?? (dirname(__DIR__) . '/config/config.local.php');
$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return $value === false ? $default : (string) $value;
};

$config = [
    'app' => [
        'env' => 'production',
        'debug' => false,
        'setup_token' => $env('SETUP_TOKEN'),
    ],
    'db' => [
        'driver' => $env('DB_DRIVER', 'mysql'),
        'host' => $env('DB_HOST', 'localhost'),
        'port' => (int) $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME'),
        'user' => $env('DB_USER'),
        'pass' => $env('DB_PASS'),
    ],
    'deepseek' => [
        'api_key' => $env('DEEPSEEK_API_KEY'),
        'api_base' => $env('DEEPSEEK_API_BASE', 'https://api.deepseek.com'),
        'model' => $env('DEEPSEEK_MODEL', 'deepseek-chat'),
        'timeout' => max(1, (int) $env('DEEPSEEK_TIMEOUT', '8')),
    ],
];

if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
    fwrite(STDERR, "无法创建目录：{$target}\n");
    exit(1);
}

$content = "<?php\n// 本文件由 CI 根据 GitHub Secrets 生成，仅存在于服务器上，请勿提交到仓库\nreturn "
    . var_export($config, true) . ";\n";

if (file_put_contents($target, $content) === false) {
    fwrite(STDERR, "写入失败：{$target}\n");
    exit(1);
}
echo "已生成生产配置：{$target}\n";