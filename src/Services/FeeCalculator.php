<?php
declare(strict_types=1);

namespace App\Services;

/** 课酬计算规则：仅已完成(completed)的课时计费；课酬 = 时薪 × 时长(分钟) / 60，四舍五入到分 */
final class FeeCalculator
{
    public static function fee(float $hourlyRate, int $durationMinutes, string $status): float
    {
        if ($status !== 'completed') {
            return 0.0;
        }
        // 四舍五入到分（显式指定 HALF_UP，避免不同默认模式造成 0.125 这类边界不一致）
        return round($hourlyRate * $durationMinutes / 60, 2, PHP_ROUND_HALF_UP);
    }
}