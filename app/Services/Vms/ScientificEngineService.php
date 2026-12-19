<?php
namespace App\Services\Vms;
use App\Models\VmsSetting;
final class ScientificEngineService {
 public static function selected():string {return (VmsSetting::find('general')?->value['scientific_engine']??'php')==='python'?'python':'php';}
 public function calculate(string $algorithm,array $input):array {
  if(self::selected()==='php'){require_once __DIR__.'/NativeEngine.php';return (new NativeEngine())->calculate($algorithm,$input);}
  require_once __DIR__.'/PythonEngineService.php';$out=(new PythonEngineService())->calculate($algorithm,$input);$out['engine']='python';return $out;
 }
}
