<?php
declare(strict_types=1);

namespace App;

use App\Services\FeeCalculator;
use DateTimeImmutable;
use PDO;

/** 数据库初始化与种子数据（幂等：demo 用户已存在时跳过） */
final class Seeder
{
    public const DEMO_USERNAME = 'demo';
    public const DEMO_PASSWORD = 'demo1234';

    /**
     * 执行建表并写入演示数据。
     *
     * @return array{seeded:bool, message:string}
     */
    public static function run(PDO $db, string $driver, string $schemaDir): array
    {
        Database::migrate($db, $driver, $schemaDir);

        $stmt = $db->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([self::DEMO_USERNAME]);
        if ($stmt->fetch()) {
            return ['seeded' => false, 'message' => '种子数据已存在，跳过初始化'];
        }

        $now = date('Y-m-d H:i:s');
        $db->prepare('INSERT INTO users (username, password_hash, display_name, created_at) VALUES (?, ?, ?, ?)')
            ->execute([self::DEMO_USERNAME, password_hash(self::DEMO_PASSWORD, PASSWORD_DEFAULT), '马老师', $now]);
        $userId = (int) $db->lastInsertId();

        $students = [
            ['湛岚', '四年级', '全科', 80.00, 'active', '周三、周六上课'],
            ['希希', '二年级', '英语拼读', 100.00, 'active', '重点练习自然拼读'],
            ['思远', '一年级', '语文/数学晚辅', 60.00, 'paused', '暂时停课'],
        ];
        $studentIds = [];
        $insertStudent = $db->prepare(
            'INSERT INTO students (user_id, name, grade, subject, hourly_rate, status, note, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($students as [$name, $grade, $subject, $rate, $status, $note]) {
            $insertStudent->execute([$userId, $name, $grade, $subject, $rate, $status, $note, $now, $now]);
            $studentIds[$name] = ['id' => (int) $db->lastInsertId(), 'rate' => (float) $rate];
        }

        $templates = [
            ['湛岚', 90, 'completed', '分数应用题与口算训练', '计算准确率有提升'],
            ['希希', 60, 'completed', '字母组合 sh / ch 拼读', ''],
            ['湛岚', 60, 'completed', '简易方程入门', ''],
            ['思远', 60, 'cancelled', '拼音平翘舌音朗读', '临时请假'],
            ['希希', 60, 'completed', '单词拼写与绘本阅读', ''],
            ['湛岚', 90, 'completed', '错题复盘与巩固练习', ''],
        ];
        $insertLesson = $db->prepare(
            'INSERT INTO lessons (user_id, student_id, lesson_date, duration_minutes, status, fee, topic, note, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $today = date('Y-m-d');
        $lessonCount = 0;
        foreach ([2, 1, 0] as $monthsAgo) {
            $monthStart = (new DateTimeImmutable(date('Y-m-01')))->modify("-{$monthsAgo} months");
            foreach ([2, 6, 9, 13, 16, 19] as $index => $dayOffset) {
                $date = $monthStart->modify("+{$dayOffset} days")->format('Y-m-d');
                if ($date > $today) {
                    continue;
                }
                [$name, $minutes, $status, $topic, $note] = $templates[$index];
                $student = $studentIds[$name];
                $fee = FeeCalculator::fee($student['rate'], $minutes, $status);
                $insertLesson->execute([$userId, $student['id'], $date, $minutes, $status, $fee, $topic, $note, $now, $now]);
                $lessonCount++;
            }
        }

        // 一条未来的预约课时（scheduled 不计入课酬统计）
        $futureDate = (new DateTimeImmutable($today))->modify('+5 days')->format('Y-m-d');
        $student = $studentIds['湛岚'];
        $insertLesson->execute([$userId, $student['id'], $futureDate, 90, 'scheduled', 0, '期末复习计划', '', $now, $now]);
        $lessonCount++;

        return [
            'seeded' => true,
            'message' => '种子数据初始化完成',
            'demo_username' => self::DEMO_USERNAME,
            'demo_password' => self::DEMO_PASSWORD,
            'students' => count($studentIds),
            'lessons' => $lessonCount,
        ];
    }
}