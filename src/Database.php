<?php
declare(strict_types=1);

namespace App;

use PDO;

final class Database
{
    /** 根据配置创建 PDO 连接 */
    public static function connect(array $dbConfig, string $baseDir): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $driver = $dbConfig['driver'] ?? 'sqlite';
        if ($driver === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string) ($dbConfig['host'] ?? 'localhost'),
                (int) ($dbConfig['port'] ?? 3306),
                (string) ($dbConfig['name'] ?? '')
            );
            return new PDO($dsn, (string) ($dbConfig['user'] ?? ''), (string) ($dbConfig['pass'] ?? ''), $options);
        }

        $path = $dbConfig['sqlite_path'] ?? null;
        if (!$path) {
            $path = $baseDir . '/database/data.sqlite';
        }
        if ($path !== ':memory:' && !is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /** 执行 schema 文件（全部为 CREATE TABLE IF NOT EXISTS，可重复执行） */
    public static function migrate(PDO $pdo, string $driver, string $schemaDir): void
    {
        $file = $schemaDir . ($driver === 'mysql' ? '/schema.mysql.sql' : '/schema.sqlite.sql');
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new \RuntimeException('无法读取 schema 文件: ' . $file);
        }
        $withoutComments = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (explode(';', $withoutComments) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }
}