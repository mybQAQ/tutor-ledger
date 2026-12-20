<?php
declare(strict_types=1);

use App\Services\FeeCalculator;
use PHPUnit\Framework\TestCase;

final class FeeCalculatorTest extends TestCase
{
    public function test_completed_lesson_fee_is_rate_times_hours(): void
    {
        $this->assertSame(120.0, FeeCalculator::fee(120, 60, 'completed'));
        $this->assertSame(180.0, FeeCalculator::fee(120, 90, 'completed'));
        $this->assertSame(75.0, FeeCalculator::fee(100, 45, 'completed'));
        $this->assertSame(40.0, FeeCalculator::fee(80, 30, 'completed'));
    }

    public function test_fee_rounds_to_two_decimals(): void
    {
        $this->assertSame(66.67, FeeCalculator::fee(100, 40, 'completed'));
        $this->assertSame(33.33, FeeCalculator::fee(100, 20, 'completed'));
        $this->assertSame(53.33, FeeCalculator::fee(80, 40, 'completed'));
    }

    public function test_fee_rounding_boundaries(): void
    {
        // 第三位小数是 6，应进位而不是舍去
        $this->assertSame(41.67, FeeCalculator::fee(100, 25, 'completed'));
        $this->assertSame(39.58, FeeCalculator::fee(95, 25, 'completed'));
        $this->assertSame(56.67, FeeCalculator::fee(85, 40, 'completed'));
        // 恰好一半：四舍五入到分
        $this->assertSame(0.13, FeeCalculator::fee(0.25, 30, 'completed'));
        // 能整除到分的金额保持不变
        $this->assertSame(60.0, FeeCalculator::fee(80, 45, 'completed'));
        $this->assertSame(25.0, FeeCalculator::fee(100, 15, 'completed'));
    }

    public function test_cancelled_and_scheduled_lessons_are_not_charged(): void
    {
        $this->assertSame(0.0, FeeCalculator::fee(120, 60, 'cancelled'));
        $this->assertSame(0.0, FeeCalculator::fee(120, 60, 'scheduled'));
    }

    public function test_zero_rate_gives_zero_fee(): void
    {
        $this->assertSame(0.0, FeeCalculator::fee(0, 90, 'completed'));
    }
}