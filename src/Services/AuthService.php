<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use App\Support\Input;
use App\Support\SessionStore;
use PDO;

final class AuthService
{
    private ?array $cachedUser = null;
    private bool $userLoaded = false;

    public function __construct(private PDO $db, private SessionStore $session)
    {
    }

    /** 注册并自动登录 */
    public function register(array $data): array
    {
        $username = strtolower(Input::string($data, 'username', 3, 20, '用户名'));
        if (!preg_match('/^[a-z0-9_]+$/', $username)) {
            throw HttpException::validation('username', '用户名只能包含字母、数字和下划线');
        }
        $password = $this->validPassword($data);
        $displayName = Input::optionalString($data, 'display_name', 30, '昵称');
        if ($displayName === '') {
            $displayName = $username;
        }

        $stmt = $this->db->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            throw HttpException::conflict('USERNAME_TAKEN', '该用户名已被注册');
        }

        $stmt = $this->db->prepare('INSERT INTO users (username, password_hash, display_name, created_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $displayName, date('Y-m-d H:i:s')]);
        $id = (int) $this->db->lastInsertId();

        $this->startSession($id);
        return $this->findPublicUser($id) ?? [];
    }

    /** 登录：校验密码，成功后重建会话 ID 防会话固定 */
    public function login(array $data): array
    {
        $username = strtolower(trim((string) ($data['username'] ?? '')));
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        if ($username === '' || $password === '') {
            throw HttpException::validation('username', '请输入用户名和密码');
        }

        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            throw new HttpException(401, 'INVALID_CREDENTIALS', '用户名或密码错误');
        }

        $this->startSession((int) $user['id']);
        return $this->findPublicUser((int) $user['id']) ?? [];
    }

    public function logout(): void
    {
        $this->session->destroy();
        $this->cachedUser = null;
        $this->userLoaded = true;
    }

    public function currentUser(): ?array
    {
        if ($this->userLoaded) {
            return $this->cachedUser;
        }
        $this->userLoaded = true;
        $uid = $this->session->get('uid');
        if (!is_int($uid) && !is_numeric($uid)) {
            return null;
        }
        $this->cachedUser = $this->findPublicUser((int) $uid);
        return $this->cachedUser;
    }

    /** 要求已登录，返回当前用户 ID；未登录抛 401 */
    public function requireUserId(): int
    {
        $user = $this->currentUser();
        if ($user === null) {
            throw HttpException::unauthenticated();
        }
        return (int) $user['id'];
    }

    private function validPassword(array $data): string
    {
        $password = $data['password'] ?? null;
        if (!is_string($password) || strlen($password) < 6) {
            throw HttpException::validation('password', '密码至少需要 6 位');
        }
        if (strlen($password) > 72) {
            throw HttpException::validation('password', '密码不能超过 72 位');
        }
        return $password;
    }

    private function startSession(int $userId): void
    {
        $this->session->regenerate();
        $this->session->set('uid', $userId);
        $this->cachedUser = null;
        $this->userLoaded = false;
    }

    private function findPublicUser(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, username, display_name, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        return $row;
    }
}