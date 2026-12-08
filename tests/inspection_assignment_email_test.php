<?php
declare(strict_types=1);
$dbName = $argv[1] ?? '';
if (!preg_match('/^energy_dss_assignment_test_[a-z0-9_]+$/', $dbName)) exit(2);
require dirname(__DIR__) . '/bootstrap.php';
$_ENV['DB_HOST']='127.0.0.1'; $_ENV['DB_PORT']='3306'; $_ENV['DB_DATABASE']=$dbName; $_ENV['DB_USERNAME']='root'; $_ENV['DB_PASSWORD']='';
restore_error_handler(); restore_exception_handler();

use App\Core\{Config,Database};
use App\Services\{EmailService,InspectionAssignmentEmailService};

Config::set('mail.driver', 'array'); EmailService::$sent=[];
$pdo=Database::connection();
$pdo->exec("UPDATE users SET email='tech.real@example.test' WHERE id=2");
$pdo->exec("INSERT INTO alerts(alert_rule_id,meter_id,apartment_id,billing_period_id,utility_type,source,status,created_by) VALUES(NULL,1,1,1,'dien','thu_cong','can_kiem_tra_lai',1)");
$alert=(int)$pdo->lastInsertId();
$add=function(string $text)use($pdo,$alert):int{$s=$pdo->prepare("INSERT INTO inspection_cases(alert_id,content,assigned_to,created_by) VALUES(:a,:c,2,1)");$s->execute(['a'=>$alert,'c'=>$text]);return(int)$pdo->lastInsertId();};
$ok=0;$check=function(bool $v,string $n)use(&$ok){echo($v?'PASS ':'FAIL ').$n."\n";if($v)$ok++;};
$service=new InspectionAssignmentEmailService(); $case1=$add('Kiểm tra tủ điện'); $r=$service->sendInspection($case1);
$check($r['status']==='sent','array transport sent');
$check(count(EmailService::$sent)===1 && EmailService::$sent[0]['to']==='tech.real@example.test','uses assigned technician email');
$html=(string)(EmailService::$sent[0]['html']??'');
$check(str_contains($html,'Xem nhiệm vụ') && str_contains($html,'cid:header-visual'),'template and CTA');
$check($service->sendInspection($case1)['status']==='duplicate' && count(EmailService::$sent)===1,'duplicate suppressed');
$pdo->exec("UPDATE users SET email=NULL WHERE id=2"); $case2=$add('Kiểm tra nước'); $r=$service->sendInspection($case2);
$check($r['status']==='failed' && (int)$pdo->query("SELECT COUNT(*) FROM inspection_cases WHERE id=$case2")->fetchColumn()===1,'missing email preserves assignment');
$pdo->exec("UPDATE users SET email='tech.real@example.test' WHERE id=2"); $case3=$add('Kiểm tra công tơ'); EmailService::fail('mock smtp unavailable'); $r=$service->sendInspection($case3);
$check($r['status']==='failed' && (int)$pdo->query("SELECT COUNT(*) FROM inspection_cases WHERE id=$case3")->fetchColumn()===1,'transport failure preserves assignment');
$pdo->exec("INSERT INTO recommendation_rules(name,condition_type,n_periods,recommendation_text,created_by) VALUES('Test','cl_zero_n_ky',2,'Test',1)"); $rule=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO recommendations(alert_id,recommendation_rule_id,recommendation_text) VALUES($alert,$rule,'Tiết kiệm')"); $rec=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO recommendation_decisions(recommendation_id,decision_type,decided_by) VALUES($rec,'chap_nhan',1)"); $decision=(int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO recommendation_actions(recommendation_decision_id,idempotency_key,content,assigned_to,created_by) VALUES($decision,'11111111-1111-1111-1111-111111111111','Kiểm tra đề xuất',2,1)"); $action=(int)$pdo->lastInsertId();
$r=$service->sendRecommendationAction($action);
$check($r['status']==='sent' && end(EmailService::$sent)['to']==='tech.real@example.test','recommendation action notified');
$check($service->sendRecommendationAction($action)['status']==='duplicate','recommendation duplicate suppressed');
exit($ok===8?0:1);
