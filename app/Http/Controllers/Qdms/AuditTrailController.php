<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\System;
use App\Support\QdmsControl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditTrailController extends Controller
{
    public function index(Request $request, System $system)
    {
        QdmsControl::manager($system);
        $v=$request->validate(['subject'=>'nullable|string|max:70','action'=>'nullable|string|max:80']);
        $logs=DB::table('qdms_audit_logs')->where('system_id',$system->id)
            ->when(!empty($v['subject']),fn($q)=>$q->where('subject_type',$v['subject']))
            ->when(!empty($v['action']),fn($q)=>$q->where('action','like','%'.$v['action'].'%'))
            ->orderByDesc('id')->paginate(50)->withQueryString();
        $workflowActions=DB::table('qdms_workflow_actions as a')
            ->join('qdms_workflows as w','w.id','=','a.workflow_id')
            ->where('w.system_id',$system->id)->where('a.subject_type','document')
            ->orderByDesc('a.id')->limit(60)
            ->get(['a.id','a.subject_id','a.decision','a.actor_user_id','a.acted_at','a.comment']);
        $actorIds=$logs->pluck('actor_user_id')->merge($workflowActions->pluck('actor_user_id'))
            ->filter()->unique()->values()->all();
        $userNames=DB::table('users')->whereIn('id',$actorIds)->pluck('name','id');
        return view('qdms.audit.index',compact('system','logs','workflowActions','userNames'));
    }
}
