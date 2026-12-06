<?php
namespace App\Http\Controllers\Qdms;
use App\Http\Controllers\Controller;
use App\Models\Qdms\{System,Standard,Member,Asset};
use App\Support\{QdmsAccess,QdmsControl};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\Rule;
class SystemController extends Controller {
    public function index(){
        $id=auth()->id();
        $systems=System::where(fn($q)=>$q->where('owner_user_id',$id)->orWhereHas('members',fn($m)=>$m->where('user_id',$id)))
            ->withCount(['documents','templates'])->orderBy('name')->get();
        $archivedSystems=System::onlyTrashed()->where('owner_user_id',$id)->orderByDesc('deleted_at')->get();
        return view('qdms.systems.index',compact('systems','archivedSystems'));
    }
    public function create(){return view('qdms.systems.form',['system'=>new System,'standards'=>Standard::orderBy('code')->get(),'selected'=>[]]);}
    public function store(Request $request){
        $data=$request->validate(['code'=>['required','string','max:40','alpha_dash','unique:qdms_systems,code'],'name'=>'required|string|max:255','scope'=>'nullable|string|max:10000','standard_ids'=>'nullable|array','standard_ids.*'=>'integer|exists:qdms_standards,id','logo'=>'nullable|image|mimes:png,jpg,jpeg,webp|max:2048']);
        $system=DB::transaction(function() use($data){
            $system=System::create(['code'=>strtoupper($data['code']),'name'=>$data['name'],'scope'=>$data['scope']??null,'status'=>'active','settings'=>[],'owner_user_id'=>auth()->id()]);
            Member::create(['system_id'=>$system->id,'user_id'=>auth()->id(),'role'=>'owner']);
            $system->standards()->sync($data['standard_ids']??[]);
            return $system;
        });
        if($request->hasFile('logo')) $this->saveLogo($request,$system);
        return redirect()->route('qdms.systems.show',$system)->with('success','KYS olusturuldu.');
    }
    public function show(System $system){
        QdmsAccess::check($system);
        $system->load(['standards','types'])->loadCount(['templates','documents']);
        $logo=Asset::where('system_id',$system->id)->where('kind','logo')->latest('id')->first();
        return view('qdms.systems.show',compact('system','logo'));
    }
    public function edit(System $system){
        QdmsAccess::check($system,'edit');
        return view('qdms.systems.form',['system'=>$system,'standards'=>Standard::orderBy('code')->get(),'selected'=>$system->standards()->pluck('qdms_standards.id')->all()]);
    }
    public function update(Request $request,System $system){
        QdmsAccess::check($system,'edit');
        $data=$request->validate(['code'=>['required','string','max:40','alpha_dash',Rule::unique('qdms_systems','code')->ignore($system->id)],'name'=>'required|string|max:255','scope'=>'nullable|string|max:10000','standard_ids'=>'nullable|array','standard_ids.*'=>'integer|exists:qdms_standards,id','logo'=>'nullable|image|mimes:png,jpg,jpeg,webp|max:2048']);
        DB::transaction(function()use($system,$data){$system->update(['code'=>strtoupper($data['code']),'name'=>$data['name'],'scope'=>$data['scope']??null]);$system->standards()->sync($data['standard_ids']??[]);});
        if($request->hasFile('logo')) $this->saveLogo($request,$system);
        return redirect()->route('qdms.systems.show',$system)->with('success','KYS guncellendi.');
    }
    /** Soft archive protects source documents, approvals and audit evidence. */
    public function archive(Request $request,System $system){
        abort_unless((int)$system->owner_user_id===(int)auth()->id(),403);
        $v=$request->validate(['reason'=>'required|string|min:5|max:1000','confirmed'=>'required|accepted']);
        DB::transaction(function()use($system,$v){
            QdmsControl::audit($system,'system',$system->id,'system_archived',['reason'=>$v['reason']]);
            $system->update(['status'=>'archived']);
            $system->delete();
        });
        return redirect()->route('qdms.systems.index')->with('success','KYS arşivlendi; doküman ve denetim kayıtları korunuyor.');
    }
    public function restore(Request $request,int $systemId){
        $request->validate(['confirmed'=>'required|accepted']);
        $system=System::onlyTrashed()->findOrFail($systemId);
        abort_unless((int)$system->owner_user_id===(int)auth()->id(),403);
        DB::transaction(function()use($system){
            $system->restore(); $system->update(['status'=>'active']);
            QdmsControl::audit($system,'system',$system->id,'system_restored');
        });
        return redirect()->route('qdms.systems.show',$system)->with('success','KYS arşivden çıkarıldı.');
    }
    private function saveLogo(Request $request,System $system):void {
        $file=$request->file('logo');
        $path=$file->store('qdms/'.$system->id.'/logos','local');
        try {
            $asset=Asset::create(['system_id'=>$system->id,'kind'=>'logo','disk'=>'local','path'=>$path,'original_name'=>$file->getClientOriginalName(),'mime_type'=>$file->getMimeType(),'size_bytes'=>$file->getSize(),'sha256'=>hash_file('sha256',$file->getRealPath()),'visibility'=>'private','owner_type'=>'system','owner_id'=>$system->id,'uploaded_by'=>auth()->id()]);
            $settings=$system->settings??[];$settings['logo_asset_id']=$asset->id;$system->update(['settings'=>$settings]);
        }catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
    }
    public function logo(System $system){QdmsAccess::check($system);$id=$system->settings['logo_asset_id']??null;$asset=Asset::where('system_id',$system->id)->whereKey($id)->firstOrFail();abort_unless(Storage::disk($asset->disk)->exists($asset->path),404);return response()->file(Storage::disk($asset->disk)->path($asset->path),['Content-Type'=>$asset->mime_type,'Cache-Control'=>'private, no-store']);}
}
