<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('vms_members', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id')->unique();
            $table->json('roles'); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('vms_settings', function (Blueprint $table) {
            $table->string('key')->primary(); $table->json('value'); $table->timestamps();
        });
        Schema::create('vms_audit_logs', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('actor_id'); $table->string('event');
            $table->string('subject'); $table->json('before')->nullable(); $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }
    public function down(): void {
        Schema::dropIfExists('vms_audit_logs'); Schema::dropIfExists('vms_settings'); Schema::dropIfExists('vms_members');
    }
};
