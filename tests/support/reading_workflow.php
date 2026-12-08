<?php

declare(strict_types=1);

/**
 * Phase 1 (M-04) - shared test fixtures for two workflow rules added to the application after the
 * original service tests were written (October 2026). Test-only: nothing here is loaded by the app.
 *
 * 1. Meter period eligibility (migration 20261027_meter_period_eligibility, MeterService::effectiveFrom):
 *    a meter registered "now" only becomes eligible from the first day of next month, so a meter created
 *    today cannot receive readings in the demo periods of 2024. Tests that create meters for those periods
 *    register them on TEST_METER_REGISTERED_AT (before 07/2024), exactly as MeterService allows.
 *
 * 2. Draft -> submit -> approve (MeterReadingService::submit, ReadingApprovalService::approve):
 *    BQL can only approve readings the technician has submitted. SubmittingReadingApprovalService performs
 *    that technician step (as user 2 / ky_thuat) for the readings being approved, then calls the real
 *    approve(). Submission does not change the reading row or its version token, so every approval check in
 *    the original tests (stale token, already approved, locked period, concurrency) keeps its meaning.
 */

use App\Core\ValidationException;
use App\Services\MeterReadingService;
use App\Services\MeterService;
use App\Services\ReadingApprovalService;

const TEST_METER_REGISTERED_AT = '2024-06-01 09:00:00';
const TEST_SUBMITTER_ID = 2;          // kythuat01 in database/energy_dss_v2.sql
const TEST_SUBMITTER_ROLE = 'ky_thuat';

function testMeterService(): MeterService
{
    return new MeterService(new DateTimeImmutable(TEST_METER_REGISTERED_AT, new DateTimeZone((string) config('app.timezone', 'Asia/Ho_Chi_Minh'))));
}

/** Submit the given draft readings as the technician; readings that are not drafts are left as they are. */
function submitDraftReadings(array $readingIds): void
{
    $saved = $_SESSION ?? [];
    $_SESSION['user_id'] = TEST_SUBMITTER_ID;
    $_SESSION['user_role'] = TEST_SUBMITTER_ROLE;
    try {
        $service = new MeterReadingService();
        foreach ($readingIds as $id) {
            $reading = $service->find((int) $id);
            if ($reading === null) {
                continue;
            }
            try {
                $service->submit((int) $id, MeterReadingService::versionToken($reading));
            } catch (ValidationException $e) {
                // Not a draft (already submitted / approved), period closed, or meter not eligible:
                // leave it unchanged so the real approve() reports the same outcome the test expects.
            }
        }
    } finally {
        $_SESSION = $saved;
    }
}

final class SubmittingReadingApprovalService extends ReadingApprovalService
{
    public function approve(int $periodId, array $items): array
    {
        submitDraftReadings(array_keys($items));

        return parent::approve($periodId, $items);
    }
}

/**
 * 3. Locked-period meter snapshot (BillingPeriodRepository::captureMeterSnapshot): the real lock flow
 *    (PeriodClosingService) freezes the list of eligible meters when a period is locked. Tests that lock a
 *    period directly with SQL for speed call this afterwards so the period has the same snapshot the app
 *    would have created. Idempotent: an existing snapshot is never replaced, as in the app.
 */
function captureLockedPeriodSnapshots(int ...$periodIds): void
{
    $repo = new \App\Repositories\BillingPeriodRepository();
    foreach ($periodIds as $id) {
        $repo->captureMeterSnapshot($id);
    }
}
