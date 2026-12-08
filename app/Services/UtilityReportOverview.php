<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;

/**
 * Dữ liệu trình bày (chỉ đọc) cho trang Báo cáo tiện ích dạng sơ đồ:
 * xu hướng 6 kỳ, so sánh kỳ trước, cơ cấu chi phí, cảnh báo đang mở.
 * Mọi số liệu lấy lại từ UtilityReportService::build() - không tính KPI mới, không ghi DB.
 */
final class UtilityReportOverview
{
    private const TREND_PERIODS = 6;

    public function build(array $r): array
    {
        $out = ['trend' => [], 'prev' => null, 'delta' => [], 'apartment_delta' => [], 'cost_mix' => null, 'alerts' => null, 'alert_total' => 0, 'missing_prev' => null, 'gaps' => [], 'movers' => [], 'alert_apartments' => [], 'top_consumers' => [], 'tasks_open' => null];
        if (($r['period'] ?? null) === null || ($r['totals'] ?? null) === null) {
            return $out;
        }
        $service = new UtilityReportService();
        $periods = $service->options((int) $r['filters']['building_id'] ?: null)['periods'];
        $ids = array_map('intval', array_column($periods, 'id'));
        $at = array_search((int) $r['period']['id'], $ids, true);
        $slice = $at === false ? [] : array_slice($ids, $at + 1, self::TREND_PERIODS - 1);

        $points = [$this->point($r)];
        $prevChecked = false;
        foreach ($slice as $pid) {
            $f = $r['filters'];
            $f['period_id'] = (string) $pid;
            try {
                $rp = $service->build($f, $r['show']);
            } catch (Throwable) {
                continue;
            }
            if ($rp['period'] === null || $rp['totals'] === null) {
                continue;
            }
            $points[] = $this->point($rp);
            // Chỉ so với kỳ LIỀN TRƯỚC theo tháng; thiếu kỳ đó thì không tính % (tránh so 12 với 08).
            if (!$prevChecked) {
                $prevChecked = true;
                if (self::monthIndex((string) $rp['period']['period_code']) === self::monthIndex((string) $r['period']['period_code']) - 1) {
                    $out['prev'] = $rp;
                } else {
                    $out['missing_prev'] = self::monthLabel(self::monthIndex((string) $r['period']['period_code']) - 1);
                }
            }
        }
        // Chèn điểm trống cho các tháng không có kỳ (đường biểu đồ bị ngắt, không nối thẳng qua khoảng trống).
        $trend = [];
        $prevIdx = null;
        foreach (array_reverse($points) as $pt) {
            $idx = self::monthIndex($pt['label']);
            if ($idx !== null && $prevIdx !== null && $idx - $prevIdx > 1) {
                $a = $prevIdx + 1; $b = $idx - 1;
                $label = $a === $b ? self::monthLabel($a) : (intdiv($a, 12) === intdiv($b, 12) ? sprintf('%02d', $a % 12 + 1) . '–' . self::monthLabel($b) : self::monthLabel($a) . '–' . self::monthLabel($b));
                $trend[] = ['label' => $label, 'dien' => null, 'nuoc' => null, 'gap' => true];
                $out['gaps'][] = $label;
            }
            $trend[] = $pt + ['gap' => false];
            if ($idx !== null) {
                $prevIdx = $idx;
            }
        }
        $out['trend'] = $trend;

        $t = $r['totals'];
        $prev = $out['prev'];
        if ($prev !== null) {
            $pt = $prev['totals'];
            foreach ($r['utilities'] as $u) {
                $out['delta'][$u] = $this->pct($t['incomplete'][$u] > 0 ? null : $t['consumption'][$u], ($pt['incomplete'][$u] ?? 1) > 0 ? null : ($pt['consumption'][$u] ?? null));
            }
            if ($r['show']['cost'] && $t['official'] > 0 && ($pt['official'] ?? 0) > 0) {
                $out['delta']['cost'] = $this->pct($t['electricity_cost'] + $t['water_cost'], $pt['electricity_cost'] + $pt['water_cost']);
                $out['delta']['total'] = $this->pct($t['total_arising'], $pt['total_arising']);
            }
            $prevRows = [];
            foreach ($prev['rows'] as $row) {
                $prevRows[(int) $row['apartment']['id']] = $row;
            }
            foreach ($r['rows'] as $row) {
                $id = (int) $row['apartment']['id'];
                foreach ($r['utilities'] as $u) {
                    $out['apartment_delta'][$id][$u] = $this->pct($row['consumption'][$u]['value'] ?? null, $prevRows[$id]['consumption'][$u]['value'] ?? null);
                }
            }
        }

        $codes = [];
        foreach ($r['rows'] as $row) {
            $codes[(int) $row['apartment']['id']] = (string) $row['apartment']['code'];
        }
        foreach ($out['apartment_delta'] as $aid => $byUtility) {
            foreach ($byUtility as $u => $pct) {
                if ($pct !== null && $pct > 0) {
                    $out['movers'][] = ['code' => $codes[$aid] ?? '#' . $aid, 'u' => $u, 'pct' => $pct];
                }
            }
        }
        usort($out['movers'], static fn (array $a, array $b): int => $b['pct'] <=> $a['pct']);
        $out['movers'] = array_slice($out['movers'], 0, 5);

        foreach ($r['utilities'] as $u) {
            $list = [];
            foreach ($r['rows'] as $row) {
                $v = $row['consumption'][$u]['value'] ?? null;
                if ($v !== null && (int) $v > 0) {
                    $list[] = ['code' => (string) $row['apartment']['building_code'] . ' / ' . (string) $row['apartment']['code'], 'cents' => (int) $v];
                }
            }
            usort($list, static fn (array $a, array $b): int => $b['cents'] <=> $a['cents']);
            $out['top_consumers'][$u] = array_slice($list, 0, 5);
        }
        try {
            $out['tasks_open'] = (int) (IssueCounterService::forCurrentUser()['alerts'] ?? 0);
        } catch (Throwable) {
            $out['tasks_open'] = null;
        }

        if ($r['show']['cost'] && $t['official'] > 0) {
            $parts = ['dien' => $t['electricity_cost'], 'nuoc' => $t['water_cost'], 'fixed' => $t['fixed_fee']];
            $sum = array_sum($parts);
            if ($sum > 0) {
                $out['cost_mix'] = ['total' => $t['total_arising'], 'parts' => array_map(static fn (int $v): array => ['cents' => $v, 'pct' => round(100 * $v / $sum, 1)], $parts)];
            }
        }

        if (can('alerts.view')) {
            try {
                $alerts = (new AlertService())->list(['period_id' => (string) $r['period']['id'], 'building_id' => $r['filters']['building_id'], 'zone_id' => $r['filters']['zone_id'],
                    'utility_type' => $r['filters']['utility_type'], 'status' => 'open', 'priority' => '', 'source' => '', 'alert_type' => '', 'rule_id' => '', 'q' => $r['filters']['apartment']], auth_user());
                $rank = ['cao' => 0, 'trung_binh' => 1, 'thap' => 2];
                usort($alerts, static fn (array $a, array $b): int => [$rank[$a['priority']] ?? 3, -(float) ($a['percent_change'] ?? 0)] <=> [$rank[$b['priority']] ?? 3, -(float) ($b['percent_change'] ?? 0)]);
                $out['alert_total'] = count($alerts);
                foreach ($alerts as $al) {
                    if (($al['apartment_code'] ?? '') !== '') {
                        $out['alert_apartments'][(string) $al['apartment_code']] = (string) $al['priority'];
                    }
                }
                $out['alerts'] = array_slice($alerts, 0, 5);
            } catch (Throwable) {
                $out['alerts'] = null;
            }
        }

        return $out;
    }

    /** @return array{label:string,dien:?int,nuoc:?int} */
    private function point(array $rp): array
    {
        $p = ['label' => (string) $rp['period']['period_code'], 'dien' => null, 'nuoc' => null];
        foreach (['dien', 'nuoc'] as $u) {
            if (in_array($u, $rp['utilities'], true) && ($rp['totals']['incomplete'][$u] ?? 1) === 0) {
                $p[$u] = (int) $rp['totals']['consumption'][$u];
            }
        }

        return $p;
    }

    private static function monthIndex(string $code): ?int
    {
        return preg_match('~^(\d{2})/(\d{4})$~', $code, $m) ? (int) $m[2] * 12 + (int) $m[1] - 1 : null;
    }

    private static function monthLabel(?int $idx): string
    {
        return $idx === null ? '' : sprintf('%02d/%04d', $idx % 12 + 1, intdiv($idx, 12));
    }

    private function pct(?int $now, ?int $before): ?float
    {
        if ($now === null || $before === null || $before <= 0) {
            return null;
        }

        return round(100 * ($now - $before) / $before, 1);
    }
}
