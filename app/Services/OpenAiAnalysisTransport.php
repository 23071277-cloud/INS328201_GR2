<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
final class OpenAiAnalysisTransport implements AiAnalysisTransport
{
 public function provider():string{return 'openai';}
 public function model():string{return (string)config('ai.model','');}
 public function analyze(array $snapshot):array
 {
  $cfg=config('ai');$key=(string)$cfg['api_key'];$model=(string)$cfg['model'];
  if($key===''||$model==='')throw new RuntimeException('Chưa cấu hình AI_API_KEY hoặc AI_MODEL.');
  $schema=['type'=>'object','additionalProperties'=>false,'required'=>['summary','findings','recommended_actions','limitations'],'properties'=>[
   'summary'=>['type'=>'string','maxLength'=>800],
   'findings'=>['type'=>'array','maxItems'=>5,'items'=>['type'=>'object','additionalProperties'=>false,'required'=>['kind','text','source_ids'],'properties'=>['kind'=>['type'=>'string','enum'=>['fact','hypothesis','proposal']],'text'=>['type'=>'string','maxLength'=>700],'source_ids'=>['type'=>'array','minItems'=>1,'maxItems'=>10,'items'=>['type'=>'string']]]]],
   'recommended_actions'=>['type'=>'array','maxItems'=>5,'items'=>['type'=>'object','additionalProperties'=>false,'required'=>['priority','subject','action','source_ids'],'properties'=>['priority'=>['type'=>'string','enum'=>['high','medium','low']],'subject'=>['type'=>'string','maxLength'=>160],'action'=>['type'=>'string','maxLength'=>500],'source_ids'=>['type'=>'array','minItems'=>1,'maxItems'=>10,'items'=>['type'=>'string']]]]],
   'limitations'=>['type'=>'array','maxItems'=>8,'items'=>['type'=>'string','maxLength'=>400]]
  ]];
  $payload=['model'=>$model,'instructions'=>'Phân tích snapshot tiện ích bằng tiếng Việt. Chênh lệch và đối tượng đóng góp do backend tính là fact; source_id của chênh lệch không chứng minh nguyên nhân. Nguyên nhân chưa có bằng chứng là hypothesis; câu trộn dữ kiện với nguyên nhân phải tách hoặc gắn hypothesis. Không bắt buộc nêu nguyên nhân. Rò rỉ hoặc đường ống chỉ liên quan nước và chỉ tham chiếu nguồn nước. Mỗi căn được nêu trong hành động phải có source_id contributor đúng tiện ích; tách hành động điện và nước. Chỉ dùng source_id hợp lệ, không tự tính KPI, không bịa nguyên nhân và nêu hạn chế dữ liệu.','input'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'max_output_tokens'=>(int)$cfg['max_output_tokens'],'text'=>['format'=>['type'=>'json_schema','name'=>'utility_analysis','strict'=>true,'schema'=>$schema]]];
  $ch=curl_init((string)$cfg['endpoint']);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>(int)$cfg['timeout'],CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
  $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
  if($raw===false)throw AiTransportError::connection($err);if($code<200||$code>=300)throw AiTransportError::http($code,$raw);
  $response=json_decode($raw,true);$text=(string)($response['output'][0]['content'][0]['text']??'');$out=json_decode($text,true);
  if(!is_array($out))throw AiTransportError::invalidJson();
  return $out;
 }
}
