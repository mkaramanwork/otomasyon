<?php
namespace App\Services\Vms;
use Illuminate\Support\Facades\Http;
final class PythonEngineService {
 public function calculate(string $algorithm,array $input): array {
  $token=(string)config('vms.engine_token'); if(strlen($token)<32) throw new \RuntimeException('VMS_ENGINE_TOKEN en az 32 karakter olmalıdır.');
  $response=Http::withToken($token)->acceptJson()->connectTimeout(3)->timeout(30)->post(rtrim(config('vms.engine_url'),'/').'/api/v1/calculate',['calculator'=>$algorithm,'input'=>$input]);
  if(!$response->successful()) throw new \RuntimeException('Python HTTP '.$response->status().': '.mb_substr(is_string($response->json('detail'))?$response->json('detail'):'Veri veya servis hatası',0,400));
  $out=$response->json(); if(!is_array($out)||($out['calculator']??null)!==$algorithm||($out['version']??null)!==config('vms_science.engine_version')||!is_array($out['metrics']??null)) throw new \RuntimeException('Motor çıktı sözleşmesi veya sürümü uyuşmuyor.');
  return $out;
 }
}
