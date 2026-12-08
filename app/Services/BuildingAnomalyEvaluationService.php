<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\BaseService;
use App\Core\ValidationException;
use App\Repositories\AlertRepository;
use App\Repositories\AlertRuleRepository;
use App\Repositories\BillingPeriodRepository;

/** Separate building-scope baseline evaluation; meter-level rule evaluation remains unchanged. */
final class BuildingAnomalyEvaluationService extends BaseService
{
    private AlertRepository $alerts;
    private AlertRuleRepository $rules;
    private BillingPeriodRepository $periods;

    public function __construct()
    {
        $this->alerts = new AlertRepository();
        $this->rules = new AlertRuleRepository();
        $this->periods = new BillingPeriodRepository();
    }

    /** Read-only calculation using each period's dynamic eligibility or frozen membership snapshot. */
    public function dryRun(int $periodId, ?int $ruleId = null): array
    {
        return $this->evaluate($periodId, $ruleId, true);
    }

    /** Generate alerts only when storage migration is installed and the caller is authorized. */
    public function generate(int $periodId, ?int $ruleId = null): array
    {
        if (!can('alerts.evaluate')) {
            throw ValidationException::withMessage('Bạn không có quyền đánh giá và tạo cảnh báo.');
        }
        if (!$this->alerts->buildingScopeStorageReady()) {
            throw ValidationException::withMessage(
                'Chưa thể lưu cảnh báo cấp tòa: cần áp dụng migration database/migrations/20261027_building_alert_scope.sql theo quy trình được duyệt.'
            );
        }
        return $this->transaction($this->alerts, function () use ($periodId, $ruleId): array {
            $period = $this->periods->findForUpdate($periodId);
            if ($period === null) {
                throw ValidationException::withMessage('Kỳ không tồn tại.');
            }
            if (!in_array($period['status'] ?? '', ['mo', 'mo_lai'], true)) {
                throw ValidationException::withMessage('Chỉ kỳ Mở hoặc Mở lại mới cho phép tạo cảnh báo; kỳ khóa và trạng thái không xác định được giữ nguyên.');
            }

            return $this->evaluate($periodId, $ruleId, false);
        });
    }

    private function evaluate(int $periodId, ?int $ruleId, bool $dryRun): array
    {
        $period = $this->periods->find($periodId);
        if ($period === null) {
            throw ValidationException::withMessage('Kỳ không tồn tại.');
        }
        $rules = $ruleId === null ? $this->rules->activeRules() : $this->rules->activeRules($ruleId);
        if ($ruleId !== null && $rules === [] && $dryRun) {
            $rule = $this->rules->find($ruleId);
            $rules = $rule === null ? [] : [$rule];
        }
        if ($ruleId !== null && $rules === []) {
            throw ValidationException::withMessage('Quy tắc không tồn tại hoặc đang Tắt.');
        }

        $summary = [
            'period_id' => $periodId,
            'evaluated' => 0,
            'results' => [],
            'would_create' => [],
            'created' => [],
            'duplicates' => 0,
            'skipped' => [],
            'generation_available' => $this->alerts->buildingScopeStorageReady(),
        ];
        $comparison = new ConsumptionComparisonService();
        $consumption = new ScopeConsumptionService();
        $meterEvaluation = new AlertEvaluationService();
        foreach ($rules as $rule) {
            $unsupported = self::unsupportedRuleReason($rule);
            if ($unsupported !== null) {
                $summary['skipped'][$unsupported] = ($summary['skipped'][$unsupported] ?? 0) + 1;
                continue;
            }
            foreach ($this->alerts->buildingsWithEligibleMeters($rule['utility_type'], $periodId) as $building) {
                $buildingId = (int) $building['building_id'];
                $dto = $comparison->compare('building', $buildingId, $rule['utility_type'], $periodId);
                if ($dto === null) {
                    $summary['skipped']['Không thể tạo dữ liệu so sánh cấp tòa'] =
                        ($summary['skipped']['Không thể tạo dữ liệu so sánh cấp tòa'] ?? 0) + 1;
                    continue;
                }
                $summary['evaluated']++;
                $result = $meterEvaluation->evaluateConsumption($rule, $dto);
                $row = [
                    'rule_id' => (int) $rule['id'],
                    'rule_name' => $rule['name'],
                    'building_id' => $buildingId,
                    'building_code' => $building['building_code'],
                    'scope_type' => 'building',
                    'utility_type' => $rule['utility_type'],
                    'data_status' => $dto['data_status'],
                    'baseline_id' => $dto['baseline_id'],
                    'baseline_effective_date' => $dto['baseline_effective_date'],
                    'actual' => $dto['current_value'],
                    'baseline' => $dto['baseline_value'],
                    'deviation' => $dto['percentage_change'],
                    'operator' => $rule['operator'],
                    'threshold' => $rule['threshold_value'],
                    'result' => $result['result'],
                    'reason' => $result['reason'],
                    'alert_id' => null,
                ];
                if ($result['result'] !== 'match') {
                    $reason = $result['reason'];
                    $summary['skipped'][$reason] = ($summary['skipped'][$reason] ?? 0) + 1;
                    $summary['results'][] = $row;
                    continue;
                }
                $candidate = [
                    'result' => 'match',
                    'rule_id' => (int) $rule['id'],
                    'rule_name' => $rule['name'],
                    'building_id' => $buildingId,
                    'building_code' => $building['building_code'],
                    'scope_type' => 'building',
                    'apartment_id' => null,
                    'meter_id' => null,
                    'utility_type' => $rule['utility_type'],
                    'actual' => $result['actual'],
                    'compare' => $result['compare'],
                    'percent' => $result['percent'],
                    'dto' => $dto,
                    'evidence' => [
                        'period' => [
                            'id' => $periodId,
                            'code' => $period['period_code'],
                            'status' => $period['status'],
                            'membership' => $this->periods->lockedEligibilityEvidence($periodId),
                        ],
                        'measurement' => $consumption->measure('building', $buildingId, $rule['utility_type'], $period),
                        'eligible_meter_readings' => $this->alerts->buildingReadingsEvidence($periodId, $buildingId, $rule['utility_type']),
                        'comparison' => $dto,
                        'threshold' => array_intersect_key($rule, array_flip([
                            'id', 'name', 'measure_type', 'utility_type', 'compare_base',
                            'operator', 'threshold_value', 'scope_type', 'scope_value', 'priority_level',
                        ])),
                    ],
                ];

                $existingAlertId = $this->alerts->buildingAlertId((int) $rule['id'], $buildingId, $periodId);
                if ($existingAlertId !== null) {
                    $summary['duplicates']++;
                    $row['result'] = 'duplicate';
                    $row['reason'] = 'Cảnh báo đã tồn tại cho quy tắc, tòa nhà và kỳ này.';
                    $row['alert_id'] = $existingAlertId;
                    $summary['results'][] = $row;
                    continue;
                }
                if ($dryRun) {
                    $summary['would_create'][] = $candidate;
                    $row['result'] = 'anomaly';
                    $summary['results'][] = $row;
                    continue;
                }
                $alertId = $this->create($rule, $period, $candidate);
                if ($alertId === null) {
                    $summary['duplicates']++;
                    $row['result'] = 'duplicate';
                    $row['reason'] = 'Cảnh báo đã được tạo đồng thời cho quy tắc, tòa nhà và kỳ này.';
                } else {
                    $summary['created'][] = $alertId;
                    $row['result'] = 'created';
                    $row['alert_id'] = $alertId;
                    $row['reason'] = 'Đã sinh cảnh báo cấp tòa.';
                }
                $summary['results'][] = $row;
            }
        }

        if (!$dryRun) {
            $this->audit('EVALUATE_BUILDING_ALERT_RULES', 'billing_period', $periodId, null, [
                'rules' => count($rules),
                'evaluated' => $summary['evaluated'],
                'created' => count($summary['created']),
                'duplicates' => $summary['duplicates'],
                'skipped' => $summary['skipped'],
            ]);
        }

        return $summary;
    }

