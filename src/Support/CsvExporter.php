<?php
declare(strict_types=1);

namespace App\Support;

/** CSV 导出：UTF-8 带 BOM（Excel 直接打开不乱码），并对单元格做公式注入防护 */
final class CsvExporter
{
    private const STATUS_LABELS = ['completed' => '已完成', 'scheduled' => '已预约', 'cancelled' => '已取消'];

    /** 课时明细导出为 CSV */
    public static function lessons(array $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['上课日期', '学生', '课堂主题', '时长（分钟）', '状态', '课酬（元）', '备注'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($fh, [
                self::safe((string) $row['lesson_date']),
                self::safe((string) $row['student_name']),
                self::safe((string) ($row['topic'] ?? '')),
                (string) (int) $row['duration_minutes'],
                self::STATUS_LABELS[$row['status']] ?? (string) $row['status'],
                number_format((float) $row['fee'], 2, '.', ''),
                self::safe((string) ($row['note'] ?? '')),
            ], ',', '"', '');
        }
        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);
        return $csv;
    }

    /** 防 CSV 公式注入：以 = + - @ 或制表符/回车开头的文本前加英文单引号 */
    private static function safe(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}