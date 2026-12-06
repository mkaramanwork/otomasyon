<?php
namespace App\Support;
/** Read-only named-route registry; no module screen or permission changes. */
final class QdmsFormModules
{
    public static function validateChange(array $page,array $previous=[]): void
    {
        $key=(string)($page['form_context']['module']??'');
        if($key!=='' && $key!==($previous['form_context']['module']??'') && !array_key_exists($key,self::options()))
            throw \Illuminate\Validation\ValidationException::withMessages(['form'=>'Tanımlı modül seçin.']);
    }
    public static function options(): array
    {
        $labels=['equipment'=>'Cihaz Yönetimi','personnel'=>'Personel Yönetimi','suppliers'=>'Tedarikçi Yönetimi','production_orders'=>'Üretim Emirleri','products'=>'Ürünler','customers'=>'Müşteriler','inventories'=>'Stok Yönetimi','samples'=>'Numune Yönetimi','quality-checks'=>'Kalite Kontrol'];
        $out=[];
        if(function_exists('config'))foreach((array)config('mkwep_access.modules',[]) as $key=>$module){if(is_string($key)&&preg_match('/^[A-Za-z0-9_-]+$/D',$key)&&$key!=='qdms')$out[$key]=is_array($module)?(string)($module['label']??$module['name']??$labels[$key]??$key):($labels[$key]??$key);}
        foreach (app('router')->getRoutes() as $route) {
            $name=(string)$route->getName();
            if (!in_array('GET',$route->methods(),true)||!preg_match('/^([A-Za-z0-9_-]+)\.index$/D',$name,$m)) continue;
            $key=$m[1];
            if(in_array($key,['users','reports','documents'],true)) continue;
            $out[$key]=$labels[$key]??$key;
        }
        asort($out,SORT_NATURAL|SORT_FLAG_CASE);
        return $out;
    }
}
