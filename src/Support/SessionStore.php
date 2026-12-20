<?php
declare(strict_types=1);

namespace App\Support;

/** 会话存储抽象：生产使用 PHP 原生 Session，测试使用内存数组实现 */
interface SessionStore
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    public function regenerate(): void;

    public function destroy(): void;
}