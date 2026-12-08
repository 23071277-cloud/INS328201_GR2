<?php

declare(strict_types=1);

namespace App\Services\Agent;

use App\Core\Decimal;
use App\Services\AlertService;
use App\Services\BaselineService;
use App\Services\ConsumptionComparisonService;
use App\Services\ConsumptionTargetService;
use App\Services\DashboardService;
use App\Services\RecommendationService;
use App\Services\UtilityReportOverview;
use App\Services\UtilityReportService;
use App\Services\WorkCalendarService;
use Throwable;

/**
 * Công cụ CHỈ ĐỌC cho Energy AI Assistant. Mỗi công cụ:
 *  - bọc service nghiệp vụ có sẵn (không SQL tùy ý, không ghi dữ liệu);
 *  - kiểm quyền RBAC của người đang đăng nhập NGAY khi thực thi (không tin vào prompt);
 *  - không trả họ tên cư dân / nhân sự, email, SĐT; văn bản tự do được làm sạch và cắt ngắn;
 *  - luôn kèm source_url tới trang nghiệp vụ tương ứng để dẫn nguồn.
 */
class AgentToolbox
{
    private const ROW_LIMIT = 40;

    /** @var array<string,array{perm:list<string>,decl:array,label:string}> */
    private array $tools;
    private ?array $scopeCache = null;

    public function __construct(private array $user)
    {
        $this->tools = self::specs();
    }

    /** Khai báo function cho Gemini — chỉ những công cụ người dùng có quyền. */
    public function declarations(): array
    {
        $out = [];
        foreach ($this->tools as $name => $spec) {
            if ($this->allowed($name)) {
                $out[] = ['name' => $name] + $spec['decl'];
            }
        }

        return $out;
    }

    public function label(string $name): string
    {
        return $this->tools[$name]['label'] ?? $name;
    }

