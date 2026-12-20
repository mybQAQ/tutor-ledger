<?php
declare(strict_types=1);

namespace App;

use App\Controllers\AuthController;
use App\Controllers\FeedbackController;
use App\Controllers\HealthController;
use App\Controllers\LessonController;
use App\Controllers\SetupController;
use App\Controllers\StatsController;
use App\Controllers\StudentController;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\AuthService;
use App\Services\DeepSeekClient;
use App\Services\FeedbackService;
use App\Services\LessonService;
use App\Services\StatsService;
use App\Services\StudentService;
use App\Support\Logger;
use App\Support\SessionStore;
use PDO;
use Throwable;

final class App
{
    private Router $router;
    private Logger $logger;
    private array $config;

    /**
     * @param callable|null $aiTransport 可选：注入 AI 传输层（测试用），签名见 DeepSeekClient
     */
    public function __construct(array $config, PDO $db, SessionStore $session, ?callable $aiTransport = null)
    {
        $this->config = $config;
        $this->logger = new Logger($this->logFile());
        $this->router = new Router();

        $authService = new AuthService($db, $session);
        $studentService = new StudentService($db);
        $lessonService = new LessonService($db);
        $statsService = new StatsService($db);
        $aiClient = new DeepSeekClient($config['deepseek'] ?? [], $aiTransport);
        $feedbackService = new FeedbackService($db, $aiClient, $this->logger);

        $auth = new AuthController($authService);
        $students = new StudentController($authService, $studentService);
        $lessons = new LessonController($authService, $lessonService);
        $stats = new StatsController($authService, $statsService);
        $feedback = new FeedbackController($authService, $feedbackService);
        $health = new HealthController($db, $config);
        $logger = $this->logger;

        // ---------- 健康检查 ----------
        $this->router->get('/health', static fn (Request $r): Response => $health->show($r));

        // ---------- 认证 ----------
        $this->router->post('/api/auth/register', static fn (Request $r): Response => $auth->register($r));
        $this->router->post('/api/auth/login', static fn (Request $r): Response => $auth->login($r));
        $this->router->post('/api/auth/logout', static fn (Request $r): Response => $auth->logout($r));
        $this->router->post('/api/auth/password', static fn (Request $r): Response => $auth->changePassword($r));
        $this->router->get('/api/auth/me', static fn (Request $r): Response => $auth->me($r));

        // ---------- 学生档案 ----------
        $this->router->get('/api/students', static fn (Request $r): Response => $students->index($r));
        $this->router->post('/api/students', static function (Request $r) use ($students, $logger): Response {
            $res = $students->store($r);
            $logger->info('创建学生档案', ['id' => $res->jsonBody()['student']['id'] ?? null]);
            return $res;
        });
        $this->router->get('/api/students/{id}', static fn (Request $r, array $p): Response => $students->show($r, $p));
        $this->router->put('/api/students/{id}', static fn (Request $r, array $p): Response => $students->update($r, $p));
        $this->router->delete('/api/students/{id}', static fn (Request $r, array $p): Response => $students->destroy($r, $p));

        // ---------- 课时记录 ----------
        $this->router->get('/api/lessons', static fn (Request $r): Response => $lessons->index($r));
        $this->router->get('/api/lessons/export', static fn (Request $r): Response => $lessons->export($r));
        $this->router->post('/api/lessons', static fn (Request $r): Response => $lessons->store($r));
        $this->router->put('/api/lessons/{id}', static fn (Request $r, array $p): Response => $lessons->update($r, $p));
        $this->router->delete('/api/lessons/{id}', static fn (Request $r, array $p): Response => $lessons->destroy($r, $p));

        // ---------- 统计看板 ----------
        $this->router->get('/api/stats/summary', static fn (Request $r): Response => $stats->summary($r));

        // ---------- 月度反馈（亮点） ----------
        $this->router->get('/api/feedback', static fn (Request $r): Response => $feedback->index($r));
        $this->router->post('/api/feedback/generate', static fn (Request $r): Response => $feedback->generate($r));

        // ---------- 一次性初始化（建表 + 种子数据，需 SETUP_TOKEN） ----------
        $setup = new SetupController($db, $config, $this->logger);
        $this->router->post('/api/setup', static fn (Request $r): Response => $setup->run($r));

        // ---------- 兜底：静态首页 / 404 ----------
        $this->router->setFallback(function (Request $r): Response {
            if ($r->method === 'GET' && ($r->path === '/' || $r->path === '/index.html' || $r->path === '/index.php')) {
                $file = $this->publicDir() . '/index.html';
                if (is_file($file)) {
                    return Response::html((string) file_get_contents($file));
                }
            }
            if (str_starts_with($r->path, '/api/')) {
                throw new HttpException(404, 'NOT_FOUND', '接口不存在');
            }
            throw new HttpException(404, 'NOT_FOUND', '页面不存在');
        });
    }

