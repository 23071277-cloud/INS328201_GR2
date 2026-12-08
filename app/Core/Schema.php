<?php

declare(strict_types=1);

namespace App\Core;

/**
 * STEP 4C - phiên bản schema của DB đang kết nối (một mã nguồn chạy được cả hai):
 *   v1 = energy_dss (29 bảng: tariffs, tariff_tiers, tariff_proposals, fixed_fee_rates, alert_status_history, alert_contact_logs,
 *        recommendation_rules.condition_params JSON)
 *   v2 = energy_dss_v2 (26 bảng 3NF: pricing_plans, pricing_tiers, alert_events, recommendation_rules.n_periods / utility_type)
 * Chỉ tầng Repository dùng lớp này để hấp thụ khác biệt; Service / Controller / View nhận cùng một dạng dữ liệu ở cả hai schema.
 * Nhận diện bằng sự tồn tại của bảng pricing_plans trong DB hiện tại; ghi nhớ theo tên DB (đổi DB trong test -> nhận diện lại).
 */
final class Schema
{
    /** @var array<string,bool> */
    private static array $cache = [];

    /**
     * L-03: ghi nhớ trong request các bảng/cột ĐÃ thấy có (theo tên DB). Kết quả "không có" không ghi nhớ,
     * để bảng/cột vừa được tạo (migration, DB test) vẫn được nhận ra ở lần hỏi sau.
     * @var array<string,true>
     */
    private static array $present = [];

    private static function dbName(): string
    {
        return (string) Database::connection()->query('SELECT DATABASE()')->fetchColumn();
    }

    public static function isV2(): bool
    {
        $db = Database::connection();
        $name = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (!array_key_exists($name, self::$cache)) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :s AND table_name = 'pricing_plans'");
            $stmt->execute(['s' => $name]);
            self::$cache[$name] = (int) $stmt->fetchColumn() > 0;
        }

        return self::$cache[$name];
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
            throw new \InvalidArgumentException('Invalid schema identifier.');
        }
        $key = self::dbName() . '|c|' . $table . '.' . $column;
        if (isset(self::$present[$key])) {
            return true;
        }
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
        );
        $stmt->execute(['table' => $table, 'column' => $column]);
        $found = (int) $stmt->fetchColumn() > 0;
        if ($found) {
            self::$present[$key] = true;
        }

        return $found;
    }

    public static function hasTable(string $table): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new \InvalidArgumentException('Invalid schema identifier.');
        }
        $key = self::dbName() . '|t|' . $table;
        if (isset(self::$present[$key])) {
            return true;
        }
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $stmt->execute(['table' => $table]);
        $found = (int) $stmt->fetchColumn() > 0;
        if ($found) {
            self::$present[$key] = true;
        }

        return $found;
    }
    public static function hasUniqueIndex(string $table, string $index, array $columns): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $index)) {
            throw new \InvalidArgumentException('Invalid schema identifier.');
        }
        $stmt = Database::connection()->prepare(
            'SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS indexed_columns, MIN(NON_UNIQUE) AS non_unique
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index'
        );
        $stmt->execute(['table' => $table, 'index' => $index]);
        $row = $stmt->fetch();

        return $row !== false
            && (int) ($row['non_unique'] ?? 1) === 0
            && explode(',', (string) ($row['indexed_columns'] ?? '')) === $columns;
    }
}
