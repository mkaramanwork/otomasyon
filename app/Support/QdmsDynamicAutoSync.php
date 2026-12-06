<?php
namespace App\Support;

use App\Models\Qdms\System;
use Illuminate\Support\Facades\DB;

/**
 * Synchronise bound operational registers, never controlled document versions.
 * No schema changes. Each KYS is scoped independently.
 */
final class QdmsDynamicAutoSync
{
    public static function all(System $system, string $reason = 'Kaynak degisikligi kontrolu'): array
    {
        $result = ['checked'=>0, 'updated'=>0, 'unchanged'=>0, 'errors'=>[]];
        $bindings = DB::table('qdms_dynamic_bindings as b')
            ->join('qdms_live_registers as r', 'r.id', '=', 'b.register_id')
            ->where('r.system_id', $system->id)->whereNull('r.deleted_at')
            ->where('r.source_key', 'dynamic_catalog')
            ->orderBy('b.register_id')
            ->get(['b.register_id']);
        foreach ($bindings as $binding) {
            ++$result['checked'];
            try {
                $status = self::one($system, (int)$binding->register_id, $reason);
                ++$result[$status];
            } catch (\Throwable $e) {
                $result['errors'][] = 'Liste #'.$binding->register_id.': '.$e->getMessage();
            }
        }
        return $result;
    }

    public static function one(System $system, int $id, string $reason = 'Kaynak degisikligi'): string
    {
        return DB::transaction(function () use ($system, $id, $reason) {
            $register = DB::table('qdms_live_registers')->where('id', $id)
                ->where('system_id', $system->id)->whereNull('deleted_at')
                ->lockForUpdate()->first();
            if (!$register || $register->source_key !== 'dynamic_catalog') {
                throw new \RuntimeException('Bu KYS icin aktif dinamik liste bulunamadi.');
            }
            $binding = DB::table('qdms_dynamic_bindings')->where('register_id', $id)->first();
            if (!$binding) throw new \RuntimeException('Kaynak eslestirmesi bulunamadi.');
            if ($binding->source_key === 'register:'.$id) throw new \RuntimeException('Kendi kaynagina baglanti engellendi.');
            $map = json_decode((string)$binding->field_map, true);
            if (!is_array($map) || count($map)<2) {
                throw new \RuntimeException('Gecersiz alan eslestirmesi.');
            }
            $fields = [];
            foreach ($map as $field) {
                if (!is_array($field) || !is_string($field['source']??null) || $field['source']==='') {
                    throw new \RuntimeException('Gecersiz kaynak sutunu.');
                }
                $fields[] = $field['source'];
            }
            $existing = DB::table('qdms_live_register_rows')->where('register_id', $id)
                ->whereNull('deleted_at')->orderBy('sort_order')->orderBy('id')
                ->pluck('row_data')->map(static function ($value) {
                    $decoded = json_decode((string)$value, true);
                    return is_array($decoded) ? array_values($decoded) : [];
                })->all();
            $incoming = [];
            QdmsDynamicSourceCatalog::streamRows($system, (string)$binding->source_key, $fields,
                static function (array $batch) use (&$incoming) {
                    foreach ($batch as $row) {
                        // Guard against accidental huge data pulls on an HTTP request.
                        if (count($incoming)>=10000) throw new \RuntimeException('10000 satir ustu kaynak: zamanlanmis toplu aktarim gereklidir.');
                        $incoming[] = array_values($row);
                    }
                });
            $now = now();
            if ($incoming === $existing) {
                DB::table('qdms_dynamic_bindings')->where('register_id', $id)
                    ->update(['last_synced_at'=>$now,'last_row_count'=>count($incoming)]);
                return 'unchanged';
            }
            DB::table('qdms_live_register_rows')->where('register_id', $id)->whereNull('deleted_at')
                ->update(['deleted_at'=>$now,'updated_at'=>$now,'updated_by'=>auth()->id()]);
            foreach (array_chunk($incoming, 100) as $chunkNo => $chunk) {
                $payload=[];
                foreach ($chunk as $offset=>$row) {
                    $payload[]=[
                        'register_id'=>$id,
                        'row_data'=>json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'sort_order'=>$chunkNo*100+$offset+1,
                        'created_by'=>auth()->id(), 'updated_by'=>auth()->id(),
                        'created_at'=>$now,'updated_at'=>$now,
                    ];
                }
                DB::table('qdms_live_register_rows')->insert($payload);
            }
            DB::table('qdms_dynamic_bindings')->where('register_id', $id)->update([
                'last_synced_at'=>$now,'last_row_count'=>count($incoming),
                'updated_at'=>$now,'updated_by'=>auth()->id(),
            ]);
            DB::table('qdms_live_registers')->where('id', $id)->update([
                'updated_at'=>$now,'updated_by'=>auth()->id(),
            ]);
            QdmsControl::audit($system, 'live_register', $id, 'dynamic_source_auto_refreshed', [
                'source_key'=>$binding->source_key,
                'previous_rows'=>count($existing), 'new_rows'=>count($incoming), 'reason'=>$reason,
            ]);
            return 'updated';
        }, 3);
    }
}
