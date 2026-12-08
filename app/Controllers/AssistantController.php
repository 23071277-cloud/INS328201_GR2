<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Request;
use App\Services\Agent\AgentConversationStore;
use App\Services\Agent\AgentLlmClient;
use App\Services\Agent\AgentRuntime;
use App\Services\Agent\AgentToolbox;
use App\Services\Agent\GeminiAgentClient;

/**
 * Energy AI Assistant: POST /assistant/chat (SSE), GET /assistant/history, POST /assistant/reset.
 * Quyền đọc dữ liệu được kiểm lại ở từng tool call trong AgentToolbox.
 */
final class AssistantController extends BaseController
{
    /** Cho phép test thay client giả lập (không dùng ở môi trường thật). */
    public static ?AgentLlmClient $clientOverride = null;

    public function chat(): void
    {
        $user = auth_user();
        $cfg = (array) config('ai.agent');
        $message = Request::postString('message');
        $store = self::store((int) $user['id']);

        // giải phóng khóa session trước khi stream để không chặn các trang khác
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        @set_time_limit(180);
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: text/event-stream; charset=UTF-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        $emit = static function (string $event, array $data): void {
            echo 'event: ' . $event . "\n" . 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
            @flush();
        };
        echo ':' . str_repeat(' ', 2048) . "\n\n"; // đẩy qua bộ đệm của một số máy chủ
        @flush();

        if (!($cfg['enabled'] ?? false)) {
            $emit('error', ['message' => 'Energy AI Assistant đang tắt. Đặt AI_AGENT_ENABLED=true trong .env.']);
            return;
        }
        $client = self::$clientOverride ?? new GeminiAgentClient();
        if (self::$clientOverride === null && ((string) config('ai.api_key') === '' || $client->model() === '')) {
            $emit('error', ['message' => 'Chưa cấu hình AI_API_KEY / AI_AGENT_MODEL.']);
            return;
        }
        $emit('meta', ['model' => $client->model(), 'role' => $user['role']]);
        (new AgentRuntime($client, new AgentToolbox($user), $store, $user, $cfg))->run($message, $emit);
    }

    private static function store(int $userId): AgentConversationStore
    {
        $dir = (string) config('ai.agent.storage_dir');

        return new AgentConversationStore($userId, $dir === '' ? null : $dir);
    }

    public function history(): void
    {
        $turns = self::store((int) auth_user()['id'])->load()['turns'] ?? [];
        $this->json(['turns' => array_slice($turns, -20), 'enabled' => (bool) config('ai.agent.enabled')]);
    }

    public function reset(): void
    {
        self::store((int) auth_user()['id'])->reset();
        $this->json(['ok' => true]);
    }
}
