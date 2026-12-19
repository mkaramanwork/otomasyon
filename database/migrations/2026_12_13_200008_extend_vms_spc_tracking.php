<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('vms_spc_points',function(Blueprint $t){$t->unsignedBigInteger('person_user_id')->nullable();$t->softDeletes();});Schema::table('vms_spc_cards',function(Blueprint $t){$t->json('qdms_binding')->nullable();});}
 public function down():void {Schema::table('vms_spc_points',function(Blueprint $t){$t->dropColumn(['person_user_id','deleted_at']);});Schema::table('vms_spc_cards',function(Blueprint $t){$t->dropColumn('qdms_binding');});}
};
