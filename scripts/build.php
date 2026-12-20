<?php
/**
 * 构建部署产物：把运行所需文件复制到 dist/deploy/（可直接作为网站根目录上传虚拟主机）。
 * 用法：php scripts/build.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许命令行执行\n");
}

$root = dirname(__DIR__);
$distRoot = $root . '/dist';
$deploy = $distRoot . '/deploy';

function tl_rdelete(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $p = $path . '/' . $item;
        is_dir($p) ? tl_rdelete($p) : unlink($p);
    }
    rmdir($path);
}

function tl_rcopy(string $src, string $dst): int
{
    if (is_file($src)) {
        if (!is_dir(dirname($dst))) {
            mkdir(dirname($dst), 0775, true);
        }
        copy($src, $dst);
        return 1;
    }
    if (!is_dir($dst)) {
        mkdir($dst, 0775, true);
    }
    $count = 0;
    foreach (scandir($src) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $count += tl_rcopy($src . '/' . $item, $dst . '/' . $item);
    }
    return $count;
}

tl_rdelete($deploy);
mkdir($deploy, 0775, true);

// 网站根目录文件
$copied = 0;
foreach (['public/index.php', 'public/index.html', 'public/.htaccess', 'public/web.config'] as $file) {
    $copied += tl_rcopy($root . '/' . $file, $deploy . '/' . basename($file));
}
// 静态资源
$copied += tl_rcopy($root . '/public/assets', $deploy . '/assets');
// 后端源码
$copied += tl_rcopy($root . '/src', $deploy . '/src');
// 数据库 schema 与种子脚本
foreach (['schema.sqlite.sql', 'schema.mysql.sql', 'seed.php', '.htaccess', 'web.config'] as $file) {
    $copied += tl_rcopy($root . '/database/' . $file, $deploy . '/database/' . $file);
}
// 配置示例（真实配置 config.local.php 由 CI 在部署阶段生成，不在此复制）
foreach (['config.example.php', '.htaccess', 'web.config'] as $file) {
    $copied += tl_rcopy($root . '/config/' . $file, $deploy . '/config/' . $file);
}
// 日志目录保护文件（日志文件本身不打包）
foreach (['.htaccess', 'web.config'] as $file) {
    $copied += tl_rcopy($root . '/logs/' . $file, $deploy . '/logs/' . $file);
}

echo "构建完成：dist/deploy/ 共 {$copied} 个文件" . PHP_EOL;
echo '  index.php / index.html / .htaccess / web.config / assets/  → 网站根目录' . PHP_EOL;
echo '  src/ config/ database/ logs/                              → 受 .htaccess / web.config 保护' . PHP_EOL;