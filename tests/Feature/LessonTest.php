<?php
declare(strict_types=1);

final class LessonTest extends ApiTestCase
{
    private array $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->register('tutor_a');
        $this->student = $this->createStudent(['name' => '湛岚', 'hourly_rate' => 80]);
    }

    public function test_create_completed_lesson_calculates_fee(): void
    {
        $lesson = $this->createLesson($this->student['id'], ['duration_minutes' => 90, 'lesson_date' => '2026-12-03']);

        $this->assertSame(120.0, $lesson['fee']);
        $this->assertSame('湛岚', $lesson['student_name']);
        $this->assertSame('completed', $lesson['status']);
    }

    public function test_cancelled_and_scheduled_lessons_have_zero_fee(): void
    {
        $cancelled = $this->createLesson($this->student['id'], ['status' => 'cancelled', 'duration_minutes' => 60]);
        $scheduled = $this->createLesson($this->student['id'], ['status' => 'scheduled', 'duration_minutes' => 90]);

        $this->assertSame(0.0, $cancelled['fee']);
        $this->assertSame(0.0, $scheduled['fee']);
    }

    public function test_validation_rejects_bad_inputs(): void
    {
        $cases = [
            'duration too short' => [['duration_minutes' => 10], 'duration_minutes'],
            'duration too long' => [['duration_minutes' => 600], 'duration_minutes'],
            'bad date' => [['lesson_date' => '2026-02-30'], 'lesson_date'],
            'bad status' => [['status' => 'done'], 'status'],
            'unknown student' => [['student_id' => 99999], 'student_id'],
        ];
        foreach ($cases as $label => [$override, $field]) {
            $res = $this->request('POST', '/api/lessons', array_merge([
                'student_id' => $this->student['id'],
                'lesson_date' => '2026-12-03',
                'duration_minutes' => 60,
                'status' => 'completed',
            ], $override));
            $this->assertSame(422, $res->status, $label);
            $this->assertArrayHasKey($field, $this->json($res)['error']['details'], $label);
        }
    }

    public function test_cannot_create_lesson_for_other_users_student(): void
    {
        $this->request('POST', '/api/auth/logout');
        $this->register('tutor_b');

        $res = $this->request('POST', '/api/lessons', [
            'student_id' => $this->student['id'],
            'lesson_date' => '2026-12-03',
            'duration_minutes' => 60,
            'status' => 'completed',
        ]);
        $this->assertSame(422, $res->status);
        $this->assertSame('student_id', array_key_first($this->json($res)['error']['details']));
    }

    public function test_update_recalculates_fee(): void
    {
        $lesson = $this->createLesson($this->student['id'], ['duration_minutes' => 60, 'lesson_date' => '2026-12-03']);
        $this->assertSame(80.0, $lesson['fee']);

        $res = $this->request('PUT', '/api/lessons/' . $lesson['id'], [
            'student_id' => $this->student['id'],
            'lesson_date' => '2026-12-04',
            'duration_minutes' => 90,
            'status' => 'completed',
            'topic' => '分数应用题',
            'note' => '拖堂 30 分钟',
        ]);
        $this->assertSame(200, $res->status, $res->body);
        $updated = $this->json($res)['lesson'];
        $this->assertSame(120.0, $updated['fee']);
        $this->assertSame('2026-12-04', $updated['lesson_date']);
        $this->assertSame(90, $updated['duration_minutes']);
    }

    public function test_list_supports_filter_and_pagination(): void
    {
        $other = $this->createStudent(['name' => '希希', 'hourly_rate' => 100]);
        $this->createLesson($this->student['id'], ['lesson_date' => '2026-11-05']);
        $this->createLesson($this->student['id'], ['lesson_date' => '2026-11-12', 'status' => 'cancelled']);
        $this->createLesson($other['id'], ['lesson_date' => '2026-12-01']);
        $this->createLesson($other['id'], ['lesson_date' => '2026-12-02']);

        $byMonth = $this->json($this->request('GET', '/api/lessons', null, ['month' => '2026-12']));
        $this->assertSame(2, $byMonth['total']);
        $this->assertSame('2026-12-02', $byMonth['items'][0]['lesson_date']); // 按日期倒序

        $byStudent = $this->json($this->request('GET', '/api/lessons', null, ['student_id' => (string) $this->student['id']]));
        $this->assertSame(2, $byStudent['total']);

        $byStatus = $this->json($this->request('GET', '/api/lessons', null, ['status' => 'cancelled']));
        $this->assertSame(1, $byStatus['total']);

        $page1 = $this->json($this->request('GET', '/api/lessons', null, ['page' => '1', 'per_page' => '3']));
        $page2 = $this->json($this->request('GET', '/api/lessons', null, ['page' => '2', 'per_page' => '3']));
        $this->assertSame(4, $page1['total']);
        $this->assertCount(3, $page1['items']);
        $this->assertCount(1, $page2['items']);
    }

