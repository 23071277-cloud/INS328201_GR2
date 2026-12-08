<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;

/**
 * Read-only timeline for the period picker.
 * No changes to the meter-reading workflow.
 */
final class MeterReadingPeriodOverviewRepository extends BaseRepository
{
    protected string $table = 'meter_readings';

    /**
     * Count new reading records by their real creation date.
     * The billing month is not treated as the entry month.
     *
     * Reuse the eligible-meter population from
     * BillingPeriodRepository::stats().
     *
     * @return list<array{day:string,count:int}>
     */
    public function dailyEntryCounts(int $periodId): array
    {
        $sql = '
            SELECT
                DATE(r.created_at) AS day,
                COUNT(*) AS total
            FROM billing_periods p
            JOIN meters m ON '
                . BillingPeriodRepository::METER_ELIGIBILITY_SQL
                . '
            JOIN meter_readings r
                ON r.meter_id = m.id
                AND r.billing_period_id = p.id
            WHERE p.id = :period_id
            GROUP BY DATE(r.created_at)
            ORDER BY day ASC
        ';

        $rows = $this->fetchAllQuery(
            $sql,
            ['period_id' => $periodId]
        );

        return array_map(
            static fn (array $row): array => [
                'day' => (string) $row['day'],
                'count' => (int) $row['total'],
            ],
            $rows
        );
    }
}