    public function allowed(string $name): bool
    {
        if (!isset($this->tools[$name])) {
            return false;
        }
        foreach ($this->tools[$name]['perm'] as $perm) {
            if (!$this->can($perm)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{ok:bool,data?:mixed,error?:string,source?:array} */
    public function execute(string $name, array $args): array
    {
        if (!isset($this->tools[$name]) || $name === 'present_visual') {
            return ['ok' => false, 'error' => 'Công cụ không tồn tại.'];
        }
        if (!$this->allowed($name)) {
            return ['ok' => false, 'error' => 'Vai trò hiện tại không có quyền dùng công cụ này.', 'permission_denied' => true];
        }
        try {
            $method = 'tool' . str_replace('_', '', ucwords($name, '_'));

            return self::relativeUrls($this->{$method}($args));
        } catch (Throwable $e) {
            error_log('[agent-tool] ' . $name . ': ' . $e->getMessage());

            return ['ok' => false, 'error' => 'Không truy vấn được dữ liệu (' . AgentRedactor::text($e->getMessage(), 120) . ').'];
        }
    }

    // ------------------------------------------------------------------ công cụ

    private function toolListScopeOptions(array $args): array
    {
        $s = $this->scope();
        $buildingId = $this->resolveBuilding((string) ($args['building'] ?? ''));
        $zones = $buildingId !== null ? (new UtilityReportService())->options($buildingId)['zones'] : [];

        return ['ok' => true, 'data' => [
            'default_period' => $s['default_period']['period_code'] ?? null,
            'periods' => array_map(static fn ($p) => ['period' => $p['period_code'], 'status' => self::periodStatus((string) $p['status'])], array_slice($s['periods'], 0, 24)),
            'buildings' => array_map(static fn ($b) => ['code' => $b['code'], 'name' => $b['name'] ?? null], $s['buildings']),
            'zones_of_building' => array_map(static fn ($z) => ['name' => $z['name']], $zones),
        ], 'source' => ['label' => 'Danh sách kỳ thu phí', 'url' => base_url('/periods')]];
    }

    private function toolGetOverview(array $args): array
    {
        $period = $this->resolvePeriod($args['period'] ?? null);
        if ($period === null) {
            return $this->noPeriod($args['period'] ?? null);
        }
        $buildingId = $this->resolveBuilding((string) ($args['building'] ?? ''));
        $zoneId = $this->resolveZone($buildingId, (string) ($args['zone'] ?? ''));
        $utility = self::utility($args['utility'] ?? '');
        $f = ['period_id' => (string) $period['id'], 'building_id' => $buildingId === null ? '' : (string) $buildingId, 'zone_id' => $zoneId === null ? '' : (string) $zoneId, 'utility_type' => $utility];
        $d = (new DashboardService())->build($f, $this->user);

        $consumption = [];
        foreach (($d['consumption'] ?? []) as $u => $c) {
            $adjacent = self::adjacent((string) $period['period_code'], $c['previous_period_code'] ?? null);
            $consumption[$u] = [
                'unit' => self::unit($u), 'current' => self::num($c['current_value'] ?? null), 'data_status' => $c['data_status'] ?? null,
                'previous_period' => $c['previous_period_code'] ?? null, 'previous' => self::num($c['previous_value'] ?? null),
                'change_vs_previous_pct' => $adjacent ? self::num($c['previous_percentage_change'] ?? null) : null,
                'previous_note' => $adjacent || empty($c['previous_period_code']) ? null : 'Kỳ trước có dữ liệu (' . $c['previous_period_code'] . ') không liền kề; không so sánh % để tránh sai lệch.',
                'baseline' => self::num($c['baseline_value'] ?? null), 'change_vs_baseline_pct' => self::num($c['percentage_change'] ?? null),
            ];
        }
        $data = [
            'period' => $period['period_code'], 'period_status' => self::periodStatus((string) $period['status']),
            'scope' => $this->scopeLabel($buildingId, $zoneId), 'has_data' => (bool) ($d['has_data'] ?? false),
            'consumption' => $consumption,
        ];
        if (isset($d['alerts'])) {
            $data['alerts'] = ['open' => (int) ($d['alerts']['open'] ?? 0), 'high_priority' => (int) ($d['alerts']['high'] ?? 0), 'need_recheck' => (int) ($d['alerts']['recheck'] ?? 0), 'pending_review' => $d['alerts']['pending_review'] ?? null];
        }
        if (isset($d['targets'])) {
            $data['targets'] = ['met' => (int) ($d['targets']['dat'] ?? 0), 'not_met' => (int) ($d['targets']['khong_dat'] ?? 0), 'insufficient_data' => (int) ($d['targets']['chua_du_du_lieu'] ?? 0)];
        }
        if (isset($d['recommendations'])) {
            $data['recommendations_total'] = (int) ($d['recommendations']['total'] ?? 0);
        }
        if (isset($d['cost']) && $this->can('billing.view')) {
            $data['cost_vnd'] = ['period' => $d['cost']['period_code'] ?? null, 'electricity' => self::num($d['cost']['electricity_cost'] ?? null), 'water' => self::num($d['cost']['water_cost'] ?? null), 'fixed_fee' => self::num($d['cost']['fixed_fee'] ?? null), 'total_arising' => self::num($d['cost']['total_arising'] ?? null), 'total_due' => self::num($d['cost']['total_due'] ?? null), 'bills' => (int) ($d['cost']['charges'] ?? 0), 'bills_confirmed' => (int) ($d['cost']['confirmed'] ?? 0), 'official' => (bool) ($d['cost']['official'] ?? false)];
        }
        if (($d['pending_decisions']['available'] ?? false)) {
            $data['pending_decisions'] = (int) $d['pending_decisions']['total'];
        }
        if (($d['recommendation_actions']['available'] ?? false)) {
            $data['recommendation_actions'] = ['open' => (int) $d['recommendation_actions']['total'], 'overdue' => (int) $d['recommendation_actions']['overdue']];
        }

        return ['ok' => true, 'data' => $data, 'source' => ['label' => 'Tổng quan ' . $period['period_code'], 'url' => url_with('/dashboard', $f)]];
    }

    private function toolGetApartmentConsumption(array $args): array
    {
        $report = $this->report($args);
        if (isset($report['error'])) {
            return $report['error'];
        }
        ['r' => $r, 'period' => $period, 'f' => $f] = $report;
        $ov = (new UtilityReportOverview())->build($r);
        $apt = strtoupper(trim((string) ($args['apartment'] ?? '')));
        $rows = [];
        foreach ($r['rows'] as $row) {
            $code = (string) $row['apartment']['code'];
            if ($apt !== '' && strtoupper($code) !== $apt) {
                continue;
            }
            $item = ['apartment' => $row['apartment']['building_code'] . ' / ' . $code, 'zone' => $row['apartment']['zone_name'] ?? null];
            foreach ($r['utilities'] as $u) {
                $c = $row['consumption'][$u];
                $item[$u . '_' . self::unitKey($u)] = $c['value'] === null ? null : self::cents($c['value']);
                if ($c['value'] === null) {
                    $item[$u . '_data_status'] = $c['status'];
                }
                $delta = $ov['apartment_delta'][(int) $row['apartment']['id']][$u] ?? null;
                if ($delta !== null) {
                    $item[$u . '_change_vs_' . str_replace('/', '_', (string) ($ov['prev']['period']['period_code'] ?? 'prev')) . '_pct'] = $delta;
                }
            }
            if ($ov['alerts'] !== null) {
                $item['open_alert_priority'] = $ov['alert_apartments'][$code] ?? null;
            }
            if ($r['show']['cost'] && $row['charge'] !== null) {
                $item['bill_state'] = $row['charge_state'];
                $item['total_arising_vnd'] = self::num($row['charge']['total_arising']);
                $item['total_due_vnd'] = self::num($row['charge']['total_due']);
            }
            $rows[] = $item;
        }
        $sortU = in_array($args['sort_by'] ?? '', ['dien', 'nuoc'], true) ? $args['sort_by'] : ($r['utilities'][0] ?? 'dien');
        $sortKey = $sortU . '_' . self::unitKey($sortU);
        usort($rows, static fn ($a, $b) => ($b[$sortKey] ?? -1) <=> ($a[$sortKey] ?? -1));
        $limit = self::limit($args['limit'] ?? 15);
        $t = $r['totals'];
        $totals = [];
        foreach ($r['utilities'] as $u) {
            $totals[$u] = ['total' => self::cents($t['consumption'][$u]), 'unit' => self::unit($u), 'apartments_missing_data' => (int) $t['incomplete'][$u]];
        }
        $data = [
            'period' => $period['period_code'], 'scope' => $this->scopeLabel((int) $f['building_id'] ?: null, (int) $f['zone_id'] ?: null),
            'apartment_count' => count($r['rows']), 'previous_period_compared' => $ov['prev']['period']['period_code'] ?? null,
            'previous_period_missing' => $ov['missing_prev'] ?? null,
            'totals' => $totals, 'sorted_by' => $sortKey . ' desc', 'rows_returned' => min($limit, count($rows)), 'rows' => array_slice($rows, 0, $limit),
        ];
        if ($r['show']['cost'] && $t['official'] > 0) {
            $data['cost_totals_vnd'] = ['electricity_incl_vat' => self::cents($t['electricity_cost']), 'water' => self::cents($t['water_cost']), 'fixed_fee' => self::cents($t['fixed_fee']), 'total_arising' => self::cents($t['total_arising']), 'official_bills' => (int) $t['official'], 'excluded_bills' => (int) $t['excluded']];
        }

        return ['ok' => true, 'data' => $data, 'source' => ['label' => 'Báo cáo tiện ích ' . $period['period_code'], 'url' => url_with('/reports/utility', $f + ($apt !== '' ? ['apartment' => $apt] : []))]];
    }

    private function toolGetConsumptionTrend(array $args): array
    {
        $report = $this->report($args);
        if (isset($report['error'])) {
            return $report['error'];
        }
        ['r' => $r, 'f' => $f, 'period' => $period] = $report;
        $n = max(2, min(12, (int) ($args['periods'] ?? 6)));
        $apt = strtoupper(trim((string) ($args['apartment'] ?? '')));
        $service = new UtilityReportService();
        $ids = array_map(static fn ($p) => (int) $p['id'], $this->scope()['periods']);
        $at = array_search((int) $period['id'], $ids, true);
        $slice = $at === false ? [(int) $period['id']] : array_slice($ids, $at, $n);
        $points = [];
        foreach (array_reverse($slice) as $pid) {
            $ff = $f;
            $ff['period_id'] = (string) $pid;
            if ($apt !== '') {
                $ff['apartment'] = $apt;
            }
            $rp = $service->build($ff, ['cost' => false, 'names' => false]);
            if ($rp['period'] === null) {
                continue;
            }
            $pt = ['period' => $rp['period']['period_code']];
            foreach ($rp['utilities'] as $u) {
                if ($apt !== '') {
                    $match = array_values(array_filter($rp['rows'], static fn ($row) => strtoupper((string) $row['apartment']['code']) === $apt));
                    $val = $match[0]['consumption'][$u]['value'] ?? null;
                    $pt[$u . '_' . self::unitKey($u)] = $val === null ? null : self::cents($val);
                } else {
                    $complete = ($rp['totals']['incomplete'][$u] ?? 1) === 0;
                    $pt[$u . '_' . self::unitKey($u)] = $rp['totals'] !== null ? self::cents($rp['totals']['consumption'][$u]) : null;
                    if (!$complete) {
                        $pt[$u . '_note'] = (int) $rp['totals']['incomplete'][$u] . ' căn thiếu dữ liệu';
                    }
                }
            }
            $points[] = $pt;
        }

        return ['ok' => true, 'data' => ['scope' => $apt !== '' ? $apt : $this->scopeLabel((int) $f['building_id'] ?: null, (int) $f['zone_id'] ?: null), 'points' => $points, 'note' => 'Chỉ gồm các kỳ đang có trong hệ thống; tháng không có kỳ thì không xuất hiện.'], 'source' => ['label' => 'Báo cáo tiện ích', 'url' => url_with('/reports/utility', $f + ($apt !== '' ? ['apartment' => $apt] : []))]];
    }

    private function toolCompareConsumption(array $args): array
    {
        $period = $this->resolvePeriod($args['period'] ?? null);
        if ($period === null) {
            return $this->noPeriod($args['period'] ?? null);
        }
        $scopeType = in_array($args['scope_type'] ?? '', ['apartment', 'zone', 'building', 'meter'], true) ? $args['scope_type'] : 'apartment';
        $utility = self::utility($args['utility'] ?? '') ?: 'dien';
        $table = (new ConsumptionComparisonService())->table((int) $period['id'], $scopeType, $utility);
        if ($table === null) {
            return ['ok' => false, 'error' => 'Không có dữ liệu so sánh cho kỳ này.'];
        }
        $filter = mb_strtoupper(trim((string) ($args['scope_contains'] ?? '')));
        $prevCode = $table['previous']['period_code'] ?? null;
        $adjacent = self::adjacent((string) $period['period_code'], $prevCode);
        $rows = [];
        foreach ($table['rows'] as $row) {
            if (!$adjacent) {
                $row['previous_percentage_change'] = null;
            }
            if ($filter !== '' && !str_contains(mb_strtoupper((string) $row['scope_label']), $filter)) {
                continue;
            }
            $item = ['scope' => $row['scope_label'], 'current' => self::num($row['current_value']), 'previous' => self::num($row['previous_value']), 'change_vs_previous_pct' => self::num($row['previous_percentage_change']), 'baseline' => self::num($row['baseline_value']), 'difference_vs_baseline' => self::num($row['difference']), 'change_vs_baseline_pct' => self::num($row['percentage_change']), 'trend_vs_baseline' => $row['trend'] ?? null, 'data_status' => $row['data_status']];
            if ($this->can('billing.view')) {
                $item['current_cost_vnd'] = self::num($row['current_cost']);
                $item['previous_cost_vnd'] = self::num($row['previous_cost']);
            }
            $rows[] = $item;
        }
        $order = (string) ($args['order'] ?? 'largest_increase');
        usort($rows, static function ($a, $b) use ($order) {
            $ka = $a['change_vs_previous_pct'] ?? null;
            $kb = $b['change_vs_previous_pct'] ?? null;
            if ($ka === null && $kb === null) return 0;
            if ($ka === null) return 1;
            if ($kb === null) return -1;
            return match ($order) { 'largest_decrease' => $ka <=> $kb, 'largest_abs_change' => abs($kb) <=> abs($ka), default => $kb <=> $ka };
        });
        $limit = self::limit($args['limit'] ?? 15);
        $compared = array_filter($rows, static fn ($x) => $x['change_vs_previous_pct'] !== null);

        return ['ok' => true, 'data' => [
            'period' => $period['period_code'], 'previous_period' => $prevCode, 'previous_note' => $adjacent || $prevCode === null ? null : 'Kỳ trước (' . $prevCode . ') không liền kề nên không tính % so kỳ trước; vẫn so được với baseline.', 'utility' => $utility, 'unit' => self::unit($utility), 'scope_type' => $scopeType,
            'counts' => ['rows' => count($rows), 'compared' => count($compared), 'increased' => count(array_filter($compared, static fn ($x) => $x['change_vs_previous_pct'] > 0)), 'decreased' => count(array_filter($compared, static fn ($x) => $x['change_vs_previous_pct'] < 0)), 'above_baseline' => count(array_filter($rows, static fn ($x) => ($x['difference_vs_baseline'] ?? 0) > 0))],
            'ordered_by' => $order, 'rows' => array_slice($rows, 0, $limit),
        ], 'source' => ['label' => 'So sánh tiêu thụ ' . $period['period_code'], 'url' => url_with('/comparisons', ['period_id' => $period['id'], 'scope_type' => $scopeType, 'utility_type' => $utility])]];
    }

    private function toolListBaselines(array $args): array
    {
        $filters = ['scope_type' => in_array($args['scope_type'] ?? '', ['apartment', 'zone', 'building', 'meter'], true) ? $args['scope_type'] : '', 'utility_type' => self::utility($args['utility'] ?? ''), 'method' => ''];
        $rows = (new BaselineService())->list($filters);
        $life = (string) ($args['lifecycle'] ?? 'dang_ap_dung');
        $contains = mb_strtoupper(trim((string) ($args['scope_contains'] ?? '')));
        $out = [];
        foreach ($rows as $b) {
            if ($life !== 'all' && $b['lifecycle'] !== $life) continue;
            if ($contains !== '' && !str_contains(mb_strtoupper((string) $b['scope_label']), $contains)) continue;
            $out[] = ['id' => (int) $b['id'], 'scope_type' => $b['scope_type'], 'scope' => $b['scope_label'], 'utility' => $b['utility_type'], 'unit' => self::unit((string) $b['utility_type']), 'method' => $b['method'], 'n_periods' => $b['n_periods'] === null ? null : (int) $b['n_periods'], 'value' => $b['value_cents'] === null ? null : self::cents((int) $b['value_cents']), 'effective_date' => $b['effective_date'], 'lifecycle' => $b['lifecycle']];
        }
        $limit = self::limit($args['limit'] ?? 20);

        return ['ok' => true, 'data' => ['total' => count($out), 'by_utility' => array_count_values(array_map(static fn ($x) => (string) $x['utility'], $out)), 'rows' => array_slice($out, 0, $limit)], 'source' => ['label' => 'Mức chuẩn tiêu thụ', 'url' => url_with('/baselines', $filters)]];
    }

    private function toolGetTargetTracking(array $args): array
    {
        $period = $this->resolvePeriod($args['period'] ?? null);
        if ($period === null) {
            return $this->noPeriod($args['period'] ?? null);
        }
        $filters = ['period_id' => (string) $period['id'], 'utility_type' => self::utility($args['utility'] ?? ''), 'scope_type' => in_array($args['scope_type'] ?? '', ['apartment', 'zone', 'building', 'meter'], true) ? $args['scope_type'] : ''];
        $res = (new ConsumptionTargetService())->tracking($filters);
        $status = (string) ($args['status'] ?? 'all');
        $rows = [];
        foreach ($res['rows'] as $tg) {
            $k = $tg['tracking'];
            if ($status !== 'all' && $k['target_status'] !== $status) continue;
            $rows[] = ['scope' => $tg['scope_label'], 'utility' => $tg['utility_type'], 'unit' => self::unit((string) $tg['utility_type']), 'target' => self::num($k['target_value']), 'actual' => self::num($k['actual_value']), 'variance' => self::num($k['variance']), 'achievement_pct' => self::num($k['achievement_percentage']), 'status' => $k['target_status']];
        }
        $summary = array_map(static fn ($s) => ['scope_type' => $s['scope_type'], 'utility' => $s['utility_type'], 'met' => (int) $s['dat'], 'not_met' => (int) $s['khong_dat'], 'insufficient' => (int) $s['chua_du_du_lieu'], 'attainment_rate_pct' => self::num($s['attainment_rate'])], $res['summary']);

        return ['ok' => true, 'data' => ['period' => $period['period_code'], 'rule' => 'Mục tiêu dạng không vượt: thực tế ≤ mục tiêu là đạt.', 'summary' => $summary, 'rows_total' => count($rows), 'rows' => array_slice($rows, 0, self::limit($args['limit'] ?? 20))], 'source' => ['label' => 'Theo dõi mục tiêu ' . $period['period_code'], 'url' => url_with('/targets/tracking', $filters)]];
    }

    private function toolListAlerts(array $args): array
    {
        $period = isset($args['period']) && $args['period'] !== '' ? $this->resolvePeriod($args['period']) : null;
        if (isset($args['period']) && $args['period'] !== '' && $period === null) {
            return $this->noPeriod($args['period']);
        }
        $buildingId = $this->resolveBuilding((string) ($args['building'] ?? ''));
        $status = (string) ($args['status'] ?? 'open');
        $filters = ['period_id' => $period === null ? '' : (string) $period['id'], 'building_id' => $buildingId === null ? '' : (string) $buildingId, 'utility_type' => self::utility($args['utility'] ?? ''), 'zone_id' => '', 'q' => trim((string) ($args['apartment'] ?? '')), 'source' => '', 'priority' => in_array($args['priority'] ?? '', ['cao', 'trung_binh', 'thap'], true) ? $args['priority'] : '', 'status' => in_array($status, ['open', 'all'], true) ? $status : (array_key_exists($status, (array) config('alerts.status')) ? $status : 'open'), 'rule_id' => '', 'alert_type' => ''];
        $list = (new AlertService())->list($filters, $this->user);
        $rows = array_map(fn ($a) => [
            'id' => (int) $a['id'], 'period' => $a['period_code'] ?? null, 'apartment' => $a['apartment_code'] ?? null, 'building' => $a['building_code'] ?? null, 'meter' => $a['meter_code'] ?? null,
            'utility' => $a['utility_type'], 'source' => $a['source'], 'priority' => $a['priority'], 'status' => $a['status'],
            'actual' => self::num($a['actual_value']), 'compare_value' => self::num($a['compare_value']), 'percent_change' => self::num($a['percent_change']),
            'days_open' => isset($a['days_open']) ? (int) $a['days_open'] : null, 'rule' => $a['rule_name'] ?? null, 'description' => AgentRedactor::text($a['description'] ?? null, 200),
            'url' => base_url('/alerts/' . (int) $a['id']),
        ], $list);
        $by = ['priority' => array_count_values(array_column($rows, 'priority')), 'status' => array_count_values(array_column($rows, 'status')), 'utility' => array_count_values(array_map(static fn ($x) => (string) $x['utility'], $rows))];

        return ['ok' => true, 'data' => ['total' => count($rows), 'filter_status' => $filters['status'], 'by' => $by, 'rows' => array_slice($rows, 0, self::limit($args['limit'] ?? 15)), 'visibility' => ($this->user['role'] ?? '') === 'ky_thuat' ? 'Chỉ cảnh báo liên quan tới bạn (vai trò Kỹ thuật).' : null], 'source' => ['label' => 'Danh sách cảnh báo', 'url' => url_with('/alerts', array_filter(['period_id' => $filters['period_id'], 'building_id' => $filters['building_id'], 'status' => $filters['status']]))]];
    }

    private function toolGetAlertDetail(array $args): array
    {
        $id = (int) ($args['alert_id'] ?? 0);
        $service = new AlertService();
        if ($id <= 0 || !$service->canView($id, $this->user)) {
            return ['ok' => false, 'error' => 'Không tìm thấy cảnh báo hoặc bạn không có quyền xem cảnh báo này.'];
        }
        $d = $service->detail($id);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Không tìm thấy cảnh báo.'];
        }
        $a = $d['alert'];
        $me = (int) ($this->user['id'] ?? 0);
        $c = $d['comparison_now'] ?? null;
        $data = [
            'id' => $id, 'period' => $a['period_code'] ?? null, 'building' => $a['building_code'] ?? null, 'apartment' => $a['apartment_code'] ?? null, 'meter' => $a['meter_code'] ?? null,
            'utility' => $a['utility_type'], 'source' => $a['source'], 'priority' => $a['priority'], 'status' => $a['status'],
            'actual_at_creation' => self::num($a['actual_value'] ?? null), 'compare_value_at_creation' => self::num($a['compare_value'] ?? null), 'percent_change_at_creation' => self::num($a['percent_change'] ?? null),
            'rule' => $d['rule_snapshot']['name'] ?? ($a['rule_name'] ?? null), 'description_at_creation' => AgentRedactor::text($a['description'] ?? null, 400),
            'comparison_now' => $c === null ? null : ['current' => self::num($c['current_value']), 'previous_period' => $c['previous_period_code'] ?? null, 'previous' => self::num($c['previous_value']), 'change_vs_previous_pct' => self::num($c['previous_percentage_change'] ?? null), 'baseline' => self::num($c['baseline_value']), 'change_vs_baseline_pct' => self::num($c['percentage_change']), 'trend' => $c['trend'] ?? null],
            'conclusion' => $a['conclusion'] ?? null, 'close_reason' => AgentRedactor::text($a['close_reason'] ?? null, 200),
            'verification_cases' => array_map(static fn ($k) => ['case' => (int) $k['id'], 'request' => AgentRedactor::text($k['content'] ?? null, 200), 'assigned_to' => (int) ($k['assigned_to'] ?? 0) === $me ? 'bạn' : 'kỹ thuật viên', 'status' => $k['status'], 'due' => $k['due_at'] ?? null, 'result' => $k['result_conclusion'] ?? null, 'rechecked_value' => self::num($k['rechecked_value'] ?? null), 'note' => AgentRedactor::text($k['note'] ?? null, 200)], $d['cases'] ?? []),
            'status_history' => array_map(static fn ($h) => ['at' => $h['changed_at'], 'from' => $h['old_status'], 'to' => $h['new_status'], 'priority_to' => $h['new_priority'] ?? null, 'by' => $h['changed_by'] === null ? 'hệ thống' : 'người dùng', 'note' => AgentRedactor::text($h['note'] ?? null, 160)], array_slice($d['history'] ?? [], -12)),
        ];
        if ($this->can('recommendations.view')) {
            $data['recommendations'] = array_map(static fn ($r) => ['text' => AgentRedactor::text($r['recommendation_text'] ?? null, 300), 'rule' => $r['rule_name'] ?? null, 'followed' => $r['is_followed'], 'created_at' => $r['created_at'] ?? null, 'workflow_stage' => $r['why']['workflow']['category'] ?? null, 'suggested_next' => AgentRedactor::text($r['why']['workflow']['text'] ?? null, 300)], array_slice((new RecommendationService())->forAlert($id), 0, 5));
        }

        return ['ok' => true, 'data' => $data, 'source' => ['label' => 'Cảnh báo #' . $id, 'url' => base_url('/alerts/' . $id)]];
    }

    private function toolListWorkTasks(array $args): array
    {
        $service = new WorkCalendarService();
        $range = $service->monthRange(preg_match('/^\d{4}-\d{2}$/', (string) ($args['month'] ?? '')) ? (string) $args['month'] : '');
        $status = in_array($args['status'] ?? '', ['open', 'completed', 'cancelled', 'all'], true) ? $args['status'] : 'open';
        $type = in_array($args['task_type'] ?? '', ['inspection_case', 'recommendation_action'], true) ? $args['task_type'] : '';
        $feed = $service->feed(['task_type' => $type, 'status' => $status, 'assigned_to' => '', 'building_id' => '', 'start' => $range['start'], 'end' => $range['end']], $this->user);
        $me = (int) ($this->user['id'] ?? 0);
        $map = static fn ($i) => ['type' => $i['source_type'], 'title' => AgentRedactor::text($i['title'] ?? null, 160), 'status' => $i['status'], 'overdue' => (bool) $i['overdue'], 'due' => $i['due_at'], 'assigned_to_me' => (int) ($i['assigned_to'] ?? 0) === $me, 'building' => $i['building_code'] ?? null, 'apartment' => $i['apartment_code'] ?? null, 'alert_id' => $i['alert_id'] ?? null, 'url' => $i['task_url'] ?? null];
        $events = array_map($map, $feed['events'] ?? []);
        $unscheduled = array_map($map, $feed['unscheduled'] ?? []);
        $all = array_merge($events, $unscheduled);

        return ['ok' => true, 'data' => ['month' => $range['month'], 'status_filter' => $status, 'counts' => ['total' => count($all), 'overdue' => count(array_filter($all, static fn ($x) => $x['overdue'])), 'unscheduled' => count($unscheduled), 'completed' => count(array_filter($all, static fn ($x) => $x['status'] === 'completed'))], 'scheduled' => array_slice($events, 0, self::limit($args['limit'] ?? 20)), 'unscheduled' => array_slice($unscheduled, 0, 15)], 'source' => ['label' => 'Lịch công việc ' . $range['month'], 'url' => url_with('/work-calendar', ['month' => $range['month'], 'status' => $status])]];
    }

    // ------------------------------------------------------------------ hỗ trợ

    private function report(array $args): array
    {
        $period = $this->resolvePeriod($args['period'] ?? null);
        if ($period === null) {
            return ['error' => $this->noPeriod($args['period'] ?? null)];
        }
        $buildingId = $this->resolveBuilding((string) ($args['building'] ?? ''));
        $zoneId = $this->resolveZone($buildingId, (string) ($args['zone'] ?? ''));
        $f = ['period_id' => (string) $period['id'], 'building_id' => $buildingId === null ? '' : (string) $buildingId, 'zone_id' => $zoneId === null ? '' : (string) $zoneId, 'apartment' => '', 'utility_type' => self::utility($args['utility'] ?? '')];
        $r = (new UtilityReportService())->build($f, ['cost' => $this->can('billing.view'), 'names' => false]);
        if ($r['period'] === null) {
            return ['error' => ['ok' => false, 'error' => 'Không có kỳ phù hợp.']];
        }
        $f = array_merge($f, array_intersect_key($r['filters'], $f));

        return ['r' => $r, 'f' => $f, 'period' => $r['period']];
    }

    private function scope(): array
    {
        if ($this->scopeCache === null) {
            $opts = (new UtilityReportService())->options(null);
            $this->scopeCache = ['periods' => $opts['periods'], 'buildings' => $opts['buildings'], 'default_period' => (new DashboardService())->latestDefaultPeriod()];
        }

        return $this->scopeCache;
    }

    private function resolvePeriod(mixed $value): ?array
    {
        $v = trim((string) ($value ?? ''));
        $s = $this->scope();
        if ($v === '' || in_array(mb_strtolower($v), ['latest', 'current', 'mới nhất', 'hiện tại'], true)) {
            return $s['default_period'] ?? ($s['periods'][0] ?? null);
        }
        $code = null;
        if (preg_match('~^(\d{1,2})\s*[/\-.]\s*(\d{4})$~', $v, $m)) {
            $code = sprintf('%02d/%04d', (int) $m[1], (int) $m[2]);
        } elseif (preg_match('~^(\d{4})\s*[/\-.]\s*(\d{1,2})$~', $v, $m)) {
            $code = sprintf('%02d/%04d', (int) $m[2], (int) $m[1]);
        }
        if ($code !== null) {
            foreach ($s['periods'] as $p) {
                if ($p['period_code'] === $code) {
                    return $p;
                }
            }
        }

        return null;
    }

    private function noPeriod(mixed $value): array
    {
        return ['ok' => false, 'error' => 'Không có kỳ thu phí "' . AgentRedactor::text((string) $value, 20) . '" trong hệ thống. Dùng list_scope_options để xem các kỳ hiện có.'];
    }

    private function resolveBuilding(string $value): ?int
    {
        $v = mb_strtoupper(trim($value));
        if ($v === '' || in_array($v, ['ALL', 'TẤT CẢ'], true)) {
            return null;
        }
        foreach ($this->scope()['buildings'] as $b) {
            if (mb_strtoupper((string) $b['code']) === $v || mb_strtoupper((string) ($b['name'] ?? '')) === $v) {
                return (int) $b['id'];
            }
        }

        return null;
    }

    private function resolveZone(?int $buildingId, string $value): ?int
    {
        $v = mb_strtoupper(trim($value));
        if ($v === '' || $buildingId === null) {
            return null;
        }
        foreach ((new UtilityReportService())->options($buildingId)['zones'] as $z) {
            if (mb_strtoupper((string) $z['name']) === $v || str_contains(mb_strtoupper((string) $z['name']), $v)) {
                return (int) $z['id'];
            }
        }

        return null;
    }

    private function scopeLabel(?int $buildingId, ?int $zoneId): string
    {
        $code = null;
        foreach ($this->scope()['buildings'] as $b) {
            if ((int) $b['id'] === $buildingId) {
                $code = $b['code'];
            }
        }
        $label = $code === null ? 'Tất cả tòa nhà' : 'Tòa ' . $code;
        if ($zoneId !== null && $buildingId !== null) {
            foreach ((new UtilityReportService())->options($buildingId)['zones'] as $z) {
                if ((int) $z['id'] === $zoneId) {
                    $label .= ' / ' . $z['name'];
                }
            }
        }

        return $label;
    }

    /** Đổi URL tuyệt đối (APP_URL) thành đường dẫn nội bộ để link luôn đúng host trình duyệt đang dùng. */
    private static function relativeUrls(array $result): array
    {
        array_walk_recursive($result, static function (&$v, $k): void {
            if (($k === 'url') && is_string($v) && preg_match('~^https?://~i', $v)) {
                $p = parse_url($v);
                $v = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
            }
        });

        return $result;
    }

    private function can(string $perm): bool
    {
        return in_array($this->user['role'] ?? '', (array) config('permissions.' . $perm, []), true);
    }

    private static function utility(mixed $v): string
    {
        $v = mb_strtolower(trim((string) $v));

        return match (true) {
            in_array($v, ['dien', 'điện', 'electricity', 'electric'], true) => 'dien',
            in_array($v, ['nuoc', 'nước', 'water'], true) => 'nuoc',
            default => '',
        };
    }

    private static function unit(string $u): string
    {
        return (string) (config('pricing.utility_unit')[$u] ?? ($u === 'nuoc' ? 'm³' : 'kWh'));
    }

    private static function unitKey(string $u): string
    {
        return $u === 'nuoc' ? 'm3' : 'kwh';
    }

    private static function cents(int|string|null $v): ?float
    {
        return $v === null ? null : round(((int) $v) / 100, 2);
    }

    private static function num(mixed $v): ?float
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }

        return round((float) $v, 2);
    }

