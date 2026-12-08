<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DssAutomationQueueRepository;
use App\Services\DssAutomationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

if (!DssAutomationService::enabled()) {
    fwrite(STDOUT, "DSS automation is disabled; no work performed.\n");
    exit(0);
}

$queue = new DssAutomationQueueRepository();
if (!$queue->isReady()) {
    fwrite(STDERR, "DSS automation queue migration is not installed; no work performed.\n");
    exit(2);
}

$reconcile = in_array('--reconcile', $argv, true);
if ($reconcile) {
    $reconcileAfter = config('dss_automation.reconcile_after');
    if (is_string($reconcileAfter) && $reconcileAfter !== '') {
        $periods = new BillingPeriodRepository();
        foreach ($queue->recoverableApprovalEvents($reconcileAfter) as $event) {
            $periodId = (int) $event['period_id'];
            $actorId = (int) ($event['actor_id'] ?? 0);
            if ($actorId > 0 && DssAutomationService::readingsComplete($periods->stats($periodId))) {
                $queue->enqueue($periodId, $actorId, 'recovery');
            }
        }
    } else {
        fwrite(STDERR, "Reconciliation skipped: set dss_automation.reconcile_after to an approved deployment timestamp.\n");
    }
}

$job = $queue->claimNext();
if ($job === null) {
    fwrite(STDOUT, "No due DSS automation jobs.\n");
    exit(0);
}

$db = Database::connection();
$actor = $db->prepare("SELECT id, username, full_name, role, status FROM users WHERE id = :id LIMIT 1");
$actor->execute(['id' => (int) $job['requested_by']]);
$user = $actor->fetch();
if (!$user || $user['role'] !== 'bql' || $user['status'] !== 'hoat_dong') {
    $queue->markFailed((int) $job['id'], (int) $job['attempt_count'], 'The originating BQL account is no longer active.');
    fwrite(STDERR, "Job deferred: originating BQL account is unavailable.\n");
    exit(1);
}

$_SESSION = [
    'user_id' => (int) $user['id'],
    'username' => (string) $user['username'],
    'full_name' => (string) $user['full_name'],
    'user_role' => 'bql',
];

try {
    $result = (new DssAutomationService())->processQueuedPeriod((int) $job['billing_period_id']);
    if (($result['status'] ?? '') === 'skipped') {
        $queue->markCompleted((int) $job['id'], $result);
        fwrite(STDOUT, "Skipped stale DSS job #{$job['id']}: " . (string) ($result['reason'] ?? 'not eligible') . ".\n");
        exit(0);
    }
    if (($result['status'] ?? '') !== 'completed') {
        throw new RuntimeException('DSS analysis did not complete: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
    }
    $queue->markCompleted((int) $job['id'], $result);
    fwrite(STDOUT, "Completed DSS job #{$job['id']} for period {$job['billing_period_id']}.\n");
} catch (Throwable $e) {
    $queue->markFailed((int) $job['id'], (int) $job['attempt_count'], $e->getMessage());
    fwrite(STDERR, "DSS job #{$job['id']} failed and is scheduled for retry: {$e->getMessage()}\n");
    exit(1);
}
