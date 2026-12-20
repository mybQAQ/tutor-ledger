<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\LessonService;
use App\Support\CsvExporter;
use App\Support\Input;

final class LessonController
{
    public function __construct(private AuthService $auth, private LessonService $lessons)
    {
    }

    /** GET /api/lessons?student_id=&month=&status=&page=&per_page= */
    public function index(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $filters = $this->filters($request);
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = min(50, max(1, (int) ($request->query['per_page'] ?? 10)));

        return Response::json($this->lessons->list($userId, $filters, $page, $perPage));
    }

    /** GET /api/lessons/export?student_id=&month=&status= —— 按当前筛选条件导出全部课时为 CSV */
    public function export(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $filters = $this->filters($request);
        $rows = $this->lessons->exportRows($userId, $filters);
        $suffix = isset($filters['month']) ? $filters['month'] : date('Ymd');
        return new Response(200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="lessons-' . $suffix . '.csv"',
            'Cache-Control' => 'no-store',
        ], CsvExporter::lessons($rows));
    }

    /** 解析列表与导出共用的筛选条件 */
    private function filters(Request $request): array
    {
        $filters = [];
        if (isset($request->query['student_id']) && $request->query['student_id'] !== '') {
            $filters['student_id'] = Input::int($request->query, 'student_id', 1, PHP_INT_MAX, '学生');
        }
        if (($month = Input::optionalMonth($request->query, 'month', '月份')) !== null) {
            $filters['month'] = $month;
        }
        if (isset($request->query['status']) && $request->query['status'] !== '') {
            $filters['status'] = Input::enum($request->query, 'status', LessonService::STATUSES, '状态');
        }
if (($keyword = Input::optionalString($request->query, 'q', 50, '关键词')) !== '') {
            $filters['q'] = $keyword;
        }
        return $filters;
    }

    /** POST /api/lessons */
    public function store(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $lesson = $this->lessons->create($userId, $this->validated($request->body));
        return Response::json(['lesson' => $lesson], 201);
    }

    /** PUT /api/lessons/{id} */
    public function update(Request $request, array $params): Response
    {
        $userId = $this->auth->requireUserId();
        $lesson = $this->lessons->update($userId, (int) $params['id'], $this->validated($request->body));
        return Response::json(['lesson' => $lesson]);
    }

    /** DELETE /api/lessons/{id} */
    public function destroy(Request $request, array $params): Response
    {
        $userId = $this->auth->requireUserId();
        $this->lessons->delete($userId, (int) $params['id']);
        return Response::json(['ok' => true]);
    }

    private function validated(array $data): array
    {
        return [
            'student_id' => Input::int($data, 'student_id', 1, PHP_INT_MAX, '学生'),
            'lesson_date' => Input::date($data, 'lesson_date', '上课日期'),
            'duration_minutes' => Input::int($data, 'duration_minutes', 15, 480, '课时时长（分钟）'),
            'status' => isset($data['status']) && $data['status'] !== ''
                ? Input::enum($data, 'status', LessonService::STATUSES, '状态')
                : 'completed',
            'topic' => Input::optionalString($data, 'topic', 100, '课堂主题'),
            'note' => Input::optionalString($data, 'note', 500, '备注'),
        ];
    }
}