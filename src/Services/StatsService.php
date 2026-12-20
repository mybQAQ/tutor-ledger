<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class StatsService
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * 月度统计：当月已完成课时数 / 总时长 / 总课酬 / 在读学生数 / 按学生占比 / 近 6 个月趋势
     * 统计口径：仅统计 status=completed 的课时。
     */
    public function summary(int $userId, string $month): array
    {
        $start = $month . '-01';
        $end = $month . '-31';

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS lessons, COALESCE(SUM(duration_minutes), 0) AS minutes, COALESCE(SUM(fee), 0) AS fee
             FROM lessons WHERE user_id = ? AND status = 'completed' AND lesson_date >= ? AND lesson_date <= ?"
        );
        $stmt->execute([$userId, $start, $end]);
        $totals = $stmt->fetch() ?: ['lessons' => 0, 'minutes' => 0, 'fee' => 0];

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM students WHERE user_id = ? AND status = 'active'");
        $stmt->execute([$userId]);
        $activeStudents = (int) $stmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT l.student_id, s.name, COUNT(*) AS lessons, COALESCE(SUM(l.duration_minutes), 0) AS minutes, COALESCE(SUM(l.fee), 0) AS fee
             FROM lessons l JOIN students s ON s.id = l.student_id
             WHERE l.user_id = ? AND l.status = 'completed' AND l.lesson_date >= ? AND l.lesson_date <= ?
             GROUP BY l.student_id, s.name
             ORDER BY fee DESC, l.student_id ASC"
        );
        $stmt->execute([$userId, $start, $end]);
        $byStudent = [];
        foreach ($stmt->fetchAll() as $row) {
            $byStudent[] = [
                'student_id' => (int) $row['student_id'],
                'name' => (string) $row['name'],
                'lessons' => (int) $row['lessons'],
                'minutes' => (int) $row['minutes'],
                'fee' => round((float) $row['fee'], 2),
            ];
        }

        // 近 6 个月趋势（含当月）
        $first = new DateTimeImmutable($start);
        $trendStart = $first->modify('-5 months')->format('Y-m') . '-01';
        $stmt = $this->db->prepare(
            "SELECT SUBSTR(lesson_date, 1, 7) AS m, COUNT(*) AS lessons, COALESCE(SUM(duration_minutes), 0) AS minutes, COALESCE(SUM(fee), 0) AS fee
             FROM lessons WHERE user_id = ? AND status = 'completed' AND lesson_date >= ? AND lesson_date <= ?
             GROUP BY SUBSTR(lesson_date, 1, 7)"
        );
        $stmt->execute([$userId, $trendStart, $end]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string) $row['m']] = $row;
        }
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $first->modify("-{$i} months")->format('Y-m');
            $row = $map[$m] ?? null;
            $trend[] = [
                'month' => $m,
                'lessons' => $row ? (int) $row['lessons'] : 0,
                'minutes' => $row ? (int) $row['minutes'] : 0,
                'fee' => $row ? round((float) $row['fee'], 2) : 0.0,
            ];
        }

        return [
            'month' => $month,
            'lesson_count' => (int) $totals['lessons'],
            'total_minutes' => (int) $totals['minutes'],
            'total_fee' => round((float) $totals['fee'], 2),
            'active_students' => $activeStudents,
            'by_student' => $byStudent,
            'trend' => $trend,
        ];
    }
}