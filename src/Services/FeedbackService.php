<?php
declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use App\Support\Logger;
use PDO;

final class FeedbackService
{
    public const SOURCE_AI = 'ai';
    public const SOURCE_TEMPLATE = 'template';

    public function __construct(private PDO $db, private DeepSeekClient $ai, private Logger $logger)
    {
    }

    /**
     * 生成（或覆盖更新）某学生某月的学习反馈。
     * 优先调用大模型；未配置 / 超时 / 出错时自动降级为模板生成，并标注 source=template。
     */
    public function generate(int $userId, int $studentId, string $month): array
    {
        $student = $this->findOwnedStudent($userId, $studentId);

        $stmt = $this->db->prepare(
            "SELECT id, lesson_date, duration_minutes, topic, note, fee FROM lessons
             WHERE user_id = ? AND student_id = ? AND status = 'completed' AND lesson_date >= ? AND lesson_date <= ?
             ORDER BY lesson_date ASC, id ASC"
        );
        $stmt->execute([$userId, $studentId, $month . '-01', $month . '-31']);
        $lessons = $stmt->fetchAll();
        if ($lessons === []) {
            throw new HttpException(422, 'NO_LESSONS', '该月没有已完成的课时记录，无法生成反馈');
        }

        $totalMinutes = 0;
        $totalFee = 0.0;
        foreach ($lessons as $lesson) {
            $totalMinutes += (int) $lesson['duration_minutes'];
            $totalFee += (float) $lesson['fee'];
        }
        $totalFee = round($totalFee, 2);

        $source = self::SOURCE_AI;
        $fallbackReason = null;
        try {
            $content = $this->ai->chat(
                FeedbackTemplate::systemPrompt(),
                FeedbackTemplate::userPrompt($student, $lessons, $month, $totalMinutes, $totalFee)
            );
        } catch (AiUnavailableException $e) {
            $source = self::SOURCE_TEMPLATE;
            $fallbackReason = $e->getMessage();
            $this->logger->warning('AI 生成反馈失败，已降级为模板', [
                'user_id' => $userId,
                'student_id' => $studentId,
                'month' => $month,
                'reason' => $e->getMessage(),
            ]);
            $content = FeedbackTemplate::build($student, $lessons, $month, $totalMinutes, $totalFee);
        }

        $now = date('Y-m-d H:i:s');
        $existing = $this->db->prepare('SELECT id FROM feedback_reports WHERE student_id = ? AND month = ?');
        $existing->execute([$studentId, $month]);
        $row = $existing->fetch();
        if ($row) {
            $update = $this->db->prepare('UPDATE feedback_reports SET content = ?, source = ?, updated_at = ? WHERE id = ?');
            $update->execute([$content, $source, $now, (int) $row['id']]);
        } else {
            $insert = $this->db->prepare(
                'INSERT INTO feedback_reports (user_id, student_id, month, content, source, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$userId, $studentId, $month, $content, $source, $now, $now]);
        }

        return [
            'student_id' => $studentId,
            'student_name' => (string) $student['name'],
            'month' => $month,
            'content' => $content,
            'source' => $source,
            'fallback_reason' => $fallbackReason,
            'updated_at' => $now,
        ];
    }

    /** 历史反馈列表（可按学生筛选） */
    public function list(int $userId, ?int $studentId = null): array
    {
        $sql = 'SELECT f.id, f.student_id, s.name AS student_name, f.month, f.content, f.source, f.created_at, f.updated_at
                FROM feedback_reports f JOIN students s ON s.id = f.student_id
                WHERE f.user_id = ?';
        $params = [$userId];
        if ($studentId !== null) {
            $sql .= ' AND f.student_id = ?';
            $params[] = $studentId;
        }
        $sql .= ' ORDER BY f.month DESC, f.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['id'] = (int) $row['id'];
            $row['student_id'] = (int) $row['student_id'];
            $items[] = $row;
        }
        return $items;
    }

    private function findOwnedStudent(int $userId, int $studentId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$studentId]);
        $student = $stmt->fetch();
        if (!$student) {
            throw HttpException::notFound('学生不存在');
        }
        if ((int) $student['user_id'] !== $userId) {
            throw HttpException::forbidden('无权访问该学生档案');
        }
        return $student;
    }
}