<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use PDO;

final class StudentService
{
    public const STATUSES = ['active', 'paused', 'archived'];

    public function __construct(private PDO $db)
    {
    }

    /** 当前用户的学生列表，支持关键词与状态筛选 */
    public function all(int $userId, string $q = '', string $status = ''): array
    {
        $sql = 'SELECT id, name, grade, subject, hourly_rate, status, note, created_at, updated_at FROM students WHERE user_id = ?';
        $params = [$userId];
        if ($q !== '') {
            $sql .= ' AND (name LIKE ? OR grade LIKE ? OR subject LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if ($status !== '') {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        $sql .= " ORDER BY CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END, id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map([self::class, 'castRow'], $stmt->fetchAll());
    }

    /** 按 ID 查找并校验归属：不存在 404，不属于当前用户 403 */
    public function find(int $userId, int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw HttpException::notFound('学生不存在');
        }
        if ((int) $row['user_id'] !== $userId) {
            throw HttpException::forbidden('无权访问该学生档案');
        }
        return self::castRow($row);
    }

    public function create(int $userId, array $data): array
    {
        $now = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            'INSERT INTO students (user_id, name, grade, subject, hourly_rate, status, note, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId, $data['name'], $data['grade'], $data['subject'], $data['hourly_rate'],
            $data['status'], $data['note'], $now, $now,
        ]);
        return $this->find($userId, (int) $this->db->lastInsertId());
    }

    public function update(int $userId, int $id, array $data): array
    {
        $this->find($userId, $id);
        $stmt = $this->db->prepare(
            'UPDATE students SET name = ?, grade = ?, subject = ?, hourly_rate = ?, status = ?, note = ?, updated_at = ? WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([
            $data['name'], $data['grade'], $data['subject'], $data['hourly_rate'],
            $data['status'], $data['note'], date('Y-m-d H:i:s'), $id, $userId,
        ]);
        return $this->find($userId, $id);
    }

    /** 删除学生（其课时记录与月度反馈由外键级联删除） */
    public function delete(int $userId, int $id): void
    {
        $this->find($userId, $id);
        $stmt = $this->db->prepare('DELETE FROM students WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
    }

    /** 单个学生的已完成课时汇总 */
    public function summary(int $userId, int $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS lessons, COALESCE(SUM(duration_minutes), 0) AS minutes, COALESCE(SUM(fee), 0) AS fee
             FROM lessons WHERE user_id = ? AND student_id = ? AND status = 'completed'"
        );
        $stmt->execute([$userId, $id]);
        $row = $stmt->fetch() ?: ['lessons' => 0, 'minutes' => 0, 'fee' => 0];
        return [
            'lesson_count' => (int) $row['lessons'],
            'total_minutes' => (int) $row['minutes'],
            'total_fee' => round((float) $row['fee'], 2),
        ];
    }

    private static function castRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        if (array_key_exists('user_id', $row)) {
            $row['user_id'] = (int) $row['user_id'];
        }
        $row['hourly_rate'] = (float) $row['hourly_rate'];
        return $row;
    }
}