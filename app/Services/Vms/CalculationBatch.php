<?php
namespace App\Services\Vms;
/** Private, short-lived, server-side continuation state. Never accepts client results. */
final class CalculationBatch {
 private const TTL=900;
 private const MAX_BYTES=67108864;
 private $handle;
 private array $data;
 private bool $closed=false;
 private function __construct(private string $path,public readonly string $token,$handle,array $data){$this->handle=$handle;$this->data=$data;}
 public static function open(string $dir,?string $token,string $fingerprint):self {
  if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Geçici hesaplama dizini açılamadı.');
  $fresh=$token===null;
  if($fresh){self::cleanup($dir);$token=bin2hex(random_bytes(16));}
  if(!preg_match('/^[a-f0-9]{32}$/D',$token))throw new \RuntimeException('Geçersiz hesaplama oturumu.');
  $path=$dir.DIRECTORY_SEPARATOR.$token.'.json';$h=@fopen($path,$fresh?'x+b':'r+b');
  if(!$h)throw new \RuntimeException('Hesaplama oturumu bulunamadı; yeniden hesaplayın.');
  if(!flock($h,LOCK_EX|LOCK_NB)){fclose($h);throw new \RuntimeException('Bu hesaplama oturumu işleniyor.');}
  try{
   if($fresh){@chmod($path,0600);$state=['fingerprint'=>$fingerprint,'updated'=>time(),'offset'=>0,'results'=>[],'outputs'=>[]];}
   else{$stat=fstat($h);if(($stat['size']??0)>self::MAX_BYTES)throw new \RuntimeException('Hesaplama oturumu boyutu aşıldı.');$state=json_decode(stream_get_contents($h),true,512,JSON_THROW_ON_ERROR);if(!is_array($state)||!hash_equals((string)($state['fingerprint']??''),$fingerprint)||time()-(int)($state['updated']??0)>self::TTL)throw new \RuntimeException('Hesaplama verisi değişti veya oturum süresi doldu. Yeniden hesaplayın.');}
   return new self($path,$token,$h,$state);
  }catch(\Throwable $e){flock($h,LOCK_UN);fclose($h);if($fresh)@unlink($path);throw $e;}
 }
 public function state():array{return $this->data;}
 public function checkpoint(int $offset,array $results,array $outputs):void{
  if($offset!==count($results)||$offset!==count($outputs))throw new \RuntimeException('Hesaplama oturumu sıra hatası.');
  $this->data['offset']=$offset;$this->data['results']=$results;$this->data['outputs']=$outputs;$this->data['updated']=time();$json=json_encode($this->data,JSON_THROW_ON_ERROR);
  if(strlen($json)>self::MAX_BYTES)throw new \RuntimeException('Geçici hesaplama boyutu sunucu limitini aştı; veri planını bölün.');
  rewind($this->handle);if(!ftruncate($this->handle,0))throw new \RuntimeException('Hesaplama oturumu yazılamadı.');$pos=0;$len=strlen($json);while($pos<$len){$n=fwrite($this->handle,substr($json,$pos));if($n===false||$n===0)throw new \RuntimeException('Hesaplama oturumu yazılamadı.');$pos+=$n;}if(!fflush($this->handle))throw new \RuntimeException('Hesaplama oturumu yazılamadı.');
 }
 public function close(bool $delete=false):void{if($this->closed)return;$this->closed=true;flock($this->handle,LOCK_UN);fclose($this->handle);if($delete)@unlink($this->path);}
 public function __destruct(){$this->close();}
 private static function cleanup(string $dir):void{foreach(array_slice(glob($dir.DIRECTORY_SEPARATOR.'*.json')?:[],0,200) as $p){if(!preg_match('/^[a-f0-9]{32}\.json$/D',basename($p))||@filemtime($p)>time()-self::TTL)continue;$h=@fopen($p,'r+b');if(!$h)continue;$ok=flock($h,LOCK_EX|LOCK_NB);if($ok)flock($h,LOCK_UN);fclose($h);if($ok)@unlink($p);}}
}
