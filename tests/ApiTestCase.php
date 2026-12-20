<?php
declare(strict_types=1);

use App\App;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Support\ArraySessionStore;
use PHPUnit\Framework\TestCase;

/**
 * 接口测试基类：使用内存 SQLite + 内存会话，在进程内完整走一遍
 * 「路由 → 控制器 → 服务 → 数据库 → 统一响应」链路。
 */
abstract class ApiTestCase extends TestCase
{
    protected PDO $pdo;
    protected ArraySessionStore $session;
    protected App $app;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        Database::migrate($this->pdo, 'sqlite', TL_BASE . '/database');
        $this->session = new ArraySessionStore();
        $this->app = $this->makeApp();
    }

    protected function baseConfig(array $overrides = []): array
    {
        return array_replace_recursive([
            'app' => [
                'name' => '课时账本',
                'version' => '1.0.0',
                'env' => 'testing',
                'debug' => true,
                'timezone' => 'Asia/Shanghai',
                'log_file' => sys_get_temp_dir() . '/tl_test_' . getmypid() . '.log',
                'setup_token' => 'test-setup-token',
            ],
            'db' => ['driver' => 'sqlite'],
            'deepseek' => [
                'api_key' => '',
                'api_base' => 'https://api.deepseek.com',
                'model' => 'deepseek-chat',
                'timeout' => 8,
            ],
        ], $overrides);
    }

    protected function makeApp(?callable $aiTransport = null, array $configOverrides = [], ?PDO $pdo = null): App
    {
        return new App(
            $this->baseConfig($configOverrides),
            $pdo ?? $this->pdo,
            $this->session,
            $aiTransport
        );
    }

    protected function request(string $method, string $path, ?array $body = null, array $query = [], array $headers = []): Response
    {
        return $this->app->handle(new Request($method, $path, $query, $body ?? [], $headers));
    }

    protected function json(Response $response): array
    {
        $data = json_decode($response->body, true);
        $this->assertIsArray($data, '响应体不是合法 JSON: ' . $response->body);
        return $data;
    }

    protected function register(string $username = 'tutor_a', string $password = 'secret123', string $displayName = '测试老师'): array
    {
        $res = $this->request('POST', '/api/auth/register', [
            'username' => $username,
            'password' => $password,
            'display_name' => $displayName,
        ]);
        $this->assertSame(201, $res->status, $res->body);
        return $this->json($res)['user'];
    }

    protected function loginAs(string $username, string $password = 'secret123'): void
    {
        $res = $this->request('POST', '/api/auth/login', ['username' => $username, 'password' => $password]);
        $this->assertSame(200, $res->status, $res->body);
    }

    protected function createStudent(array $overrides = []): array
    {
        $payload = array_merge([
            'name' => '湛岚',
            'grade' => '四年级',
            'subject' => '全科',
            'hourly_rate' => 80,
            'status' => 'active',
            'note' => '',
        ], $overrides);
        $res = $this->request('POST', '/api/students', $payload);
        $this->assertSame(201, $res->status, $res->body);
        return $this->json($res)['student'];
    }

    protected function createLesson(int $studentId, array $overrides = []): array
    {
        $payload = array_merge([
            'student_id' => $studentId,
            'lesson_date' => date('Y-m-d'),
            'duration_minutes' => 60,
            'status' => 'completed',
            'topic' => '分数应用题',
            'note' => '',
        ], $overrides);
        $res = $this->request('POST', '/api/lessons', $payload);
        $this->assertSame(201, $res->status, $res->body);
        return $this->json($res)['lesson'];
    }
}