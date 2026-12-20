<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\StatsService;
use App\Support\Input;

final class StatsController
{
    public function __construct(private AuthService $auth, private StatsService $stats)
    {
    }

    /** GET /api/stats/summary?month=YYYY-MM（默认当月） */
    public function summary(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $month = Input::optionalMonth($request->query, 'month', '月份') ?? date('Y-m');
        return Response::json($this->stats->summary($userId, $month));
    }
}