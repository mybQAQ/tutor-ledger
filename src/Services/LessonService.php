<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use PDO;

final class LessonService
{
    public const STATUSES = ['completed', 'scheduled', 'cancelled'];

    public function __construct(private PDO $db)
    {
    }

    /**
     * 课时列表（分页 + 筛选）
     *
     * @param array{student_id?:int, month?:string, status?:string, q?:string} $filters
     * @return array{items:array, total:int, page:int, per_page:int}
     */
    public function list(int $userId, array $filters, int $page, int $perPage): array
    {
        [$whereSql, $params] = $this->buildWhere($userId, $filters);

        $count = $this->db->prepare("SELECT COUNT(*) FROM lessons l JOIN students s ON s.id = l.student_id WHERE {$whereSql}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $sql = "SELECT l.id, l.student_id, s.name AS student_name, l.lesson_date, l.duration_minutes, l.status, l.fee, l.topic, l.note, l.created_at, l.updated_at
                FROM lessons l JOIN students s ON s.id = l.student_id
                WHERE {$whereSql}
                ORDER BY l.lesson_date DESC, l.id DESC
                LIMIT ? OFFSET ?";
        $stmt = $this->db->prepare($sql);
        // 统一使用位置占位符（?）：MySQL 原生预处理（EMULATE_PREPARES=false）不允许命名占位符与 ? 混用
        $bindIndex = 1;
        foreach ($params as $value) {
            $stmt->bindValue($bindIndex++, $value);
        }
        $stmt->bindValue($bindIndex++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($bindIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map([self::class, 'castRow'], $stmt->fetchAll()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /** 按筛选条件取出全部课时（不分页，用于 CSV 导出） */
    public function exportRows(int $userId, array $filters): array
    {
        [$whereSql, $params] = $this->buildWhere($userId, $filters);
        $sql = "SELECT l.id, l.student_id, s.name AS student_name, l.lesson_date, l.duration_minutes, l.status, l.fee, l.topic, l.note
                FROM lessons l JOIN students s ON s.id = l.student_id
                WHERE {$whereSql}
                ORDER BY l.lesson_date ASC, l.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map([self::class, 'castRow'], $stmt->fetchAll());
    }

    public function find(int $userId, int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*, s.name AS student_name FROM lessons l JOIN students s ON s.id = l.student_id WHERE l.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw HttpException::notFound('课时记录不存在');
        }
        if ((int) $row['user_id'] !== $userId) {
            throw HttpException::forbidden('无权访问该课时记录');
        }
        return self::castRow($row);
    }

    /** 新建课时：按学生当前时薪与状态自动计算课酬 */
    public function create(int $userId, array $data): array
    {
        $student = $this->findOwnedStudent($userId, $data['student_id']);
        $fee = FeeCalculator::fee((float) $student['hourly_rate'], $data['duration_minutes'], $data['status']);
        $now = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            'INSERT INTO lessons (user_id, student_id, lesson_date, duration_minutes, status, fee, topic, note, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $data['student_id'], $data['lesson_date'], $data['duration_minutes'],
            $data['status'], $fee, $data['topic'], $data['note'], $now, $now,
        ]);
        return $this->find($userId, (int) $this->db->lastInsertId());
    }

    public function update(int $userId, int $id, array $data): array
    {
        $this->find($userId, $id);
        $student = $this->findOwnedStudent($userId, $data['student_id']);
        $fee = FeeCalculator::fee((float) $student['hourly_rate'], $data['duration_minutes'], $data['status']);
        $stmt = $this->db->prepare(
            'UPDATE lessons SET student_id = ?, lesson_date = ?, duration_minutes = ?, status = ?, fee = ?, topic = ?, note = ?, updated_at = ?
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([
            $data['student_id'], $data['lesson_date'], $data['duration_minutes'], $data['status'],
            $fee, $data['topic'], $data['note'], date('Y-m-d H:i:s'), $id, $userId,
        ]);
        return $this->find($userId, $id);
    }

    public function delete(int $userId, int $id): void
    {
        $this->find($userId, $id);
        $stmt = $this->db->prepare('DELETE FROM lessons WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
    }

    /** 校验学生存在且属于当前用户 */
    private function findOwnedStudent(int $userId, int $studentId): array
    {
        $stmt = $this->db->prepare('SELECT id, user_id, hourly_rate FROM students WHERE id = ?');
        $stmt->execute([$studentId]);
        $student = $stmt->fetch();
        if (!$student || (int) $student['user_id'] !== $userId) {
            throw HttpException::validation('student_id', '所选学生不存在');
        }
        return $student;
    }

    private function buildWhere(int $userId, array $filters): array
    {
        $where = ['l.user_id = ?'];
        $params = [$userId];
        if (!empty($filters['student_id'])) {
            $where[] = 'l.student_id = ?';
            $params[] = (int) $filters['student_id'];
        }
        if (!empty($filters['month'])) {
            $where[] = 'l.lesson_date >= ? AND l.lesson_date <= ?';
            $params[] = $filters['month'] . '-01';
            $params[] = $filters['month'] . '-31';
        }
        if (!empty($filters['status'])) {
            $where[] = 'l.status = ?';
            $params[] = $filters['status'];
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            // 转义 LIKE 通配符，避免用户输入的 % 和 _ 被当成通配符；用 ! 作转义符（SQLite / MySQL 写法一致，反斜杠在 MySQL 字符串里需二次转义）
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $filters['q']) . '%';
            $where[] = "(l.topic LIKE ? ESCAPE '!' OR l.note LIKE ? ESCAPE '!' OR s.name LIKE ? ESCAPE '!')";
            array_push($params, $like, $like, $like);
        }
        return [implode(' AND ', $where), $params];
    }

    private static function castRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        if (array_key_exists('user_id', $row)) {
            $row['user_id'] = (int) $row['user_id'];
        }
        $row['student_id'] = (int) $row['student_id'];
        $row['duration_minutes'] = (int) $row['duration_minutes'];
        $row['fee'] = (float) $row['fee'];
        return $row;
    }
}