<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('fillings',function(Blueprint $t){$t->date('planned_start_at')->nullable()->after('filling_line_id');$t->date('planned_end_at')->nullable()->after('planned_start_at');$t->index(['filling_line_id','planned_start_at','planned_end_at'],'mk_fill_capacity_dates_idx');});
 }
 public function down():void {
  Schema::table('fillings',function(Blueprint $t){$t->dropIndex('mk_fill_capacity_dates_idx');$t->dropColumn(['planned_start_at','planned_end_at']);});
 }
};
