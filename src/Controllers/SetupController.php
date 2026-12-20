<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Seeder;
use App\Support\Logger;
use PDO;

/**
 * 一次性初始化接口（线上虚拟主机没有 SSH，通过它执行建表 + 种子数据）：
 * POST /api/setup，请求头 X-Setup-Token 必须等于环境变量 SETUP_TOKEN。
 * 未配置 SETUP_TOKEN 时接口不可用（返回 404）。
 */
final class SetupController
{
    public function __construct(private PDO $db, private array $config, private Logger $logger)
    {
    }

    public function run(Request $request): Response
    {
        $expected = (string) ($this->config['app']['setup_token'] ?? '');
        $provided = (string) ($request->header('x-setup-token') ?? '');
        if ($expected === '' || !hash_equals($expected, $provided)) {
            throw HttpException::notFound('接口不存在');
        }

        $driver = (string) ($this->config['db']['driver'] ?? 'sqlite');
        $base = defined('TL_BASE') ? TL_BASE : dirname(__DIR__, 2);
        $result = Seeder::run($this->db, $driver, $base . '/database');
        $this->logger->info('初始化接口被调用', ['seeded' => $result['seeded']]);

        return Response::json($result);
    }
}