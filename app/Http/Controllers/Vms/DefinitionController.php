<?php
namespace App\Http\Controllers\Vms;
use App\Http\Controllers\Controller;
use App\Models\VmsDefinition;
use App\Models\VmsMember;
use App\Services\Vms\DefinitionSources;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class DefinitionController extends Controller {
    private function sources(): DefinitionSources {
        if (!class_exists(DefinitionSources::class)) {
            $file = app_path('Services/Vms/DefinitionSources.php');
            if (!is_readable($file)) throw new \RuntimeException('VMS source service file is missing: '.$file);
            require_once $file;
        }
        if (!class_exists(DefinitionSources::class, false)) throw new \RuntimeException('VMS source service class could not be loaded.');
        return new DefinitionSources();
    }
    private function type(string $type): void { abort_unless(in_array($type,['parameter','equipment','reference_material','reference'],true),404); }
    private function manage(Request $r): bool {
        if ($r->attributes->get('vms_admin')) return true;
        $m=VmsMember::where('user_id',$r->user()->getAuthIdentifier())->where('is_active',true)->first();
        return (bool) array_intersect($m?->roles ?? [],['quality','method']);
    }
    private function audit(Request $r,string $event,VmsDefinition $d,$before): void {
        DB::table('vms_audit_logs')->insert(['actor_id'=>$r->user()->getAuthIdentifier(),'event'=>$event,'subject'=>'definition:'.$d->id,'before'=>json_encode($before,JSON_THROW_ON_ERROR),'after'=>json_encode($d->toArray(),JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }
    public function index(Request $r,string $type) {
        $this->type($type); $q=trim((string)$r->query('q','')); $sq=trim((string)$r->query('source_q',''));
        $rows=VmsDefinition::where('type',$type)->when($q!=='',fn($b)=>$b->where(fn($b)=>$b->where('name','like','%'.$q.'%')->orWhere('code','like','%'.$q.'%')))->orderByDesc('is_active')->orderBy('name')->paginate(25)->withQueryString();
        $canManage=$this->manage($r); $schema=null; $sourceRows=null; $sourceError=false;
        if ($type!=='reference_material') { try { $sources=$this->sources(); $schema=$sources->schema($type); $sourceRows=$schema ? $sources->search($type,$sq,$schema) : null; } catch (\Throwable $e) { report($e); $sourceError=true; } }
        $linked=$schema && $sourceRows ? VmsDefinition::where('type',$type)->whereIn('source_key',array_map(fn($s)=>$schema['table'].':'.$s['id'],$sourceRows->items()))->pluck('source_key')->all() : [];
        return view('vms.definitions',compact('type','rows','q','sq','canManage','schema','sourceRows','sourceError','linked'));
    }
    private function data(Request $r,string $type,?VmsDefinition $row=null): array {
        $unique=Rule::unique('vms_definitions','code')->where('type',$type); if ($row) $unique->ignore($row->id);
        // Normalize optional web links before server-side validation.
        $metadata=$r->input('metadata');
        if(is_array($metadata) && isset($metadata['url']) && is_string($metadata['url'])) {
            $url=trim($metadata['url']);
            if($url!=='' && !preg_match('~^[a-z][a-z0-9+.-]*:~i',$url)) $url='https://'.$url;
            $metadata['url']=$url===''?null:$url; $r->merge(['metadata'=>$metadata]);
        }
        $rules=['code'=>['required','string','max:80',$unique],'name'=>'required|string|max:200','metadata'=>'present|array'];
        $fields=$type==='parameter' ? ['category'=>['required',Rule::in(['analysis','variable','statistical','constant','uncertainty'])],'symbol'=>['nullable','string','max:40','regex:/^[A-Za-z][A-Za-z0-9_]*$/'],'unit'=>'nullable|string|max:60','method'=>'nullable|string|max:160','matrix'=>'nullable|string|max:160','value_type'=>['required',Rule::in(['number','integer','text','boolean'])],'default_value'=>'nullable|string|max:160','minimum'=>'nullable|numeric','maximum'=>'nullable|numeric','resolution'=>'nullable|numeric|gt:0','uncertainty'=>'nullable|numeric|min:0','notes'=>'nullable|string|max:2000'] : ['brand'=>'nullable|string|max:100','model'=>'nullable|string|max:100','serial_no'=>'nullable|string|max:100','unit'=>'nullable|string|max:60','range_min'=>'nullable|numeric','range_max'=>'nullable|numeric','resolution'=>'nullable|numeric|gt:0','calibration_date'=>'nullable|date_format:Y-m-d','calibration_due_at'=>'nullable|date_format:Y-m-d','certificate'=>'nullable|string|max:160','uncertainty'=>'nullable|numeric|min:0','coverage_factor'=>'nullable|numeric|gt:0','correction'=>'nullable|numeric','calibration_point'=>'nullable|numeric','notes'=>'nullable|string|max:2000'];
        if ($type==='reference_material') $fields=['category'=>['required',Rule::in(['crm','srm','rm','solution','reagent','qc'])],'supplier'=>'nullable|string|max:160','manufacturer'=>'nullable|string|max:160','lot'=>'nullable|string|max:100','certificate'=>'nullable|string|max:160','analyte'=>'nullable|string|max:160','matrix'=>'nullable|string|max:160','unit'=>'nullable|string|max:60','reference_value'=>'nullable|numeric','uncertainty'=>'nullable|numeric|min:0','coverage_factor'=>'nullable|numeric|gt:0','expiry_date'=>'nullable|date_format:Y-m-d','received_date'=>'nullable|date_format:Y-m-d','opened_date'=>'nullable|date_format:Y-m-d','storage'=>'nullable|string|max:200','traceability'=>'nullable|string|max:500','url'=>'nullable|url:http,https|max:1000','notes'=>'nullable|string|max:2000'];
        if ($type==='reference') $fields=['category'=>['required',Rule::in(['standard','guide','regulation','technical','publication'])],'institution'=>'nullable|string|max:160','revision'=>'nullable|string|max:80','publish_date'=>'nullable|date_format:Y-m-d','review_date'=>'nullable|date_format:Y-m-d','document_status'=>['required',Rule::in(['current','superseded','withdrawn','unverified'])],'scope'=>'nullable|string|max:500','url'=>'nullable|url:http,https|max:1000','notes'=>'nullable|string|max:2000'];
        foreach($fields as $key=>$rule) $rules['metadata.'.$key]=$rule;
        $data=$r->validate($rules,['metadata.url.url'=>'Geçerli bir HTTP veya HTTPS bağlantısı giriniz ya da alanı boş bırakınız.']); $data['metadata']=array_intersect_key($data['metadata'],$fields); $m=$data['metadata'];
        foreach([['minimum','maximum'],['range_min','range_max'],['calibration_date','calibration_due_at'],['received_date','expiry_date'],['received_date','opened_date'],['opened_date','expiry_date']] as [$lo,$hi]) if(isset($m[$lo],$m[$hi]) && $m[$lo]>$m[$hi]) throw ValidationException::withMessages(['metadata.'.$hi=>'Üst sınır veya bitiş tarihi alt sınırdan küçük olamaz.']);
        if($type==='parameter' && isset($m['default_value']) && in_array($m['value_type'],['number','integer'],true)) {
            $v=$m['default_value']; if(!is_numeric($v)||!is_finite((float)$v)||($m['value_type']==='integer' && floor((float)$v)!=(float)$v)|| (isset($m['minimum']) && $v<$m['minimum']) || (isset($m['maximum']) && $v>$m['maximum'])) throw ValidationException::withMessages(['metadata.default_value'=>'Varsayılan değer veri tipine ve aralığa uygun olmalıdır.']);
        }
        if ($type==='parameter' && ($m['value_type']??null)==='boolean' && isset($m['default_value']) && !in_array(strtolower($m['default_value']),['true','false','1','0'],true)) throw ValidationException::withMessages(['metadata.default_value'=>'Boolean değer için true, false, 1 veya 0 giriniz.']);
        foreach($m as $k=>$v) if(is_numeric($v) && !is_finite((float)$v)) throw ValidationException::withMessages(['metadata.'.$k=>'Sonlu sayı giriniz.']);
        return $data;
    }
    private function attachmentDisk() {
        return Storage::build(['driver'=>'local','root'=>storage_path('app/vms-private'),'throw'=>true]);
    }
    private function saveAttachment(Request $r,string $type): ?array {
        if (!in_array($type,['reference','reference_material'],true)) return null;
        $r->validate(['attachment'=>'nullable|file|mimes:pdf|extensions:pdf|max:20480']);
        if (!$r->hasFile('attachment')) return null;
        $file=$r->file('attachment');
        $hash=hash_file('sha256',$file->getRealPath());
        if ($hash===false) throw new \RuntimeException('PDF hash could not be calculated.');
        $path=$this->attachmentDisk()->putFileAs('references',$file,bin2hex(random_bytes(20)).'.pdf');
        if (!$path) throw new \RuntimeException('PDF could not be stored.');
        return ['path'=>$path,'name'=>mb_substr(basename(str_replace('\\','/',$file->getClientOriginalName())),0,200),'sha256'=>$hash,'size'=>$file->getSize()];
    }
    public function download(Request $r,string $type,VmsDefinition $definition) {
        $this->type($type); abort_unless($definition->type===$type && in_array($type,['reference','reference_material'],true),404);
        $file=$definition->metadata['attachment']??null;
        abort_unless(is_array($file) && preg_match('~^references/[A-Za-z0-9]+\.pdf$~D',$file['path']??''),404);
        $disk=$this->attachmentDisk(); abort_unless($disk->exists($file['path']),404);
        $name=preg_replace('/[^A-Za-z0-9._-]/','_', (string)($file['name']??'reference.pdf')) ?: 'reference.pdf';
        return $disk->download($file['path'],$name,['Content-Type'=>'application/pdf','X-Content-Type-Options'=>'nosniff']);
    }
    public function show(Request $r,string $type,VmsDefinition $definition) {
        $this->type($type); abort_unless($definition->type===$type,404);
        return view('vms.definition-show',['type'=>$type,'row'=>$definition,'canManage'=>$this->manage($r)]);
    }
    public function create(Request $r,string $type) { $this->type($type); abort_unless($this->manage($r),403); return view('vms.definition-form',['type'=>$type,'row'=>null]); }
    public function edit(Request $r,string $type,VmsDefinition $definition) { $this->type($type); abort_unless($this->manage($r),403); abort_unless($definition->type===$type,404); return view('vms.definition-form',['type'=>$type,'row'=>$definition]); }
    public function store(Request $r,string $type) {
        $this->type($type); abort_unless($this->manage($r),403); $data=$this->data($r,$type);
        $file=$this->saveAttachment($r,$type); if($file) $data['metadata']['attachment']=$file;
        try { DB::transaction(function() use($r,$type,$data){ $d=VmsDefinition::create($data+['type'=>$type,'created_by'=>$r->user()->getAuthIdentifier()]); $this->audit($r,'definition.create',$d,null); }); } catch (\Throwable $e) { if($file) $this->attachmentDisk()->delete($file['path']); throw $e; }
        return redirect()->route('vms.definitions.index',$type)->with('success','Tanımlama oluşturuldu.');
    }
    public function update(Request $r,string $type,VmsDefinition $definition) {
        $this->type($type); abort_unless($this->manage($r),403); abort_unless($definition->type===$type,404); $data=$this->data($r,$type,$definition);
        $file=$this->saveAttachment($r,$type);
        try { DB::transaction(function() use($r,$definition,$data,$file){ $d=VmsDefinition::whereKey($definition->id)->lockForUpdate()->firstOrFail(); $before=$d->toArray(); $attachment=$file ?? ($d->metadata['attachment']??null); if($attachment) $data['metadata']['attachment']=$attachment; $d->update($data); $this->audit($r,'definition.update',$d,$before); }); } catch (\Throwable $e) { if($file) $this->attachmentDisk()->delete($file['path']); throw $e; }
        return redirect()->route('vms.definitions.index',$type)->with('success','VMS kaydı güncellendi. Kaynak kayıt değişmedi.');
    }
    public function toggle(Request $r,string $type,VmsDefinition $definition) {
        $this->type($type); abort_unless($this->manage($r),403); abort_unless($definition->type===$type,404); $data=$r->validate(['active'=>'required|boolean']);
        DB::transaction(function() use($r,$definition,$data){ $d=VmsDefinition::whereKey($definition->id)->lockForUpdate()->firstOrFail(); $before=$d->toArray(); $d->update(['is_active'=>$data['active']]); $this->audit($r,'definition.status',$d,$before); }); return back()->with('success','Durum güncellendi.');
    }
    public function import(Request $r,string $type) {
        $this->type($type); abort_unless($this->manage($r),403); $data=$r->validate(['source_id'=>'required|integer|min:1','source_table'=>'nullable|string|max:150']); abort_unless(in_array($type,['parameter','equipment','reference'],true),404);
        try { $source=$this->sources()->find($type,(int)$data['source_id']); } catch (\Throwable $e) { report($e); throw ValidationException::withMessages(['source_id'=>'Kaynak bağlantısı kurulamadı.']); }
        if($source && isset($data['source_table']) && $source['key']!==$data['source_table'].':'.$data['source_id']) throw ValidationException::withMessages(['source_id'=>'Kaynak tablo değişti. Listeyi yenileyiniz.']);
        if(!$source) throw ValidationException::withMessages(['source_id'=>'Kaynak kayıt bulunamadı.']);
        if(VmsDefinition::where('source_key',$source['key'])->exists()) return back()->with('success','Bu kayıt zaten VMS kütüphanesinde.');
        $code=(match($type){'parameter'=>'LAB-P-','equipment'=>'LAB-E-',default=>'EXT-R-'}).$data['source_id'];
        if(VmsDefinition::where('type',$type)->where('code',$code)->exists()) throw ValidationException::withMessages(['source_id'=>'Aktarım kodu mevcut bir VMS kaydıyla çakışıyor. Önce mevcut kaydın kodunu düzenleyiniz.']);
        $s=$source['data']; $meta=$type==='parameter'?['category'=>'analysis','value_type'=>'number','unit'=>$s['unit']??null,'method'=>$s['method_tr']??null,'matrix'=>$s['sample_type']??null]:array_intersect_key($s,array_flip(['brand','model','serial_no','calibration_due_at']));
        if ($type==='reference') { $meta=['category'=>'technical','document_status'=>'unverified','institution'=>$s['institution']??null,'revision'=>isset($s['revision_no'])?(string)$s['revision_no']:null,'publish_date'=>isset($s['publish_date'])?substr((string)$s['publish_date'],0,10):null,'review_date'=>isset($s['review_date'])?substr((string)$s['review_date'],0,10):null,'url'=>isset($s['url'])&&filter_var($s['url'],FILTER_VALIDATE_URL)&&preg_match('~^https?://~i',$s['url'])?$s['url']:null]; }
        if(isset($meta['calibration_due_at'])) $meta['calibration_due_at']=substr((string)$meta['calibration_due_at'],0,10);
        DB::transaction(function() use($r,$type,$source,$meta,$data){ $d=VmsDefinition::create(['type'=>$type,'code'=>(match($type){'parameter'=>'LAB-P-','equipment'=>'LAB-E-',default=>'EXT-R-'}).$data['source_id'],'name'=>$source['name'],'source_key'=>$source['key'],'source_snapshot'=>$source['data'],'metadata'=>$meta,'created_by'=>$r->user()->getAuthIdentifier()]); $this->audit($r,'definition.import',$d,null); });
        return back()->with('success','Kaynak kayıt VMS kütüphanesine alındı.');
    }
}
