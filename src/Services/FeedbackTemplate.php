<?php
declare(strict_types=1);

namespace App\Services;

/** 月度学习反馈的提示词与降级模板 */
final class FeedbackTemplate
{
    public static function systemPrompt(): string
    {
        return '你是一位耐心、专业的家教老师，需要根据课时记录写一段给家长看的月度学习反馈。'
            . '要求：1) 150-250 字，语气真诚、客观、积极；'
            . '2) 内容包含本月学习概况、值得肯定的表现、需要加强的地方、下个月的学习建议；'
            . '3) 只使用用户提供的记录信息，不要编造具体分数、名次或未提及的内容；'
            . '4) 直接输出反馈正文，不要使用 Markdown 标题或列表符号。';
    }

    /** 把学生与该月课时记录拼成用户提示词 */
    public static function userPrompt(array $student, array $lessons, string $month, int $totalMinutes, float $totalFee): string
    {
        $grade = trim((string) ($student['grade'] ?? '')) !== '' ? $student['grade'] : '年级未填写';
        $subject = trim((string) ($student['subject'] ?? '')) !== '' ? $student['subject'] : '科目未填写';
        $lines = [];
        $lines[] = sprintf('学生：%s（%s，%s）', $student['name'], $grade, $subject);
        $lines[] = '月份：' . $month;
        $lines[] = sprintf('本月已完成课时：%d 次，共 %s 小时，课酬合计 %s 元', count($lessons), self::hours($totalMinutes), number_format($totalFee, 2, '.', ''));
        $lines[] = '每次课堂记录：';
        foreach ($lessons as $lesson) {
            $topic = trim((string) ($lesson['topic'] ?? ''));
            $note = trim((string) ($lesson['note'] ?? ''));
            $lines[] = sprintf(
                '- %s：%d 分钟｜主题：%s%s',
                (string) $lesson['lesson_date'],
                (int) $lesson['duration_minutes'],
                $topic !== '' ? $topic : '常规复习与练习',
                $note !== '' ? '｜备注：' . $note : ''
            );
        }
        return implode("\n", $lines);
    }

    /** AI 不可用时的降级模板：根据真实课时数据汇总生成，不编造内容 */
    public static function build(array $student, array $lessons, string $month, int $totalMinutes, float $totalFee): string
    {
        $name = (string) $student['name'];
        $topics = [];
        foreach ($lessons as $lesson) {
            $topic = trim((string) ($lesson['topic'] ?? ''));
            if ($topic !== '') {
                $topics[] = $topic;
            }
        }
        $unique = array_values(array_unique($topics));
        $topicText = $unique !== [] ? implode('、', array_slice($unique, 0, 5)) : '常规复习与巩固练习';

        $lines = [];
        $lines[] = sprintf('【%s】%s 月度学习反馈', $name, $month);
        $lines[] = sprintf(
            '本月（%s）共完成 %d 次课，累计 %s 小时，课酬合计 %s 元。',
            $month,
            count($lessons),
            self::hours($totalMinutes),
            number_format($totalFee, 2, '.', '')
        );
        $lines[] = sprintf('本月主要学习内容：%s。', $topicText);
        $lines[] = sprintf(
            '%s本月按时完成全部课程，出勤稳定，值得肯定。建议下月继续坚持课后练习，针对课堂中出错较多的环节做好错题回顾，遇到不懂的问题及时提问。',
            $name
        );
        $lines[] = '（说明：AI 服务暂不可用，以上内容由系统模板自动汇总生成。）';
        return implode("\n", $lines);
    }

    /** 分钟转小时（保留 1 位小数并去掉多余的 0） */
    public static function hours(int $minutes): string
    {
        $value = rtrim(rtrim(number_format($minutes / 60, 1, '.', ''), '0'), '.');
        return $value === '' ? '0' : $value;
    }
}