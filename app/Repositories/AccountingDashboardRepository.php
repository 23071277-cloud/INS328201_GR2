<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;

final class AccountingDashboardRepository extends BaseRepository
{
    protected string $table = 'billing_periods';

    public function awaitingBillingApartments(int $periodId, ?int $buildingId, ?int $zoneId): array
    {
        $params = ['p' => $periodId];
        $building = '';
        if ($buildingId !== null) {
            $building = ' AND a.building_id = :b';
            $params['b'] = $buildingId;
        }
        $zone = '';
        if ($zoneId !== null) {
            $zone = ' AND a.zone_id = :z';
            $params['z'] = $zoneId;
        }

        return $this->fetchAllQuery(
            "SELECT DISTINCT a.id, a.code AS apartment_code, b.code AS building_code, z.code AS zone_code
             FROM billing_periods p
             JOIN meters m ON " . BillingPeriodRepository::METER_ELIGIBILITY_SQL . "
             JOIN apartments a ON a.id = m.apartment_id
             JOIN buildings b ON b.id = a.building_id
             LEFT JOIN zones z ON z.id = a.zone_id
             WHERE p.id = :p{$building}{$zone}
               AND NOT EXISTS (
                   SELECT 1 FROM apartment_charges c
                   WHERE c.apartment_id = a.id AND c.billing_period_id = p.id
               )
             ORDER BY a.code",
            $params
        );
    }

    public function chargeSummary(int $periodId, ?int $buildingId, ?int $zoneId, array $confirmedStatuses): array
    {
        $params = ['p' => $periodId];
        $building = '';
        if ($buildingId !== null) {
            $building = ' AND a.building_id = :b';
            $params['b'] = $buildingId;
        }
        $zone = '';
        if ($zoneId !== null) {
            $zone = ' AND a.zone_id = :z';
            $params['z'] = $zoneId;
        }
        $statusParams = [];
        $statusNames = [];
        foreach (array_values($confirmedStatuses) as $index => $status) {
            $name = 'status' . $index;
            $statusNames[] = ':' . $name;
            $statusParams[$name] = $status;
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) AS charge_count,
                    COALESCE(SUM(c.status = 'da_tinh'), 0) AS awaiting_confirmation,
                    COALESCE(SUM(CASE WHEN c.status IN (" . implode(', ', $statusNames) . ")
                        THEN c.total_due ELSE 0 END), 0) AS billed_total
             FROM apartment_charges c
             JOIN apartments a ON a.id = c.apartment_id
             WHERE c.billing_period_id = :p{$building}{$zone}"
        );
        $stmt->execute($params + $statusParams);

        return $stmt->fetch();
    }

    public function recentCharges(int $periodId, ?int $buildingId, ?int $zoneId, int $limit = 8): array
    {
        $params = ['p' => $periodId];
        $building = '';
        if ($buildingId !== null) {
            $building = ' AND a.building_id = :b';
            $params['b'] = $buildingId;
        }
        $zone = '';
        if ($zoneId !== null) {
            $zone = ' AND a.zone_id = :z';
            $params['z'] = $zoneId;
        }

        return $this->fetchAllQuery(
            "SELECT c.id, c.status, c.total_due, c.updated_at, a.code AS apartment_code, a.building_id, a.zone_id, b.code AS building_code
             FROM apartment_charges c
             JOIN apartments a ON a.id = c.apartment_id
             JOIN buildings b ON b.id = a.building_id
             WHERE c.billing_period_id = :p{$building}{$zone}
             ORDER BY c.updated_at DESC, c.id DESC
             LIMIT " . max(1, min(30, $limit)),
            $params
        );
    }

    public function financialTrend(
        int $selectedPeriodId,
        ?int $buildingId,
        ?int $zoneId,
        array $confirmedStatuses,
        bool $paymentsAvailable,
        int $limit = 6
    ): array
    {
        $params = ['period' => $selectedPeriodId];
        $building = '';
        if ($buildingId !== null) {
            $building = ' AND a.building_id = :b';
            $params['b'] = $buildingId;
        }
        $zone = '';
        if ($zoneId !== null) {
            $zone = ' AND a.zone_id = :z';
            $params['z'] = $zoneId;
        }
        $statusNames = [];
        foreach (array_values($confirmedStatuses) as $index => $status) {
            $name = 'status' . $index;
            $statusNames[] = ':' . $name;
            $params[$name] = $status;
        }

        $collected = $paymentsAvailable
            ? "COALESCE(SUM(pt.collected), 0)"
            : 'NULL';
        $paymentJoin = '';
        if ($paymentsAvailable) {
            $params['payment_period'] = $selectedPeriodId;
            $paymentBuilding = '';
            if ($buildingId !== null) {
                $paymentBuilding = ' AND payment_apartment.building_id = :payment_building';
                $params['payment_building'] = $buildingId;
            }
            $paymentZone = '';
            if ($zoneId !== null) {
                $paymentZone = ' AND payment_apartment.zone_id = :payment_zone';
                $params['payment_zone'] = $zoneId;
            }
            $paymentJoin = "LEFT JOIN (
                    SELECT payment.apartment_charge_id, SUM(payment.amount) AS collected
                    FROM payment_transactions payment
                    JOIN apartment_charges payment_charge ON payment_charge.id = payment.apartment_charge_id
                    JOIN billing_periods payment_period ON payment_period.id = payment_charge.billing_period_id
                    JOIN apartments payment_apartment ON payment_apartment.id = payment_charge.apartment_id
                    WHERE payment.match_status IN ('matched', 'manual_matched')
                      AND payment_period.start_date <= (
                          SELECT start_date FROM billing_periods WHERE id = :payment_period
                      )
                      {$paymentBuilding}{$paymentZone}
                    GROUP BY payment.apartment_charge_id
               ) pt ON pt.apartment_charge_id = c.id";
        }

        return $this->fetchAllQuery(
            "SELECT p.id, p.period_code, p.start_date,
                    COALESCE(SUM(CASE WHEN c.status IN (" . implode(', ', $statusNames) . ")
                        THEN c.total_due ELSE 0 END), 0) AS billed_total,
                    {$collected} AS collected_total
             FROM billing_periods p
             JOIN apartment_charges c ON c.billing_period_id = p.id
             JOIN apartments a ON a.id = c.apartment_id
             {$paymentJoin}
             WHERE p.start_date <= (SELECT start_date FROM billing_periods WHERE id = :period)
               {$building}{$zone}
             GROUP BY p.id, p.period_code, p.start_date
             ORDER BY p.start_date DESC, p.id DESC
             LIMIT " . max(1, min(12, $limit)),
            $params
        );
    }
}
