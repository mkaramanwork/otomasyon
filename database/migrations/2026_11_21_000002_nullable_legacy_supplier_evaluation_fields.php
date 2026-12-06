<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $table = 'supplier_evaluations';
        if (!Schema::hasTable($table)) {
            throw new \RuntimeException('supplier_evaluations tablosu bulunamadi.');
        }

        $legacyColumns = [
            'certification',
            'traceability',
            'complaint_response',
            'pricing_policy',
            'technical_support',
        ];

        // Mevcut ENUM/VARCHAR tiplerini degistirmeden NULL kabul etmelerini saglar.
        $rows = DB::select(
            'SELECT COLUMN_NAME, COLUMN_TYPE, COLLATION_NAME, IS_NULLABLE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        $columns = collect($rows)->keyBy('COLUMN_NAME');
        foreach ($legacyColumns as $column) {
            $meta = $columns->get($column);
            if (!$meta) {
                throw new \RuntimeException("Eksik eski sutun: {$column}");
            }
            if ($meta->IS_NULLABLE === 'YES') {
                continue;
            }
            $type = $meta->COLUMN_TYPE; // MySQL'den gelen var olan tip; ENUM secenekleri korunur.
            $collation = $meta->COLLATION_NAME;
            $collateSql = $collation ? ' COLLATE ' . $collation : '';
            DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `{$column}` {$type}{$collateSql} NULL DEFAULT NULL");
        }
    }

    public function down(): void
    {
        // Eski zorunlu sutunlara donmek dinamik kayitlarda NULL oldugu icin veri kaybina
        // veya hataya yol acabilir. Geri donus kasitli olarak otomatik yapilmaz.
    }
};
