<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use PDO;
use Throwable;

final class HealthController
{
    public function __construct(private PDO $db, private array $config)
    {
    }

    /** GET /health：应用与数据库连通性检查，数据库异常返回 503 */
    public function show(Request $request): Response
    {
        $dbOk = true;
        try {
            $this->db->query('SELECT 1');
        } catch (Throwable $e) {
            $dbOk = false;
        }

        $payload = [
            'status' => $dbOk ? 'ok' : 'degraded',
            'db' => $dbOk ? 'ok' : 'error',
            'app' => $this->config['app']['name'] ?? 'tutor-ledger',
            'version' => $this->config['app']['version'] ?? '1.0.0',
            'time' => date('c'),
        ];

        return Response::json($payload, $dbOk ? 200 : 503);
    }
}