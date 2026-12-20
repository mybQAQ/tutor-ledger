<?php
/**
 * 代码规范检查：对项目内所有 PHP 文件执行 `php -l` 语法检查。
 * 用法：php scripts/lint.php     （全部通过退出码 0，否则 1）
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许命令行执行\n");
}

$root = dirname(__DIR__);
$skip = ['.git', 'dist', 'vendor', 'node_modules', '.phpunit.cache', 'logs'];

$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $current) use ($skip): bool {
            return !in_array($current->getFilename(), $skip, true);
        }
    )
);
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $files[] = $file->getPathname();
    }
}
sort($files);

$failed = 0;
foreach ($files as $file) {
    $output = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);
    if ($code !== 0) {
        $failed++;
        echo '[FAIL] ' . substr($file, strlen($root) + 1) . PHP_EOL . implode(PHP_EOL, $output) . PHP_EOL;
    }
}

$total = count($files);
if ($failed > 0) {
    fwrite(STDERR, "lint 失败：{$failed}/{$total} 个文件存在语法错误" . PHP_EOL);
    exit(1);
}
echo "lint 通过：共检查 {$total} 个 PHP 文件，无语法错误" . PHP_EOL;
exit(0);