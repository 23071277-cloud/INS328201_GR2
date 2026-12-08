<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Services\AiAnalysisTransport;
use App\Services\AiUtilityReportService;
final class FakeAiTransport implements AiAnalysisTransport
{
 public function provider():string{return 'fake';}
 public function model():string{return 'fake-test';}
 public function analyze(array$snapshot):array{return[
  'summary'=>'Tóm tắt kiểm thử',
  'findings'=>[
   ['kind'=>'fact','text'=>'Mức tăng điện do backend xác định cần được kiểm tra dữ liệu đầu vào.','source_ids'=>['metric.change.previous.dien']],
   ['kind'=>'fact','text'=>'Mức tăng điện có thể do thay đổi nhu cầu sử dụng.','source_ids'=>['metric.change.previous.dien']],
   ['kind'=>'fact','text'=>'Điện và nước tăng có thể do rò rỉ đường ống.','source_ids'=>['metric.change.previous.dien','metric.change.previous.nuoc']],
   ['kind'=>'fact','text'=>'Nguồn giả không tồn tại.','source_ids'=>['invalid']],
  ],
  'recommended_actions'=>[
   ['priority'=>'high','subject'=>'Kiểm tra AL-107 và AL-103','action'=>'Đối chiếu AL-107 và AL-103.','source_ids'=>['metric.contributor.dien.apartment.33']],
   ['priority'=>'high','subject'=>'Kiểm tra điện AL-107 và AL-103','action'=>'Đối chiếu hai căn theo dữ liệu nguồn.','source_ids'=>['metric.contributor.dien.apartment.33','metric.contributor.dien.apartment.29']],
   ['priority'=>'medium','subject'=>'Kiểm tra nước AL-102, AL-104 và AL-110','action'=>'Đối chiếu chỉ số nước của từng căn.','source_ids'=>['metric.contributor.nuoc.apartment.28','metric.contributor.nuoc.apartment.30','metric.contributor.nuoc.apartment.36']],
  ],
  'limitations'=>['Fake transport, không gọi API thật'],
 ];}
}
$snapshot=['sources'=>[
 ['source_id'=>'metric.change.previous.dien','type'=>'metric','url'=>'/reports/utility','label'=>'Biến động điện'],
 ['source_id'=>'metric.change.previous.nuoc','type'=>'metric','url'=>'/reports/utility','label'=>'Biến động nước'],
 ['source_id'=>'metric.contributor.dien.apartment.33','type'=>'metric','url'=>'/reports/utility','label'=>'Căn AL-107 — biến động điện'],
 ['source_id'=>'metric.contributor.dien.apartment.29','type'=>'metric','url'=>'/reports/utility','label'=>'Căn AL-103 — biến động điện'],
 ['source_id'=>'metric.contributor.nuoc.apartment.28','type'=>'metric','url'=>'/reports/utility','label'=>'Căn AL-102 — biến động nước'],
 ['source_id'=>'metric.contributor.nuoc.apartment.30','type'=>'metric','url'=>'/reports/utility','label'=>'Căn AL-104 — biến động nước'],
 ['source_id'=>'metric.contributor.nuoc.apartment.36','type'=>'metric','url'=>'/reports/utility','label'=>'Căn AL-110 — biến động nước'],
]];
$fake=new FakeAiTransport();$service=new AiUtilityReportService($fake);$method=new ReflectionMethod($service,'validate');$method->setAccessible(true);$result=$method->invoke($service,$fake->analyze($snapshot),$snapshot);
$ok=count($result['findings'])===2
 && $result['findings'][0]['kind']==='fact'
 && $result['findings'][1]['kind']==='hypothesis'
 && count($result['recommended_actions'])===2
 && count($result['recommended_actions'][0]['source_ids'])===2
 && count($result['recommended_actions'][1]['source_ids'])===3;
if(!$ok){fwrite(STDERR,'FAIL AI semantic/source validation'.PHP_EOL);fwrite(STDERR,json_encode($result,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL);exit(1);}echo 'PASS fake AI semantic classification, utility isolation and apartment source validation'.PHP_EOL;