    private static function unsupportedRuleReason(array $rule): ?string
    {
        if ($rule['measure_type'] !== 'tieu_thu') {
            return 'Bỏ qua quy tắc chi phí: quy trình cấp tòa chỉ đánh giá tiêu thụ.';
        }
        if ($rule['compare_base'] !== 'baseline') {
            return 'Bỏ qua quy tắc không so sánh baseline: đánh giá cấp tòa yêu cầu baseline cùng phạm vi.';
        }
        if ($rule['scope_type'] !== 'toan_toa') {
            return 'Bỏ qua quy tắc không áp dụng toàn tòa: không chuyển phạm vi zone/usage thành tổng tòa.';
        }

        return null;
    }

    private function create(array $rule, array $period, array $candidate): ?int
    {
        return $this->transaction($this->alerts, function () use ($rule, $period, $candidate): ?int {
            if ($this->alerts->existsBuildingFor((int) $rule['id'], (int) $candidate['building_id'], (int) $period['id'])) {
                return null;
            }
            $percent = $candidate['percent'] !== null
                && bccomp(ltrim((string) $candidate['percent'], '-'), '999999.99', 2) <= 0
                    ? $candidate['percent']
                    : null;
            $row = [
                'alert_type' => 'threshold',
                'alert_rule_id' => (int) $rule['id'],
                'meter_id' => null,
                'building_id' => (int) $candidate['building_id'],
                'apartment_id' => null,
                'billing_period_id' => (int) $period['id'],
                'utility_type' => $rule['utility_type'],
                'source' => 'rule',
                'actual_value' => $candidate['actual'],
                'compare_value' => $candidate['compare'],
                'percent_change' => $percent,
                'priority' => $rule['priority_level'],
                'status' => 'moi',
                'description' => mb_substr(
                    'Tiêu thụ ' . (config('alerts.utility_word')[$rule['utility_type']] ?? $rule['utility_type'])
                    . ' kỳ ' . $period['period_code'] . ' của tòa ' . $candidate['building_code']
                    . ' thay đổi ' . pct_text((string) $candidate['percent'])
                    . ' so với baseline (' . format_decimal($candidate['compare']) . ' → ' . format_decimal($candidate['actual'])
                    . ' ' . (config('pricing.utility_unit')[$rule['utility_type']] ?? '') . '). Thỏa quy tắc #'
                    . $rule['id'] . ' «' . $rule['name'] . '»; cần BQL xem xét, chưa phải kết luận sự cố.',
                    0,
                    500
                ),
                'snapshot_json' => json_encode($candidate['evidence'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_by' => null,
            ];
            $id = $this->alerts->insertBuildingAlert($row);
            if ($id === null) {
                return null;
            }
            $this->alerts->insertHistory($id, null, 'moi', null, $rule['priority_level'], 'Sinh cảnh báo cấp tòa theo quy tắc #' . $rule['id'], null);
            $this->audit('CREATE_BUILDING_ALERT_AUTO', 'alert', $id, null, $row + [
                'rule_snapshot' => array_intersect_key($rule, array_flip([
                    'id', 'name', 'measure_type', 'utility_type', 'compare_base', 'operator',
                    'threshold_value', 'scope_type', 'scope_value', 'priority_level', 'updated_at',
                ])),
                'building_id' => (int) $candidate['building_id'],
                'comparison' => $candidate['dto'],
            ]);

            return $id;
        });
    }
}
