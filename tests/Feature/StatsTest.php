<?php
declare(strict_types=1);

final class StatsTest extends ApiTestCase
{
    private string $month;
    private string $prev1;
    private string $prev2;
    private string $prev6;

    protected function setUp(): void
    {
        parent::setUp();
        $this->register('tutor_a');
        $base = new DateTimeImmutable(date('Y-m-01'));
        $this->month = $base->format('Y-m');
        $this->prev1 = $base->modify('-1 months')->format('Y-m');
        $this->prev2 = $base->modify('-2 months')->format('Y-m');
        $this->prev6 = $base->modify('-6 months')->format('Y-m');
    }

    public function test_monthly_summary_by_student_and_trend(): void
    {
        $zhan = $this->createStudent(['name' => '湛岚', 'hourly_rate' => 80]);
        $xi = $this->createStudent(['name' => '希希', 'hourly_rate' => 100]);

        // 当月：已完成 3 条（120 + 80 + 100 = 300），取消与预约不计
        $this->createLesson($zhan['id'], ['lesson_date' => $this->month . '-03', 'duration_minutes' => 90]);
        $this->createLesson($zhan['id'], ['lesson_date' => $this->month . '-10', 'duration_minutes' => 60]);
        $this->createLesson($xi['id'], ['lesson_date' => $this->month . '-12', 'duration_minutes' => 60]);
        $this->createLesson($zhan['id'], ['lesson_date' => $this->month . '-15', 'duration_minutes' => 60, 'status' => 'cancelled']);
        $this->createLesson($xi['id'], ['lesson_date' => $this->month . '-18', 'duration_minutes' => 60, 'status' => 'scheduled']);
        // 上月 120，上上月 100
        $this->createLesson($zhan['id'], ['lesson_date' => $this->prev1 . '-05', 'duration_minutes' => 90]);
        $this->createLesson($xi['id'], ['lesson_date' => $this->prev2 . '-06', 'duration_minutes' => 60]);
        // 6 个月以外（不应进入近 6 个月趋势）
        $this->createLesson($zhan['id'], ['lesson_date' => $this->prev6 . '-08', 'duration_minutes' => 60]);

        $res = $this->request('GET', '/api/stats/summary', null, ['month' => $this->month]);
        $this->assertSame(200, $res->status, $res->body);
        $data = $this->json($res);

        $this->assertSame($this->month, $data['month']);
        $this->assertSame(3, $data['lesson_count']);
        $this->assertSame(210, $data['total_minutes']);
        $this->assertSame(300.0, $data['total_fee']);
        $this->assertSame(2, $data['active_students']);

        $this->assertCount(2, $data['by_student']);
        $this->assertSame('湛岚', $data['by_student'][0]['name']);
        $this->assertSame(200.0, $data['by_student'][0]['fee']);
        $this->assertSame(2, $data['by_student'][0]['lessons']);
        $this->assertSame(150, $data['by_student'][0]['minutes']);
        $this->assertSame('希希', $data['by_student'][1]['name']);
        $this->assertSame(100.0, $data['by_student'][1]['fee']);

        $this->assertCount(6, $data['trend']);
        $byMonth = [];
        foreach ($data['trend'] as $item) {
            $byMonth[$item['month']] = $item;
        }
        $this->assertSame($this->month, $data['trend'][5]['month']);
        $this->assertSame(300.0, $byMonth[$this->month]['fee']);
        $this->assertSame(120.0, $byMonth[$this->prev1]['fee']);
        $this->assertSame(100.0, $byMonth[$this->prev2]['fee']);
        $this->assertArrayNotHasKey($this->prev6, $byMonth, '趋势只包含近 6 个月');
        // 最早的一个月（-5 月）没有课时，应补 0
        $this->assertSame(0.0, $data['trend'][0]['fee']);
        $this->assertSame(0, $data['trend'][0]['lessons']);
    }

    public function test_empty_stats_for_new_user(): void
    {
        $data = $this->json($this->request('GET', '/api/stats/summary'));

        $this->assertSame(date('Y-m'), $data['month']);
        $this->assertSame(0, $data['lesson_count']);
        $this->assertSame(0, $data['total_minutes']);
        $this->assertSame(0.0, $data['total_fee']);
        $this->assertSame(0, $data['active_students']);
        $this->assertSame([], $data['by_student']);
        $this->assertCount(6, $data['trend']);
    }

    public function test_invalid_month_returns_422(): void
    {
        $res = $this->request('GET', '/api/stats/summary', null, ['month' => '2026-13']);
        $this->assertSame(422, $res->status);
        $this->assertArrayHasKey('month', $this->json($res)['error']['details']);
    }

    public function test_stats_are_isolated_between_users(): void
    {
        $zhan = $this->createStudent(['name' => '湛岚', 'hourly_rate' => 80]);
        $this->createLesson($zhan['id'], ['lesson_date' => $this->month . '-03', 'duration_minutes' => 90]);

        $this->request('POST', '/api/auth/logout');
        $this->register('tutor_b');
        $data = $this->json($this->request('GET', '/api/stats/summary', null, ['month' => $this->month]));

        $this->assertSame(0, $data['lesson_count']);
        $this->assertSame(0.0, $data['total_fee']);
        $this->assertSame([], $data['by_student']);
    }

    public function test_requires_login(): void
    {
        $this->request('POST', '/api/auth/logout');
        $this->assertSame(401, $this->request('GET', '/api/stats/summary')->status);
    }
}