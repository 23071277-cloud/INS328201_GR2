<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
final class GeminiAnalysisTransport implements AiAnalysisTransport
{
 public function provider():string{return 'gemini';}
 public function model():string{return(string)config('ai.model','');}
 public function analyze(array$snapshot):array
 {
  $cfg=config('ai');$key=(string)$cfg['api_key'];$model=(string)$cfg['model'];
  if($key===''||$model==='')throw new RuntimeException('Chưa cấu hình AI_API_KEY hoặc AI_MODEL cho Gemini.');
  $modelResource=str_starts_with($model,'models/')?$model:'models/'.$model;$modelResource=implode('/',array_map('rawurlencode',explode('/',$modelResource)));$url=rtrim((string)$cfg['endpoint'],'/').'/'.$modelResource.':generateContent';
  $payload=['systemInstruction'=>['parts'=>[['text'=>self::instructions()]]],'contents'=>[['role'=>'user','parts'=>[['text'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]]]],'generationConfig'=>['maxOutputTokens'=>(int)$cfg['max_output_tokens'],'responseMimeType'=>'application/json','responseJsonSchema'=>self::schema()]];
  $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>(int)$cfg['timeout'],CURLOPT_HTTPHEADER=>['x-goog-api-key: '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
  $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
  if($raw===false)throw AiTransportError::connection($error);if($code<200||$code>=300)throw AiTransportError::http($code,$raw);
  $response=json_decode($raw,true);if(!is_array($response))throw AiTransportError::invalidJson();$text=(string)($response['candidates'][0]['content']['parts'][0]['text']??'');$result=json_decode($text,true);if(!is_array($result))throw AiTransportError::invalidJson();return$result;
 }
 private static function instructions():string
 {
  return 'Phân tích snapshot tiện ích bằng tiếng Việt. Tóm tắt tối đa hai câu, nêu điểm đáng chú ý thực tế. Chỉ chọn tối đa ba đến năm phát hiện có ý nghĩa, không cần đủ số lượng. Không tạo phát hiện chỉ lặp lại KPI tổng khi snapshot đã có biến động, đối tượng đóng góp, baseline, mục tiêu hoặc hạn chế đáng chú ý. Mỗi phát hiện và hành động phải tham chiếu source_id hợp lệ và giải thích vì sao cần chú ý. Không tự tính KPI; số và đơn vị do server hiển thị từ source_id. Đề xuất phải cụ thể theo bằng chứng, không dùng lời khuyên chung chung. Chênh lệch và đối tượng đóng góp do backend tính là fact. Source_id của chênh lệch chỉ chứng minh số liệu, không chứng minh nguyên nhân. Nguyên nhân chưa có bằng chứng phải là hypothesis; nếu một finding trộn dữ kiện với nguyên nhân chưa chứng minh thì tách thành hai finding hoặc gắn toàn bộ là hypothesis. Dùng cụm mức tăng tiêu thụ, không dùng từ tăng trưởng. Không bắt buộc đề xuất nguyên nhân khi thiếu bằng chứng. Rò rỉ hoặc đường ống chỉ được nêu cho nước và chỉ tham chiếu nguồn nước, không dùng giải thích chung cho điện và nước. Khi nêu tên căn trong hành động, phải gắn source_id contributor đúng tiện ích cho từng căn; nên tách một hành động điện và một hành động nước. Mọi biến động lớn chỉ được gắn là cần xác minh nguyên nhân; kiểm tra độ bao phủ và dữ liệu đầu vào trước, không kết luận rò rỉ hoặc bịa nguyên nhân. Nêu rõ hạn chế khi thiếu dữ liệu. Phân biệt fact, hypothesis và proposal.';
 } private static function schema():array{return['type'=>'object','additionalProperties'=>false,'required'=>['summary','findings','recommended_actions','limitations'],'properties'=>['summary'=>['type'=>'string','maxLength'=>800],'findings'=>['type'=>'array','maxItems'=>5,'items'=>['type'=>'object','additionalProperties'=>false,'required'=>['kind','text','source_ids'],'properties'=>['kind'=>['type'=>'string','enum'=>['fact','hypothesis','proposal']],'text'=>['type'=>'string','maxLength'=>700],'source_ids'=>['type'=>'array','minItems'=>1,'maxItems'=>10,'items'=>['type'=>'string']]]]],'recommended_actions'=>['type'=>'array','maxItems'=>5,'items'=>['type'=>'object','additionalProperties'=>false,'required'=>['priority','subject','action','source_ids'],'properties'=>['priority'=>['type'=>'string','enum'=>['high','medium','low']],'subject'=>['type'=>'string','maxLength'=>160],'action'=>['type'=>'string','maxLength'=>500],'source_ids'=>['type'=>'array','minItems'=>1,'maxItems'=>10,'items'=>['type'=>'string']]]]],'limitations'=>['type'=>'array','maxItems'=>8,'items'=>['type'=>'string','maxLength'=>400]]]];}
}
