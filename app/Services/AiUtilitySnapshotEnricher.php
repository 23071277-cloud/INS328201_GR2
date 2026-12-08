<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Decimal;
use Throwable;

final class AiUtilitySnapshotEnricher
{
    public function enrich(array $snapshot, array $current, UtilityReportService $reports, array $visibility): array
    {
        $reportUrl = url_with('/reports/utility', $current['filters']);
        $sources = [];
        foreach ($snapshot['sources'] as $source) {
            $sources[$source['source_id']] = $source;
        }

        foreach ($snapshot['metrics'] as $utility => $metric) {
            $id = $metric['source_id'];
            $sources[$id] = array_merge($sources[$id] ?? [], [
                'source_id' => $id,
                'type' => 'metric',
                'url' => $reportUrl,
                'label' => $utility === 'dien' ? 'Tổng tiêu thụ điện' : 'Tổng tiêu thụ nước',
                'display_value' => $metric['formatted'] === null ? null : $metric['formatted'].' '.$metric['unit'],
            ]);
        }

        $costLabels = [
            'electricity_cost' => 'Chi phí điện',
            'water_cost' => 'Chi phí nước',
            'fixed_fee' => 'Phí cố định',
            'total_arising' => 'Tổng phát sinh',
        ];
        foreach ($costLabels as $key => $label) {
            $id = 'metric.cost.'.$key;
            if (!isset($sources[$id])) {
                continue;
            }
            $value = $snapshot['costs'][$key.'_cents'] ?? null;
            $sources[$id]['label'] = $label;
            $sources[$id]['display_value'] = $value === null ? null : money_vnd(Decimal::fromCents((int)$value));
        }

        $snapshot['analysis_context'] = [
            'previous_period' => [],
            'contributors_by_change' => [],
            'baselines' => [],
            'targets' => [],
            'comparison_eligibility' => [],
        ];
        $priorId = (int)($snapshot['trend'][1]['period_id'] ?? 0);
        if ($priorId > 0) {
            $priorFilters = $current['filters'];
            $priorFilters['period_id'] = (string)$priorId;
            $prior = $reports->build($priorFilters, $visibility);
            foreach ($current['utilities'] as $utility) {
                $currentValidIds = [];
                foreach ($current['rows'] as $row) {
                    if (($row['consumption'][$utility]['value'] ?? null) !== null) {
                        $currentValidIds[] = (int)$row['apartment']['id'];
                    }
                }
                $priorValidIds = [];
                foreach ($prior['rows'] as $row) {
                    if (($row['consumption'][$utility]['value'] ?? null) !== null) {
                        $priorValidIds[] = (int)$row['apartment']['id'];
                    }
                }
                sort($currentValidIds);
                sort($priorValidIds);
                $commonIds = array_values(array_intersect($currentValidIds, $priorValidIds));
                $sameCohort = $currentValidIds !== [] && $currentValidIds === $priorValidIds;
                $snapshot['analysis_context']['comparison_eligibility'][$utility] = [
                    'comparable' => $sameCohort,
                    'current_valid_count' => count($currentValidIds),
                    'previous_valid_count' => count($priorValidIds),
                    'common_count' => count($commonIds),
                    'same_apartment_ids' => $sameCohort,
                ];
                if (!$sameCohort) {
                    $snapshot['limitations'][] = 'Không so sánh '.$utility.' với kỳ trước: tập căn có dữ liệu hợp lệ khác nhau (kỳ hiện tại '.count($currentValidIds).', kỳ trước '.count($priorValidIds).', giao nhau '.count($commonIds).').';
                    continue;
                }
                $now = (int)($current['totals']['consumption'][$utility] ?? 0);
                $before = (int)($prior['totals']['consumption'][$utility] ?? 0);
                $delta = $now - $before;
                $unit = $utility === 'dien' ? 'kWh' : 'm³';
                $id = 'metric.change.previous.'.$utility;
                $sources[$id] = [
                    'source_id' => $id,
                    'type' => 'metric',
                    'url' => $reportUrl,
                    'label' => ($utility === 'dien' ? 'Biến động điện' : 'Biến động nước').' so với '.$prior['period']['period_code'],
                    'display_value' => format_decimal(Decimal::fromCents($delta)).' '.$unit,
                    'requires_verification' => $delta !== 0,
                ];
                $snapshot['analysis_context']['previous_period'][$utility] = [
                    'period_code' => $prior['period']['period_code'],
                    'current_cents' => $now,
                    'previous_cents' => $before,
                    'delta_cents' => $delta,
                    'percent' => $before === 0 ? null : round($delta * 100 / $before, 2),
                    'source_id' => $id,
                    'interpretation' => $delta === 0 ? 'stable' : 'requires_verification',
                ];

                $priorByApartment = [];
                foreach ($prior['rows'] as $row) {
                    $priorByApartment[(int)$row['apartment']['id']] = $row;
                }
                $contributors = [];
                foreach ($current['rows'] as $row) {
                    $apartmentId = (int)$row['apartment']['id'];
                    $currentValue = $row['consumption'][$utility]['value'] ?? null;
                    $priorValue = $priorByApartment[$apartmentId]['consumption'][$utility]['value'] ?? null;
                    if ($currentValue === null || $priorValue === null) {
                        continue;
                    }
                    $apartmentDelta = (int)$currentValue - (int)$priorValue;
                    if ($apartmentDelta === 0) {
                        continue;
                    }
                    $sourceId = 'metric.contributor.'.$utility.'.apartment.'.$apartmentId;
                    $sources[$sourceId] = [
                        'source_id' => $sourceId,
                        'type' => 'metric',
                        'url' => $reportUrl,
                        'label' => 'Căn '.$row['apartment']['code'].' — '.($utility === 'dien' ? 'biến động điện' : 'biến động nước'),
                        'display_value' => format_decimal(Decimal::fromCents($apartmentDelta)).' '.$unit,
                        'requires_verification' => $apartmentDelta !== 0,
                    ];
                    $contributors[] = [
                        'apartment_id' => $apartmentId,
                        'apartment_code' => $row['apartment']['code'],
                        'current_cents' => (int)$currentValue,
                        'previous_cents' => (int)$priorValue,
                        'delta_cents' => $apartmentDelta,
                        'source_id' => $sourceId,
                    ];
                }
                usort($contributors, static fn(array $a, array $b): int => abs($b['delta_cents']) <=> abs($a['delta_cents']));
                $snapshot['analysis_context']['contributors_by_change'][$utility] = array_slice($contributors, 0, 5);
            }
        } else {
            $snapshot['limitations'][] = 'Không có kỳ liền trước hợp lệ để so sánh.';
        }

        if (($current['filters']['apartment'] ?? '') === '') {
            try {
                $dashboard = (new DashboardService())->build($current['filters'], auth_user());
                foreach (['dien', 'nuoc'] as $utility) {
                    $data = $dashboard['consumption'][$utility] ?? null;
                    $baselineValue = $data['baseline_value'] ?? null;
                    if ($baselineValue === null) {
                        continue;
                    }
                    $id = 'metric.baseline.'.$utility;
                    $unit = $utility === 'dien' ? 'kWh' : 'm³';
                    $sources[$id] = [
                        'source_id' => $id,
                        'type' => 'metric',
                        'url' => $reportUrl,
                        'label' => $utility === 'dien' ? 'Baseline điện' : 'Baseline nước',
                        'display_value' => format_decimal((string)$baselineValue).' '.$unit,
                    ];
                    $snapshot['analysis_context']['baselines'][$utility] = [
                        'source_id' => $id,
                        'method' => $data['baseline_method'] ?? null,
                        'effective_from' => $data['baseline_effective_date'] ?? null,
                        'value' => (string)$baselineValue,
                        'difference' => $data['difference'] ?? null,
                        'percentage_change' => $data['percentage_change'] ?? null,
                    ];
                }
                foreach (($dashboard['targets']['rows'] ?? []) as $target) {
                    $targetId = (int)($target['id'] ?? $target['target_id'] ?? $target['tracking']['target_id'] ?? 0);
                    if ($targetId < 1) {
                        continue;
                    }
                    $sourceId = 'target.'.$targetId;
                    $unit = ($target['utility_type'] ?? '') === 'dien' ? 'kWh' : 'm³';
                    $sources[$sourceId] = [
                        'source_id' => $sourceId,
                        'type' => 'target',
                        'url' => base_url('/targets'),
                        'label' => 'Mục tiêu '.($target['scope_label'] ?? $target['scope_name'] ?? '#'.$targetId),
                        'display_value' => (string)($target['tracking']['target_value'] ?? $target['target_value'] ?? '').' '.$unit,
                    ];
                    $target['source_id'] = $sourceId;
                    $snapshot['analysis_context']['targets'][] = $target;
                }
                if ($snapshot['analysis_context']['targets'] === []) {
                    $snapshot['limitations'][] = 'Không có mục tiêu tiêu thụ trong phạm vi đã chọn.';
                }
            } catch (Throwable) {
                $snapshot['limitations'][] = 'Không đối chiếu được baseline và mục tiêu trong phạm vi.';
            }
        } else {
            $snapshot['limitations'][] = 'Baseline và mục tiêu không được đối chiếu khi lọc theo mã căn.';
        }

        foreach ($snapshot['alerts'] as $alert) {
            $sourceId = $alert['source_id'];
            if (isset($sources[$sourceId])) {
                $sources[$sourceId]['label'] = 'Cảnh báo '.($alert['subject'] !== '' ? $alert['subject'] : '#'.substr($sourceId, 6));
                $sources[$sourceId]['display_value'] = (string)($alert['priority'] ?? '');
            }
        }        $snapshot['sources'] = array_values($sources);
        $snapshot['limitations'] = array_values(array_unique($snapshot['limitations']));
        return $snapshot;
    }
}