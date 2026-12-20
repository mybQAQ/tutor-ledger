<?php
declare(strict_types=1);

final class FeedbackTest extends ApiTestCase
{
    private string $month;
    private array $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->register('tutor_a');
        $this->student = $this->createStudent(['name' => '湛岚', 'grade' => '四年级', 'subject' => '全科', 'hourly_rate' => 80]);
        $this->month = (new DateTimeImmutable(date('Y-m-01')))->format('Y-m');
        $this->createLesson($this->student['id'], ['lesson_date' => $this->month . '-03', 'duration_minutes' => 90, 'topic' => '分数应用题']);
        $this->createLesson($this->student['id'], ['lesson_date' => $this->month . '-10', 'duration_minutes' => 60, 'topic' => '简易方程']);
    }

    /** 构造一个 AI 可用的 App：传输层返回固定内容 */
    private function appWithAi(array $config = ['deepseek' => ['api_key' => 'sk-test']]): void
    {
        $this->app = $this->makeApp(function (string $url, array $headers, string $body, int $timeout): array {
            return [200, json_encode(['choices' => [['message' => ['content' => 'AI 生成的月度反馈内容']]]], JSON_UNESCAPED_UNICODE)];
        }, $config);
    }

    public function test_generate_uses_ai_when_available(): void
    {
        $this->appWithAi();

        $res = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);

        $this->assertSame(200, $res->status, $res->body);
        $data = $this->json($res);
        $this->assertSame('ai', $data['source']);
        $this->assertSame('AI 生成的月度反馈内容', $data['content']);
        $this->assertNull($data['fallback_reason']);
        $this->assertSame('湛岚', $data['student_name']);

        $row = $this->pdo->query('SELECT * FROM feedback_reports')->fetch();
        $this->assertSame('ai', $row['source']);
        $this->assertSame('AI 生成的月度反馈内容', $row['content']);
    }

    public function test_generate_falls_back_to_template_when_ai_fails(): void
    {
        $this->app = $this->makeApp(function (): array {
            throw new RuntimeException('Operation timed out after 8001 milliseconds');
        }, ['deepseek' => ['api_key' => 'sk-test']]);

        $res = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);

        $this->assertSame(200, $res->status, $res->body);
        $data = $this->json($res);
        $this->assertSame('template', $data['source']);
        $this->assertStringContainsString('湛岚', $data['content']);
        $this->assertStringContainsString('模板自动汇总生成', $data['content']);
        $this->assertStringContainsString('Operation timed out', (string) $data['fallback_reason']);

        $row = $this->pdo->query('SELECT * FROM feedback_reports')->fetch();
        $this->assertSame('template', $row['source']);
    }

    public function test_generate_falls_back_when_api_key_is_not_configured(): void
    {
        // 默认 App 未配置 api_key
        $res = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);

        $this->assertSame(200, $res->status, $res->body);
        $data = $this->json($res);
        $this->assertSame('template', $data['source']);
        $this->assertStringContainsString('未配置 DEEPSEEK_API_KEY', (string) $data['fallback_reason']);
        $this->assertStringContainsString('共完成 2 次课', $data['content']);
        $this->assertStringContainsString('2.5 小时', $data['content']);
        $this->assertStringContainsString('200.00 元', $data['content']);
    }

    public function test_generate_without_lessons_returns_422(): void
    {
        $res = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => '2020-01']);

        $this->assertSame(422, $res->status);
        $this->assertSame('NO_LESSONS', $this->json($res)['error']['code']);
    }

    public function test_regenerate_overwrites_existing_report(): void
    {
        $this->appWithAi();
        $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);

        // 第二次：AI 失败 → 模板覆盖
        $this->app = $this->makeApp(function (): array {
            return [503, 'service unavailable'];
        }, ['deepseek' => ['api_key' => 'sk-test']]);
        $res = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);

        $this->assertSame(200, $res->status);
        $this->assertSame('template', $this->json($res)['source']);

        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM feedback_reports')->fetchColumn();
        $this->assertSame(1, $count, '同一学生同一月份只应保留一条反馈');

        $items = $this->json($this->request('GET', '/api/feedback', null, ['student_id' => (string) $this->student['id']]))['items'];
        $this->assertCount(1, $items);
        $this->assertSame('template', $items[0]['source']);
        $this->assertSame('湛岚', $items[0]['student_name']);
    }

    public function test_history_can_filter_by_student(): void
    {
        $other = $this->createStudent(['name' => '希希', 'hourly_rate' => 100]);
        $this->createLesson($other['id'], ['lesson_date' => $this->month . '-12', 'duration_minutes' => 60, 'topic' => '字母拼读']);

        $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);
        $this->request('POST', '/api/feedback/generate', ['student_id' => $other['id'], 'month' => $this->month]);

        $all = $this->json($this->request('GET', '/api/feedback'))['items'];
        $this->assertCount(2, $all);

        $filtered = $this->json($this->request('GET', '/api/feedback', null, ['student_id' => (string) $other['id']]))['items'];
        $this->assertCount(1, $filtered);
        $this->assertSame('希希', $filtered[0]['student_name']);
    }

    public function test_validation_and_cross_user_access(): void
    {
        $badMonth = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => '2026-1']);
        $this->assertSame(422, $badMonth->status);
        $this->assertArrayHasKey('month', $this->json($badMonth)['error']['details']);

        $this->request('POST', '/api/auth/logout');
        $this->register('tutor_b');

        $res = $this->request('POST', '/api/feedback/generate', ['student_id' => $this->student['id'], 'month' => $this->month]);
        $this->assertSame(403, $res->status);
        $this->assertCount(0, $this->json($this->request('GET', '/api/feedback'))['items']);
    }
}