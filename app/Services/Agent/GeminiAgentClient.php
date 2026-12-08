<?php

declare(strict_types=1);

namespace App\Services\Agent;

use App\Services\AiTransportError;
use RuntimeException;

/**
 * Gọi Gemini streamGenerateContent (SSE) với function calling.
 * - Phát từng đoạn văn bản qua $onText ngay khi nhận được (streaming tới trình duyệt).
 * - Gom toàn bộ parts (text, functionCall, thoughtSignature) để gửi lại đúng nguyên văn ở vòng sau.
 * - Thử lại khi 429/500/503/timeout trước khi có dữ liệu, rồi chuyển model dự phòng (nếu cấu hình).
 */
class GeminiAgentClient implements AgentLlmClient
{
    private int $retryDelayUs = 0;

    public function __construct(private ?array $cfg = null)
    {
        $this->cfg ??= config('ai');
    }

    public function model(): string
    {
        return (string) ($this->cfg['agent']['model'] ?? '');
    }

    /**
     * @param array $request ['system'=>string,'contents'=>array,'tools'=>array,'tool_mode'=>'AUTO'|'NONE']
     * @param callable(string):void $onText
     * @return array{parts:array,finish:string,usage:array,model:string}
     */
    public function stream(array $request, callable $onText): array
    {
        $key = (string) ($this->cfg['api_key'] ?? '');
        $models = array_values(array_unique(array_filter([$this->model(), (string) ($this->cfg['agent']['fallback_model'] ?? '')])));
        if ($key === '' || $models === []) {
            throw new RuntimeException('Chưa cấu hình AI_API_KEY hoặc AI_AGENT_MODEL / AI_MODEL.');
        }
        $retries = (int) ($this->cfg['agent']['retries'] ?? 2);
        $last = null;
        foreach ($models as $model) {
            for ($attempt = 0; $attempt <= $retries; $attempt++) {
                try {
                    return $this->once($model, $key, $request, $onText);
                } catch (AgentRetryableError $e) {
                    $last = $e;
                    if ($e->emitted) {
                        throw $e->inner; // đã phát chữ cho người dùng: không lặp lại để tránh trùng nội dung
                    }
                    if ($attempt < $retries) {
                        usleep($this->retryDelayUs > 0 ? $this->retryDelayUs : (int) (700000 * (2 ** $attempt)));
                        $this->retryDelayUs = 0;
                    }
                }
            }
        }
        throw $last !== null ? $last->inner : new RuntimeException('AI không phản hồi.');
    }

