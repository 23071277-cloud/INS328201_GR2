<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
function ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);echo "OK: {$m}\n";}
$pdo=App\Core\Database::connection();
foreach(['recommendation_decisions','recommendation_actions'] as $table){$row=$pdo->query('SHOW CREATE TABLE '.$table)->fetch();ok(is_array($row),'schema '.$table.' available');}
$triggers=$pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN ('rec_decision_no_update','rec_decision_no_delete','rec_action_no_delete')")->fetchAll(PDO::FETCH_COLUMN);
ok(count($triggers)===3,'three immutable/history triggers available');
$service=file_get_contents(dirname(__DIR__).'/app/Services/RecommendationDecisionService.php');
// BA #5 (07/12): kỳ đã khóa vẫn ghi được quyết định/công việc; service vẫn khóa và kiểm tra kỳ + cảnh báo tồn tại (hành vi đầy đủ: tests/phase2_service_test.php)
ok(!str_contains($service,'acceptsReadings')&&str_contains($service,'if(!$period) throw')&&str_contains($service,'if(!$p)throw'),'period existence is revalidated; locked periods accept decisions/actions (BA #5)');
ok(str_contains($service,'RecommendationWorkflowContext::hash'),'current context hash is revalidated');
ok(str_contains($service,"decision_type']!=='chap_nhan'"),'actions require accepted decisions');
ok(str_contains($service,"['cho_thuc_hien','dang_thuc_hien']"),'overdue-active statuses remain explicit');
$routes=file_get_contents(dirname(__DIR__).'/routes/web.php');
ok(str_contains($routes,'rbac:recommendations.decide'),'decision route has explicit RBAC');
ok(str_contains($routes,"'csrf'"),'write routes retain CSRF middleware');
echo "PASS\n";
