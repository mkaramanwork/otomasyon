<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{System,Document};
use App\Support\{QdmsAccess,QdmsControl};
use Dompdf\{Dompdf,Options};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Son yayimlanmis surumleri gosteren, salt-okunur kontrollu kutuphane. */
class DocumentRegisterController extends Controller
{
    public function index(Request $request, System $system)
    {
        QdmsAccess::check($system);
        $v=$request->validate([
            'title'=>'nullable|string|max:150',
            'status'=>['nullable',Rule::in(['all','published'])],
            'type'=>'nullable|string|max:70',
            'search'=>'nullable|string|max:150',
            'format'=>['nullable',Rule::in(['html','pdf','xlsx'])],
        ]);
        $title=trim((string)($v['title']??'KONTROLLU DOKUMAN LISTESI')) ?: 'KONTROLLU DOKUMAN LISTESI';
        $status='published'; // Personel kutuphanesinde taslaklar asla gosterilmez.
        $type=trim((string)($v['type']??''));
        $search=trim((string)($v['search']??''));
        $types=DB::table('qdms_document_types')->where('system_id',$system->id)
            ->whereNull('deleted_at')->orderBy('name')->get(['id','name','code']);
        $query=Document::query()->where('system_id',$system->id)->with('type')
            ->whereHas('versions',fn($q)=>$q->where('status','published'));
        if($type!=='') $query->where('type_id',$type);
        if($search!=='') $query->where(function($q) use($search){
            $q->where('doc_no','like','%'.$search.'%')->orWhere('title','like','%'.$search.'%');
        });
        $documents=$query->orderBy('doc_no')->limit(3000)->get();
        $published=DB::table('qdms_document_versions')
            ->whereIn('document_id',$documents->pluck('id')->all())
            ->where('status','published')->orderByDesc('id')
            ->get(['id','document_id','revision_no','draft_iteration','published_at','content'])
            ->unique('document_id')->keyBy('document_id');
        // Gruplama tur kimligine gore; dokuman kodu degisse bile birarada kalir.
        $groups=$documents->groupBy(fn($d)=>(string)($d->type_id??0))
            ->sortKeys()->map(function($rows) {return $rows->sortBy('doc_no')->values();});
        $groups=$groups->sortBy(fn($rows)=>mb_strtolower((string)($rows->first()?->type?->name??'Diger'),'UTF-8'));
        $generatedAt=now()->format('d.m.Y H:i');
        $format=$v['format']??'html'; $pdfMode=$format==='pdf';
        $data=compact('system','title','status','type','search','types','documents','published','groups','generatedAt','pdfMode');
        if($format==='html') return response()->view('qdms.reports.document_register',$data)
            ->header('Cache-Control','private, no-store');
        if($format==='xlsx') {
            $rows=[];
            foreach($groups as $items) foreach($items as $doc) {
                $ver=$published[$doc->id]??null;
                $meta=is_array($ver?->content)?$ver->content:(json_decode((string)($ver?->content??''),true)?:[]);
                $irev=(int)($meta['document_meta']['content_revision']??0);
                $rev=$ver ? sprintf('R%02d / I%02d',$ver->revision_no,$irev) : '';
                $rows[]=[(string)$doc->doc_no,(string)$doc->title,(string)($doc->type?->name??''),$rev,'Yayimlandi',
                    $ver?->published_at?date('d.m.Y',strtotime((string)$ver->published_at)):'',
                    $ver?(string)route('qdms.documents.export.pdf',[$system,$doc,$ver->id]):''];
            }
            $path=tempnam(sys_get_temp_dir(),'qdms_lib_');
            if(!$path) abort(500,'Gecici dosya alani bulunamadi.');
            try {\App\Support\QdmsXlsxWriter::save($path,
                ['Dokuman No','Dokuman Adi','Tur','Yayindaki Revizyon','Durum','Yayin Tarihi','PDF Baglantisi'],
                $rows,'Kontrollu Dokumanlar',$title,$system->name.' | '.$generatedAt);}
            catch(\Throwable $e){@unlink($path);throw $e;}
            QdmsControl::audit($system,'document_register',null,'document_register_exported',
                ['count'=>$documents->count(),'format'=>'xlsx']);
            return response()->download($path,'QDMS_Kontrollu_Dokumanlar.xlsx',[
                'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control'=>'private, no-store'])->deleteFileAfterSend(true);
        }
        QdmsControl::audit($system,'document_register',null,'document_register_exported',
            ['count'=>$documents->count(),'format'=>'pdf']);
        $opts=new Options();$opts->set('isRemoteEnabled',false);$opts->set('isPhpEnabled',false);
        $opts->set('defaultFont','DejaVu Sans');
        $pdf=new Dompdf($opts);
        $pdf->loadHtml(view('qdms.reports.document_register',$data)->render(),'UTF-8');
        $pdf->setPaper('A4','landscape');$pdf->render();
        return response($pdf->output(),200,['Content-Type'=>'application/pdf',
            'Content-Disposition'=>'attachment; filename="QDMS_Kontrollu_Dokumanlar.pdf"',
            'Cache-Control'=>'private, no-store']);
    }
}