    private function once(string $model, string $key, array $request, callable $onText): array
    {
        $resource = str_starts_with($model, 'models/') ? $model : 'models/' . $model;
        $resource = implode('/', array_map('rawurlencode', explode('/', $resource)));
        $url = rtrim((string) (($this->cfg['agent']['endpoint'] ?? '') ?: $this->cfg['endpoint']), '/') . '/' . $resource . ':streamGenerateContent?alt=sse';
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $request['system']]]],
            'contents' => $request['contents'],
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => (int) ($this->cfg['agent']['max_output_tokens'] ?? 2048),
            ],
        ];
        // JSON object rỗng phải giữ là {} (PHP mã hóa mảng rỗng thành [] → Gemini báo 400)
        foreach ($payload['contents'] as &$content) {
            foreach ($content['parts'] as &$part) {
                if (isset($part['functionCall']) && ($part['functionCall']['args'] ?? null) === []) {
                    $part['functionCall']['args'] = new \stdClass();
                }
            }
            unset($part);
        }
        unset($content);
        if (($request['tools'] ?? []) !== []) {
            $payload['tools'] = [['functionDeclarations' => $request['tools']]];
            $payload['toolConfig'] = ['functionCallingConfig' => ['mode' => $request['tool_mode'] ?? 'AUTO']];
        }

        $status = 0;
        $buffer = '';
        $errorBody = '';
        $parts = [];
        $finish = '';
        $usage = [];
        $emitted = false;
        $handleEvent = function (string $json) use (&$parts, &$finish, &$usage, &$emitted, $onText): void {
            $chunk = json_decode($json, true);
            if (!is_array($chunk)) {
                return;
            }
            if (isset($chunk['usageMetadata']) && is_array($chunk['usageMetadata'])) {
                $usage = $chunk['usageMetadata'];
            }
            $cand = $chunk['candidates'][0] ?? null;
            if (!is_array($cand)) {
                return;
            }
            if (!empty($cand['finishReason'])) {
                $finish = (string) $cand['finishReason'];
            }
            foreach (($cand['content']['parts'] ?? []) as $part) {
                if (!is_array($part)) {
                    continue;
                }
                if (!empty($part['thought'])) {
                    continue; // không gửi suy luận nội bộ ra giao diện
                }
                if (isset($part['functionCall'])) {
                    $parts[] = $part;
                    continue;
                }
                if (isset($part['text'])) {
                    $text = (string) $part['text'];
                    $last = count($parts) - 1;
                    if ($last >= 0 && isset($parts[$last]['text']) && !isset($part['thoughtSignature'])) {
                        $parts[$last]['text'] .= $text;
                    } else {
                        $parts[] = $part;
                    }
                    if ($text !== '') {
                        $emitted = true;
                        $onText($text);
                    }
                    continue;
                }
                if (isset($part['thoughtSignature'])) {
                    $parts[] = $part;
                }
            }
        };

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => (int) ($this->cfg['agent']['timeout'] ?? max(60, (int) ($this->cfg['timeout'] ?? 60))),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $key, 'Content-Type: application/json', 'Accept: text/event-stream'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$status): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
                    $status = (int) $m[1];
                }
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $data) use (&$status, &$buffer, &$errorBody, $handleEvent): int {
                if ($status >= 400) {
                    $errorBody .= $data;
                    return strlen($data);
                }
                $buffer .= str_replace("\r\n", "\n", $data);
                while (($pos = strpos($buffer, "\n\n")) !== false) {
                    $event = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 2);
                    $payloadLines = [];
                    foreach (explode("\n", $event) as $line) {
                        if (str_starts_with($line, 'data:')) {
                            $payloadLines[] = ltrim(substr($line, 5));
                        }
                    }
                    if ($payloadLines !== []) {
                        $handleEvent(implode("\n", $payloadLines));
                    }
                }
                return strlen($data);
            },
        ]);
        $ok = curl_exec($ch);
        $curlError = curl_error($ch);
        $curlErrNo = curl_errno($ch);
        curl_close($ch);
        if (trim($buffer) !== '' && $status < 400) {
            foreach (explode("\n", $buffer) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $handleEvent(ltrim(substr($line, 5)));
                }
            }
        }

        if ($ok === false) {
            $err = $curlErrNo === CURLE_OPERATION_TIMEDOUT ? AiTransportError::connection('timed out') : AiTransportError::connection($curlError);
            throw new AgentRetryableError($err, $emitted);
        }
        if ($status === 429 && preg_match('/PerDay|per day|daily/i', $errorBody)) {
            throw new RuntimeException('AI HTTP 429 (quota per day).'); // hết hạn mức ngày: thử lại vô ích
        }
        if ($status === 429 && preg_match('/"retryDelay"\s*:\s*"(\d+)(?:\.\d+)?s"/', $errorBody, $m)) {
            $this->retryDelayUs = min(20, (int) $m[1]) * 1000000;
        }
        if ($status >= 400) {
            $err = AiTransportError::http($status, $errorBody);
            if (in_array($status, [429, 500, 502, 503, 504], true)) {
                throw new AgentRetryableError($err, $emitted);
            }
            throw $err;
        }
        if ($parts === [] && $finish === '') {
            throw new AgentRetryableError(AiTransportError::invalidJson(), $emitted);
        }

        return ['parts' => $parts, 'finish' => $finish, 'usage' => $usage, 'model' => $model];
    }
}
