<?php

namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\{Asset, Document, DocumentVersion, System};
use App\Support\{QdmsAccess, QdmsContentIntegrity, QdmsDocumentControl, QdmsDocumentMetadata, QdmsDocumentReferences, QdmsWorkflow, QdmsControl};
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Export a specifically selected, saved QDMS document version.
 * No revisions are created and no content is mutated during export.
 */
class DocumentExportController extends Controller
{
    public function archivedPrint(System $system,int $documentId,int $versionId)
    {
        QdmsControl::manager($system);
        $doc=Document::onlyTrashed()->where('system_id',$system->id)->findOrFail($documentId);
        $version=$doc->versions()->findOrFail($versionId);
        $data=$this->data($system,$doc,$version);
        return $this->previewResponse($system,$doc,$version,$data);
    }

    public function archivedPdf(System $system,int $documentId,int $versionId)
    {
        QdmsControl::manager($system);
        $doc=Document::onlyTrashed()->where('system_id',$system->id)->findOrFail($documentId);
        $version=$doc->versions()->findOrFail($versionId);
        return $this->pdf($system,$doc,$version);
    }

    public function printView(System $system, Document $document, DocumentVersion $version)
    {
        $data = $this->data($system, $document, $version);
        return $this->previewResponse($system,$document,$version,$data);
    }

    /** Exact downloaded PDF shown inline: preview and export can no longer diverge. */
    private function previewResponse(System $system, Document $document, DocumentVersion $version, array $data)
    {
        $pdfUrl = $document->trashed()
            ? route('qdms.documents.archived.pdf',[$system,$document->id,$version->id])
            : route('qdms.documents.export.pdf',[$system,$document,$version]);
        if (!$document->trashed() && request()->query('qdms_form_record')!==null) {
            $record=request()->validate(['qdms_form_record'=>'required|integer|min:1'])['qdms_form_record'];
            $pdfUrl=route('qdms.documents.export.pdf',[$system,$document,$version,'qdms_form_record'=>$record]);
        }
        $backUrl = $document->trashed()
            ? route('qdms.documents.archived',[$system,$document->id])
            : route('qdms.documents.versions.show',[$system,$document,$version]);
        return response()->view('qdms.documents.preview',[ 'data'=>$data, 'pdfUrl'=>$pdfUrl, 'backUrl'=>$backUrl ])
            ->header('Cache-Control','private, no-store')
            ->header('X-Content-Type-Options','nosniff');
    }

