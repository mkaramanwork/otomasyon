<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {
   $column = DB::selectOne("SELECT COLUMN_TYPE AS column_type, IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sample_acceptances' AND COLUMN_NAME = 'taken_by'");
   if (!$column) throw new \RuntimeException('sample_acceptances.taken_by sütunu bulunamadı.');
   if (str_starts_with(strtolower($column->column_type), 'enum(')) {
     $null = strtoupper($column->nullable) === 'YES' ? 'NULL' : 'NOT NULL';
     DB::statement("ALTER TABLE `sample_acceptances` MODIFY `taken_by` VARCHAR(255) {$null}");
   } elseif (preg_match('/^varchar\((\d+)\)/i', $column->column_type, $matches) && (int)$matches[1] >= 255) {
     // Already a text field; no destructive change.
   } else {
     throw new \RuntimeException('Beklenmeyen taken_by tipi: '.$column->column_type.'. Otomatik değiştirilmedi.');
   }
 }
 public function down(): void { /* Original ENUM values unknown. Reverting would lose user names. */ }
};
