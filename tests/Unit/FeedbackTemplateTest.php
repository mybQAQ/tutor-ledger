<?php
declare(strict_types=1);

use App\Services\FeedbackTemplate;
use PHPUnit\Framework\TestCase;

final class FeedbackTemplateTest extends TestCase
{
    private function student(): array
    {
        return ['name' => '湛岚', 'grade' => '四年级', 'subject' => '全科'];
    }

    private function lessons(): array
    {
        return [
            ['lesson_date' => '2026-12-03', 'duration_minutes' => 90, 'topic' => '分数应用题', 'note' => '计算准确率有提升'],
            ['lesson_date' => '2026-12-10', 'duration_minutes' => 60, 'topic' => '简易方程', 'note' => ''],
            ['lesson_date' => '2026-12-14', 'duration_minutes' => 60, 'topic' => '分数应用题', 'note' => ''],
        ];
    }

    public function test_build_uses_real_lesson_data(): void
    {
        $text = FeedbackTemplate::build($this->student(), $this->lessons(), '2026-12', 210, 280.0);

        $this->assertStringContainsString('湛岚', $text);
        $this->assertStringContainsString('2026-12', $text);
        $this->assertStringContainsString('共完成 3 次课', $text);
        $this->assertStringContainsString('3.5 小时', $text);
        $this->assertStringContainsString('280.00 元', $text);
        // 主题去重后按出现顺序列出
        $this->assertStringContainsString('分数应用题、简易方程', $text);
        $this->assertStringContainsString('模板自动汇总生成', $text);
    }

    public function test_build_handles_missing_topics(): void
    {
        $lessons = [['lesson_date' => '2026-12-03', 'duration_minutes' => 60, 'topic' => '', 'note' => '']];
        $text = FeedbackTemplate::build($this->student(), $lessons, '2026-12', 60, 80.0);
        $this->assertStringContainsString('常规复习与巩固练习', $text);
        $this->assertStringContainsString('1 小时', $text);
    }

    public function test_user_prompt_contains_lessons_and_student_info(): void
    {
        $prompt = FeedbackTemplate::userPrompt($this->student(), $this->lessons(), '2026-12', 210, 280.0);
        $this->assertStringContainsString('学生：湛岚（四年级，全科）', $prompt);
        $this->assertStringContainsString('月份：2026-12', $prompt);
        $this->assertStringContainsString('90 分钟｜主题：分数应用题｜备注：计算准确率有提升', $prompt);
        $this->assertStringContainsString('2026-12-10：60 分钟｜主题：简易方程', $prompt);
    }

    public function test_hours_formatting(): void
    {
        $this->assertSame('2', FeedbackTemplate::hours(120));
        $this->assertSame('1.5', FeedbackTemplate::hours(90));
        $this->assertSame('0.8', FeedbackTemplate::hours(45));
        $this->assertSame('0', FeedbackTemplate::hours(0));
    }
}