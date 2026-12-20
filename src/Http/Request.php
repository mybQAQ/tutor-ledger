<?php
declare(strict_types=1);

namespace App\Http;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $headers = [],
    ) {
    }

    /** 从 PHP 全局变量构造请求对象 */
    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        // IIS(web.config) 重写时会把原始路径放进 __route 查询参数（因为 IIS 下 REQUEST_URI 会变成 /index.php）
        $query = $_GET;
        if (isset($query['__route']) && is_string($query['__route'])) {
            $path = '/' . trim($query['__route'], '/');
            unset($query['__route']);
        } else {
            $uri = $_SERVER['REQUEST_URI'] ?? '/';
            $rawPath = parse_url($uri, PHP_URL_PATH) ?: '/';
            $path = '/' . trim($rawPath, '/');
        }

        $body = [];
        $raw = file_get_contents('php://input') ?: '';
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        if ($raw !== '') {
            if (stripos($contentType, 'application/json') !== false) {
                $decoded = json_decode($raw, true);
                $body = is_array($decoded) ? $decoded : [];
            } else {
                parse_str($raw, $body);
                $body = is_array($body) ? $body : [];
            }
        }
        if ($body === [] && !empty($_POST)) {
            $body = $_POST;
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                $headers[$name] = (string) $value;
            }
        }

        return new self($method, $path, $query, $body, $headers);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }
}