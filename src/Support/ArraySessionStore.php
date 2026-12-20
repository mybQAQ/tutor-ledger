<?php
declare(strict_types=1);

namespace App\Support;

/** 测试用内存会话存储 */
final class ArraySessionStore implements SessionStore
{
    private array $data = [];
    public int $regenerateCount = 0;

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function regenerate(): void
    {
        $this->regenerateCount++;
    }

    public function destroy(): void
    {
        $this->data = [];
    }
}