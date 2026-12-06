<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up(): void {
  if (!Schema::hasColumn('purchase_requests','reviewer_name')) {
   Schema::table('purchase_requests',fn(Blueprint $t)=>$t->string('reviewer_name')->nullable());
  }
  if (!Schema::hasColumn('purchase_requests','reviewed_at')) {
   Schema::table('purchase_requests',fn(Blueprint $t)=>$t->timestamp('reviewed_at')->nullable());
  }
  DB::transaction(function(){
   $old=DB::table('mkwep_purchase_settings')->orderByDesc('revision')->lockForUpdate()->first();
   if($old){
    $a=json_decode($old->assignments,true)?:[];
    if(!array_key_exists('gm_approver',$a)){
     $a=['requester'=>$a['requester']??null,'controller'=>null,
      'approver'=>$a['controller']??null,'gm_approver'=>$a['approver']??null,
      'buyer'=>$a['buyer']??null,'receiver'=>$a['receiver']??null];
     DB::table('mkwep_purchase_settings')->insert(['revision'=>$old->revision+1,
      'assignments'=>json_encode($a,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
      'created_by'=>null,'change_reason'=>'V2.2 rol ayrımı: Lab onaylayan; GM isteğe bağlı',
      'created_at'=>now(),'updated_at'=>now()]);
    }
   }
   DB::table('purchase_requests')->whereNotNull('assigned_users')->orderBy('id')->chunkById(100,function($requests){
    foreach($requests as $pr){
     $a=json_decode($pr->assigned_users,true)?:[];
     if(array_key_exists('gm_approver',$a))continue;
     $mapped=['requester'=>$a['requester']??null,'controller'=>null,
      'approver'=>$a['controller']??null,'gm_approver'=>$a['approver']??null,
      'buyer'=>$a['buyer']??null,'receiver'=>$a['receiver']??null];
     DB::table('purchase_requests')->where('id',$pr->id)->update([
      'assigned_users'=>json_encode($mapped,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
   });
  });
 }
 public function down(): void {
  // Historical role assignments are retained for traceability; only added columns removed.
  // Historical approval records must remain intact. No destructive rollback.
 }
};
