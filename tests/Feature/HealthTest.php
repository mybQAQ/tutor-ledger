<?php
declare(strict_types=1);

final class HealthTest extends ApiTestCase
{
    public function test_health_returns_ok_when_database_is_available(): void
    {
        $res = $this->request('GET', '/health');

        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('application/json', (string) $res->header('Content-Type'));
        $this->assertNotNull($res->header('X-Request-Id'));

        $data = $this->json($res);
        $this->assertSame('ok', $data['status']);
        $this->assertSame('ok', $data['db']);
        $this->assertSame('课时账本', $data['app']);
        $this->assertNotEmpty($data['time']);
    }

    public function test_health_returns_503_when_database_is_unavailable(): void
    {
        $brokenDb = new class('sqlite::memory:') extends PDO {
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw new RuntimeException('database is down');
            }
        };
        $this->app = $this->makeApp(null, [], $brokenDb);

        $res = $this->request('GET', '/health');

        $this->assertSame(503, $res->status);
        $data = $this->json($res);
        $this->assertSame('degraded', $data['status']);
        $this->assertSame('error', $data['db']);
    }
}