<?php

namespace App\Services;

use App\Models\ProductionOrder;
use Illuminate\Support\Facades\DB;

/**
 * Generates a YYMMDD + 6 digit daily serial in the existing batch_number field.
 * Call from an open DB::transaction only.
 */
final class MkwepBatchNumber
{
    public static function next(): string
    {
        // Serialize all writers using an existing shared row, without schema changes.
        $lockRow = DB::table('production_lines')->orderBy('id')->lockForUpdate()->first(['id']);
        if (!$lockRow) {
            throw new \RuntimeException('Is emri numarasi icin once bir uretim hatti tanimlayin.');
        }
        $prefix = now()->format('ymd');
        $latest = ProductionOrder::query()
            ->where('batch_number', 'like', $prefix . '%')
            ->whereRaw('batch_number REGEXP ?', ['^' . $prefix . '[0-9]{6}$'])
            ->orderByDesc('batch_number')
            ->value('batch_number');
        $next = $latest ? ((int) substr($latest, -6)) + 1 : 1;
        if ($next > 999999) {
            throw new \RuntimeException('Gunluk is emri numarasi limiti asildi.');
        }
        return $prefix . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
