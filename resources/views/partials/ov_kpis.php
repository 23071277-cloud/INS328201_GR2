<?php
/** Thẻ chỉ số dạng sơ đồ dùng chung (chỉ trình bày). Mỗi thẻ: label, value, sub?, icon, tone (blue|green|red|amber|violet|teal), extra? (HTML đã escape). */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
if (!function_exists('ov_kpi_strip')) {
    function ov_kpi_strip(array $cards, string $aria = 'Chỉ số chính'): string
    {
        $html = '<section class="ovk" aria-label="' . e($aria) . '" style="--ovk-n:' . max(1, count($cards)) . '">';
        foreach ($cards as $c) {
            $tone = preg_replace('/[^a-z]/', '', (string) ($c['tone'] ?? 'blue'));
            $html .= '<article class="ovk-card ovk-card--' . $tone . '">'
                . '<span class="ovk-card__ico" aria-hidden="true">' . dss_ui_icon((string) ($c['icon'] ?? 'chart')) . '</span>'
                . '<div class="ovk-card__body"><h3>' . e((string) $c['label']) . '</h3>'
                . '<strong>' . ($c['value_html'] ?? e((string) $c['value'])) . '</strong>'
                . (isset($c['sub']) && $c['sub'] !== '' ? '<small>' . e((string) $c['sub']) . '</small>' : '')
                . '</div>' . ($c['extra'] ?? '<span class="ovk-card__deco" aria-hidden="true"><i></i><i></i><i></i><i></i></span>')
                . '</article>';
        }

        return $html . '</section>';
    }
}
if (!function_exists('ov_ring')) {
    /** Vòng % nhỏ (0-100). */
    function ov_ring(?float $pct): string
    {
        $p = $pct === null ? 0 : max(0, min(100, $pct));
        $c = 2 * M_PI * 26;

        return '<span class="ovk-ring" aria-hidden="true"><svg viewBox="0 0 64 64"><circle cx="32" cy="32" r="26" class="ovk-ring__bg"/>'
            . ($p > 0 ? '<circle cx="32" cy="32" r="26" class="ovk-ring__fg" stroke-dasharray="' . round($c * $p / 100, 2) . ' ' . round($c, 2) . '" transform="rotate(-90 32 32)"/>' : '')
            . '</svg><b>' . ($pct === null ? '—' : e(number_format($p, 0, ',', '.')) . '%') . '</b></span>';
    }
}
if (!function_exists('ov_utility_chip')) {
    function ov_utility_chip(?string $u): string
    {
        $u = (string) $u;

        return '<span class="ovk-util ovk-util--' . e($u !== '' ? $u : 'both') . '">' . dss_ui_icon($u === 'nuoc' ? 'droplet' : ($u === 'dien' ? 'bolt' : 'gauge')) . e(label_of('utility_type', $u !== '' ? $u : null) === '—' ? 'Điện + Nước' : label_of('utility_type', $u)) . '</span>';
    }
}
