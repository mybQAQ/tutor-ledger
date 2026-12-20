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

    public function test_change_password_validates_and_updates_hash(): void
    {
        $this->register('tutor_a', 'secret123');

        // 未登录不可修改
        $this->request('POST', '/api/auth/logout');
        $this->assertSame(401, $this->request('POST', '/api/auth/password', ['old_password' => 'secret123', 'new_password' => 'newpass456'])->status);
        $this->loginAs('tutor_a', 'secret123');

        // 原密码错误
        $wrongOld = $this->request('POST', '/api/auth/password', ['old_password' => 'not-my-password', 'new_password' => 'newpass456']);
        $this->assertSame(422, $wrongOld->status);
        $this->assertArrayHasKey('old_password', $this->json($wrongOld)['error']['details']);

        // 新密码太短 / 与原密码相同
        $tooShort = $this->request('POST', '/api/auth/password', ['old_password' => 'secret123', 'new_password' => '123']);
        $this->assertSame(422, $tooShort->status);
        $this->assertArrayHasKey('new_password', $this->json($tooShort)['error']['details']);
        $this->assertSame(422, $this->request('POST', '/api/auth/password', ['old_password' => 'secret123', 'new_password' => 'secret123'])->status);

        // 修改失败时原密码仍然有效
        $this->request('POST', '/api/auth/logout');
        $this->loginAs('tutor_a', 'secret123');

        // 正确修改：返回 200 并重建会话，当前仍保持登录
        $before = $this->session->regenerateCount;
        $ok = $this->request('POST', '/api/auth/password', ['old_password' => 'secret123', 'new_password' => 'newpass456']);
        $this->assertSame(200, $ok->status, $ok->body);
        $this->assertGreaterThan($before, $this->session->regenerateCount, '修改密码后应重建会话 ID');
        $this->assertSame(200, $this->request('GET', '/api/auth/me')->status);

        // 旧密码失效，新密码可登录，且存储的是哈希
        $this->request('POST', '/api/auth/logout');
        $this->assertSame(401, $this->request('POST', '/api/auth/login', ['username' => 'tutor_a', 'password' => 'secret123'])->status);
        $this->loginAs('tutor_a', 'newpass456');
        $hash = (string) $this->pdo->query("SELECT password_hash FROM users WHERE username = 'tutor_a'")->fetchColumn();
        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertTrue(password_verify('newpass456', $hash));
    }

    public function test_me_requires_login(): void
    {
        $res = $this->request('GET', '/api/auth/me');
        $this->assertSame(401, $res->status);
        $this->assertSame('UNAUTHENTICATED', $this->json($res)['error']['code']);
    }
}