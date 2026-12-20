<?php
declare(strict_types=1);

final class AuthTest extends ApiTestCase
{
    public function test_register_creates_user_and_logs_in(): void
    {
        $res = $this->request('POST', '/api/auth/register', [
            'username' => 'MaTutor',
            'password' => 'secret123',
            'display_name' => '马老师',
        ]);

        $this->assertSame(201, $res->status, $res->body);
        $data = $this->json($res);
        $this->assertSame('matutor', $data['user']['username']);
        $this->assertSame('马老师', $data['user']['display_name']);
        $this->assertArrayNotHasKey('password_hash', $data['user']);

        // 注册后自动登录
        $me = $this->request('GET', '/api/auth/me');
        $this->assertSame(200, $me->status);
        $this->assertSame('matutor', $this->json($me)['user']['username']);
    }

    public function test_password_is_stored_as_hash_not_plaintext(): void
    {
        $this->register('tutor_a', 'secret123');
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE username = ?');
        $stmt->execute(['tutor_a']);
        $hash = (string) $stmt->fetchColumn();

        $this->assertNotSame('secret123', $hash);
        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertTrue(password_verify('secret123', $hash));
    }

    public function test_register_rejects_duplicate_username_with_409(): void
    {
        $this->register('tutor_a');
        $res = $this->request('POST', '/api/auth/register', ['username' => 'tutor_a', 'password' => 'another123']);
        $this->assertSame(409, $res->status);
        $this->assertSame('USERNAME_TAKEN', $this->json($res)['error']['code']);
    }

    public function test_register_validates_username_and_password(): void
    {
        $badName = $this->request('POST', '/api/auth/register', ['username' => 'bad name!', 'password' => 'secret123']);
        $this->assertSame(422, $badName->status);
        $this->assertArrayHasKey('username', $this->json($badName)['error']['details']);

        $shortName = $this->request('POST', '/api/auth/register', ['username' => 'ab', 'password' => 'secret123']);
        $this->assertSame(422, $shortName->status);

        $shortPass = $this->request('POST', '/api/auth/register', ['username' => 'goodname', 'password' => '12345']);
        $this->assertSame(422, $shortPass->status);
        $this->assertArrayHasKey('password', $this->json($shortPass)['error']['details']);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        $this->register('tutor_a');
        $this->request('POST', '/api/auth/logout');

        $res = $this->request('POST', '/api/auth/login', ['username' => 'tutor_a', 'password' => 'wrong-password']);
        $this->assertSame(401, $res->status);
        $this->assertSame('INVALID_CREDENTIALS', $this->json($res)['error']['code']);

        $unknown = $this->request('POST', '/api/auth/login', ['username' => 'nobody', 'password' => 'secret123']);
        $this->assertSame(401, $unknown->status);
    }

    public function test_login_regenerates_session_and_logout_clears_it(): void
    {
        $this->register('tutor_a');
        $this->request('POST', '/api/auth/logout');
        $before = $this->session->regenerateCount;

        $res = $this->request('POST', '/api/auth/login', ['username' => 'tutor_a', 'password' => 'secret123']);
        $this->assertSame(200, $res->status, $res->body);
        $this->assertGreaterThan($before, $this->session->regenerateCount, '登录成功后应重建会话 ID');

        $out = $this->request('POST', '/api/auth/logout');
        $this->assertSame(200, $out->status);

        $me = $this->request('GET', '/api/auth/me');
        $this->assertSame(401, $me->status);
        $this->assertSame('UNAUTHENTICATED', $this->json($me)['error']['code']);
    }

    public function test_me_requires_login(): void
    {
        $res = $this->request('GET', '/api/auth/me');
        $this->assertSame(401, $res->status);
        $this->assertSame('UNAUTHENTICATED', $this->json($res)['error']['code']);
    }
}