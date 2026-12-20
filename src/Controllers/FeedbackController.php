<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\FeedbackService;
use App\Support\Input;

final class FeedbackController
{
    public function __construct(private AuthService $auth, private FeedbackService $feedback)
    {
    }

    /** GET /api/feedback?student_id= */
    public function index(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $studentId = null;
        if (isset($request->query['student_id']) && $request->query['student_id'] !== '') {
            $studentId = Input::int($request->query, 'student_id', 1, PHP_INT_MAX, '学生');
        }
        return Response::json(['items' => $this->feedback->list($userId, $studentId)]);
    }

    /** POST /api/feedback/generate {student_id, month} */
    public function generate(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $studentId = Input::int($request->body, 'student_id', 1, PHP_INT_MAX, '学生');
        $month = Input::month($request->body, 'month', '月份');
        return Response::json($this->feedback->generate($userId, $studentId, $month));
    }
}