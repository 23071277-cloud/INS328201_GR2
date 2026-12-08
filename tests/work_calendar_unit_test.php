<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use App\Services\WorkCalendarService;
use App\Core\ValidationException;

$fail=0;
$check=function(string $name,bool $ok)use(&$fail):void{echo($ok?'PASS ':'FAIL ').$name.PHP_EOL;if(!$ok)$fail++;};
$rows=[
 ['task_type'=>'inspection_case','id'=>7,'content'=>'Kiểm tra công tơ','assigned_to'=>2,'status'=>'da_giao','assigned_at'=>'2026-11-01 08:00:00','updated_at'=>'2026-11-01 08:00:00','due_at'=>null,'start_at'=>null,'end_at'=>null,'assigned_to_name'=>'Kỹ thuật A','alert_id'=>11,'utility_type'=>'dien','building_id'=>1,'building_code'=>'A','apartment_code'=>'A01','meter_code'=>'E01'],
 ['task_type'=>'recommendation_action','id'=>7,'content'=>'Theo dõi sau xử lý','assigned_to'=>2,'status'=>'hoan_thanh','assigned_at'=>'2026-10-01 08:00:00','updated_at'=>'2026-11-02 08:00:00','due_at'=>'2026-11-02 09:00:00','start_at'=>null,'end_at'=>null,'assigned_to_name'=>'Kỹ thuật A','alert_id'=>12,'utility_type'=>'nuoc','building_id'=>1,'building_code'=>'A','apartment_code'=>'A02','meter_code'=>'W02'],
];
$seenForced=null;
$loader=function(array $filters,string $start,string $end,?int $forced)use($rows,&$seenForced):array{$seenForced=$forced;return['rows'=>$rows,'truncated'=>false];};
$service=new WorkCalendarService(null,$loader);
$feed=$service->feed(['start'=>'2026-10-26','end'=>'2026-12-06','assigned_to'=>'999','status'=>'all'],['id'=>2,'role'=>'ky_thuat']);
$check('technician assignee is forced server-side',$seenForced===2&&$feed['filters']['assigned_to']==='');
$check('source type + id prevents cross-source collision',$feed['unscheduled'][0]['key']==='inspection_case:7'&&$feed['events'][0]['key']==='recommendation_action:7');
$check('inspection without due remains unscheduled',count($feed['unscheduled'])===1&&$feed['unscheduled'][0]['due_at']===null);
$check('completed task is never overdue',$feed['events'][0]['status']==='completed'&&!$feed['events'][0]['overdue']);
$check('task links use one configured base URL',substr_count($feed['events'][0]['task_url'],'http://')+substr_count($feed['events'][0]['task_url'],'https://')===1);
$range=$service->monthRange('2026-12');
$check('month grid crosses year safely',$range['month']==='2026-12'&&$range['start']==='2026-11-30'&&$range['end']==='2027-01-10');
$rejected=false;try{$service->feed(['start'=>'2026-01-01','end'=>'2027-12-31'],['id'=>1,'role'=>'bql']);}catch(ValidationException){$rejected=true;}
$check('range longer than 370 days is rejected',$rejected);
exit($fail===0?0:1);