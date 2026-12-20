<?php
declare(strict_types=1);

use App\Services\AiUnavailableException;
use App\Services\DeepSeekClient;
use PHPUnit\Framework\TestCase;

final class DeepSeekClientTest extends TestCase
{
    private function config(array $overrides = []): array
    {
        return array_merge([
            'api_key' => 'sk-test-key',
            'api_base' => 'https://api.deepseek.com',
            'model' => 'deepseek-chat',
            'timeout' => 8,
        ], $overrides);
    }

    public function test_chat_returns_trimmed_content_and_sends_expected_request(): void
    {
        $captured = null;
        $transport = function (string $url, array $headers, string $body, int $timeout) use (&$captured): array {
            $captured = compact('url', 'headers', 'body', 'timeout');
            return [200, json_encode(['choices' => [['message' => ['content' => "  本月表现不错  \n"]]]], JSON_UNESCAPED_UNICODE)];
        };
        $client = new DeepSeekClient($this->config(), $transport);

        $content = $client->chat('系统提示', '用户提示');

        $this->assertSame('本月表现不错', $content);
        $this->assertSame('https://api.deepseek.com/chat/completions', $captured['url']);
        $this->assertContains('Authorization: Bearer sk-test-key', $captured['headers']);
        $this->assertSame(8, $captured['timeout']);
        $payload = json_decode($captured['body'], true);
        $this->assertSame('deepseek-chat', $payload['model']);
        $this->assertSame('系统提示', $payload['messages'][0]['content']);
        $this->assertSame('用户提示', $payload['messages'][1]['content']);
        $this->assertFalse($payload['stream']);
    }

    public function test_chat_throws_when_api_key_is_missing(): void
    {
        $client = new DeepSeekClient($this->config(['api_key' => '']));
        $this->assertFalse($client->isConfigured());
        $this->expectException(AiUnavailableException::class);
        $this->expectExceptionMessage('未配置 DEEPSEEK_API_KEY');
        $client->chat('s', 'u');
    }

    public function test_chat_throws_when_transport_times_out(): void
    {
        $transport = function (): array {
            throw new RuntimeException('Operation timed out after 8001 milliseconds');
        };
        $client = new DeepSeekClient($this->config(), $transport);
        $this->expectException(AiUnavailableException::class);
        $this->expectExceptionMessage('Operation timed out');
        $client->chat('s', 'u');
    }

    public function test_chat_throws_on_http_error(): void
    {
        $client = new DeepSeekClient($this->config(), fn (): array => [500, 'internal error']);
        $this->expectException(AiUnavailableException::class);
        $this->expectExceptionMessage('HTTP 500');
        $client->chat('s', 'u');
    }

    public function test_chat_throws_on_malformed_json(): void
    {
        $client = new DeepSeekClient($this->config(), fn (): array => [200, 'not-json']);
        $this->expectException(AiUnavailableException::class);
        $this->expectExceptionMessage('不是合法 JSON');
        $client->chat('s', 'u');
    }

    public function test_chat_throws_on_empty_content(): void
    {
        $payload = json_encode(['choices' => [['message' => ['content' => '   ']]]]);
        $client = new DeepSeekClient($this->config(), fn (): array => [200, $payload]);
        $this->expectException(AiUnavailableException::class);
        $this->expectExceptionMessage('返回内容为空');
        $client->chat('s', 'u');
    }
}