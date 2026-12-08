<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/bootstrap.php';
$config=config('ai');$key=(string)($config['api_key']??'');$endpoint=rtrim((string)($config['endpoint']??''),'/');
if($key===''||$endpoint===''){fwrite(STDERR,'Gemini configuration is incomplete.'.PHP_EOL);exit(2);}
$url=$endpoint.'/models?pageSize=1000';$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>['x-goog-api-key: '.$key,'Accept: application/json']]);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
if($raw===false){fwrite(STDERR,'ListModels connection failed'.($error!==''?' (transport)':'').PHP_EOL);exit(3);}if($status<200||$status>=300){$data=json_decode($raw,true);$type=(string)($data['error']['status']??'UNKNOWN');fwrite(STDERR,'ListModels HTTP '.$status.' '.$type.PHP_EOL);exit(4);}
$data=json_decode($raw,true);if(!is_array($data)){fwrite(STDERR,'ListModels returned invalid JSON.'.PHP_EOL);exit(5);}
$models=[];foreach((array)($data['models']??[])as$model){$methods=array_map('strval',(array)($model['supportedGenerationMethods']??[]));if(in_array('generateContent',$methods,true))$models[]=['name'=>(string)($model['name']??''),'display_name'=>(string)($model['displayName']??''),'methods'=>$methods];}
echo json_encode(['http_status'=>$status,'generate_content_models'=>$models],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
