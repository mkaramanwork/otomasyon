<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('production_number_sequences', function(Blueprint $t){
    $t->string('kind',30); $t->unsignedSmallInteger('year'); $t->unsignedInteger('last_number')->default(0);
    $t->primary(['kind','year']);
  });
  Schema::create('production_customers',function(Blueprint $t){
    $t->id(); $t->string('customer_code',20)->unique(); $t->string('name');
    $t->string('contact_person')->nullable(); $t->string('phone',50)->nullable();
    $t->string('mobile',50)->nullable(); $t->string('email')->nullable();
    $t->string('tax_office')->nullable(); $t->string('tax_number',30)->nullable();
    $t->string('country',100)->nullable(); $t->string('city',100)->nullable();
    $t->text('address')->nullable(); $t->string('currency',3)->default('TRY');
    $t->text('notes')->nullable(); $t->boolean('is_active')->default(true)->index();
    $t->timestamps(); $t->index('name');
  });
  Schema::table('orders',function(Blueprint $t){
    $t->foreignId('production_customer_id')->nullable()->constrained('production_customers')->restrictOnDelete();
    $t->string('production_order_code',20)->nullable()->unique();
  });
 }
 public function down(): void {
   if (\Illuminate\Support\Facades\DB::table('orders')->whereNotNull('production_customer_id')->orWhereNotNull('production_order_code')->exists())
     throw new \RuntimeException('Cari veya sipariş numarası ilişkileri var; geri alma öncesinde yedek alın ve kayıtları değerlendirin.');
   Schema::table('orders',function(Blueprint $t){$t->dropConstrainedForeignId('production_customer_id');$t->dropUnique(['production_order_code']);$t->dropColumn('production_order_code');});
   Schema::dropIfExists('production_customers');Schema::dropIfExists('production_number_sequences');
 }
};
