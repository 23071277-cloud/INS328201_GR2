<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;use App\Core\Env;use App\Services\WorkCalendarService;use App\Repositories\AlertRepository;
$name='energy_dss_work_calendar_test';
if(!str_ends_with($name,'_test')){fwrite(STDERR,"Unsafe test database name.\n");exit(2);}
$host=(string)Env::get('DB_HOST','127.0.0.1');$port=(string)Env::get('DB_PORT','3306');$user=(string)Env::get('DB_USERNAME','root');$pass=(string)Env::get('DB_PASSWORD','');
$admin=new PDO("mysql:host={$host};port={$port};charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$admin->exec("DROP DATABASE IF EXISTS ".$name);$admin->exec("CREATE DATABASE ".$name." CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");register_shutdown_function(static function()use($admin,$name):void{try{$admin->exec("DROP DATABASE IF EXISTS ".$name);}catch(Throwable){}});
$_ENV['DB_DATABASE']=$name;putenv('DB_DATABASE='.$name);$pdo=Database::connection();
$ddl=[
"CREATE TABLE users(id INT PRIMARY KEY,full_name VARCHAR(100),status VARCHAR(20),role VARCHAR(20))",
"CREATE TABLE buildings(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(100),status VARCHAR(20))",
"CREATE TABLE apartments(id INT PRIMARY KEY,building_id INT,zone_id INT NULL,code VARCHAR(30))",
"CREATE TABLE meters(id INT PRIMARY KEY,apartment_id INT,meter_code VARCHAR(30))",
"CREATE TABLE alerts(id BIGINT PRIMARY KEY,apartment_id INT NULL,building_id INT NULL,meter_id INT NULL,utility_type VARCHAR(10),created_by INT)",
"CREATE TABLE inspection_cases(id BIGINT PRIMARY KEY,alert_id BIGINT,content VARCHAR(500),assigned_to INT,due_at DATETIME NULL,status VARCHAR(30),created_at DATETIME,updated_at DATETIME)",
"CREATE TABLE recommendations(id BIGINT PRIMARY KEY,alert_id BIGINT)",
"CREATE TABLE recommendation_revisions(id BIGINT PRIMARY KEY,alert_id BIGINT)",
"CREATE TABLE recommendation_decisions(id BIGINT PRIMARY KEY,recommendation_id BIGINT NULL,recommendation_revision_id BIGINT NULL)",
"CREATE TABLE recommendation_actions(id BIGINT PRIMARY KEY,recommendation_decision_id BIGINT,content VARCHAR(500),assigned_to INT,due_at DATETIME NULL,status VARCHAR(30),created_at DATETIME,updated_at DATETIME)"
];foreach($ddl as$sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO users VALUES(1,'BQL','hoat_dong','bql'),(2,'Kỹ thuật A','hoat_dong','ky_thuat'),(3,'Kỹ thuật B','hoat_dong','ky_thuat')");
$pdo->exec("INSERT INTO buildings VALUES(1,'A','Tòa A','hoat_dong'),(2,'B','Tòa B','hoat_dong');INSERT INTO apartments VALUES(1,1,1,'A01'),(2,2,2,'B01');INSERT INTO meters VALUES(1,1,'E01'),(2,2,'W01')");
$pdo->exec("INSERT INTO alerts VALUES(10,1,NULL,1,'dien',1),(11,1,NULL,1,'dien',1),(12,2,NULL,2,'nuoc',1)");
$now=new DateTimeImmutable('now',new DateTimeZone('Asia/Ho_Chi_Minh'));$y=$now->modify('-1 day')->format('Y-m-d H:i:s');$tom=$now->modify('+1 day')->format('Y-m-d H:i:s');$created=$now->modify('-2 day')->format('Y-m-d H:i:s');
$q=$pdo->prepare("INSERT INTO inspection_cases VALUES(7,10,'Kiểm tra cảnh báo',2,NULL,'da_giao',?,?)");$q->execute([$created,$created]);
$pdo->exec("INSERT INTO recommendations VALUES(20,11),(21,12);INSERT INTO recommendation_decisions VALUES(30,20,NULL),(31,21,NULL)");
$q=$pdo->prepare("INSERT INTO recommendation_actions VALUES(7,30,'Hành động A',2,?,'cho_thuc_hien',?,?),(8,30,'Đã xong',2,?,'hoan_thanh',?,?),(9,31,'Việc người khác',3,?,'cho_thuc_hien',?,?)");$q->execute([$tom,$created,$created,$y,$created,$created,$tom,$created,$created]);
$start=$now->modify('-10 day')->format('Y-m-d');$end=$now->modify('+10 day')->format('Y-m-d');$fail=0;
$check=function($n,$ok)use(&$fail){echo($ok?'PASS ':'FAIL ').$n.PHP_EOL;if(!$ok)$fail++;};$svc=new WorkCalendarService();
$tech=$svc->feed(['start'=>$start,'end'=>$end,'status'=>'all','assigned_to'=>'3'],['id'=>2,'role'=>'ky_thuat']);
$check('technician cannot request another assignee',count($tech['events'])===2&&count($tech['unscheduled'])===1&&count(array_filter(array_merge($tech['events'],$tech['unscheduled']),fn($x)=>$x['assigned_to']!==2))===0);
$keys=array_column(array_merge($tech['events'],$tech['unscheduled']),'key');$check('cross-source ids stay unique',count($keys)===count(array_unique($keys))&&in_array('inspection_case:7',$keys,true)&&in_array('recommendation_action:7',$keys,true));
$done=array_values(array_filter($tech['events'],fn($x)=>$x['source_id']===8))[0];$check('completed due task is not overdue',$done['status']==='completed'&&!$done['overdue']);
$check('inspection without due remains visible',count($tech['unscheduled'])===1&&$tech['unscheduled'][0]['source_type']==='inspection_case');
$st=$pdo->prepare("UPDATE inspection_cases SET due_at=? WHERE id=7");$st->execute([$y]);
$withDue=$svc->feed(['start'=>$start,'end'=>$end,'status'=>'all'],['id'=>2,'role'=>'ky_thuat']);
$scheduled=array_values(array_filter($withDue['events'],fn($x)=>$x['key']==='inspection_case:7'))[0]??null;
$check('inspection due appears on calendar and is overdue',$scheduled!==null&&$scheduled['overdue']===true&&count($withDue['unscheduled'])===0);
$pdo->exec("UPDATE inspection_cases SET due_at=NULL WHERE id=7");
$alerts=new AlertRepository();$check('assigned recommendation action grants only its alert detail', $alerts->visibleToTechnician(11,2)&&!$alerts->visibleToTechnician(12,2));
$pdo->exec("UPDATE recommendation_actions SET due_at=NULL,status='dang_thuc_hien' WHERE id=7");$refresh=$svc->feed(['start'=>$start,'end'=>$end,'status'=>'all'],['id'=>2,'role'=>'ky_thuat']);
$check('due and status changes appear after refresh',count(array_filter($refresh['unscheduled'],fn($x)=>$x['key']==='recommendation_action:7'&&$x['status']==='in_progress'))===1);
$bql=$svc->feed(['start'=>$start,'end'=>$end,'status'=>'all','building_id'=>'2'],['id'=>1,'role'=>'bql']);$check('building filter is applied server-side',count($bql['events'])===1&&$bql['events'][0]['assigned_to']===3);
$admin->exec("DROP DATABASE ".$name);exit($fail===0?0:1);