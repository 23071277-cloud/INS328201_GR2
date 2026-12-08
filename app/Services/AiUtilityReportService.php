<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Schema;
use App\Repositories\AiUtilityReportRepository;
use RuntimeException;
use Throwable;
final class AiUtilityReportService
{
 public const LOGIC_VERSION='utility-ai-5';
 public const PROMPT_VERSION='utility-vi-4';
 public function __construct(private ?AiAnalysisTransport $transport=null)
 {
  $driver=(string)config('ai.driver','disabled');
  if($this->transport===null&&$driver==='openai')$this->transport=new OpenAiAnalysisTransport();
  if($this->transport===null&&$driver==='gemini')$this->transport=new GeminiAnalysisTransport();
 }
 public function snapshot(array $filters,array $visibility):array
 {
  $reports=new UtilityReportService();$current=$reports->build($filters,$visibility);$period=$current['period'];
  if($period===null)throw new RuntimeException('Chưa có kỳ hợp lệ để phân tích.');
  $totals=$current['totals'];$count=count($current['rows']);$sources=[];$metrics=[];
  foreach($current['utilities'] as$u){$id='metric.consumption.'.$u;$value=$totals['consumption'][$u]??null;$metrics[$u]=['source_id'=>$id,'value_cents'=>$value,'unit'=>config('pricing.utility_unit')[$u]??$u,'formatted'=>$value===null?null:format_decimal(\App\Core\Decimal::fromCents((int)$value))];$sources[$id]=['type'=>'metric','url'=>url_with('/reports/utility',$current['filters'])];}
  if($visibility['cost']&&$totals!==null){foreach(['electricity_cost','water_cost','fixed_fee','total_arising']as$key){$id='metric.cost.'.$key;$sources[$id]=['type'=>'metric','url'=>url_with('/reports/utility',$current['filters'])];}}
  $periodOptions=$reports->options((int)$current['filters']['building_id'])['periods'];$ids=array_map('intval',array_column($periodOptions,'id'));$at=array_search((int)$period['id'],$ids,true);$slice=$at===false?[(int)$period['id']]:array_slice($ids,$at,6);$trend=[];
  foreach($slice as$pid){$f=$current['filters'];$f['period_id']=(string)$pid;$rp=$reports->build($f,$visibility);if($rp['period']===null)continue;$point=['period_id'=>$pid,'label'=>$rp['period']['period_code'],'dien'=>null,'nuoc'=>null];foreach(['dien','nuoc']as$u){if(in_array($u,$rp['utilities'],true)&&$rp['totals']!==null&&($rp['totals']['incomplete'][$u]??0)===0)$point[$u]=$rp['totals']['consumption'][$u]??null;}$trend[]=$point;}
  $coverage=[];$comparison=[];foreach($current['utilities']as$u){$groups=[];$excluded=0;foreach($current['rows']as$row){$value=$row['consumption'][$u]['value']??null;if($value===null){$excluded++;continue;}$label=(string)($row['apartment']['zone_name']??$row['apartment']['code']);$groups[$label]=($groups[$label]??0)+(int)$value;}$coverage[$u]=['complete'=>max(0,$count-$excluded),'total'=>$count];arsort($groups);$comparison[$u]=['dimension'=>$current['filters']['zone_id']===''?'zone':'apartment','top_n'=>10,'excluded'=>$excluded,'items'=>array_slice(array_map(static fn($label,$value)=>['label'=>$label,'value_cents'=>$value],array_keys($groups),$groups),0,10)];}
  $alerts=[];if(can('alerts.view')){$alertFilters=['period_id'=>(string)$period['id'],'building_id'=>$current['filters']['building_id'],'zone_id'=>$current['filters']['zone_id'],'utility_type'=>$current['filters']['utility_type'],'status'=>'open','priority'=>'','source'=>'','alert_type'=>'','rule_id'=>'','q'=>$current['filters']['apartment']];foreach((new AlertService())->list($alertFilters,auth_user())as$alert){$sid='alert.'.(int)$alert['id'];$alerts[]=['source_id'=>$sid,'priority'=>$alert['priority'],'status'=>$alert['status'],'utility_type'=>$alert['utility_type'],'subject'=>$alert['apartment_code']??$alert['building_code']??''];$sources[$sid]=['type'=>'alert','url'=>base_url('/alerts/'.(int)$alert['id'])];}}
  $snapshot=['scope'=>['period_id'=>(int)$period['id'],'period_code'=>$period['period_code'],'filters'=>$current['filters']],'generated_at'=>date(DATE_ATOM),'coverage'=>$coverage,'metrics'=>$metrics,'costs'=>$visibility['cost']?['electricity_cost_cents'=>$totals['electricity_cost']??null,'water_cost_cents'=>$totals['water_cost']??null,'fixed_fee_cents'=>$totals['fixed_fee']??null,'total_arising_cents'=>$totals['total_arising']??null,'official_count'=>$totals['official']??0,'excluded_count'=>$totals['excluded']??0]:null,'trend'=>$trend,'comparison'=>$comparison,'alerts'=>$alerts,'alerts_access'=>can('alerts.view'),'sources'=>array_values(array_map(static fn($id,$s)=>['source_id'=>$id]+$s,array_keys($sources),$sources)),'limitations'=>[]];
  if($count===0)$snapshot['limitations'][]='Không có căn hộ trong phạm vi báo cáo.';foreach($coverage as$u=>$c){if($c['complete']<$c['total'])$snapshot['limitations'][]='Dữ liệu '.$u.' thiếu một phần.';}
  return (new AiUtilitySnapshotEnricher())->enrich($snapshot,$current,$reports,$visibility);
 }
 public function create(array $filters,array $visibility,array $user):int
 {
  if(!Schema::hasColumn('ai_utility_reports','fingerprint'))throw new RuntimeException('Chưa chạy migration Báo cáo phân tích AI.');
  if($this->transport===null)throw new RuntimeException('AI_DRIVER đang tắt hoặc không được hỗ trợ. Chọn openai hoặc gemini.');
  $snapshot=$this->snapshot($filters,$visibility);$canonical=json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$fingerprint=$this->fingerprint($snapshot);$repo=new AiUtilityReportRepository();$duplicate=$repo->recentDuplicate((int)$user['id'],$fingerprint);if($duplicate)return(int)$duplicate['id'];
  $id=$repo->insertRow(['created_by'=>(int)$user['id'],'billing_period_id'=>(int)$snapshot['scope']['period_id'],'filters_json'=>json_encode($snapshot['scope']['filters'],JSON_UNESCAPED_UNICODE),'visibility_json'=>json_encode($visibility),'snapshot_json'=>$canonical,'result_json'=>null,'fingerprint'=>$fingerprint,'logic_version'=>self::LOGIC_VERSION,'prompt_version'=>self::PROMPT_VERSION,'provider'=>$this->transport->provider(),'model'=>$this->transport->model(),'status'=>'pending','error_message'=>null,'created_at'=>date('Y-m-d H:i:s')]);
  try{$result=$this->validate($this->transport->analyze($snapshot),$snapshot);$repo->updateById($id,['result_json'=>json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'status'=>'completed','completed_at'=>date('Y-m-d H:i:s')]);}
  catch(Throwable $e){$repo->updateById($id,['status'=>'failed','error_message'=>mb_substr(preg_replace('/[\r\n\t]+/',' ',$e->getMessage())?:'Không tạo được nhận định AI.',0,500),'completed_at'=>date('Y-m-d H:i:s')]);}
  return$id;
 }
 public function find(int$id,array$user):?array
 {
  if(!Schema::hasColumn('ai_utility_reports','fingerprint'))return null;$row=(new AiUtilityReportRepository())->latestForUser($id,(int)$user['id']);if(!$row)return null;foreach(['filters_json','visibility_json','snapshot_json','result_json']as$k)$row[str_replace('_json','',$k)]=$row[$k]===null?null:json_decode($row[$k],true);$fresh=$row['snapshot']?$this->snapshot($row['filters'],$row['visibility']):null;$row['stale']=$fresh===null||$this->fingerprint($fresh)!==$row['fingerprint'];return$row;
 }
 private function validate(array $result,array $snapshot):array
 {
  if(!isset($result['summary'],$result['findings'],$result['recommended_actions'],$result['limitations'])||!is_array($result['findings'])||!is_array($result['recommended_actions'])||!is_array($result['limitations']))throw AiTransportError::invalidSchema();
  $sourceById=[];foreach((array)$snapshot['sources']as$source)$sourceById[(string)$source['source_id']]=$source;
  $valid=array_keys($sourceById);$out=['summary'=>mb_substr((string)$result['summary'],0,800),'findings'=>[],'recommended_actions'=>[],'limitations'=>array_slice(array_map('strval',$result['limitations']),0,8)];
  foreach(array_slice((array)$result['findings'],0,5)as$item){
   $refs=array_values(array_intersect($valid,array_map('strval',(array)($item['source_ids']??[]))));$kind=(string)($item['kind']??'');$text=trim((string)($item['text']??''));
   if(!$refs||!in_array($kind,['fact','hypothesis','proposal'],true)||$text==='')continue;
   if(self::containsUnprovenCause($text))$kind='hypothesis';
   if(self::containsWaterOnlyCause($text)&&(self::mentionsElectricity($text)||array_filter($refs,static fn($ref)=>str_contains($ref,'.dien'))))continue;
   $out['findings'][]=['kind'=>$kind,'text'=>mb_substr($text,0,700),'source_ids'=>$refs];
  }
  foreach(array_slice((array)$result['recommended_actions'],0,5)as$item){
   $refs=array_values(array_intersect($valid,array_map('strval',(array)($item['source_ids']??[]))));$priority=(string)($item['priority']??'');$subject=trim((string)($item['subject']??''));$action=trim((string)($item['action']??''));
   if(!$refs||!in_array($priority,['high','medium','low'],true)||$subject===''||$action==='')continue;
   preg_match_all('/\b[A-Z]{2,}-\d+\b/u',$subject.' '.$action,$matches);$codes=array_values(array_unique($matches[0]??[]));$supported=true;
   foreach($codes as$code){$found=false;foreach($refs as$ref){if(str_contains((string)($sourceById[$ref]['label']??''),$code)){$found=true;break;}}if(!$found){$supported=false;break;}}
   if(!$supported)continue;
   $out['recommended_actions'][]=['priority'=>$priority,'subject'=>mb_substr($subject,0,160),'action'=>mb_substr($action,0,500),'source_ids'=>$refs];
  }
  return$out;
 }
 private static function containsUnprovenCause(string$text):bool
 {
  $text=mb_strtolower($text);return(bool)preg_match('/có thể|có khả năng|rò rỉ|đường ống|hỏng thiết bị|tăng nhu cầu|thay đổi nhu cầu|nguyên nhân\s+(?:là|do)|\bdo\s+(?:tăng|thay đổi|hỏng|rò|sự cố)/u',$text);
 }
 private static function containsWaterOnlyCause(string$text):bool{return(bool)preg_match('/rò rỉ|đường ống/u',mb_strtolower($text));}
 private static function mentionsElectricity(string$text):bool{return(bool)preg_match('/\bđiện\b/u',mb_strtolower($text));} private function fingerprint(array$snapshot):string{unset($snapshot['generated_at']);return hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).'|'.self::LOGIC_VERSION.'|'.self::PROMPT_VERSION);}
}
