<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AccountingDashboardRepository;
use App\Repositories\BillingAdjustmentRepository;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DashboardRepository;

final class AccountingDashboardService
{
    private AccountingDashboardRepository $accounting;
    private DashboardRepository $options;
    private BillingPeriodRepository $periods;

    public function __construct()
    {
        $this->accounting = new AccountingDashboardRepository();
        $this->options = new DashboardRepository();
        $this->periods = new BillingPeriodRepository();
    }

    public function filterOptions(?int $buildingId): array
    {
        return [
            'periods' => $this->periods->options(),
            'buildings' => $this->options->buildings(),
            'zones' => $this->options->zones($buildingId),
        ];
    }

    /** @param array{period_id:string,building_id:string,zone_id:string} $filters */
    public function build(array $filters): array
    {
        $buildings = $this->options->buildings();
        $validBuildingIds = array_map('intval', array_column($buildings, 'id'));
        $buildingId = ctype_digit($filters['building_id'] ?? '')
            && in_array((int) $filters['building_id'], $validBuildingIds, true)
                ? (int) $filters['building_id']
                : null;
        $zones = $this->options->zones($buildingId);
        $validZoneIds = array_map('intval', array_column($zones, 'id'));
        $zoneId = ctype_digit($filters['zone_id']) && in_array((int) $filters['zone_id'], $validZoneIds, true)
            ? (int) $filters['zone_id']
            : null;
        $periodOptions = $this->periods->options();
        $validPeriodIds = array_map('intval', array_column($periodOptions, 'id'));
        $periodId = ctype_digit($filters['period_id'] ?? '') && in_array((int) $filters['period_id'], $validPeriodIds, true)
            ? (int) $filters['period_id']
            : (int) ($this->periods->latestOpenOrLatest()['id'] ?? 0);
        $period = $periodId > 0 ? $this->periods->findDetailed($periodId) : null;

        $data = [
            'filters' => [
                'period_id' => (string) ($period['id'] ?? ''),
                'building_id' => (string) ($buildingId ?? ''),
                'zone_id' => (string) ($zoneId ?? ''),
            ],
            'period' => $period,
            'charges' => [
                'charge_count' => 0,
                'awaiting_confirmation' => 0,
                'billed_total' => '0.00',
            ],
            'awaiting_billing' => [],
            'payments' => ['available' => false, 'summary' => null, 'recent' => []],
            'adjustments' => ['available' => false, 'total' => null, 'rows' => []],
            'recent_charges' => [],
            'trend' => [],
        ];
        if ($period === null) {
            return $data;
        }

        $periodId = (int) $period['id'];
        $data['awaiting_billing'] = $this->accounting->awaitingBillingApartments($periodId, $buildingId, $zoneId);
        $summary = $this->accounting->chargeSummary(
            $periodId,
            $buildingId,
            $zoneId,
            config('billing.lockable_statuses')
        );
        $data['charges'] = [
            'charge_count' => (int) $summary['charge_count'],
            'awaiting_confirmation' => (int) $summary['awaiting_confirmation'],
            'billed_total' => (string) $summary['billed_total'],
        ];
        $data['recent_charges'] = $this->accounting->recentCharges($periodId, $buildingId, $zoneId);
        $paymentStatus = new PaymentStatusService();
        if ($paymentStatus->available()) {
            $data['payments'] = [
                'available' => true,
                'summary' => $paymentStatus->periodSummary($periodId, $buildingId, $zoneId),
                'recent' => $paymentStatus->recentForScope($periodId, $buildingId, $zoneId),
            ];
        }
        $adjustments = new BillingAdjustmentRepository();
        if ($adjustments->available()) {
            $attention = $adjustments->dashboardAttention($periodId, $buildingId, $zoneId);
            $data['adjustments'] = ['available' => true] + $attention;
        }
        $data['trend'] = array_reverse($this->accounting->financialTrend(
            $periodId,
            $buildingId,
            $zoneId,
            config('billing.lockable_statuses'),
            $paymentStatus->available()
        ));

        return $data;
    }
}
