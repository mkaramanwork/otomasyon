<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('physical_formulas', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->string('product_code', 50)->nullable()->change();
            $table->string('product_name', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Eski kayıtlarda artık NULL bulunabileceğinden, sütunları yeniden
        // NOT NULL yapmak güvenli değildir. Veri kaybını önlemek için otomatik
        // geri alma işlemi uygulanmaz.
    }
};