    /** 处理请求：统一捕获 HttpException 与未捕获异常，输出统一 JSON 错误或 404/500 页面 */
    public function handle(Request $request): Response
    {
        $requestId = bin2hex(random_bytes(4));
        try {
            $response = $this->router->dispatch($request);
        } catch (HttpException $e) {
            $response = $this->errorResponse($request, $e->status, $e->errorCode, $e->getMessage(), $e->details);
        } catch (Throwable $e) {
            $this->logger->error('未捕获异常', [
                'request_id' => $requestId,
                'method' => $request->method,
                'path' => $request->path,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'at' => $e->getFile() . ':' . $e->getLine(),
            ]);
            $message = $this->isDebug() ? $e->getMessage() : '服务器内部错误，请稍后再试';
            $response = $this->errorResponse($request, 500, 'INTERNAL_ERROR', $message);
        }

        $response->headers['X-Request-Id'] = $requestId;
        $this->logger->info('request', [
            'request_id' => $requestId,
            'method' => $request->method,
            'path' => $request->path,
            'status' => $response->status,
        ]);

        return $response;
    }

    private function errorResponse(Request $request, int $status, string $code, string $message, array $details = []): Response
    {
        $accept = strtolower($request->header('accept') ?? '');
        $wantsJson = str_starts_with($request->path, '/api')
            || $request->path === '/health'
            || str_contains($accept, 'application/json');

        if ($wantsJson) {
            $error = ['code' => $code, 'message' => $message];
            if ($details !== []) {
                $error['details'] = $details;
            }
            return Response::json(['error' => $error], $status);
        }

        $title = match ($status) {
            404 => '404 · 页面不存在',
            500 => '500 · 服务器开小差了',
            default => $status . ' · 请求出错',
        };
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$title} · 一堂</title>
<style>
  body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f6f1e7;color:#1c1b18;font-family:"PingFang SC","Microsoft YaHei",system-ui,sans-serif}
  .box{max-width:460px;padding:46px 40px;text-align:center;background:#fffdf8;border:1px solid #cfc3ac;border-radius:6px;box-shadow:0 18px 50px rgba(28,27,24,.10)}
  .code{font-family:"Noto Serif SC","Songti SC","SimSun",serif;font-size:64px;font-weight:700;color:#c4452d;letter-spacing:2px;line-height:1.1}
  h1{font-family:"Noto Serif SC","Songti SC","SimSun",serif;font-size:20px;margin:10px 0 12px;letter-spacing:.08em}
  p{color:#6b6459;font-size:14px;line-height:1.7;margin:0 0 24px}
  a{display:inline-block;padding:9px 22px;border-radius:4px;background:#2f5d50;color:#fffdf8;text-decoration:none;font-size:14px;letter-spacing:.08em}
</style>
</head>
<body>
  <div class="box">
    <div class="code">{$status}</div>
    <h1>{$title}</h1>
    <p>{$safeMessage}</p>
    <a href="/">返回首页</a>
  </div>
</body>
</html>
HTML;
        return Response::html($html, $status);
    }

    private function isDebug(): bool
    {
        return !empty($this->config['app']['debug']) && ($this->config['app']['env'] ?? 'development') !== 'production';
    }

    private function logFile(): string
    {
        $file = $this->config['app']['log_file'] ?? null;
        if (is_string($file) && $file !== '') {
            return $file;
        }
        return $this->baseDir() . '/logs/app.log';
    }

    private function baseDir(): string
    {
        return defined('TL_BASE') ? TL_BASE : dirname(__DIR__);
    }

    private function publicDir(): string
    {
        if (defined('TL_PUBLIC')) {
            return TL_PUBLIC;
        }
        return $this->baseDir() . '/public';
    }
}