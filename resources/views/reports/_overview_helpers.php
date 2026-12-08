<?php
/** Báo cáo tiện ích - hàm vẽ SVG thuần (không JS, không CDN). Chỉ trình bày. */
if (!function_exists('hv_pct_text')) {
    function hv_pct_text(float $pct): string
    {
        return ($pct > 0 ? '+' : ($pct < 0 ? '−' : '')) . number_format(abs($pct), 1, ',', '.') . '%';
    }
}
if (!function_exists('hv_delta_badge')) {
    /** Tăng tiêu thụ/chi phí = đỏ, giảm = xanh. */
    function hv_delta_badge(?float $pct, string $suffix = ''): string
    {
        if ($pct === null) {
            return '';
        }
        $cls = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
        $arrow = $pct > 0 ? '▲' : ($pct < 0 ? '▼' : '•');

        return '<span class="hv-delta hv-delta--' . $cls . '" title="So với kỳ trước">' . $arrow . ' ' . e(hv_pct_text($pct)) . ($suffix !== '' ? ' <i>' . e($suffix) . '</i>' : '') . '</span>';
    }
}
if (!function_exists('hv_money_short')) {
    function hv_money_short(int $cents): string
    {
        $vnd = $cents / 100;
        if (abs($vnd) >= 1e9) {
            return number_format($vnd / 1e9, 2, ',', '.') . ' tỷ đ';
        }
        if (abs($vnd) >= 1e6) {
            return number_format($vnd / 1e6, 2, ',', '.') . ' tr đ';
        }

        return number_format($vnd, 0, ',', '.') . ' đ';
    }
}
if (!function_exists('hv_sparkline')) {
    /** @param array<int,?int> $values */
    function hv_sparkline(array $values, string $tone): string
    {
        $pts = array_values(array_filter($values, static fn ($v) => $v !== null));
        if (count($pts) < 2) {
            return '';
        }
        $w = 110; $h = 34; $min = min($pts); $max = max($pts); $span = max(1, $max - $min); $n = count($values);
        $xy = [];
        foreach (array_values($values) as $i => $v) {
            if ($v === null) {
                continue;
            }
            $xy[] = [round($i * $w / max(1, $n - 1), 1), round($h - 3 - ($v - $min) * ($h - 8) / $span, 1)];
        }
        $line = implode(' ', array_map(static fn ($p) => $p[0] . ',' . $p[1], $xy));
        $area = $xy[0][0] . ',' . $h . ' ' . $line . ' ' . end($xy)[0] . ',' . $h;
        $last = end($xy);

        return '<svg class="hv-spark hv-spark--' . e($tone) . '" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true"><polygon points="' . $area . '"/><polyline points="' . $line . '"/><circle cx="' . $last[0] . '" cy="' . $last[1] . '" r="2.6"/></svg>';
    }
}
if (!function_exists('hv_trend_chart')) {
    /** Hai đường: điện (trục trái) và nước (trục phải). @param list<array{label:string,dien:?int,nuoc:?int}> $trend */
    function hv_trend_chart(array $trend, array $utilities): string
    {
        $W = 560; $H = 300; $L = 52; $R = 52; $T = 14; $B = 30; $pw = $W - $L - $R; $ph = $H - $T - $B; $n = count($trend);
        if ($n === 0) {
            return '';
        }
        $x = static fn (int $i): float => round($L + ($n === 1 ? $pw / 2 : $i * $pw / ($n - 1)), 1);
        $svg = '<svg class="hv-trend" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Xu hướng tiêu thụ ' . e(count($trend) . ' kỳ') . '">';
        for ($g = 0; $g <= 4; $g++) {
            $gy = round($T + $g * $ph / 4, 1);
            $svg .= '<line class="hv-trend__grid" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $gy . '" y2="' . $gy . '"/>';
        }
        $axisSide = ['dien' => 'left', 'nuoc' => 'right'];
        foreach (['dien', 'nuoc'] as $u) {
            if (!in_array($u, $utilities, true)) {
                continue;
            }
            $vals = array_values(array_filter(array_column($trend, $u), static fn ($v) => $v !== null));
            if ($vals === []) {
                continue;
            }
            $max = max($vals) / 100;
            $step = $max <= 0 ? 1 : (float) (10 ** floor(log10($max / 4))) * ceil($max / 4 / (10 ** floor(log10($max / 4))));
            $top = max(1, $step * 4);
            $y = static fn (int $cents): float => round($T + $ph - ($cents / 100) * $ph / $top, 1);
            for ($g = 0; $g <= 4; $g++) {
                $val = $top * (4 - $g) / 4;
                $svg .= '<text class="hv-trend__tick hv-trend__tick--' . $u . '" x="' . ($axisSide[$u] === 'left' ? $L - 6 : $W - $R + 6) . '" y="' . round($T + $g * $ph / 4 + 3.5, 1) . '" text-anchor="' . ($axisSide[$u] === 'left' ? 'end' : 'start') . '">' . e(number_format($val, 0, ',', '.')) . '</text>';
            }
            $seg = [];
            $segments = [];
            foreach ($trend as $i => $p) {
                if ($p[$u] === null) {
                    if ($seg) { $segments[] = $seg; $seg = []; }
                    continue;
                }
                $seg[] = [$x($i), $y((int) $p[$u]), $p[$u], $p['label']];
            }
            if ($seg) { $segments[] = $seg; }
            foreach ($segments as $s) {
                $pts = implode(' ', array_map(static fn ($q) => $q[0] . ',' . $q[1], $s));
                if (count($s) > 1) {
                    $svg .= '<polygon class="hv-trend__area hv-trend__area--' . $u . '" points="' . $s[0][0] . ',' . ($T + $ph) . ' ' . $pts . ' ' . end($s)[0] . ',' . ($T + $ph) . '"/>';
                    $svg .= '<polyline class="hv-trend__line hv-trend__line--' . $u . '" points="' . $pts . '"/>';
                }
                foreach ($s as $q) {
                    $svg .= '<circle class="hv-trend__dot hv-trend__dot--' . $u . '" cx="' . $q[0] . '" cy="' . $q[1] . '" r="3.6"><title>' . e($q[3] . ': ' . format_decimal(\App\Core\Decimal::fromCents((int) $q[2])) . ' ' . ($u === 'dien' ? 'kWh' : 'm³')) . '</title></circle>';
                }
            }
        }
        foreach ($trend as $i => $p) {
            if (!empty($p['gap'])) {
                $svg .= '<line class="hv-trend__gap" x1="' . $x($i) . '" x2="' . $x($i) . '" y1="' . $T . '" y2="' . ($T + $ph) . '"/><text class="hv-trend__gaptext" x="' . $x($i) . '" y="' . round($T + $ph / 2, 1) . '" text-anchor="middle">Chưa có kỳ</text>';
            }
            $svg .= '<text class="hv-trend__label' . (!empty($p['gap']) ? ' hv-trend__label--gap' : '') . '" x="' . $x($i) . '" y="' . ($H - 8) . '" text-anchor="middle">' . e($p['label']) . '</text>';
        }

        return $svg . '</svg>';
    }
}
if (!function_exists('hv_donut')) {
    /** @param array<string,array{pct:float}> $parts */
    function hv_donut(array $parts, string $center, string $sub): string
    {
        $r = 52; $c = 2 * M_PI * $r; $off = 0.0;
        $svg = '<svg class="hv-donut" viewBox="0 0 140 140" role="img" aria-label="Cơ cấu chi phí"><circle class="hv-donut__bg" cx="70" cy="70" r="' . $r . '"/>';
        foreach ($parts as $key => $part) {
            $len = $c * $part['pct'] / 100;
            if ($len <= 0) {
                continue;
            }
            $svg .= '<circle class="hv-donut__seg hv-donut__seg--' . e($key) . '" cx="70" cy="70" r="' . $r . '" stroke-dasharray="' . round(max(0, $len - 1.5), 2) . ' ' . round($c, 2) . '" stroke-dashoffset="' . round(-$off, 2) . '" transform="rotate(-90 70 70)"/>';
            $off += $len;
        }

        return $svg . '<text class="hv-donut__value" x="70" y="70" text-anchor="middle">' . e($center) . '</text><text class="hv-donut__sub" x="70" y="88" text-anchor="middle">' . e($sub) . '</text></svg>';
    }
}
