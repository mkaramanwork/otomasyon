<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('vms_spc_cards',function(Blueprint $t){$t->id();$t->string('title');$t->string('method',255);$t->string('sample',255);$t->string('unit',40);$t->json('baseline');$t->json('source');$t->double('lsl')->nullable();$t->double('usl')->nullable();$t->unsignedBigInteger('created_by');$t->timestamps();});Schema::create('vms_spc_points',function(Blueprint $t){$t->id();$t->foreignId('card_id')->constrained('vms_spc_cards')->restrictOnDelete();$t->dateTime('measured_at');$t->double('value');$t->string('person',160);$t->string('note',500)->nullable();$t->json('evaluation');$t->unsignedBigInteger('created_by');$t->text('review')->nullable();$t->unsignedBigInteger('reviewed_by')->nullable();$t->dateTime('reviewed_at')->nullable();$t->timestamps();$t->index(['card_id','measured_at']);});}
 public function down():void {Schema::dropIfExists('vms_spc_points');Schema::dropIfExists('vms_spc_cards');}
};