    /**
     * Deterministic A4 PDF: content and decorations are placed on a single
     * Dompdf canvas in points, not via CSS @page, fixed HTML or negative offsets.
     */
    public function pdf(System $system, Document $document, DocumentVersion $version, ?int $savedRecordId=null)
    {
        $data = $this->data($system, $document, $version);
        // Sadece yayimlanmis surumun, degistirilmeden turetilen bos gorunumu.
        $blank = $savedRecordId===null && request()->query('mode') === 'blank';
        if ($blank) {
            abort_unless($version->status === 'published', 404);
            $typeText = mb_strtolower((string) ($document->type?->code ?? '') . ' ' . (string) ($document->type?->name ?? ''), 'UTF-8');
            abort_unless((bool) preg_match('/(^|[^a-z])(ls|pl|fr)([^a-z]|$)|liste|plan|form/u', $typeText), 404);
        }
        if (!$data['integrityOk']) {
            return redirect()
                ->route($document->trashed() ? 'qdms.documents.archived.print' : 'qdms.documents.export.print',
                    $document->trashed() ? [$system, $document->id, $version->id] : [$system, $document, $version])
                ->with('qdms_export_error', 'İçerik bütünlüğü doğrulanmadı. PDF üretilmedi; sürüm kontrol edilmeli.');
        }
        $derived=false;
        if ($savedRecordId!==null || request()->boolean('qdms_dynamic') || request()->query('qdms_form_record')!==null) {
            abort_if($blank || $document->trashed(),422,'Dinamik çıktı bu mod ile birlikte kullanılamaz.');
            $params=$savedRecordId!==null?['qdms_form_record'=>$savedRecordId]:request()->validate(['qdms_record_id'=>'nullable|string|max:120','qdms_form_record'=>'nullable|integer|min:1']);
            if (isset($params['qdms_form_record'])) {
                $entry=DB::table('qdms_records')->where('system_id',$system->id)->where('document_version_id',$version->id)->where('record_type','form_response')->whereNull('deleted_at')->find($params['qdms_form_record']);
                abort_unless($entry,404);
                $snapshot=json_decode((string)$entry->data_snapshot,true)?:[];
                $saved=$snapshot['dynamic_form']??null;
                abort_unless(is_array($saved)&&is_array($saved['content']??null)&&(int)($snapshot['form_document_id']??0)===(int)$document->id&&QdmsContentIntegrity::matches($saved['content'],$saved['sha256']??null),422,'Dinamik form kaydının bütünlüğü doğrulanamadı.');
                if (!empty($saved['requires_admin']) || \App\Support\QdmsStudioForm::needsAdmin($saved['content'])) \App\Support\QdmsDynamicSourceCatalog::authorize($system);
                $filled=$saved['content'];$instanceLabel='Form kaydı #'.$entry->id.' · Ana kayıt: '.($saved['record_id']??'—');
            } else {
                abort_unless($version->status==='published',422,'Dinamik çıktı için yayınlı sürüm seçin.');
                $instance=\App\Support\QdmsStudioForm::resolve($system,$data['content'],(string)($params['qdms_record_id']??''));
                $filled=$instance['content'];$instanceLabel='Anlık veri önizlemesi';
            }
            $data['content']=$filled;$data['blocks']=$filled['blocks']??[];$data['values']=$filled['values']??[];
            $data['derived_label']=$instanceLabel;$data['signatures']=[];$derived=true;
        }
        if ($blank) {
            // Butunluk kontrolu orijinal kayitta yapildi; DB icerigine dokunulmaz.
            // Tablo kolonlari ve dokuman basligi kalir, satirlar bosaltilir.
            foreach ($data['blocks'] as &$block) {
                if (!is_array($block)) continue;
                if (($block['type'] ?? '') === 'table') {
                    $block['rows'] = [];
                    $id = (string)($block['id'] ?? '');
                    if ($id !== '') $data['values'][$id] = '';
                } elseif (($block['type'] ?? '') === 'field') {
                    $id=(string)($block['id']??'');
                    if ($id !== '') $data['values'][$id]='';
                }
            }
            unset($block);
        }
        if (!class_exists(Dompdf::class) || !class_exists(Options::class)) {
            abort(503, 'QDMS PDF için mevcut Dompdf kurulumu bulunamadı.');
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isFontSubsettingEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        // Blank page only: the canvas compositor handles every article line.
        $dompdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"></head><body></body></html>', 'UTF-8');
        $page=$data['content']['layout']['page']??[];
        $size=in_array($page['size']??null,['A4','A3'],true)?$page['size']:'A4';
        $orientation=in_array($page['orientation']??null,['portrait','landscape'],true)?$page['orientation']:'portrait';
        $dompdf->setPaper($size,$orientation);
        $dompdf->render();

        $logoPath = null;
        $logoUri = $data['logoDataUri'] ?? null;
        if (is_string($logoUri) && preg_match('~^data:image/(png|jpeg);base64,(.+)$~s', $logoUri, $match)) {
            $raw = base64_decode($match[2], true);
            if ($raw !== false && strlen($raw) <= 2097152) {
                $temp = tempnam(sys_get_temp_dir(), 'qdms_pdf_');
                if ($temp !== false) {
                    $ext = $match[1] === 'jpeg' ? '.jpg' : '.png';
                    $logoPath = $temp . $ext;
                    if (!rename($temp, $logoPath) || file_put_contents($logoPath, $raw) === false) {
                        @unlink($temp);
                        @unlink($logoPath);
                        $logoPath = null;
                    }
                }
            }
        }

        try {
            $renderer = new \App\Support\QdmsFixedPagePdf(
                $dompdf->getCanvas(), $dompdf->getFontMetrics(), $data, $logoPath
            );
            $renderer->render();
            $bytes = $dompdf->output();
        } finally {
            if ($logoPath && is_file($logoPath)) @unlink($logoPath);
        }

        $safe = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $data['docNo']) ?: 'DOKUMAN';
        $fileName = sprintf(($derived ? 'DINAMIK_' : '') . ($blank ? 'BOS_' : '') . ($document->trashed() ? 'ARSIV_' : '').'QDMS_%s_R%02d_V%d.pdf',
            $safe, (int) $version->revision_no, (int) $version->id);
        if ($derived && isset($params['qdms_form_record'])) $fileName=pathinfo($fileName,PATHINFO_FILENAME).'_FRK'.(int)$params['qdms_form_record'].'.pdf';
        $disposition = request()->boolean('inline') ? 'inline' : 'attachment';
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . $fileName . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function data(System $system, Document $document, DocumentVersion $version): array
    {
        QdmsAccess::check($system);
        abort_unless((int) $document->system_id === (int) $system->id, 404);
        abort_unless((int) $version->document_id === (int) $document->id, 404);

        $content = $version->content;
        $content = is_array($content) ? $content : [];
        $integrityOk = QdmsContentIntegrity::matches($content, $version->content_sha256);
        $workflow = QdmsWorkflow::get($system);
        $workflowHistory = $workflow
            ? DB::table('qdms_workflow_actions')
                ->where('workflow_id', $workflow->id)
                ->where('subject_type', 'document')
                ->where('subject_id', $document->id)
                ->orderBy('id')->get()
            : collect();

        $metadata = QdmsDocumentMetadata::forForm($content, (int) $version->revision_no);
        $docNo = trim((string) ($content['document_meta']['doc_no_snapshot'] ?? ''));
        if ($docNo === '') $docNo = (string) $document->doc_no;

        return [
            'system' => $system,
            'document' => $document,
            'version' => $version,
            'content' => $content,
            'isArchived' => $document->trashed(),
            'metadata' => $metadata,
            'docNo' => $docNo,
            'docTitle' => (string) ($content['document_meta']['title_snapshot'] ?? $document->title),
            'isBlockDocument' => ($content['format'] ?? '') === 'blocks_v1',
            'blocks' => is_array($content['blocks'] ?? null) ? $content['blocks'] : [],
            'values' => is_array($content['values'] ?? null) ? $content['values'] : [],
            'referenceMap' => QdmsDocumentReferences::forVersion($system, $version),
            'signatures' => QdmsDocumentControl::forVersion($version, $workflowHistory),
            'revisionHistory' => collect($content['blocks'] ?? [])->contains(fn($b) => is_array($b) && ($b['type'] ?? null) === 'revision_history')
                ? \App\Support\QdmsRevisionHistory::rows($document, $version) : [],
            'integrityOk' => $integrityOk,
            'logoDataUri' => $this->logoDataUri($system),
            'generatedAt' => now()->format('d.m.Y H:i'),
        ];
    }

    private function css(): string
    {
        $file = public_path('assets/qdms/studio-v17-print.css');
        abort_unless(is_file($file), 500, 'QDMS çıktı stili bulunamadı.');
        return (string) file_get_contents($file);
    }

    /** Embed only verified local PNG/JPEG logo bytes (no remote fetch). */
    private function logoDataUri(System $system): ?string
    {
        $assetId = (int) ($system->settings['logo_asset_id'] ?? 0);
        if ($assetId <= 0) return null;
        $asset = Asset::query()->where('system_id', $system->id)->where('kind', 'logo')->find($assetId);
        if (!$asset || (int) $asset->size_bytes > 2097152) return null;
        if (!in_array($asset->mime_type, ['image/png', 'image/jpeg', 'image/webp'], true)) return null;
        if (!Storage::disk($asset->disk)->exists($asset->path)) return null;
        $bytes = Storage::disk($asset->disk)->get($asset->path);
        if (strlen($bytes) > 2097152 || !class_exists(\finfo::class)) return null;

        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($detected !== $asset->mime_type) return null;
        if ($detected === 'image/webp') {
            // Dompdf versions vary in WebP support; convert only when GD exists.
            if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) return null;
            $image = @imagecreatefromstring($bytes);
            if ($image === false) return null;
            ob_start();
            $converted = imagepng($image);
            $bytes = (string) ob_get_clean();
            imagedestroy($image);
            if (!$converted) return null;
            $detected = 'image/png';
        }
        return 'data:' . $detected . ';base64,' . base64_encode($bytes);
    }
}
