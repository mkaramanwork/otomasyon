<?php
namespace App\Http\Controllers\Qdms;
use App\Http\Controllers\Controller;
use App\Models\Qdms\{System,DocumentType};
use App\Support\{QdmsAccess,QdmsControl};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class TypeController extends Controller {
    private function belongs(System $system, DocumentType $type): void { abort_unless((int)$type->system_id === (int)$system->id,404); }
    public function index(System $system) {
        QdmsAccess::check($system);
        return view('qdms.types.index',[
            'system'=>$system,
            'types'=>$system->types()->orderBy('code')->get(),
            'archivedTypes'=>DocumentType::onlyTrashed()->where('system_id',$system->id)->orderBy('code')->get(),
            'canEdit'=>QdmsAccess::can($system,'edit'),
            'canManage'=>(int)$system->owner_user_id===(int)auth()->id() || in_array(DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role'),['owner','manager'],true),
        ]);
    }
    public function store(Request $request,System $system) {
        QdmsAccess::check($system,'edit');
        $v=$request->validate([
            'code'=>['required','string','max:30','alpha_dash',Rule::unique('qdms_document_types','code')->where('system_id',$system->id)],
            'name'=>'required|string|max:255','number_prefix'=>'nullable|string|max:30',
        ]);
        $type=$system->types()->create(['code'=>strtoupper($v['code']),'name'=>$v['name'],'number_prefix'=>$v['number_prefix']??null,'settings'=>[]]);
        QdmsControl::audit($system,'document_type',$type->id,'type_created',['code'=>$type->code]);
        return back()->with('success','Doküman türü oluşturuldu.');
    }
    public function update(Request $request,System $system,DocumentType $type) {
        QdmsAccess::check($system,'edit');$this->belongs($system,$type);
        $v=$request->validate(['name'=>'required|string|max:255','number_prefix'=>'nullable|string|max:30']);
        $before=$type->only(['name','number_prefix']); $type->update($v);
        QdmsControl::audit($system,'document_type',$type->id,'type_updated',$v,$before);
        return back()->with('success','Doküman türü güncellendi.');
    }
    public function destroy(Request $request,System $system,DocumentType $type) {
        QdmsControl::manager($system);$this->belongs($system,$type);
        $v=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        DB::transaction(function () use ($system,$type,$v) {
            $usage=DB::table('qdms_documents')->where('type_id',$type->id)->count();
            $templates=DB::table('qdms_templates')->where('type_id',$type->id)->count();
            $type->delete();
            QdmsControl::audit($system,'document_type',$type->id,'type_archived',['reason'=>$v['reason'],'documents'=>$usage,'templates'=>$templates]);
        });
        return back()->with('success','Doküman türü arşivlendi; geçmiş ilişkiler korundu.');
    }
    public function restore(Request $request,System $system,int $typeId) {
        QdmsControl::manager($system);
        $type=DocumentType::onlyTrashed()->where('system_id',$system->id)->findOrFail($typeId);
        $type->restore(); QdmsControl::audit($system,'document_type',$type->id,'type_restored');
        return back()->with('success','Doküman türü geri yüklendi.');
    }
}
