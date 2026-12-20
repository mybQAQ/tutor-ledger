<?php
declare(strict_types=1);

namespace App\Support;

use App\Http\HttpException;

/** 输入校验与规范化：校验不通过统一抛出 422 VALIDATION_ERROR */
final class Input
{
    public static function string(array $data, string $key, int $min, int $max, string $label): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw HttpException::validation($key, $min <= 1 ? "{$label}不能为空" : "{$label}不能为空且不能少于 {$min} 个字符");
        }
        $value = trim((string) $value);
        $length = mb_strlen($value, 'UTF-8');
        if ($length < $min) {
            throw HttpException::validation($key, $min <= 1 ? "{$label}不能为空" : "{$label}至少需要 {$min} 个字符");
        }
        if ($length > $max) {
            throw HttpException::validation($key, "{$label}不能超过 {$max} 个字符");
        }
        return $value;
    }

    public static function optionalString(array $data, string $key, int $max, string $label, string $default = ''): string
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw HttpException::validation($key, "{$label}格式不正确");
        }
        $value = trim((string) $value);
        if (mb_strlen($value, 'UTF-8') > $max) {
            throw HttpException::validation($key, "{$label}不能超过 {$max} 个字符");
        }
        return $value;
    }

    public static function int(array $data, string $key, int $min, int $max, string $label): int
    {
        $value = $data[$key] ?? null;
        if (is_int($value)) {
            $number = $value;
        } elseif (is_float($value) && floor($value) === $value) {
            $number = (int) $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
            $number = (int) trim($value);
        } else {
            throw HttpException::validation($key, "{$label}必须是整数");
        }
        if ($number < $min || $number > $max) {
            throw HttpException::validation($key, "{$label}必须在 {$min} 到 {$max} 之间");
        }
        return $number;
    }

    public static function number(array $data, string $key, float $min, float $max, string $label): float
    {
        $value = $data[$key] ?? null;
        if (is_bool($value) || $value === null || $value === '' || !is_numeric($value)) {
            throw HttpException::validation($key, "{$label}必须是数字");
        }
        $number = round((float) $value, 2);
        if ($number < $min || $number > $max) {
            throw HttpException::validation($key, "{$label}必须在 {$min} 到 {$max} 之间");
        }
        return $number;
    }

    public static function enum(array $data, string $key, array $allowed, string $label): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw HttpException::validation($key, "{$label}只能是：" . implode(' / ', $allowed));
        }
        return $value;
    }

    public static function date(array $data, string $key, string $label): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw HttpException::validation($key, "{$label}必须是有效日期，格式 YYYY-MM-DD");
        }
        return trim($value);
    }

    public static function month(array $data, string $key, string $label): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim($value))) {
            throw HttpException::validation($key, "{$label}格式应为 YYYY-MM");
        }
        return trim($value);
    }

    /** 查询参数中的可选月份：为空返回 null，否则校验 */
    public static function optionalMonth(array $data, string $key, string $label): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        return self::month($data, $key, $label);
    }
}