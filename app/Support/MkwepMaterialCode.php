<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class MkwepMaterialCode {
    public static function normalize(string $code): string { return mb_strtoupper(trim($code), 'UTF-8'); }
    public static function check(string $code, string $table, ?int $exceptId = null): void {
        $code = self::normalize($code);
        foreach (['raw_materials','physical_parameters','mkwep_stock_cards'] as $target) {
            if (!Schema::hasTable($target) || !Schema::hasColumn($target,'stock_code')) continue;
            $query = DB::table($target)->where('stock_code',$code);
            if ($target === $table && $exceptId !== null) $query->where('id','!=',$exceptId);
            if ($query->exists()) throw ValidationException::withMessages(['stock_code'=>'Bu stok kodu zaten kayıtlı ('.$target.').']);
        }
    }
}
