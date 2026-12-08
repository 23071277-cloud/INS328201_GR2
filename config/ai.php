<?php
declare(strict_types=1);
use App\Core\Env;
$driver=(string)Env::get('AI_DRIVER','disabled');
return [
 'driver'=>$driver,
 'api_key'=>(string)Env::get('AI_API_KEY',''),
 'model'=>(string)Env::get('AI_MODEL',''),
 'endpoint'=>(string)Env::get('AI_ENDPOINT',$driver==='gemini'?'https://generativelanguage.googleapis.com/v1beta':'https://api.openai.com/v1/responses'),
 'timeout'=>max(5,(int)Env::get('AI_TIMEOUT',30)),
 'max_output_tokens'=>max(300,min(3000,(int)Env::get('AI_MAX_OUTPUT_TOKENS',1200))),
 // Energy AI Assistant (agent Gemini + function calling). Tắt mặc định; chỉ hoạt động khi AI_DRIVER=gemini.
 'agent'=>[
  'enabled'=>filter_var(Env::get('AI_AGENT_ENABLED','false'),FILTER_VALIDATE_BOOLEAN),
  'model'=>(string)Env::get('AI_AGENT_MODEL',(string)Env::get('AI_MODEL','')),
  'fallback_model'=>(string)Env::get('AI_FALLBACK_MODEL',''),
  'max_steps'=>max(1,min(10,(int)Env::get('AI_AGENT_MAX_STEPS',6))),
  'max_tool_calls'=>max(1,min(30,(int)Env::get('AI_AGENT_MAX_TOOL_CALLS',12))),
  'max_output_tokens'=>max(256,min(8192,(int)Env::get('AI_AGENT_MAX_OUTPUT_TOKENS',2048))),
  'history_turns'=>max(0,min(20,(int)Env::get('AI_AGENT_HISTORY_TURNS',8))),
  'tool_result_chars'=>max(2000,min(60000,(int)Env::get('AI_AGENT_TOOL_RESULT_CHARS',14000))),
  'rate_limit'=>max(1,(int)Env::get('AI_AGENT_RATE_LIMIT',20)),
  'rate_window_seconds'=>max(60,(int)Env::get('AI_AGENT_RATE_WINDOW',600)),
  'retries'=>max(0,min(4,(int)Env::get('AI_AGENT_RETRIES',2))),
  'timeout'=>max(15,min(300,(int)Env::get('AI_AGENT_TIMEOUT',90))),
  'storage_dir'=>(string)Env::get('AI_AGENT_STORAGE_DIR',''),
  'endpoint'=>(string)Env::get('AI_AGENT_ENDPOINT',$driver==='gemini'?(string)Env::get('AI_ENDPOINT','https://generativelanguage.googleapis.com/v1beta'):'https://generativelanguage.googleapis.com/v1beta'),
 ],
];
