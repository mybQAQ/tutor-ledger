<?php
declare(strict_types=1);

final class StudentTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->register('tutor_a');
    }

    public function test_create_list_show_update_delete_student(): void
    {
        $student = $this->createStudent(['name' => '希希', 'grade' => '二年级', 'subject' => '英语拼读', 'hourly_rate' => 100]);
        $this->assertSame('希希', $student['name']);
        $this->assertSame(100.0, $student['hourly_rate']);

        // 列表
        $list = $this->json($this->request('GET', '/api/students'));
        $this->assertCount(1, $list['items']);

        // 详情（含汇总）
        $detail = $this->json($this->request('GET', '/api/students/' . $student['id']));
        $this->assertSame('希希', $detail['student']['name']);
        $this->assertSame(0, $detail['student']['summary']['lesson_count']);

        // 更新
        $updated = $this->json($this->request('PUT', '/api/students/' . $student['id'], [
            'name' => '希希', 'grade' => '二年级', 'subject' => '英语', 'hourly_rate' => 120, 'status' => 'paused', 'note' => '寒假暂停',
        ]));
        $this->assertSame(120.0, $updated['student']['hourly_rate']);
        $this->assertSame('paused', $updated['student']['status']);

        // 删除
        $deleted = $this->request('DELETE', '/api/students/' . $student['id']);
        $this->assertSame(200, $deleted->status);
        $this->assertCount(0, $this->json($this->request('GET', '/api/students'))['items']);

        $missing = $this->request('GET', '/api/students/' . $student['id']);
        $this->assertSame(404, $missing->status);
    }

    public function test_search_and_status_filter(): void
    {
        $this->createStudent(['name' => '湛岚', 'grade' => '四年级', 'subject' => '全科', 'status' => 'active']);
        $this->createStudent(['name' => '希希', 'grade' => '二年级', 'subject' => '英语拼读', 'status' => 'active']);
        $this->createStudent(['name' => '思远', 'grade' => '一年级', 'subject' => '语文', 'status' => 'paused']);

        $byKeyword = $this->json($this->request('GET', '/api/students', null, ['q' => '英语']));
        $this->assertSame(['希希'], array_column($byKeyword['items'], 'name'));

        $byStatus = $this->json($this->request('GET', '/api/students', null, ['status' => 'paused']));
        $this->assertSame(['思远'], array_column($byStatus['items'], 'name'));

        $badStatus = $this->request('GET', '/api/students', null, ['status' => 'unknown']);
        $this->assertSame(422, $badStatus->status);
    }

    public function test_student_validation_errors(): void
    {
        $noName = $this->request('POST', '/api/students', ['hourly_rate' => 80]);
        $this->assertSame(422, $noName->status);
        $this->assertArrayHasKey('name', $this->json($noName)['error']['details']);

        $badRate = $this->request('POST', '/api/students', ['name' => '测试', 'hourly_rate' => -5]);
        $this->assertSame(422, $badRate->status);
        $this->assertArrayHasKey('hourly_rate', $this->json($badRate)['error']['details']);

        $badStatus = $this->request('POST', '/api/students', ['name' => '测试', 'hourly_rate' => 80, 'status' => 'deleted']);
        $this->assertSame(422, $badStatus->status);
        $this->assertArrayHasKey('status', $this->json($badStatus)['error']['details']);
    }

    public function test_data_isolation_between_users(): void
    {
        $mine = $this->createStudent(['name' => '湛岚']);

        // 第二个用户
        $this->request('POST', '/api/auth/logout');
        $this->register('tutor_b');

        $list = $this->json($this->request('GET', '/api/students'));
        $this->assertCount(0, $list['items']);

        // 越权访问他人学生 → 403
        $this->assertSame(403, $this->request('GET', '/api/students/' . $mine['id'])->status);
        $this->assertSame(403, $this->request('PUT', '/api/students/' . $mine['id'], ['name' => '黑客', 'hourly_rate' => 0])->status);
        $this->assertSame(403, $this->request('DELETE', '/api/students/' . $mine['id'])->status);

        // 原用户的数据未被修改
        $this->loginAs('tutor_a');
        $detail = $this->json($this->request('GET', '/api/students/' . $mine['id']));
        $this->assertSame('湛岚', $detail['student']['name']);
    }

    public function test_requires_login(): void
    {
        $this->request('POST', '/api/auth/logout');
        $this->assertSame(401, $this->request('GET', '/api/students')->status);
        $this->assertSame(401, $this->request('POST', '/api/students', ['name' => 'x', 'hourly_rate' => 1])->status);
    }
}