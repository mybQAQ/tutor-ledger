<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** AI 服务不可用（未配置、超时、HTTP 错误、返回异常等），调用方据此降级 */
class AiUnavailableException extends RuntimeException
{
}