    private static function limit(mixed $v): int
    {
        return max(1, min(self::ROW_LIMIT, (int) $v ?: 15));
    }

    /** Kỳ trước có phải đúng tháng liền trước không (MM/YYYY). */
    private static function adjacent(string $current, ?string $previous): bool
    {
        if ($previous === null || $previous === '' || !preg_match('~^(\d{2})/(\d{4})$~', $current, $a) || !preg_match('~^(\d{2})/(\d{4})$~', $previous, $b)) {
            return false;
        }

        return ((int) $a[2] * 12 + (int) $a[1]) - ((int) $b[2] * 12 + (int) $b[1]) === 1;
    }

    private static function periodStatus(string $s): string
    {
        return ['mo' => 'đang mở', 'da_khoa' => 'đã khóa', 'mo_lai' => 'mở lại'][$s] ?? $s;
    }

    /** Khai báo công cụ (OpenAPI subset của Gemini). */
    private static function specs(): array
    {
        $str = static fn (string $d, ?array $enum = null) => ['type' => 'STRING', 'description' => $d] + ($enum ? ['enum' => $enum] : []);
        $int = static fn (string $d) => ['type' => 'INTEGER', 'description' => $d];
        $period = $str('Kỳ thu phí dạng MM/YYYY, ví dụ 12/2026; bỏ trống = kỳ mặc định gần nhất.');
        $building = $str('Mã tòa nhà, ví dụ ALPHA; bỏ trống = tòa mặc định/tất cả.');
        $utility = $str('Tiện ích: dien | nuoc; bỏ trống = cả hai.', ['dien', 'nuoc']);
        $obj = static fn (array $props, array $req = []) => ['type' => 'OBJECT', 'properties' => $props] + ($req ? ['required' => $req] : []);

        return [
            'list_scope_options' => ['perm' => ['dashboard.view'], 'label' => 'Xem danh sách kỳ, tòa nhà, khu', 'decl' => [
                'description' => 'Liệt kê các kỳ thu phí hiện có (mới nhất trước), kỳ mặc định, các tòa nhà và khu của một tòa. Dùng khi chưa rõ kỳ/tòa người dùng nói tới.',
                'parameters' => $obj(['building' => $building])]],
            'get_overview' => ['perm' => ['dashboard.view'], 'label' => 'Đọc tổng quan kỳ', 'decl' => [
                'description' => 'Tổng quan một kỳ cho phạm vi tòa/khu: tổng tiêu thụ điện/nước, so với kỳ trước và baseline, số cảnh báo mở/ưu tiên cao/cần kiểm tra lại, mục tiêu đạt/không đạt, khuyến nghị, chi phí (nếu được phép xem), đề xuất chờ quyết định, hành động quá hạn.',
                'parameters' => $obj(['period' => $period, 'building' => $building, 'zone' => $str('Tên khu (tùy chọn).'), 'utility' => $utility])]],
            'get_apartment_consumption' => ['perm' => ['reports.view'], 'label' => 'Đọc tiêu thụ từng căn', 'decl' => [
                'description' => 'Tiêu thụ điện/nước của từng căn trong một kỳ (đã sắp giảm dần), biến động % so với kỳ liền trước, căn có cảnh báo đang mở, tổng phạm vi, chi phí từng căn và tổng chi phí nếu người dùng có quyền xem chi phí. Có thể lọc đúng một căn.',
                'parameters' => $obj(['period' => $period, 'building' => $building, 'zone' => $str('Tên khu (tùy chọn).'), 'utility' => $utility, 'apartment' => $str('Mã căn, ví dụ AL-104 (tùy chọn).'), 'sort_by' => $str('Sắp theo tiện ích.', ['dien', 'nuoc']), 'limit' => $int('Số dòng tối đa (1-40, mặc định 15).')])]],
            'get_consumption_trend' => ['perm' => ['reports.view'], 'label' => 'Đọc xu hướng nhiều kỳ', 'decl' => [
                'description' => 'Chuỗi tiêu thụ theo kỳ (tối đa 12 kỳ, kết thúc ở kỳ chỉ định) cho cả phạm vi tòa/khu hoặc cho một căn.',
                'parameters' => $obj(['period' => $period, 'building' => $building, 'zone' => $str('Tên khu (tùy chọn).'), 'utility' => $utility, 'apartment' => $str('Mã căn (tùy chọn).'), 'periods' => $int('Số kỳ (2-12, mặc định 6).')])]],
            'compare_consumption' => ['perm' => ['comparisons.view'], 'label' => 'So sánh tiêu thụ', 'decl' => [
                'description' => 'Bảng so sánh tiêu thụ một kỳ theo phạm vi (căn/khu/tòa/công tơ) với kỳ trước và baseline hiệu lực, kèm đếm số tăng/giảm/vượt baseline; có thể sắp theo mức tăng/giảm.',
                'parameters' => $obj(['period' => $period, 'scope_type' => $str('Cấp phạm vi.', ['apartment', 'zone', 'building', 'meter']), 'utility' => $str('dien | nuoc (bắt buộc chọn một).', ['dien', 'nuoc']), 'scope_contains' => $str('Lọc theo chuỗi trong tên phạm vi, ví dụ AL-10 (tùy chọn).'), 'order' => $str('Thứ tự.', ['largest_increase', 'largest_decrease', 'largest_abs_change']), 'limit' => $int('Số dòng tối đa.')], ['utility'])]],
            'list_baselines' => ['perm' => ['baselines.view'], 'label' => 'Đọc mức chuẩn (baseline)', 'decl' => [
                'description' => 'Danh sách mức chuẩn tiêu thụ (baseline): phạm vi, tiện ích, phương pháp, giá trị, ngày hiệu lực, vòng đời.',
                'parameters' => $obj(['scope_type' => $str('Cấp phạm vi.', ['apartment', 'zone', 'building', 'meter']), 'utility' => $utility, 'lifecycle' => $str('Vòng đời; mặc định dang_ap_dung.', ['dang_ap_dung', 'sap_ap_dung', 'da_thay_the', 'het_hieu_luc', 'all']), 'scope_contains' => $str('Lọc theo chuỗi trong tên phạm vi.'), 'limit' => $int('Số dòng tối đa.')])]],
            'get_target_tracking' => ['perm' => ['targets.view'], 'label' => 'Đọc mục tiêu tiêu thụ', 'decl' => [
                'description' => 'Theo dõi mục tiêu tiêu thụ của một kỳ: tỷ lệ đạt theo nhóm, từng mục tiêu (mục tiêu, thực tế, chênh lệch, % đạt, trạng thái dat/khong_dat/chua_du_du_lieu).',
                'parameters' => $obj(['period' => $period, 'utility' => $utility, 'scope_type' => $str('Cấp phạm vi.', ['apartment', 'zone', 'building', 'meter']), 'status' => $str('Lọc trạng thái.', ['all', 'dat', 'khong_dat', 'chua_du_du_lieu']), 'limit' => $int('Số dòng tối đa.')])]],
            'list_alerts' => ['perm' => ['alerts.view'], 'label' => 'Đọc danh sách cảnh báo', 'decl' => [
                'description' => 'Danh sách cảnh báo (mặc định đang mở) theo kỳ/tòa/tiện ích/ưu tiên/căn, kèm thống kê theo ưu tiên, trạng thái, tiện ích. Vai trò Kỹ thuật chỉ thấy cảnh báo liên quan.',
                'parameters' => $obj(['period' => $str('Kỳ MM/YYYY (tùy chọn; bỏ trống = mọi kỳ).'), 'building' => $building, 'utility' => $utility, 'priority' => $str('Ưu tiên.', ['cao', 'trung_binh', 'thap']), 'status' => $str('open = chưa đóng; all = tất cả; hoặc mã trạng thái cụ thể.'), 'apartment' => $str('Mã căn / công tơ (tùy chọn).'), 'limit' => $int('Số dòng tối đa.')])]],
            'get_alert_detail' => ['perm' => ['alerts.view'], 'label' => 'Đọc chi tiết cảnh báo', 'decl' => [
                'description' => 'Chi tiết một cảnh báo: số liệu lúc sinh, so sánh hiện tại (kỳ trước, baseline, xu hướng), lịch sử trạng thái, các lần kiểm tra/xác minh và kết luận, khuyến nghị (nếu được phép).',
                'parameters' => $obj(['alert_id' => $int('Mã cảnh báo.')], ['alert_id'])]],
            'list_work_tasks' => ['perm' => ['work_calendar.view'], 'label' => 'Đọc lịch công việc', 'decl' => [
                'description' => 'Công việc kiểm tra / hành động khuyến nghị trong một tháng: hạn, trạng thái, quá hạn, chưa có hạn, có giao cho người hỏi không.',
                'parameters' => $obj(['month' => $str('Tháng YYYY-MM; bỏ trống = tháng hiện tại.'), 'status' => $str('Trạng thái.', ['open', 'completed', 'cancelled', 'all']), 'task_type' => $str('Loại.', ['inspection_case', 'recommendation_action']), 'limit' => $int('Số dòng tối đa.')])]],
            'present_visual' => ['perm' => [], 'label' => 'Trình bày trực quan', 'decl' => [
                'description' => 'Hiển thị một khối trực quan trong khung chat. Chỉ dùng số đã lấy từ các công cụ khác ở lượt này (máy chủ sẽ từ chối số không có trong dữ liệu). type: kpi (2-4 chỉ số), table (danh sách ≥3 dòng), bar_chart (xếp hạng/so sánh), line_chart (xu hướng theo kỳ).',
                'parameters' => $obj([
                    'type' => $str('Kiểu hiển thị.', ['kpi', 'table', 'bar_chart', 'line_chart']),
                    'title' => $str('Tiêu đề ngắn.'),
                    'items' => ['type' => 'ARRAY', 'description' => 'Cho kpi: các chỉ số.', 'items' => $obj(['label' => $str('Nhãn'), 'value' => ['type' => 'NUMBER', 'description' => 'Giá trị số'], 'unit' => $str('Đơn vị'), 'note' => $str('Ghi chú ngắn, ví dụ so với kỳ trước')], ['label', 'value'])],
                    'columns' => ['type' => 'ARRAY', 'description' => 'Cho table: tên cột.', 'items' => ['type' => 'STRING']],
                    'rows' => ['type' => 'ARRAY', 'description' => 'Cho table: các dòng, mỗi dòng là mảng ô dạng chuỗi.', 'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]],
                    'series' => ['type' => 'ARRAY', 'description' => 'Cho bar_chart/line_chart: các chuỗi dữ liệu.', 'items' => $obj(['name' => $str('Tên chuỗi'), 'unit' => $str('Đơn vị'), 'points' => ['type' => 'ARRAY', 'items' => $obj(['label' => $str('Nhãn trục X'), 'value' => ['type' => 'NUMBER', 'description' => 'Giá trị']], ['label', 'value'])]], ['name', 'points'])],
                    'source_url' => $str('Đường dẫn nguồn (source_url của công cụ đã dùng).'),
                ], ['type', 'title'])]],
        ];
    }
}
