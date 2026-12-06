<?php

namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{Document,DocumentType,System,Template};
use App\Support\{QdmsAccess,QdmsContentIntegrity,QdmsControl};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Live LS/PL rows are operational records. A snapshot is a separate controlled QDMS draft. */
class LiveRegisterController extends Controller
{
    private function record(System $system, int $register, bool $archived = false)
    {
        $query=DB::table('qdms_live_registers')->where('system_id',$system->id)->where('id',$register);
        return $query->{$archived ? 'whereNotNull' : 'whereNull'}('deleted_at')->first() ?? abort(404);
    }

    private function columns($raw): array
    {
        $columns=is_array($raw) ? $raw : (json_decode((string)$raw,true) ?: []);
        return is_array($columns) ? $columns : [];
    }

    /** V2.4: one-screen list/plan creation. Existing records and snapshot flow are unchanged. */
    public function quickCreate(Request $request, System $system)
    {
        QdmsAccess::check($system,'edit');
        $type = strtoupper((string)$request->query('type','LS'));
        if (!in_array($type,['LS','PL'],true)) $type='LS';
        return view('qdms.registers.quick',compact('system','type'));
    }

    /**
     * Quick editor accepts both the full JS grid and a safe server-side fallback.
     * Fallback never invents row values; it only creates an empty LS/PL definition.
     */
    public function quickStore(Request $request, System $system)
    {
        QdmsAccess::check($system,'edit');
        $v=$request->validate([
            'type_code'=>['required',Rule::in(['LS','PL'])],
            'title'=>'required|string|max:255',
            'source_key'=>['required',Rule::in(['manual','qdms_documents'])],
            'preset_key'=>'nullable|string|max:30',
            'columns_json'=>'nullable|string|max:8000',
            'rows_json'=>'nullable|string|max:320000',
        ]);
        $kind=$v['type_code'];
        $sourceKey=$v['source_key'];
        if($sourceKey==='qdms_documents' && $kind!=='LS') {
            throw ValidationException::withMessages(['source_key'=>'Otomatik doküman sicili yalnızca Liste türünde kullanılabilir.']);
        }
        // These presets are intentionally defined server-side; a broken or missing
        // browser script must not leave the user with an unhelpful 500 error.
        $presets=[
            'LS'=>[
                'blank'=>['Kod','Açıklama','Durum'],
                'equipment'=>['Cihaz Kodu','Cihaz Adı','Seri No','Lokasyon','Sorumlu','Durum'],
                'staff'=>['Sicil No','Ad Soyad','Bölüm','Görev','Durum'],
                'forms'=>['Form No','Form Adı','Sorumlu','Son Revizyon'],
                'docs'=>['Doküman No','Doküman Adı','Tür','Revizyon','Yayın Tarihi','Durum'],
            ],
            'PL'=>[
                'blank'=>['Faaliyet','Sorumlu','Hedef Tarih','Durum'],
                'calibration'=>['Cihaz Kodu','Cihaz Adı','Son Kalibrasyon','Sonraki Kalibrasyon','Sorumlu','Durum'],
                'training'=>['Eğitim','Hedef Personel','Plan Tarihi','Sorumlu','Durum'],
                'maintenance'=>['Cihaz/Ekipman','İşlem','Hedef Tarih','Sorumlu','Durum'],
                'audit'=>['Süreç','Tetkikçi','Tarih','Kriter','Durum'],
            ],
        ];
        $fallback=($request->input('columns_json')===null || $request->input('rows_json')===null);
        if($fallback && $request->input('grid_loaded')==='1' && $sourceKey==='manual') {
            throw ValidationException::withMessages(['rows_json'=>'Tablo editörü yüklendi fakat satırlar sunucuya aktarılamadı. Girdiğiniz satırları koruyup sayfayı yenileyin; sorun devam ederse Basit Satır Ekle yolunu kullanın.']);
        }
        if($sourceKey==='qdms_documents') {
            $source=\App\Support\QdmsSourceCatalog::get($system,'documents');
            $cols=array_merge($source['columns'],['Durum']);
            $input=array_map(static fn($row)=>array_merge($row,['Yayınlı']),$source['rows']);
        } elseif($fallback) {
            // Persist the list definition only. Do not synthesize operational rows.
            $preset=(string)($v['preset_key']??'blank');
            $cols=$presets[$kind][$preset]??$presets[$kind]['blank'];
            $input=[];
        } else {
            $cols=json_decode((string)$v['columns_json'],true);
            $input=json_decode((string)$v['rows_json'],true);
        }
        if(!is_array($cols) || count($cols)<2 || count($cols)>10) {
            throw ValidationException::withMessages(['columns_json'=>'Liste/Plan için 2–10 sütun tanımlayın.']);
        }
        if(!is_array($input) || count($input)>250) {
            throw ValidationException::withMessages(['rows_json'=>'Bir defada en fazla 250 satır kaydedilebilir.']);
        }
        $cols=array_values(array_map(static fn($x)=>trim(is_string($x)?$x:''),$cols));
        $casefold=static fn($x)=>function_exists('mb_strtolower')?mb_strtolower($x,'UTF-8'):strtolower($x);
        if(count(array_filter($cols,static fn($x)=>$x!==''))!==count($cols)
            || count(array_unique(array_map($casefold,$cols)))!==count($cols)) {
            throw ValidationException::withMessages(['columns_json'=>'Sütun başlıkları boş veya aynı olamaz.']);
        }
        foreach($cols as $col) {
            if((function_exists('mb_strlen')?mb_strlen($col,'UTF-8'):strlen($col))>80) {
                throw ValidationException::withMessages(['columns_json'=>'Sütun başlığı 80 karakteri geçemez.']);
            }
        }
        $clean=[];
        foreach($input as $r) {
            if(!is_array($r) || count($r)!==count($cols)) {
                throw ValidationException::withMessages(['rows_json'=>'Bir satırın sütun sayısı hatalı.']);
            }
            $row=[];
            foreach($r as $cell) {
                if(!is_scalar($cell) && $cell!==null) {
                    throw ValidationException::withMessages(['rows_json'=>'Hücre türü geçersiz.']);
                }
                $val=trim((string)$cell);
                if((function_exists('mb_strlen')?mb_strlen($val,'UTF-8'):strlen($val))>1500) {
                    throw ValidationException::withMessages(['rows_json'=>'Bir hücre 1500 karakteri geçiyor.']);
                }
                $row[]=$val;
            }
            if(array_filter($row,static fn($x)=>$x!=='')) $clean[]=$row;
        }
        $id=DB::transaction(function() use($system,$v,$cols,$clean,$sourceKey,$fallback) {
            $code=$v['type_code'].'-'.strtoupper(substr(str_replace('-','',(string)Str::uuid()),0,12));
            $id=DB::table('qdms_live_registers')->insertGetId([
                'system_id'=>$system->id,'type_code'=>$v['type_code'],'source_key'=>$sourceKey,
                'code'=>$code,'title'=>trim($v['title']),
                'columns'=>json_encode($cols,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'created_by'=>auth()->id(),'updated_by'=>auth()->id(),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($clean as $i=>$row) DB::table('qdms_live_register_rows')->insert([
                'register_id'=>$id,'row_data'=>json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'sort_order'=>$i+1,'created_by'=>auth()->id(),'updated_by'=>auth()->id(),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            QdmsControl::audit($system,'live_register',$id,'register_created',[
                'type'=>$v['type_code'],'columns'=>count($cols),'rows'=>count($clean),
                'source'=>$sourceKey,'mode'=>$fallback?'quick_fallback':'quick_v243',
            ]);
            return $id;
        });
        $message=$fallback && $sourceKey==='manual'
            ? 'Liste/Plan tanımı oluşturuldu. Tarayıcı tablo editörü yüklenmemiş; satırları aşağıdaki basit kayıt alanından ekleyebilirsiniz.'
            : 'Liste/Plan oluşturuldu. Satırları düzenleyebilir ve kontrollü taslak hazırlayabilirsiniz.';
        return redirect()->route('qdms.registers.show',[$system,$id])->with('success',$message);
    }

    public function index(System $system)
    {
        QdmsAccess::check($system);
        $registers=DB::table('qdms_live_registers')->where('system_id',$system->id)
            ->whereNull('deleted_at')->orderBy('type_code')->orderBy('title')->get();
        $archived=DB::table('qdms_live_registers')->where('system_id',$system->id)
            ->whereNotNull('deleted_at')->orderByDesc('deleted_at')->get();
        return view('qdms.registers.index',[
            'system'=>$system,'registers'=>$registers,'archived'=>$archived,
            'canEdit'=>QdmsAccess::can($system,'edit'),
        ]);
    }

    public function store(Request $request,System $system)
    {
        QdmsAccess::check($system,'edit');
        $data=$request->validate([
            'type_code'=>['required',Rule::in(['LS','PL'])],
            'code'=>['nullable','string','max:100','regex:/^[A-Za-z0-9_.-]+$/',
                Rule::unique('qdms_live_registers','code')->where('system_id',$system->id)],
            'title'=>'required|string|max:255',
            'columns'=>'nullable|string|max:1400',
            'source_key'=>['nullable',Rule::in(['manual','qdms_documents'])],
        ]);
        $sourceKey=$data['source_key']??'manual';
        if($sourceKey==='qdms_documents' && $data['type_code']!=='LS')
            throw ValidationException::withMessages(['source_key'=>'Doküman sicili kaynağı yalnızca LS listesinde kullanılabilir.']);
        $columns=$sourceKey==='qdms_documents'
            ? ['Doküman No','Doküman Adı','Tür','Revizyon','Yayın Tarihi','Durum']
            : array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/', $data['columns']??'')),fn($v)=>$v!==''));
        if (!$columns && $sourceKey==='manual') $columns = $data['type_code']==='PL'
            ? ['Faaliyet','Sorumlu','Hedef Tarih','Durum'] : ['Kod','Açıklama','Sorumlu','Durum'];
        $data['code'] = strtoupper((string)($data['code']??''));
        if($data['code']==='') {
            $data['code'] = $data['type_code'].'-'.strtoupper(Str::random(10));
        }
        if (count($columns)<2 || count($columns)>10 || count($columns)!==count(array_unique($columns))) {
            throw ValidationException::withMessages(['columns'=>'2–10 benzersiz sütun adı girin (her satıra bir sütun).']);
        }
        foreach($columns as $c) if ((function_exists('mb_strlen') ? mb_strlen($c,'UTF-8') : strlen($c))>80) throw ValidationException::withMessages(['columns'=>'Sütun adı en fazla 80 karakter olabilir.']);
        $id=DB::table('qdms_live_registers')->insertGetId([
            'system_id'=>$system->id,'type_code'=>$data['type_code'], 'source_key'=>$sourceKey,
            'code'=>$data['code'],'title'=>$data['title'],
            'columns'=>json_encode($columns,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            'created_by'=>auth()->id(),'updated_by'=>auth()->id(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        QdmsControl::audit($system,'live_register',$id,'register_created',['code'=>$data['code'],'type'=>$data['type_code']]);
        return redirect()->route('qdms.registers.show',[$system,$id])->with('success','Canlı kayıt oluşturuldu. Satırları ekleyebilirsiniz.');
    }

    public function show(System $system,int $register)
    {
        QdmsAccess::check($system);
        $row=$this->record($system,$register);
        $columns=$this->columns($row->columns);
        $entries=DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')
            ->orderBy('sort_order')->orderBy('id')->get();
        $snapshot= $row->controlled_document_id
            ? Document::where('system_id',$system->id)->find($row->controlled_document_id) : null;
        $snapshotLatest=$snapshot?->versions()->orderByDesc('id')->first();
        $sourceAt=$snapshotLatest?->content['live_register']['snapshot_at'] ?? null;
        $isChanged= !$snapshotLatest || !$sourceAt || $row->updated_at > $sourceAt;
        return view('qdms.registers.show',[
            'system'=>$system,'register'=>$row,'columns'=>$columns,'entries'=>$entries,
            'snapshot'=>$snapshot,'snapshotLatest'=>$snapshotLatest,'isChanged'=>$isChanged,
            'canEdit'=>QdmsAccess::can($system,'edit'),
        ]);
    }

    public function addRow(Request $request,System $system,int $register)
    {
        QdmsAccess::check($system,'edit');
        $row=$this->record($system,$register);
        abort_if(($row->source_key??'manual')!=='manual',409,'Bu liste yayınlı doküman sicilinden yenilenir. Elle satır eklenemez.');
        $columns=$this->columns($row->columns);
        $data=$request->validate(['values'=>'required|array','values.*'=>'nullable|string|max:1500']);
        $values=array_values($data['values']);
        if(count($values)!==count($columns)) throw ValidationException::withMessages(['values'=>'Sütun sayısı değişti, sayfayı yenileyin.']);
        if(!array_filter($values,fn($v)=>trim((string)$v)!=='')) throw ValidationException::withMessages(['values'=>'En az bir sütunu doldurun.']);
        $rowId=DB::transaction(function() use($system,$register,$values){
            $locked=DB::table('qdms_live_registers')->where('id',$register)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($locked,404);
            $count=DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')->count();
            if($count>=1000) throw ValidationException::withMessages(['values'=>'Bu kayıtta en fazla 1000 aktif satır olabilir.']);
            $sort=(int)DB::table('qdms_live_register_rows')->where('register_id',$register)->max('sort_order')+1;
            $id=DB::table('qdms_live_register_rows')->insertGetId([
                'register_id'=>$register,'row_data'=>json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'sort_order'=>$sort,'created_by'=>auth()->id(),'updated_by'=>auth()->id(),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('qdms_live_registers')->where('id',$register)->update(['updated_at'=>now(),'updated_by'=>auth()->id()]);
            QdmsControl::audit($system,'live_register_row',$id,'row_created',['register_id'=>$register,'values'=>$values]);
            return $id;
        });
        return back()->with('success','Satır eklendi (#'.$rowId.'). Kontrollü sürüm kendiliğinden değişmedi.');
    }

    public function updateRow(Request $request,System $system,int $register,int $rowId)
    {
        QdmsAccess::check($system,'edit');
        $reg=$this->record($system,$register);
        abort_if(($reg->source_key??'manual')!=='manual',409,'Bu liste yayınlı doküman sicilinden yenilenir.');
        $columns=$this->columns($reg->columns);
        $v=$request->validate(['values'=>'required|array','values.*'=>'nullable|string|max:1500','reason'=>'required|string|min:5|max:1000']);
        $values=array_values($v['values']);
        if(count($values)!==count($columns)) throw ValidationException::withMessages(['values'=>'Sütun sayısı hatalı.']);
        $original=DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')->find($rowId);
        abort_unless($original,404);
        DB::transaction(function()use($rowId,$register,$system,$values,$v,$original){
            $locked=DB::table('qdms_live_registers')->where('id',$register)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($locked,404);
            DB::table('qdms_live_register_rows')->where('id',$rowId)->update([
                'row_data'=>json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'updated_by'=>auth()->id(),'updated_at'=>now(),
            ]);
            DB::table('qdms_live_registers')->where('id',$register)->update(['updated_at'=>now(),'updated_by'=>auth()->id()]);
            QdmsControl::audit($system,'live_register_row',$rowId,'row_updated',['values'=>$values,'reason'=>$v['reason']],['values'=>$this->columns($original->row_data)]);
        });
        return back()->with('success','Canlı satır güncellendi. Önceki kontrollü doküman değişmedi.');
    }

    public function removeRow(Request $request,System $system,int $register,int $rowId)
    {
        QdmsAccess::check($system,'edit');
        $reg=$this->record($system,$register);
        abort_if(($reg->source_key??'manual')!=='manual',409,'Bu liste yayınlı doküman sicilinden yenilenir.');
        $data=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        $row=DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')->find($rowId);
        abort_unless($row,404);
        DB::transaction(function() use($rowId,$row,$register,$system,$data){
            $locked=DB::table('qdms_live_registers')->where('id',$register)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($locked,404);
            DB::table('qdms_live_register_rows')->where('id',$rowId)->update(['deleted_at'=>now(),'updated_at'=>now(),'updated_by'=>auth()->id()]);
            DB::table('qdms_live_registers')->where('id',$register)->update(['updated_at'=>now(),'updated_by'=>auth()->id()]);
            QdmsControl::audit($system,'live_register_row',$rowId,'row_archived',['reason'=>$data['reason'],'register_id'=>$register],['values'=>$this->columns($row->row_data)]);
        });
        return back()->with('success','Satır arşivlendi. Kontrollü sürümler korunuyor.');
    }

    public function syncDocuments(Request $request,System $system,int $register)
    {
        QdmsAccess::check($system,'edit');
        $data=$request->validate(['reason'=>'required|string|min:8|max:1000']);
        $reg=$this->record($system,$register);
        abort_unless($reg->type_code==='LS' && ($reg->source_key??'')==='qdms_documents',409);
        $total=DB::transaction(function()use($system,$register,$data){
            $locked=DB::table('qdms_live_registers')->where('id',$register)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($locked && ($locked->source_key??'')==='qdms_documents',404);
            $docs=Document::where('system_id',$system->id)->with('type')->orderBy('doc_no')->get();
            $rows=[];
            foreach($docs as $doc){
                $version=$doc->versions()->where('status','published')->orderByDesc('id')->first();
                if(!$version)continue;
                $rows[]=[(string)$doc->doc_no,(string)$doc->title,(string)($doc->type?->name??''),
                    'R'.str_pad((string)$version->revision_no,2,'0',STR_PAD_LEFT),
                    $version->published_at?->format('d.m.Y')??'', 'Yayınlı'];
            }
            if(count($rows)>900) throw ValidationException::withMessages(['reason'=>"900'den çok yayınlı doküman var. Kaynağı bölmek için ayrı liste tanımlayın."]);
            $before=DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')->count();
            DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')
                ->update(['deleted_at'=>now(),'updated_by'=>auth()->id(),'updated_at'=>now()]);
            foreach($rows as $i=>$values){
                DB::table('qdms_live_register_rows')->insert([
                    'register_id'=>$register,'row_data'=>json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'sort_order'=>$i+1,'created_by'=>auth()->id(),'updated_by'=>auth()->id(),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            DB::table('qdms_live_registers')->where('id',$register)->update(['updated_at'=>now(),'updated_by'=>auth()->id()]);
            QdmsControl::audit($system,'live_register',$register,'document_register_synced',[
                'previous_rows'=>$before,'new_rows'=>count($rows),'reason'=>$data['reason'],
            ]);
            return count($rows);
        });
        return back()->with('success',"Yayınlı doküman sicili yenilendi ({$total} satır). Önceki kontrollü sürüm değişmedi.");
    }

    public function snapshot(Request $request,System $system,int $register)
    {
        QdmsAccess::check($system,'edit');
        $reg=$this->record($system,$register);
        $v=$request->validate([
            'doc_no'=>'required|string|max:100',
            'reason'=>'required|string|min:8|max:1000',
        ]);
        $document=DB::transaction(function() use($system,$reg,$v){
            $current=DB::table('qdms_live_registers')->where('id',$reg->id)->where('system_id',$system->id)->lockForUpdate()->first();
            abort_unless($current && !$current->deleted_at,404);
            $columns=$this->columns($current->columns);
            $rows=DB::table('qdms_live_register_rows')->where('register_id',$reg->id)->whereNull('deleted_at')
                ->orderBy('sort_order')->orderBy('id')->get();
            if(!$rows->count()) throw ValidationException::withMessages(['reason'=>'Önce en az bir canlı satır oluşturun.']);
            if($rows->count()>250) throw ValidationException::withMessages(['reason'=>'Kontrollü tek sürüm en fazla 250 satır içerir; listeyi bölün.']);
            $doc=$current->controlled_document_id
                ? Document::where('system_id',$system->id)->lockForUpdate()->find($current->controlled_document_id)
                : null;
            if ($current->controlled_document_id && !$doc) throw ValidationException::withMessages(['doc_no'=>'Bağlı doküman arşivde olabilir. Önce geri yükleyin.']);
            if($doc && $doc->status!=='draft') throw ValidationException::withMessages([
                'reason'=>'Bağlı doküman taslak değil. Önce normal QDMS Yeni Revizyon işlemiyle taslak oluşturun.',
            ]);
            if($doc && $doc->doc_no!==$v['doc_no']) throw ValidationException::withMessages(['doc_no'=>'Bağlı dokümanın numarası değiştirilemez.']);
            $type=DocumentType::where('system_id',$system->id)->where('code',$current->type_code)->first();
            if(!$type) throw ValidationException::withMessages(['doc_no'=>'Önce Doküman Türleri > Başlangıç Şablonlarını Kur üzerinden '.$current->type_code.' türünü oluşturun.']);
            $template=Template::where('system_id',$system->id)->where('type_id',$type->id)->where('code','QDMS-BASE-'.$current->type_code)->first();
            $tv=$template?->versions()->latest('version_no')->first();
            if(!$doc && Document::withTrashed()->where('system_id',$system->id)->where('doc_no',$v['doc_no'])->exists()) {
                throw ValidationException::withMessages(['doc_no'=>'Doküman numarası bu KYS içinde zaten kullanılıyor.']);
            }
            if(!$doc) {
                $doc=Document::create([
                    'system_id'=>$system->id,'type_id'=>$type->id,'template_id'=>$template?->id,
                    'doc_no'=>$v['doc_no'],'title'=>$current->title,'status'=>'draft',
                    'current_revision'=>0,'created_by'=>auth()->id(),
                ]);
            }
            $last=$doc->versions()->latest('id')->first();
            $revision=$last?(int)$last->revision_no:0;
            $iteration=$last?((int)$last->draft_iteration+1):1;
            $blocks=[];$values=[];
            $make=function($type,$params,$val=null)use(&$blocks,&$values){
                $id=(string) Str::uuid();$block=['id'=>$id,'type'=>$type,'origin'=>'user']+$params;
                $blocks[]=$block;if($val!==null)$values[$id]=$val;
            };
            $make('heading',['level'=>1,'text'=>$current->title]);
            $make('paragraph',[],'Kaynak: '.$current->code.' | Anlık görüntü: '.now()->format('d.m.Y H:i'));
            $arrayRows=$rows->map(fn($r)=>$this->columns($r->row_data))->all();
            $chunks=[];$chunk=[];$length=0;
            foreach($arrayRows as $cells){
                $line=implode(' | ',array_map(fn($s)=>str_replace(["\r","\n","|"],[' ',' ','/'],(string)$s),array_slice(array_pad($cells,count($columns),''),0,count($columns))));
                if(strlen($line)>7000) throw ValidationException::withMessages(['reason'=>'Bir satır çok uzun, satır içeriğini kısaltın.']);
                if(count($chunk)>=30 || ($length+strlen($line))>10000){ $chunks[]=$chunk; $chunk=[]; $length=0; }
                $chunk[]=$line;$length+=strlen($line)+1;
            }
            if($chunk)$chunks[]=$chunk;
            foreach($chunks as $chunk){ $make('table',['columns'=>$columns],implode("\n",$chunk)); }
            $content=[
                'format'=>'blocks_v1','blocks'=>$blocks,'values'=>$values,
                'document_meta'=>['doc_no_snapshot'=>$doc->doc_no,'title_snapshot'=>$current->title,
                    'department'=>'','revision_mode'=>'auto'],
                'live_register'=>['register_id'=>$current->id,'code'=>$current->code,
                    'snapshot_at'=>now()->toDateTimeString(),'row_count'=>$rows->count(),'columns'=>$columns],
            ];
            if(strlen(json_encode($content,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>330000)
                throw ValidationException::withMessages(['reason'=>'Liste çok büyük. Kontrollü sürüm için satırları bölün.']);
            $version=$doc->versions()->create([
                'template_version_id'=>null,'revision_no'=>$revision,'draft_iteration'=>$iteration,
                'status'=>'draft','content'=>$content,'created_by'=>auth()->id(),
                'change_reason'=>$v['reason'],'content_sha256'=>QdmsContentIntegrity::hash($content),
            ]);
            if(!$current->controlled_document_id) DB::table('qdms_live_registers')->where('id',$current->id)
                ->update(['controlled_document_id'=>$doc->id,'updated_by'=>auth()->id()]);
            QdmsControl::audit($system,'live_register',$current->id,'controlled_snapshot_created',[
                'document_id'=>$doc->id,'version_id'=>$version->id,'revision'=>$revision,
                'row_count'=>$rows->count(),'reason'=>$v['reason'],
            ]);
            return $doc;
        });
        return redirect()->route('qdms.documents.show',[$system,$document])
            ->with('success','Kontrollü liste/plan taslağı oluşturuldu. Yayınlamak için dört aşamalı iş akışı gereklidir.');
    }

    /** One-save spreadsheet style daily grid; published snapshots stay immutable. */
    public function gridSave(Request $request,System $system,int $register)
    {
        QdmsAccess::check($system,'edit');
        $reg=$this->record($system,$register);
        abort_if(($reg->source_key??'manual')!=='manual',422,'Otomatik veri kaynağına elle satır yazılamaz.');
        $v=$request->validate(['rows_json'=>'required|string|max:350000',
            'reason'=>'required|string|min:8|max:1000']);
        $input=json_decode($v['rows_json'],true);
        $columns=$this->columns($reg->columns);
        if(!is_array($input)||count($input)>500)
            throw ValidationException::withMessages(['rows_json'=>'Grid en fazla 500 satırı tek işlemde kaydedebilir.']);
        $seen=[];
        foreach($input as $row){
            if(!is_array($row)||!is_array($row['values']??null)||count($row['values'])!==count($columns))
                throw ValidationException::withMessages(['rows_json'=>'Satır/sütun yapısı geçersiz.']);
            foreach($row['values'] as $cell)if(!is_string($cell) || strlen($cell)>1500)
                throw ValidationException::withMessages(['rows_json'=>'Her hücre en fazla 1500 karakter olabilir.']);
            $id=(int)($row['id']??0);
            if($id){if(isset($seen[$id]))throw ValidationException::withMessages(['rows_json'=>'Aynı satır tekrarlandı.']);$seen[$id]=true;}
        }
        DB::transaction(function()use($system,$reg,$input,$v){
            $locked=DB::table('qdms_live_registers')->where('id',$reg->id)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();abort_unless($locked,404);
            $records=DB::table('qdms_live_register_rows')->where('register_id',$reg->id)->whereNull('deleted_at')
                ->lockForUpdate()->get()->keyBy('id');
            $index=0;$added=0;$updated=0;$removed=0;
            foreach($input as $row){
                $index++;$id=(int)($row['id']??0);
                $values=array_map('trim',$row['values']);
                $remove=(bool)($row['remove']??false);
                if($id){
                    $existing=$records->get($id);
                    if(!$existing)throw ValidationException::withMessages(['rows_json'=>'Kayıt bulunamadı veya bu listeye ait değil.']);
                    if($remove){DB::table('qdms_live_register_rows')->where('id',$id)->update([
                        'deleted_at'=>now(),'updated_at'=>now(),'updated_by'=>auth()->id()]);$removed++;
                        QdmsControl::audit($system,'live_register_row',$id,'row_archived',['reason'=>$v['reason']]);continue;}
                    $old=json_decode((string)$existing->row_data,true)?:[];
                    if($old!==$values || (int)$existing->sort_order!==$index){
                        DB::table('qdms_live_register_rows')->where('id',$id)->update([
                            'row_data'=>json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                            'sort_order'=>$index,'updated_at'=>now(),'updated_by'=>auth()->id()]);$updated++;
                        QdmsControl::audit($system,'live_register_row',$id,'row_updated',
                            ['values'=>$values,'reason'=>$v['reason']],['values'=>$old]);
                    }
                } elseif(!$remove && array_filter($values,fn($x)=>$x!=='')){
                    $new=DB::table('qdms_live_register_rows')->insertGetId([
                        'register_id'=>$reg->id,'row_data'=>json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                        'sort_order'=>$index,'created_by'=>auth()->id(),'updated_by'=>auth()->id(),
                        'created_at'=>now(),'updated_at'=>now()]);$added++;
                    QdmsControl::audit($system,'live_register_row',$new,'row_created',
                        ['register_id'=>$reg->id,'values'=>$values,'reason'=>$v['reason']]);
                }
            }
            if($added||$updated||$removed)DB::table('qdms_live_registers')->where('id',$reg->id)
                ->update(['updated_at'=>now(),'updated_by'=>auth()->id()]);
        });
        return redirect()->route('qdms.registers.show',[$system,$register])
            ->with('success','Tablo kaydedildi; önceki onaylı doküman sürümü değiştirilmedi.');
    }
    /** Reorder, add or rename columns while preserving existing cell values by old index. */
    public function columnsSave(Request $request,System $system,int $register)
    {
        QdmsAccess::check($system,'edit');
        $reg=$this->record($system,$register);
        abort_if(($reg->source_key??'manual')!=='manual',422,'Sicil sütunları sabittir.');
        $v=$request->validate(['columns_json'=>'required|string|max:8000',
            'reason'=>'required|string|min:8|max:1000']);
        $requested=json_decode($v['columns_json'],true);
        $previous=$this->columns($reg->columns);
        if(!is_array($requested)||count($requested)<2||count($requested)>10)
            throw ValidationException::withMessages(['columns_json'=>'2–10 sütun seçin.']);
        $labels=[];$from=[];
        foreach($requested as $entry){
            $label=trim((string)($entry['label']??''));
            if($label===''||strlen($label)>80||in_array($label,$labels,true))
                throw ValidationException::withMessages(['columns_json'=>'Sütun adları benzersiz ve en fazla 80 karakter olmalı.']);
            $old=$entry['old_index']??null;
            if($old!==null&&(!is_int($old)||$old<0||$old>=count($previous)))
                throw ValidationException::withMessages(['columns_json'=>'Sütun eşleştirmesi geçersiz.']);
            $labels[]=$label;$from[]=$old;
        }
        DB::transaction(function()use($system,$register,$labels,$from,$previous,$v){
            $locked=DB::table('qdms_live_registers')->where('id',$register)->where('system_id',$system->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();abort_unless($locked,404);
            $rows=DB::table('qdms_live_register_rows')->where('register_id',$register)->whereNull('deleted_at')
                ->lockForUpdate()->get();
            foreach($rows as $row){
                $values=json_decode((string)$row->row_data,true)?:[];
                $mapped=array_map(fn($i)=>$i===null?'':(string)($values[$i]??''),$from);
                DB::table('qdms_live_register_rows')->where('id',$row->id)->update([
                    'row_data'=>json_encode($mapped,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'updated_by'=>auth()->id(),'updated_at'=>now()]);
            }
            DB::table('qdms_live_registers')->where('id',$register)->update([
                'columns'=>json_encode($labels,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'updated_by'=>auth()->id(),'updated_at'=>now()]);
            QdmsControl::audit($system,'live_register',$register,'columns_changed',
                ['columns'=>$labels,'reason'=>$v['reason']],['columns'=>$previous]);
        });
        return redirect()->route('qdms.registers.show',[$system,$register])
            ->with('success','Sütunlar güncellendi. Mevcut satırlar eski sütun eşleştirmeleriyle korundu.');
    }

    public function archive(Request $request,System $system,int $register)
    {
        QdmsControl::manager($system);
        $row=$this->record($system,$register);
        $v=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        DB::table('qdms_live_registers')->where('id',$row->id)->update(['deleted_at'=>now(),'updated_at'=>now(),'updated_by'=>auth()->id()]);
        QdmsControl::audit($system,'live_register',$row->id,'register_archived',['reason'=>$v['reason']]);
        return redirect()->route('qdms.registers.index',$system)->with('success','Canlı kayıt arşivlendi. Önceki kontrollü sürümler saklandı.');
    }

    public function restore(System $system,int $register)
    {
        QdmsControl::manager($system);
        $row=$this->record($system,$register,true);
        DB::table('qdms_live_registers')->where('id',$row->id)->update(['deleted_at'=>null,'updated_at'=>now(),'updated_by'=>auth()->id()]);
        QdmsControl::audit($system,'live_register',$row->id,'register_restored');
        return back()->with('success','Canlı kayıt geri yüklendi.');
    }
}
