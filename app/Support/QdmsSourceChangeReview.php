<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;

/**
 * Read-only comparison. Does not mutate register rows, published content or PDF.
 * Registered sources are pulled using the same KYS scope as the document editor.
 */
final class QdmsSourceChangeReview
{
    public static function report(System $system, array $content): array
    {
        $bindings = is_array($content['source_bindings'] ?? null) ? $content['source_bindings'] : [];
        $blocks = is_array($content['blocks'] ?? null) ? $content['blocks'] : [];
        $values = is_array($content['values'] ?? null) ? $content['values'] : [];
        $validBlocks = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? '') === 'table') $validBlocks[(string)($block['id'] ?? '')] = true;
        }
        $output = [];
        foreach ($bindings as $blockId => $binding) {
            if (!isset($validBlocks[(string)$blockId]) || !is_array($binding) || !is_string($binding['key'] ?? null)) continue;
            $name = (string)($binding['name'] ?? $binding['key']);
            $item = ['block_id'=>(string)$blockId,'key'=>$binding['key'],'name'=>$name,
                'status'=>'ok','old_count'=>0,'new_count'=>0,'added'=>[],'removed'=>[],'changed'=>[],
                'added_count'=>0,'removed_count'=>0,'changed_count'=>0,'error'=>null,'live_preview'=>[],'source_kind'=>'bound'];
            try {
                $columns = $binding['columns'] ?? [];
                if (!is_array($columns) || !$columns) throw new \RuntimeException('Kaynak sütun tanımı eksik.');
                $source = QdmsSourceCatalog::get($system, $binding['key']);
                $indices = [];
                foreach ($columns as $column) {
                    $idx = array_search($column, $source['columns'], true);
                    if ($idx === false) throw new \RuntimeException('Kaynaktan kaldırılmış sütun: '.$column);
                    $indices[] = $idx;
                }
                // SourceCatalog applies the same normalization when creating the snapshot.
                $current = [];
                foreach ($source['rows'] as $row) {
                    $cells=[];
                    foreach ($indices as $idx) {
                        $value=(string)($row[$idx] ?? '');
                        $value = function_exists('mb_substr') ? mb_substr($value, 0, 120, 'UTF-8') : substr($value, 0, 120);
                        $cells[] = str_replace(["\r","\n","|"],[' ',' ','/'],$value);
                    }
                    $current[] = implode(' | ', $cells);
                }
                $previousText=(string)($values[$blockId] ?? '');
                $previous=$previousText==='' ? [] : explode("\n",str_replace("\r\n","\n",$previousText));
                $item['live_preview']=array_slice($current,0,15);
                $item['old_count']=count($previous);
                $item['new_count']=count($current);
                // A capped list cannot be safely imported as a complete controlled document.
                if (preg_match('/^register:([1-9][0-9]*)$/D', $binding['key'], $match)) {
                    $total=DB::table('qdms_live_register_rows')->where('register_id',(int)$match[1])->whereNull('deleted_at')->count();
                    if ($total>200) throw new \RuntimeException('Kaynak 200 satırı aşıyor. Bu görünüm eksik olacağı için kontrollü aktarım durduruldu.');
                }
                if (count($previous)>200) throw new \RuntimeException('Kaydedilmiş tablo 200 satır üstü; güvenli karşılaştırma yapılamıyor.');
                if ($current !== $previous) {
                    self::diff($previous,$current,$item);
                    if ($item['added_count'] || $item['removed_count'] || $item['changed_count']) $item['status']='changed';
                }
            } catch (\Throwable $exception) {
                $item['status']='error';
                $item['error']=$exception->getMessage();
            }
            $output[]=$item;
        }
        // A controlled LS/PL can also be built directly from a register snapshot.
        // That older path does not use source_bindings and needs independent detection.
        $registerSnapshot=is_array($content['live_register']??null)?$content['live_register']:null;
        if($registerSnapshot && (int)($registerSnapshot['register_id']??0)>0) {
            $registerId=(int)$registerSnapshot['register_id'];
            $item=['block_id'=>'','key'=>'register:'.$registerId,
                'name'=>'Kontrollü Liste / Plan: '.($registerSnapshot['code']??$registerId),
                'status'=>'ok','old_count'=>0,'new_count'=>0,'added'=>[],'removed'=>[],
                'changed'=>[],'added_count'=>0,'removed_count'=>0,'changed_count'=>0,
                'error'=>null,'live_preview'=>[],'source_kind'=>'controlled_register',
                'register_id'=>$registerId];
            try {
                $reg=DB::table('qdms_live_registers')->where('id',$registerId)
                    ->where('system_id',$system->id)->whereNull('deleted_at')->first();
                if(!$reg)throw new \RuntimeException('Kontrollü LS/PL kaynağı bu KYS içinde bulunamadı.');
                $columns=json_decode((string)$reg->columns,true);
                if(!is_array($columns))throw new \RuntimeException('Liste sütunları okunamadı.');
                $current=[];
                $rows=DB::table('qdms_live_register_rows')->where('register_id',$registerId)
                    ->whereNull('deleted_at')->orderBy('sort_order')->orderBy('id')->limit(251)->pluck('row_data');
                if($rows->count()>250)throw new \RuntimeException('Bu kontrollü LS/PL 250 satır sınırını aştı.');
                foreach($rows as $encoded){
                    $cells=json_decode((string)$encoded,true);
                    if(!is_array($cells))$cells=[];
                    $cells=array_slice(array_pad($cells,count($columns),''),0,count($columns));
                    $current[]=implode(' | ', array_map(static fn($v)=>str_replace(["\r","\n","|"],[' ',' ','/'],(string)$v),$cells));
                }
                $old=[];
                foreach(($content['blocks']??[]) as $block){
                    if(($block['type']??'')!=='table')continue;
                    $text=(string)($values[(string)($block['id']??'')]??'');
                    if($text!=='')array_push($old,...explode("\n",str_replace("\r\n","\n",$text)));
                }
                $item['old_count']=count($old);$item['new_count']=count($current);
                $item['live_preview']=array_slice($current,0,15);
                if($old!==$current){
                    self::diff($old,$current,$item);
                    if($item['added_count']||$item['removed_count']||$item['changed_count'])$item['status']='changed';
                }
            }catch(\Throwable $exception){$item['status']='error';$item['error']=$exception->getMessage();}
            $output[]=$item;
        }
        return $output;
    }

    private static function diff(array $old, array $new, array &$out): void
    {
        // A stable first-column key is used only when every key is nonempty and unique.
        // Otherwise compare multisets, not DB row IDs (rows are replaced at refresh).
        $oldMap=self::keyed($old);$newMap=self::keyed($new);
        if ($oldMap!==null && $newMap!==null) {
            foreach($newMap as $key=>$line) {
                if(!array_key_exists($key,$oldMap)) {$out['added_count']++; if(count($out['added'])<12)$out['added'][]=$line;}
                elseif($oldMap[$key]!==$line) {$out['changed_count']++; if(count($out['changed'])<12)$out['changed'][]=['before'=>$oldMap[$key],'after'=>$line];}
            }
            foreach($oldMap as $key=>$line) if(!array_key_exists($key,$newMap)) {$out['removed_count']++;if(count($out['removed'])<12)$out['removed'][]=$line;}
            return;
        }
        $oldCounts=array_count_values($old);$newCounts=array_count_values($new);
        foreach($newCounts as $line=>$count) {
            $diff=$count-($oldCounts[$line]??0);if($diff>0){$out['added_count']+=$diff;if(count($out['added'])<12)$out['added'][]=$line;}
        }
        foreach($oldCounts as $line=>$count) {
            $diff=$count-($newCounts[$line]??0);if($diff>0){$out['removed_count']+=$diff;if(count($out['removed'])<12)$out['removed'][]=$line;}
        }
        // Reordering alone is a presentation change; do not force a revision.
        if (!$out['added_count'] && !$out['removed_count']) $out['status']='ok';
    }
    private static function keyed(array $lines): ?array
    {
        $map=[];
        foreach ($lines as $line) {
            $key=trim(explode(' | ',$line,2)[0]);
            if($key==='' || array_key_exists($key,$map))return null;
            $map[$key]=$line;
        }
        return $map;
    }
    public static function changed(array $report): bool
    {
        foreach($report as $item)if($item['status']==='changed')return true;
        return false;
    }
    public static function errored(array $report): bool
    {
        foreach($report as $item)if($item['status']==='error')return true;
        return false;
    }
}
