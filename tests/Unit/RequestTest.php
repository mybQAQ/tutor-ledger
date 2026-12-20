<?php
declare(strict_types=1);

use App\Http\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    private array $serverBackup;
    private array $getBackup;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $this->getBackup = $_GET;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        $_GET = $this->getBackup;
    }

    public function test_from_globals_parses_standard_request_uri(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'get';
        $_SERVER['REQUEST_URI'] = '/api/students/?status=active&page=2';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $_GET = ['status' => 'active', 'page' => '2'];

        $request = Request::fromGlobals();

        $this->assertSame('GET', $request->method);
        $this->assertSame('/api/students', $request->path);
        $this->assertSame(['status' => 'active', 'page' => '2'], $request->query);
    }

    public function test_from_globals_uses_route_param_injected_by_iis_rewrite(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/index.php?__route=api/auth/login&from=web';
        $_GET = ['__route' => 'api/auth/login', 'from' => 'web'];

        $request = Request::fromGlobals();

        $this->assertSame('POST', $request->method);
        $this->assertSame('/api/auth/login', $request->path);
        // __route 只是重写内部参数，不应出现在业务查询参数里
        $this->assertArrayNotHasKey('__route', $request->query);
        $this->assertSame('web', $request->query['from']);
    }

    public function test_from_globals_keeps_root_path(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_GET = [];

        $this->assertSame('/', Request::fromGlobals()->path);
    }
}