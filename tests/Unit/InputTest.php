<?php
declare(strict_types=1);

use App\Http\HttpException;
use App\Support\Input;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    private function expectValidation(callable $fn, string $field): void
    {
        try {
            $fn();
            $this->fail('应当抛出 422 校验异常');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('VALIDATION_ERROR', $e->errorCode);
            $this->assertArrayHasKey($field, $e->details);
        }
    }

    public function test_string_trims_and_checks_length(): void
    {
        $this->assertSame('湛岚', Input::string(['name' => '  湛岚  '], 'name', 1, 30, '学生姓名'));
        $this->expectValidation(fn () => Input::string(['name' => '   '], 'name', 1, 30, '学生姓名'), 'name');
    }

    public function test_string_rejects_too_long_value(): void
    {
        $this->expectValidation(fn () => Input::string(['name' => str_repeat('长', 31)], 'name', 1, 30, '学生姓名'), 'name');
    }

    public function test_int_accepts_numeric_string_and_rejects_out_of_range(): void
    {
        $this->assertSame(90, Input::int(['duration_minutes' => '90'], 'duration_minutes', 15, 480, '时长'));
        $this->assertSame(60, Input::int(['duration_minutes' => 60.0], 'duration_minutes', 15, 480, '时长'));
        $this->expectValidation(fn () => Input::int(['duration_minutes' => 10], 'duration_minutes', 15, 480, '时长'), 'duration_minutes');
    }

    public function test_int_rejects_non_integer_values(): void
    {
        $this->expectValidation(fn () => Input::int(['duration_minutes' => 'abc'], 'duration_minutes', 15, 480, '时长'), 'duration_minutes');
        $this->expectValidation(fn () => Input::int(['duration_minutes' => 60.5], 'duration_minutes', 15, 480, '时长'), 'duration_minutes');
    }

    public function test_number_validates_rate(): void
    {
        $this->assertSame(80.5, Input::number(['hourly_rate' => '80.5'], 'hourly_rate', 0, 9999, '时薪'));
        $this->expectValidation(fn () => Input::number(['hourly_rate' => -1], 'hourly_rate', 0, 9999, '时薪'), 'hourly_rate');
        $this->expectValidation(fn () => Input::number(['hourly_rate' => 'abc'], 'hourly_rate', 0, 9999, '时薪'), 'hourly_rate');
        $this->expectValidation(fn () => Input::number(['hourly_rate' => true], 'hourly_rate', 0, 9999, '时薪'), 'hourly_rate');
    }

    public function test_date_rejects_impossible_date(): void
    {
        $this->assertSame('2026-12-03', Input::date(['lesson_date' => '2026-12-03'], 'lesson_date', '上课日期'));
        $this->expectValidation(fn () => Input::date(['lesson_date' => '2026-02-30'], 'lesson_date', '上课日期'), 'lesson_date');
        $this->expectValidation(fn () => Input::date(['lesson_date' => '2026/12/03'], 'lesson_date', '上课日期'), 'lesson_date');
    }

    public function test_month_validation(): void
    {
        $this->assertSame('2026-12', Input::month(['month' => '2026-12'], 'month', '月份'));
        $this->expectValidation(fn () => Input::month(['month' => '2026-13'], 'month', '月份'), 'month');
        $this->expectValidation(fn () => Input::month(['month' => '2026-1'], 'month', '月份'), 'month');
        $this->assertNull(Input::optionalMonth([], 'month', '月份'));
    }

    public function test_enum_rejects_unknown_value(): void
    {
        $this->assertSame('completed', Input::enum(['status' => 'completed'], 'status', ['completed', 'cancelled'], '状态'));
        $this->expectValidation(fn () => Input::enum(['status' => 'done'], 'status', ['completed', 'cancelled'], '状态'), 'status');
    }
}