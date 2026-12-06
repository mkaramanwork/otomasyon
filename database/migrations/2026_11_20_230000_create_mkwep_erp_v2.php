<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // V1 kurulmadigindan TEK KURULUM. Kullanilmis eski tablolara dokunulmaz.
        // Yanlis paket sirasi riskine karsi V1 varsa sessizce kolon atlamiyoruz.
        if (Schema::hasTable('mfg_product_packages') && !Schema::hasColumn('mfg_product_packages', 'stock_card_id')) {
            throw new RuntimeException('Eski Uretim V1 tablolari tespit edildi. V2 tek kurulum V1 ustune otomatik uygulanmaz; once yedek alip uyarlama yapin.');
        }
        if (!Schema::hasTable('mfg_stock_cards')) {
            Schema::create('mfg_stock_cards', function(Blueprint $t) {
                $t->id();
                $t->string('code', 80)->unique();
                $t->string('name', 255);
                $t->string('kind', 20)->index(); // raw, physical, finished
                $t->text('description')->nullable();
                $t->string('gtip', 40)->nullable();
                $t->string('base_unit', 10)->default('ADET'); // KG, L, ADET
                $t->decimal('density_kg_l', 12, 6)->nullable();
                $t->decimal('price_amount', 18, 4)->default(0);
                $t->string('currency', 3)->default('TRY'); // TRY USD EUR GBP
                $t->decimal('fx_to_try', 18, 6)->default(1);
                $t->boolean('active')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_stock_bindings')) {
            Schema::create('mfg_stock_bindings', function(Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('stock_card_id')->index();
                $t->string('source_type', 40); // raw_material, physical_parameter etc.
                $t->unsignedBigInteger('source_id');
                $t->timestamps();
                $t->unique(['source_type','source_id'], 'mfg_bind_source_unique');
                $t->unique(['stock_card_id','source_type'], 'mfg_bind_card_type_unique');
            });
        }
        if (!Schema::hasTable('mfg_customers')) {
            Schema::create('mfg_customers', function(Blueprint $t) {
                $t->id();$t->string('code',50)->unique();$t->string('name');
                $t->string('email')->nullable();$t->string('phone',50)->nullable();
                $t->string('tax_office')->nullable();$t->string('tax_number',50)->nullable();
                $t->text('address')->nullable();$t->boolean('active')->default(true);$t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_product_packages')) {
            Schema::create('mfg_product_packages', function(Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('stock_card_id')->unique(); // Mamul kodu karti
                $t->unsignedBigInteger('product_id')->index();
                $t->unsignedBigInteger('physical_formula_id')->nullable()->index();
                $t->decimal('size_value', 14, 3);
                $t->string('size_unit', 2); // L, KG
                $t->decimal('liters', 14, 4); // Yoğunluk kullanılarak hesaplanan L
                $t->decimal('density_kg_l', 12, 6); // Kod kartindan son senkronize deger
                $t->decimal('price_try', 18, 4)->default(0); // Uyumluluk icin snapshot
                $t->decimal('price_usd', 18, 4)->default(0);
                $t->boolean('active')->default(true);$t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_physical_recipe_lines')) {
            Schema::create('mfg_physical_recipe_lines', function(Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('physical_formula_id')->index();
                $t->unsignedBigInteger('stock_card_id')->index();
                $t->decimal('quantity_per_unit', 16, 5);
                $t->string('quantity_unit',10); // ADET KG L
                $t->string('notes',255)->nullable();$t->timestamps();
                $t->unique(['physical_formula_id','stock_card_id'], 'mfg_physical_line_unique');
            });
        }
        if (!Schema::hasTable('mfg_orders')) {
            Schema::create('mfg_orders', function(Blueprint $t) {
                $t->id();$t->string('code',50)->nullable()->unique();$t->string('import_ref',100)->nullable()->unique();
                $t->unsignedBigInteger('customer_id')->index();$t->string('customer_reference',120)->nullable();
                $t->string('status',24)->default('draft')->index();$t->date('due_date')->nullable();
                $t->text('notes')->nullable();$t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();$t->timestamp('approved_at')->nullable();$t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_order_items')) {
            Schema::create('mfg_order_items', function(Blueprint $t) {
                $t->id();$t->unsignedBigInteger('order_id')->index();$t->unsignedBigInteger('product_id')->index();
                $t->unsignedBigInteger('package_id')->index();$t->unsignedBigInteger('stock_card_id')->index();
                $t->string('stock_code',80);$t->string('stock_name',255);
                $t->unsignedInteger('quantity');$t->decimal('size_value',14,3);$t->string('size_unit',2);
                $t->decimal('liters',14,4);$t->decimal('density_kg_l',12,6);
                $t->decimal('unit_price_amount',18,4);$t->string('currency',3);$t->decimal('fx_to_try',18,6);
                $t->decimal('unit_price_try',18,4);$t->decimal('unit_price_usd',18,4)->default(0);
                $t->decimal('discount',5,2)->default(0);$t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_jobs')) {
            Schema::create('mfg_jobs', function(Blueprint $t) {
                $t->id();$t->string('code',55)->nullable()->unique();
                $t->string('type',12)->index();$t->string('status',24)->default('planned');
                $t->unsignedBigInteger('product_id')->index();$t->unsignedBigInteger('production_line_id')->index();
                $t->unsignedBigInteger('formula_id')->nullable();$t->unsignedBigInteger('source_blend_id')->nullable()->index();
                $t->decimal('planned_kg',17,3)->default(0);$t->decimal('actual_kg',17,3)->nullable();
                $t->decimal('planned_liters',17,3)->default(0);$t->decimal('planned_units',16,0)->default(0);
                $t->dateTime('planned_at')->nullable();$t->dateTime('started_at')->nullable();$t->dateTime('completed_at')->nullable();
                $t->unsignedBigInteger('completed_by')->nullable();$t->dateTime('quality_released_at')->nullable();
                $t->unsignedBigInteger('quality_released_by')->nullable();$t->dateTime('closed_at')->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();$t->longText('recipe_snapshot')->nullable();
                $t->longText('steps_json')->nullable();$t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();$t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_job_allocations')) {
            Schema::create('mfg_job_allocations', function(Blueprint $t) {
                $t->id();$t->unsignedBigInteger('job_id')->index();$t->unsignedBigInteger('order_item_id')->index();
                $t->unsignedInteger('planned_units');$t->unsignedInteger('actual_units')->default(0);
                $t->unsignedInteger('released_units')->default(0);$t->decimal('allocated_kg',17,3)->default(0);
                $t->timestamps();$t->unique(['job_id','order_item_id'],'mfg_job_item_unique');
            });
        }
        if (!Schema::hasTable('mfg_permissions')) {
            Schema::create('mfg_permissions', function(Blueprint $t) {
                $t->id();$t->unsignedBigInteger('user_id')->unique();$t->string('role',24)->default('viewer');
                $t->text('abilities_json');$t->unsignedBigInteger('updated_by')->nullable();$t->timestamps();
            });
        }
        if (!Schema::hasTable('mfg_events')) {
            Schema::create('mfg_events', function(Blueprint $t) {
                $t->id();$t->string('subject_type',24)->index();$t->unsignedBigInteger('subject_id')->index();
                $t->string('action',60);$t->unsignedBigInteger('actor_id')->nullable();
                $t->text('details')->nullable();$t->timestamp('created_at')->useCurrent();
            });
        }
    }
    public function down(): void
    {
        // Hicbir üretim kaydını otomatik silmeyiz. Geri dönüş yedekten yapilir.
    }
};
