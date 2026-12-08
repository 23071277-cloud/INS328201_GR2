<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Config;
use App\Core\Database;
use App\Core\Session;
use App\Services\AiAnalysisTransport;
use App\Services\AiUtilityReportService;
use App\Services\UtilityReportService;
final class IntegrationFakeAi implements AiAnalysisTransport {
 public function provider():string{return 'fake';}
 public function model():string{return 'fake-integration';}
 public function analyze(array $s):array{$sid=$s['sources'][0]['source_id'];return ['summary'=>'Fake','findings'=>[['kind'=>'fact','text'=>'Có dữ liệu để đối chiếu.','source_ids'=>[$sid]]],'recommended_actions'=>[['priority'=>'medium','subject'=>'Phạm vi','action'=>'Đối chiếu nguồn.','source_ids'=>[$sid]]],'limitations'=>['Fake transport.']];}
}
$db=getenv('AI_TEST_DB')?:'';
if(!preg_match('/^energy_dss_ai_verify_[a-z0-9]+$/',$db))exit(2);
Config::set('database.database',$db);
Config::set('mail.driver','array');
Config::set('ai.driver','disabled');
Session::start();
foreach(['user_id'=>1,'username'=>'ai-test','full_name'=>'AI Test','user_role'=>'bql'] as $k=>$v)Session::put($k,$v);
$pdo=Database::connection();
$utility=new UtilityReportService();
$opts=$utility->options(null);
$chosen=null;
foreach($opts['periods'] as $period)foreach($opts['buildings'] as $building){$f=['period_id'=>(string)$period['id'],'building_id'=>(string)$building['id'],'zone_id'=>'','apartment'=>'','utility_type'=>''];$r=$utility->build($f,['cost'=>true,'names'=>false]);$qc=$pdo->prepare('SELECT COUNT(*) FROM meter_readings mr JOIN meters m ON m.id=mr.meter_id JOIN apartments a ON a.id=m.apartment_id WHERE mr.billing_period_id=? AND a.building_id=? AND mr.status=?');$qc->execute([(int)$period['id'],(int)$building['id'],'da_xac_nhan']);if($r['rows']!==[]&&(int)$qc->fetchColumn()>0){$chosen=[$f,$r];break 2;}}
if(!$chosen)exit(1);
[$filters,$report]=$chosen;
$service=new AiUtilityReportService(new IntegrationFakeAi());
$snapshot=$service->snapshot($filters,['cost'=>true,'names'=>false]);
$fails=[];
$check=static function(bool $ok,string $msg)use(&$fails){echo($ok?'PASS ':'FAIL ').$msg.PHP_EOL;if(!$ok)$fails[]=$msg;};
foreach($report['utilities'] as $u)$check(($snapshot['metrics'][$u]['value_cents']??null)===($report['totals']['consumption'][$u]??null),"KPI $u matches");
$current=array_values(array_filter($snapshot['trend'],static fn($x)=>(int)$x['period_id']===(int)$report['period']['id']));
$check(count($current)===1,'trend selected period');
if($current)foreach($report['utilities'] as $u){$expected=$report['totals']['incomplete'][$u]===0?$report['totals']['consumption'][$u]:null;$check($current[0][$u]===$expected,"trend $u missing vs zero");}
$check(can('reports.ai_create'),'BQL allowed');
Session::put('user_role','ky_thuat');$check(!can('reports.ai_create'),'technician denied');Session::put('user_role','bql');
$id1=$service->create($filters,['cost'=>true,'names'=>false],auth_user());
$id2=$service->create($filters,['cost'=>true,'names'=>false],auth_user());
$check($id1===$id2,'duplicate reused');
$saved=$service->find($id1,auth_user());
$check($saved&&$saved['status']==='completed','fake create/view');
$check($service->find($id1,['id'=>999,'role'=>'bql'])===null,'other user denied');
$zoneId=(int)$report['rows'][0]['apartment']['zone_id'];
$old=(string)$pdo->query("SELECT name FROM zones WHERE id=$zoneId")->fetchColumn();
$pdo->prepare('UPDATE zones SET name=? WHERE id=?')->execute([$old.' stale',$zoneId]);
$pdo->prepare('UPDATE zones SET name=? WHERE id=?')->execute([$old,$zoneId]);
$q=$pdo->prepare('SELECT mr.id,mr.status,mr.current_reading,mr.consumption FROM meter_readings mr JOIN meters m ON m.id=mr.meter_id JOIN apartments a ON a.id=m.apartment_id WHERE mr.billing_period_id=? AND a.building_id=? AND mr.status=? LIMIT 1');
$q->execute([(int)$report['period']['id'],(int)$filters['building_id'],'da_xac_nhan']);$reading=$q->fetch();
if($reading){$pdo->prepare('UPDATE meter_readings SET current_reading=?,consumption=? WHERE id=?')->execute([(float)$reading['current_reading']+1,(float)$reading['consumption']+1,(int)$reading['id']]);$check($service->find($id1,auth_user())['stale']===true,'source change stale');$pdo->prepare('UPDATE meter_readings SET current_reading=?,consumption=? WHERE id=?')->execute([$reading['current_reading'],$reading['consumption'],(int)$reading['id']]);$pdo->prepare('UPDATE meter_readings SET status=? WHERE id=?')->execute(['nhap',(int)$reading['id']]);$missing=$utility->build($filters,['cost'=>true,'names'=>false]);$check(array_sum($missing['totals']['incomplete'])>0,'missing count non-zero');$ms=$service->snapshot($filters,['cost'=>true,'names'=>false]);$hasNull=false;foreach($ms['trend']as$point)foreach(['dien','nuoc']as$u)if($point[$u]===null)$hasNull=true;$check($hasNull,'missing chart remains null');$pdo->prepare('UPDATE meter_readings SET status=? WHERE id=?')->execute([$reading['status'],(int)$reading['id']]);}else{$check(false,'reading for source tests');}
$aiReport=$saved;$r=$report;$f=$report['filters'];$p=$report['period'];$show=$report['show'];$rows=$report['rows'];$t=$report['totals'];$units=config('pricing.utility_unit');$options=$utility->options((int)$filters['building_id']);
ob_start();require dirname(__DIR__).'/resources/views/reports/utility_ai.php';$html=ob_get_clean();
$check(str_contains($html,'data-ai-report'),'analysis partial rendered');$check(str_contains($html,'hv-ai-bars'),'trend chart rendered');$check(str_contains($html,'data-ai-extra'),'comparison partial rendered');$check(str_contains($html,'data-ai-form'),'create form rendered');
exit($fails?1:0);
