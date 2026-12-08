<?php

declare(strict_types=1);

namespace App\Services\Agent;

/**
 * Lịch sử hội thoại của từng người dùng, lưu file JSON trong storage/agent (không cần bảng DB mới).
 * Chỉ lưu câu hỏi, câu trả lời cuối, khối trực quan và nguồn — không lưu dữ liệu thô của công cụ.
 */
final class AgentConversationStore
{
    private const MAX_TURNS = 40;
    private string $file;

    public function __construct(int $userId, ?string $dir = null)
    {
        $dir ??= BASE_PATH . '/storage/agent';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $this->file = rtrim($dir, '/') . '/conv_' . max(0, $userId) . '.json';
    }

    public function load(): array
    {
        if (!is_file($this->file)) {
            return ['turns' => [], 'requests' => []];
        }
        $data = json_decode((string) @file_get_contents($this->file), true);

        return is_array($data) ? $data + ['turns' => [], 'requests' => []] : ['turns' => [], 'requests' => []];
    }

    public function save(array $data): void
    {
        $data['turns'] = array_slice($data['turns'] ?? [], -self::MAX_TURNS);
        $data['requests'] = array_slice($data['requests'] ?? [], -200);
        @file_put_contents($this->file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
    }

    public function reset(): void
    {
        $data = $this->load();
        $this->save(['turns' => [], 'requests' => $data['requests'] ?? []]);
    }

    /** Ghi nhận một lượt hỏi; trả false nếu vượt giới hạn tần suất. */
    public function allowRequest(int $limit, int $windowSeconds): bool
    {
        $data = $this->load();
        $now = time();
        $recent = array_values(array_filter($data['requests'] ?? [], static fn ($t) => (int) $t > $now - $windowSeconds));
        if (count($recent) >= $limit) {
            return false;
        }
        $recent[] = $now;
        $data['requests'] = $recent;
        $this->save($data);

        return true;
    }

    public function append(array $turn): void
    {
        $data = $this->load();
        $data['turns'][] = $turn + ['at' => date('c')];
        $this->save($data);
    }
}
