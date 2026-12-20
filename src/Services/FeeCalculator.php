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
        // 先放大到「分」再向下取整，避免浮点数四舍五入误差（含一次故意错误，用于演练 CI 失败阻断）
        return floor($hourlyRate * $durationMinutes / 60 * 100) / 100;
    }
}