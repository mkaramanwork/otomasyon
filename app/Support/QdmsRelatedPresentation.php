<?php
namespace App\Support;
/** Pure presentation of already-authorized and snapshotted values. */
final class QdmsRelatedPresentation
{
    public static function selectRows(array $rows,array $fields,array $options): array
    {
        $sort=$options['sort']??'';$i=array_search($sort,$fields,true);
        if($sort!==''&&$i!==false){$dir=($options['direction']??'asc')==='desc'?-1:1;usort($rows,static fn($a,$b)=>$dir*strnatcasecmp((string)($a[$i]??''),(string)($b[$i]??'')));}
        $limit=(int)($options['limit']??0);return $limit>0?array_slice($rows,0,$limit):$rows;
    }
    public static function groups(array $block,string $value): ?array
    {
        $p=$block['table_design']['dynamic_rows']['presentation']??null;
        if(!is_array($p))return null;
        $headers=array_values($block['columns']??[]);if(!$headers)return null;
        $rows=[];foreach(preg_split('/\R/u',$value)?:[] as $line){if(trim($line)==='')continue;$rows[]=array_slice(array_pad(array_map('trim',explode('|',$line)),count($headers),''),0,count($headers));}
        if(!$rows){return match($p['empty']??'table'){'hide'=>[],'message'=>[['message'=>'Kayıt bulunamadı.']],default=>null};}
        $layout=$p['layout']??'rows';if($layout==='rows')return null;
        if($layout==='horizontal'){
            $out=[];foreach(array_chunk($rows,5) as $chunkIndex=>$chunk){$cols=['Alan'];foreach($chunk as $i=>$r)$cols[]='Kayıt '.($chunkIndex*5+$i+1);$matrix=[];foreach($headers as $i=>$h){$r=[$h];foreach($chunk as $item)$r[]=$item[$i]??'';$matrix[]=$r;}$out[]=['columns'=>$cols,'rows'=>$matrix];}return $out;
        }
        $out=[];foreach($rows as $i=>$row){$matrix=[];foreach($headers as $j=>$header)$matrix[]=[$header,$row[$j]??''];$out[]=['columns'=>['Alan','Kayıt '.($i+1)],'rows'=>$matrix,'pair'=>$layout==='cards'&&$i%2===0];}return $out;
    }
}
