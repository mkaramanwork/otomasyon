<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\System;
use App\Support\{QdmsAccess,QdmsSourceCatalog};
use Illuminate\Http\Request;

class SourceController extends Controller
{
    public function index(Request $request,System $system)
    {
        QdmsAccess::check($system);
        $request->validate(['source'=>'nullable|string|max:100']);
        if($request->query('v401')!==null){
            QdmsAccess::check($system,'edit');
            $v=$request->validate(['v401'=>'required|in:choices,exact,contexts,context,catalog,read,full','source'=>'nullable|string|max:100','field'=>'nullable|string|max:100','label'=>'nullable|string|max:100','term'=>'nullable|string|max:120','value'=>'nullable|string|max:120','page'=>'nullable|integer|min:1|max:100000']);
            $key=$v['source']??'';$field=$v['field']??'';$value=$v['value']??'';
            $dynamic=\App\Support\QdmsDynamicSourceCatalog::class;$read=\App\Support\QdmsEditorRead::class;
            if($v['v401']==='catalog'){
                $result=['sources'=>\App\Support\QdmsStudioRead::catalog($system)];
            }elseif($v['v401']==='read'){
                $result=\App\Support\QdmsStudioRead::source($system,$key);
            }elseif($v['v401']==='full'){
                $src=\App\Support\QdmsStudioRead::source($system,$key);
                if(!empty($src['direct'])) {
                    abort_unless(str_starts_with($key,'join:'),422,'Bu kaynak için dinamik tablo bağlantısı tanımlayın.');
                    $result=QdmsSourceCatalog::get($system,$key);
                } else {
                    $full=$read::all($system,$key,200);
                    $result=str_starts_with($key,'register:')?$full:$src;
                }
            }elseif($v['v401']==='contexts'){
                $dynamic::authorize($system);
                $result=['sources'=>array_values(array_filter($dynamic::sources($system),static fn($s)=>str_starts_with($s['key'],'context:')))];
            }elseif($v['v401']==='context'){
                $dynamic::authorize($system);
                abort_unless(str_starts_with($key,'context:'),422);
                $result=$value===''?$dynamic::describe($system,$key):$dynamic::editorContext($system,$key,$value);
            }elseif($v['v401']==='choices'){
                $args=[$system,$key,$field,$v['label']??$field,$v['term']??'',(int)($v['page']??1)];
                $result=\App\Support\QdmsStudioRead::isDynamic($key)?$dynamic::editorChoices(...$args):$read::choices(...$args);
            }else{
                abort_unless($value!=='',422,'Kayit anahtari gerekli.');
                if(\App\Support\QdmsStudioRead::isDynamic($key)){
                    $dynamic::authorize($system);
                    $meta=$dynamic::describe($system,$key);
                    $columns=array_column(array_filter($meta['columns'],static fn($c)=>!$c['locked']),'key');
                    // Projection is checked against the authorized source fields.
                    $chosen=$request->validate(['columns'=>'nullable|array','columns.*'=>'string|max:100'])['columns']??$columns;
                    $result=['key'=>$key,'name'=>$meta['name'],'columns'=>$chosen,'rows'=>$dynamic::studioExact($system,$key,$chosen,$field,$value)];
                }else $result=$read::exact($system,$key,$field,$value,200);
            }
            return response()->json($result)->header('Cache-Control','private, no-store');
        }
        $source=trim((string)$request->query('source',''));
        $result=$source==='' ? ['sources'=>QdmsSourceCatalog::list($system)] : QdmsSourceCatalog::get($system,$source);
        return response()->json($result)->header('Cache-Control','private, no-store');
    }
}
