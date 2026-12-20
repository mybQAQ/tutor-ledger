<?php
declare(strict_types=1);

final class SecurityTest extends ApiTestCase
{
    public function test_unknown_api_returns_unified_json_404(): void
    {
        $res = $this->request('GET', '/api/not-exists');

        $this->assertSame(404, $res->status);
        $data = $this->json($res);
        $this->assertSame('NOT_FOUND', $data['error']['code']);
        $this->assertNotEmpty($data['error']['message']);
        $this->assertNotNull($res->header('X-Request-Id'));
    }

    public function test_unknown_page_returns_html_404_page(): void
    {
        $res = $this->request('GET', '/no-such-page');

        $this->assertSame(404, $res->status);
        $this->assertStringContainsString('text/html', (string) $res->header('Content-Type'));
        $this->assertStringContainsString('404', $res->body);
        $this->assertStringContainsString('返回首页', $res->body);
    }

    public function test_root_serves_frontend_page(): void
    {
        $res = $this->request('GET', '/');

        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('text/html', (string) $res->header('Content-Type'));
        $this->assertStringContainsString('课时账本', $res->body);
    }

    public function test_validation_error_uses_unified_error_format(): void
    {
        $this->register('tutor_a');
        $res = $this->request('POST', '/api/students', ['hourly_rate' => 80]);

        $this->assertSame(422, $res->status);
        $error = $this->json($res)['error'];
        $this->assertSame('VALIDATION_ERROR', $error['code']);
        $this->assertArrayHasKey('name', $error['details']);
    }

    public function test_unhandled_exception_returns_unified_500_json(): void
    {
        $brokenDb = new class('sqlite::memory:') extends PDO {
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                throw new PDOException('database gone away');
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw new PDOException('database gone away');
            }
        };
        $this->app = $this->makeApp(null, [], $brokenDb);
        // 模拟已登录用户：请求会先查库取用户信息，从而触发未捕获的 PDOException
        $this->session->set('uid', 1);

        $res = $this->request('GET', '/api/students');

        $this->assertSame(500, $res->status);
        $data = $this->json($res);
        $this->assertSame('INTERNAL_ERROR', $data['error']['code']);
        $this->assertNotNull($res->header('X-Request-Id'));
    }

    public function test_setup_endpoint_requires_valid_token(): void
    {
        $noToken = $this->request('POST', '/api/setup');
        $this->assertSame(404, $noToken->status);

        $wrongToken = $this->request('POST', '/api/setup', null, [], ['x-setup-token' => 'wrong']);
        $this->assertSame(404, $wrongToken->status);
        $this->assertSame('NOT_FOUND', $this->json($wrongToken)['error']['code']);

        $ok = $this->request('POST', '/api/setup', null, [], ['x-setup-token' => 'test-setup-token']);
        $this->assertSame(200, $ok->status, $ok->body);
        $data = $this->json($ok);
        $this->assertTrue($data['seeded']);
        $this->assertSame('demo', $data['demo_username']);
        $this->assertSame(3, $data['students']);

        // 幂等：再次调用不会重复写入
        $again = $this->json($this->request('POST', '/api/setup', null, [], ['x-setup-token' => 'test-setup-token']));
        $this->assertFalse($again['seeded']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // 演示账号可正常登录
        $this->loginAs('demo', 'demo1234');
        $me = $this->json($this->request('GET', '/api/auth/me'));
        $this->assertSame('demo', $me['user']['username']);
    }

    public function test_setup_endpoint_is_disabled_without_configured_token(): void
    {
        $this->app = $this->makeApp(null, ['app' => ['setup_token' => '']]);
        $res = $this->request('POST', '/api/setup', null, [], ['x-setup-token' => '']);
        $this->assertSame(404, $res->status);
    }
}