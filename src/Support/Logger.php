<?php
declare(strict_types=1);

namespace App\Support;

/** 轻量文件日志：记录到 logs/app.log，写入失败时静默忽略，不影响主流程 */
final class Logger
{
    public function __construct(private ?string $file = null)
    {
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    private function write(string $level, string $message, array $context): void
    {
        if ($this->file === null || $this->file === '') {
            return;
        }
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $suffix = $context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $line = sprintf("[%s] [%s] %s%s\n", date('Y-m-d H:i:s'), $level, $message, $suffix);
        @file_put_contents($this->file, $line, FILE_APPEND | LOCK_EX);
    }
}