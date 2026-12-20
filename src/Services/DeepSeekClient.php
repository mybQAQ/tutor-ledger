<?php
declare(strict_types=1);

namespace App\Services;

/** DeepSeek 客户端（OpenAI 兼容的 /chat/completions 接口），支持注入传输层便于测试 */
final class DeepSeekClient
{
    /** @var callable|null fn(string $url, string[] $headers, string $body, int $timeout): array{0:int,1:string} */
    private $transport;

    public function __construct(private array $config, ?callable $transport = null)
    {
        $this->transport = $transport;
    }

    public function isConfigured(): bool
    {
        return trim((string) ($this->config['api_key'] ?? '')) !== '';
    }

    /**
     * 调用对话补全，返回模型文本。
     *
     * @throws AiUnavailableException 未配置、超时、网络错误或返回异常时抛出
     */
    public function chat(string $systemPrompt, string $userPrompt): string
    {
        if (!$this->isConfigured()) {
            throw new AiUnavailableException('未配置 DEEPSEEK_API_KEY');
        }

        $base = rtrim((string) ($this->config['api_base'] ?? 'https://api.deepseek.com'), '/');
        $url = $base . '/chat/completions';
        $payload = [
            'model' => (string) ($this->config['model'] ?? 'deepseek-chat'),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => 0.7,
            'max_tokens' => 600,
            'stream' => false,
        ];
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->config['api_key'],
        ];
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $timeout = max(1, (int) ($this->config['timeout'] ?? 8));

        $transport = $this->transport ?? [$this, 'httpPost'];
        try {
            [$status, $raw] = $transport($url, $headers, $body, $timeout);
        } catch (AiUnavailableException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new AiUnavailableException('AI 请求异常：' . $e->getMessage(), 0, $e);
        }

        if ($status < 200 || $status >= 300) {
            throw new AiUnavailableException("AI 接口返回 HTTP {$status}");
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new AiUnavailableException('AI 接口返回内容不是合法 JSON');
        }
        if (isset($data['error'])) {
            $msg = is_array($data['error']) ? (string) ($data['error']['message'] ?? 'unknown') : (string) $data['error'];
            throw new AiUnavailableException('AI 接口错误：' . $msg);
        }
        $content = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new AiUnavailableException('AI 返回内容为空');
        }
        return trim($content);
    }

    /** 默认的 cURL 传输实现 */
    public function httpPost(string $url, array $headers, string $body, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            throw new AiUnavailableException('服务器未启用 cURL 扩展');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno !== 0 || $raw === false) {
            throw new AiUnavailableException('AI 请求失败：' . ($error !== '' ? $error : 'cURL error ' . $errno));
        }
        return [$status, (string) $raw];
    }
}