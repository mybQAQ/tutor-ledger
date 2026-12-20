<?php
declare(strict_types=1);

namespace App\Http;

use RuntimeException;

/** 统一的业务/HTTP 异常，由 App::handle 转换为统一错误响应 */
class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public static function unauthenticated(string $message = '请先登录后再操作'): self
    {
        return new self(401, 'UNAUTHENTICATED', $message);
    }

    public static function forbidden(string $message = '没有权限访问该资源'): self
    {
        return new self(403, 'FORBIDDEN', $message);
    }

    public static function notFound(string $message = '资源不存在'): self
    {
        return new self(404, 'NOT_FOUND', $message);
    }

    public static function validation(string $field, string $message): self
    {
        return new self(422, 'VALIDATION_ERROR', $message, [$field => $message]);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(409, $code, $message);
    }
}