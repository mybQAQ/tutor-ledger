<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\StudentService;
use App\Support\Input;

final class StudentController
{
    public function __construct(private AuthService $auth, private StudentService $students)
    {
    }

    /** GET /api/students?q=&status= */
    public function index(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $q = trim((string) ($request->query['q'] ?? ''));
        $status = trim((string) ($request->query['status'] ?? ''));
        if ($status !== '' && !in_array($status, StudentService::STATUSES, true)) {
            throw HttpException::validation('status', '状态参数不合法');
        }
        return Response::json(['items' => $this->students->all($userId, $q, $status)]);
    }

    /** GET /api/students/{id} */
    public function show(Request $request, array $params): Response
    {
        $userId = $this->auth->requireUserId();
        $id = (int) $params['id'];
        if ($id <= 0) {
            throw HttpException::notFound('学生不存在');
        }
        $student = $this->students->find($userId, $id);
        $student['summary'] = $this->students->summary($userId, $id);
        return Response::json(['student' => $student]);
    }

    /** POST /api/students */
    public function store(Request $request): Response
    {
        $userId = $this->auth->requireUserId();
        $student = $this->students->create($userId, $this->validated($request->body));
        return Response::json(['student' => $student], 201);
    }

    /** PUT /api/students/{id} */
    public function update(Request $request, array $params): Response
    {
        $userId = $this->auth->requireUserId();
        $student = $this->students->update($userId, (int) $params['id'], $this->validated($request->body));
        return Response::json(['student' => $student]);
    }

    /** DELETE /api/students/{id} */
    public function destroy(Request $request, array $params): Response
    {
        $userId = $this->auth->requireUserId();
        $this->students->delete($userId, (int) $params['id']);
        return Response::json(['ok' => true]);
    }

    private function validated(array $data): array
    {
        return [
            'name' => Input::string($data, 'name', 1, 30, '学生姓名'),
            'grade' => Input::optionalString($data, 'grade', 20, '年级'),
            'subject' => Input::optionalString($data, 'subject', 20, '科目'),
            'hourly_rate' => Input::number($data, 'hourly_rate', 0, 9999, '时薪'),
            'status' => isset($data['status']) && $data['status'] !== ''
                ? Input::enum($data, 'status', StudentService::STATUSES, '状态')
                : 'active',
            'note' => Input::optionalString($data, 'note', 255, '备注'),
        ];
    }
}