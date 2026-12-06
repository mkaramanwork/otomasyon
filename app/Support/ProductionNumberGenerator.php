<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
class ProductionNumberGenerator
{
    // Call inside DB::transaction(). Unique key + row lock serializes same-year issuance.
    public static function next(string $kind, string $prefix): string
    {
        $year = (int) now()->format('Y');
        DB::table('production_number_sequences')->insertOrIgnore([
            'kind' => $kind, 'year' => $year, 'last_number' => 0,
        ]);
        $record = DB::table('production_number_sequences')
            ->where('kind', $kind)->where('year', $year)->lockForUpdate()->first();
        $next = ((int) $record->last_number) + 1;
        if ($next > 9999) throw new \RuntimeException('Yıllık numara kapasitesi doldu: '.$kind);
        DB::table('production_number_sequences')->where('kind', $kind)
            ->where('year', $year)->update(['last_number' => $next]);
        return substr((string) $year, -2) . '-' . $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