public function test_keyword_search_matches_topic_note_and_student_name(): void
    {
        $other = $this->createStudent(['name' => '希希', 'hourly_rate' => 100]);
        $this->createLesson($this->student['id'], ['topic' => '分数应用题', 'note' => '课堂专注', 'lesson_date' => '2026-12-01']);
        $this->createLesson($this->student['id'], ['topic' => '字母拼读', 'note' => '需要复习分数', 'lesson_date' => '2026-12-02']);
        $this->createLesson($other['id'], ['topic' => '阅读理解', 'note' => '', 'lesson_date' => '2026-12-03']);

        // 命中课堂主题
        $byTopic = $this->json($this->request('GET', '/api/lessons', null, ['q' => '分数']));
        $this->assertSame(2, $byTopic['total']);
        $this->assertSame('2026-12-02', $byTopic['items'][0]['lesson_date']);

        // 命中学生姓名
        $byName = $this->json($this->request('GET', '/api/lessons', null, ['q' => '希希']));
        $this->assertSame(1, $byName['total']);
        $this->assertSame('阅读理解', $byName['items'][0]['topic']);

        // 与其它筛选条件叠加：只命中「湛岚 + 备注含分数」
        $combined = $this->json($this->request('GET', '/api/lessons', null, ['q' => '分数', 'status' => 'completed', 'student_id' => (string) $this->student['id']]));
        $this->assertSame(2, $combined['total']);

        // %、_ 与转义符 ! 按普通字符处理，不作为通配符
        $this->assertSame(0, $this->json($this->request('GET', '/api/lessons', null, ['q' => '%']))['total']);
        $this->assertSame(0, $this->json($this->request('GET', '/api/lessons', null, ['q' => '_']))['total']);
        $this->assertSame(0, $this->json($this->request('GET', '/api/lessons', null, ['q' => '!']))['total']);
        $this->createLesson($this->student['id'], ['topic' => '正确率 100%！', 'note' => '', 'lesson_date' => '2026-12-04']);
        $literal = $this->json($this->request('GET', '/api/lessons', null, ['q' => '100%']))['total'];
        $this->assertSame(1, $literal, '百分号应按字面匹配');

        // 超长关键词被拒绝
        $tooLong = $this->request('GET', '/api/lessons', null, ['q' => str_repeat('长', 51)]);
        $this->assertSame(422, $tooLong->status);
        $this->assertArrayHasKey('q', $this->json($tooLong)['error']['details']);
    }

    public function test_export_csv_respects_filters_and_escapes_formula_cells(): void
    {
        $this->createLesson($this->student['id'], ['lesson_date' => '2026-12-01', 'duration_minutes' => 90, 'topic' => '分数应用题', 'note' => '表现不错']);
        $this->createLesson($this->student['id'], ['lesson_date' => '2026-12-02', 'duration_minutes' => 60, 'status' => 'cancelled', 'topic' => '=SUM(A1:A9)', 'note' => '']);
        $this->createLesson($this->student['id'], ['lesson_date' => '2026-11-30', 'duration_minutes' => 60, 'topic' => '上月课程', 'note' => '']);

        $res = $this->request('GET', '/api/lessons/export', null, ['month' => '2026-12']);
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('text/csv', (string) $res->header('Content-Type'));
        $this->assertStringContainsString('lessons-2026-12.csv', (string) $res->header('Content-Disposition'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $res->body, 'CSV 应带 UTF-8 BOM');

        $lines = preg_split('/\r\n|\n/', trim(substr($res->body, 3)));
        $this->assertCount(3, $lines, '表头 + 12 月两条记录');
        $this->assertSame('上课日期,学生,课堂主题,时长（分钟）,状态,课酬（元）,备注', $lines[0]);
        $this->assertSame('2026-12-01,湛岚,分数应用题,90,已完成,120.00,表现不错', $lines[1]);
        // 以 = 开头的单元格被加上单引号，防止在 Excel 中被当成公式执行
        $this->assertSame("2026-12-02,湛岚,'=SUM(A1:A9),60,已取消,0.00,", $lines[2]);
        $this->assertStringNotContainsString('上月课程', $res->body);
    }

    public function test_export_requires_login_and_only_exports_own_lessons(): void
    {
        $this->createLesson($this->student['id']);

        $this->request('POST', '/api/auth/logout');
        $this->assertSame(401, $this->request('GET', '/api/lessons/export')->status);

        $this->register('tutor_b');
        $res = $this->request('GET', '/api/lessons/export');
        $this->assertSame(200, $res->status);
        $lines = preg_split('/\r\n|\n/', trim(substr($res->body, 3)));
        $this->assertCount(1, $lines, '新用户只能导出表头，看不到别人数据');
    }

    public function test_delete_lesson(): void
    {
        $lesson = $this->createLesson($this->student['id']);
        $this->assertSame(200, $this->request('DELETE', '/api/lessons/' . $lesson['id'])->status);
        $this->assertSame(404, $this->request('DELETE', '/api/lessons/' . $lesson['id'])->status);
    }

    public function test_deleting_student_cascades_lessons(): void
    {
        $this->createLesson($this->student['id']);
        $this->assertSame(200, $this->request('DELETE', '/api/students/' . $this->student['id'])->status);
        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM lessons')->fetchColumn();
        $this->assertSame(0, $count);
    }

    public function test_isolation_between_users(): void
    {
        $lesson = $this->createLesson($this->student['id']);

        $this->request('POST', '/api/auth/logout');
        $this->register('tutor_b');

        $this->assertCount(0, $this->json($this->request('GET', '/api/lessons'))['items']);
        $res = $this->request('PUT', '/api/lessons/' . $lesson['id'], [
            'student_id' => $this->student['id'], 'lesson_date' => '2026-12-03', 'duration_minutes' => 60, 'status' => 'completed',
        ]);
        $this->assertSame(403, $res->status);
        $this->assertSame(403, $this->request('DELETE', '/api/lessons/' . $lesson['id'])->status);
    }
}