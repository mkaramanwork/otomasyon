<?php

namespace App\Support;

use App\Models\Qdms\{System,DocumentType,Template};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Default editable starting points, not ISO-mandated templates. Does not overwrite existing types or templates. */
final class QdmsPresetCatalog
{
    public static function definitions(): array
    {
        return [
            'PR'=>['name'=>'Prosedür','template'=>'Prosedür Şablonu','blocks'=>[
                ['heading',1,'AMAÇ'],['paragraph',''],['heading',1,'KAPSAM'],['paragraph',''],
                ['heading',1,'SORUMLULUKLAR'],['paragraph',''],['heading',1,'UYGULAMA'],
                ['heading',2,'İşlem Adımları'],['paragraph',''],['heading',1,'İLGİLİ KAYITLAR'],
                ['table',['Doküman No','Kayıt / Referans'],[]],['heading',1,'REVİZYON GEÇMİŞİ'],
                ['table',['Revizyon','Gerekçe','Tarih'],[]],
            ]],
            'TL'=>['name'=>'Talimat','template'=>'Talimat Şablonu','blocks'=>[
                ['heading',1,'AMAÇ'],['paragraph',''],['heading',1,'KULLANIM ALANI'],['paragraph',''],
                ['heading',1,'GÜVENLİK VE HAZIRLIK'],['paragraph',''],['heading',1,'UYGULAMA ADIMLARI'],
                ['ordered_list',['1. Adım','2. Adım']],['heading',1,'KONTROL NOKTALARI'],
                ['table',['Kontrol','Kriter','Kayıt'],[]],
            ]],
            'FR'=>['name'=>'Form','template'=>'Doldurulabilir Form Şablonu','blocks'=>[
                ['heading',1,'FORM BİLGİLERİ'],['field','kayit_tarihi','Kayıt tarihi','date'],
                ['field','ilgili_personel','İlgili personel','text'],
                ['field','islem_aciklamasi','İşlem açıklaması','textarea'],
                ['field','kontrol_edildi','Kontrol edildi','checkbox'],
                ['heading',1,'KAYIT TABLOSU'],['table',['Sıra','İşlem / Ölçüm','Sonuç'],[]],
            ]],
            'LS'=>['name'=>'Liste','template'=>'Dinamik Liste Şablonu','blocks'=>[
                ['heading',1,'LİSTE KAPSAMI'],['paragraph',''],
                ['heading',1,'LİSTE KAYITLARI'],['table',['Kod','Açıklama','Revizyon','Durum'],[]],
            ]],
            'PL'=>['name'=>'Plan','template'=>'Faaliyet / Takvim Planı Şablonu','blocks'=>[
                ['heading',1,'PLANIN AMACI'],['paragraph',''],
                ['heading',1,'FAALİYET TAKVİMİ'],['table',['Faaliyet','Sorumlu','Hedef Tarih','Durum','Gerçekleşme'],[]],
                ['heading',1,'İZLEME VE DEĞERLENDİRME'],['paragraph',''],
            ]],
            'KEK'=>['name'=>'Kalite El Kitabı','template'=>'Kalite El Kitabı Madde Ağacı','blocks'=>[
                ['heading',1,'GENEL BİLGİLER'],['paragraph',''],
                ['heading',1,'KAPSAM VE YÖNETİM SİSTEMİ'],['paragraph',''],
                ['heading',1,'STANDART MADDELERİ'],['paragraph','Kaynak prosedürler El Kitapları ekranından sürüm sabitlenerek derlenir.'],
            ]],
            'LEK'=>['name'=>'Laboratuvar El Kitabı','template'=>'Laboratuvar El Kitabı Madde Ağacı','blocks'=>[
                ['heading',1,'LABORATUVARIN KAPSAMI'],['paragraph',''],
                ['heading',1,'ISO/IEC 17025:2017 MADDELERİ'],
                ['paragraph','Madde ağacı El Kitapları ekranından kaynak prosedürler seçilerek derlenir.'],
            ]],
        ];
    }

    private static function toBlock(array $input): array
    {
        $block = ['id'=>(string) Str::uuid(),'type'=>$input[0]];
        switch ($input[0]) {
            case 'heading': $block['level']=$input[1]; $block['text']=$input[2]; break;
            case 'paragraph': $block['text']=$input[1]; break;
            case 'field':
                $block += ['key'=>$input[1],'label'=>$input[2],'field_type'=>$input[3], 'required'=>false,'options'=>[]];
                break;
            case 'table': $block['columns']=$input[1]; $block['rows']=$input[2]; break;
            case 'ordered_list':
                $block['items']=array_map(fn($x)=>['text'=>$x,'level'=>0],$input[1]); break;
        }
        return $block;
    }

    public static function install(System $system): array
    {
        $counts=['types'=>0,'templates'=>0,'skipped'=>[]];
        DB::transaction(function() use($system,&$counts) {
            foreach (self::definitions() as $code=>$def) {
                $type=DocumentType::withTrashed()->where('system_id',$system->id)->where('code',$code)->first();
                if ($type && $type->trashed()) { $counts['skipped'][]=$code.' (tür arşivde)'; continue; }
                if (!$type) {
                    $type=DocumentType::create([
                        'system_id'=>$system->id,'code'=>$code,'name'=>$def['name'],
                        'number_prefix'=>$code,'settings'=>['qdms_default_kind'=>$code],
                    ]);
                    $counts['types']++;
                }
                $key='QDMS-BASE-'.$code;
                if (Template::withTrashed()->where('system_id',$system->id)->where('code',$key)->exists()) {
                    $counts['skipped'][]=$code.' (şablon zaten tanımlı)'; continue;
                }
                $template=Template::create([
                    'system_id'=>$system->id,'type_id'=>$type->id,'code'=>$key,
                    'name'=>$def['template'],'status'=>'draft','current_version'=>1,
                    'created_by'=>auth()->id(),
                ]);
                $blocks=array_map([self::class,'toBlock'],$def['blocks']);
                $body=['format'=>'blocks_v1','blocks'=>$blocks];
                $template->versions()->create([
                    'version_no'=>1,'state'=>'draft',
                    'header_schema'=>['logo'=>true,'title'=>true,'document_no'=>true,'revision'=>true,'publish_date'=>true],
                    'body_schema'=>$body,
                    'footer_schema'=>['page_number'=>true,'approvals'=>true],
                    'page_schema'=>['size'=>'A4','orientation'=>'portrait'],
                    'field_schema'=>QdmsTemplateSchema::fields(['blocks'=>$blocks]),
                    'created_by'=>auth()->id(),
                ]);
                $counts['templates']++;
                QdmsControl::audit($system,'template',$template->id,'preset_template_created',['type_code'=>$code]);
            }
        });
        return $counts;
    }
}
