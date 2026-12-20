<?php
/**
 * 默认配置（可提交到仓库，不含任何真实密钥）。
 * 本地开发：复制 `.env.example` 为 `.env` 即可，默认使用 SQLite。
 * 生产环境：由 CI 根据 GitHub Secrets 生成 config/config.local.php（不入库），覆盖此处默认值。
 */
return [
    'app' => [
        'name' => '课时账本',
        'version' => '1.0.0',
        'env' => 'development',
        'debug' => true,
        'timezone' => 'Asia/Shanghai',
        // 日志文件路径，留空表示相对于项目根目录的 logs/app.log
        'log_file' => null,
        // 线上一次性初始化接口 /api/setup 的令牌（环境变量 SETUP_TOKEN，留空则接口不可用）
        'setup_token' => '',
    ],
    'db' => [
        'driver' => 'sqlite',      // sqlite | mysql
        'host' => 'localhost',
        'port' => 3306,
        'name' => '',
        'user' => '',
        'pass' => '',
        'sqlite_path' => null,     // 留空表示 database/data.sqlite
    ],
    'session' => [
        'name' => 'tl_session',
        'lifetime' => 604800,      // 7 天
        'secure' => false,         // HTTPS 环境可设为 true
    ],
    'deepseek' => [
        'api_key' => '',
        'api_base' => 'https://api.deepseek.com',
        'model' => 'deepseek-chat',
        'timeout' => 8,            // 单次请求超时（秒），超时后自动降级模板
    ],
];