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