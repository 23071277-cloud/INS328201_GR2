<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
final class AiTransportError
{
 public static function connection(string $error):RuntimeException{return new RuntimeException(stripos($error,'timed out')!==false?'AI transport timeout.':'AI transport connection failed.');}
 public static function http(int $status,string $raw):RuntimeException{$data=json_decode($raw,true);$detail=(string)($data['error']['status']??$data['error']['type']??$data['error']['message']??'');$detail=preg_replace('/(?:key|token|secret|authorization)\s*[:=]\s*\S+/i','[redacted]',$detail)??'';$detail=mb_substr(trim(preg_replace('/[\r\n\t]+/',' ',$detail)??''),0,120);return new RuntimeException('AI HTTP '.$status.($detail!==''?' ('.$detail.')':'').'.');}
 public static function invalidJson():RuntimeException{return new RuntimeException('AI returned invalid JSON.');}
 public static function invalidSchema():RuntimeException{return new RuntimeException('AI response does not match the required schema or source references.');}
}
