<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Support\MkwepAccess;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    public function index()
    {
        $view = request()->query('view', 'guncel');
        if (!in_array($view, ['guncel', 'arsiv'], true)) {
            $view = 'guncel';
        }
        $documents = Document::with('latestRevision')
            ->where('status', $view)
            ->orderBy('doc_no')
            ->get();
        $counts = Document::selectRaw('status, COUNT(*) as total')
            ->whereIn('status', ['guncel', 'arsiv'])
            ->groupBy('status')
            ->pluck('total', 'status');
        return view('documents.index', compact('documents', 'view', 'counts'));
    }

    public function create()
    {
        return view('documents.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'doc_no' => ['required', 'string', 'max:255', 'unique:documents,doc_no'],
            'title' => ['required', 'string', 'max:255'],
            'revision_no' => ['required', 'integer', 'min:0'],
            'publish_date' => ['required', 'date'],
            'last_revision_date' => ['nullable', 'date'],
            'review_date' => ['nullable', 'date'],
            'revision_reason' => ['nullable', 'string'],
            'status' => ['required', 'in:guncel,arsiv'],
        ]);

        $validated['created_by'] = auth()->user()->name ?? 'system';
        $document = Document::create($validated);

        $mailSent = $this->sendNotification('documents.mail', ['document' => $document],
            "Yeni Dokuman - {$document->doc_no}",
            ['laboratuvar@aripet.com'], ['kalite@firma.com']);

        return redirect()->route('documents.index')->with(
            $mailSent ? 'success' : 'warning',
            $mailSent ? 'Dokuman kaydedildi ve bildirim gonderildi.' : 'Dokuman kaydedildi. E-posta bildirimi gonderilemedi; posta ayarlarinizi kontrol edin.'
        );
    }

    public function show(Document $document)
    {
        $document->load('revisions');
        return view('documents.show', compact('document'));
    }

    public function edit(Document $document)
    {
        $document->loadCount('revisions');
        return view('documents.edit', compact('document'));
    }

    public function update(Request $request, Document $document)
    {
        $document->loadCount('revisions');
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'revision_no' => ['required', 'integer', 'min:0'],
            'publish_date' => ['required', 'date'],
            'last_revision_date' => ['nullable', 'date'],
            'review_date' => ['nullable', 'date'],
            'revision_reason' => ['nullable', 'string'],
            'status' => ['required', 'in:guncel,arsiv'],
        ]);

        // A file-backed revision must only be incremented through storeRevision().
        if ($document->revisions_count > 0 && (int) $validated['revision_no'] !== (int) $document->revision_no) {
            throw ValidationException::withMessages([
                'revision_no' => 'Dosya revizyonu bulunan dokumanin revizyon numarasini buradan degistiremezsiniz. Detay ekranindan yeni revizyon ekleyin.',
            ]);
        }

        // Don't send an email if nothing changed.
        $document->fill($validated);
        if (! $document->isDirty()) {
            return redirect()->route('documents.edit', $document)->with('success', 'Degisiklik bulunmadi.');
        }
        $document->save();

        $mailSent = $this->sendNotification('documents.mail', ['document' => $document],
            "Dokuman Guncellendi - {$document->doc_no}",
            ['laboratuvar@aripet.com']);

        return redirect()->route('documents.index', ['view' => $document->status])->with(
            $mailSent ? 'success' : 'warning',
            $mailSent ? 'Dokuman guncellendi ve bildirim gonderildi.' : 'Dokuman guncellendi. E-posta bildirimi gonderilemedi; kayit korunuyor.'
        );
    }

    public function destroy(Document $document)
    {
        // Legacy DELETE route is retained for compatibility, but it NEVER deletes data.
        // Existing documents and their physical revision files are preserved.
        if ($document->status === 'arsiv') {
            return redirect()->route('documents.index', ['view' => 'arsiv'])
                ->with('warning', 'Dokuman zaten arsivde. Kayitlar ve revizyon dosyalari korunuyor.');
        }

        $document->update(['status' => 'arsiv']);
        return redirect()->route('documents.index', ['view' => 'arsiv'])
            ->with('success', 'Dokuman arsive alindi. Revizyon gecmisi ve dosyalar korundu.');
    }

    public function storeRevision(Request $request, Document $document)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,docx', 'max:4096'],
            'change_note' => ['nullable', 'string'],
            'revision_date' => ['required', 'date'],
            'review_date' => ['nullable', 'date'],
        ]);

        // Serialise revision numbering on this document to avoid simultaneous duplicate numbers.
        $revision = DB::transaction(function () use ($request, $validated, $document) {
            $locked = Document::whereKey($document->getKey())->lockForUpdate()->firstOrFail();
            $current = max((int) $locked->revision_no, (int) $locked->revisions()->max('revision_no'));
            $revNo = $current + 1;
            $path = $request->file('file')->store('documents', 'public');
            try {
                $revision = $locked->revisions()->create([
                    'revision_no' => $revNo,
                    'revision_date' => $validated['revision_date'],
                    'review_date' => $validated['review_date'] ?? null,
                    'change_note' => $validated['change_note'] ?? null,
                    'file_path' => $path,
                    'updated_by' => auth()->user()->name ?? 'system',
                ]);
                $locked->update([
                    'revision_no' => $revNo,
                    'last_revision_date' => $validated['revision_date'],
                    'review_date' => $validated['review_date'] ?? null,
                    'revision_reason' => $validated['change_note'] ?? null,
                ]);
                return $revision;
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
                throw $exception;
            }
        });

        $document->refresh();
        $mailSent = $this->sendNotification('documents.mail_rev', [
            'document' => $document,
            'revision' => $revision,
        ], "Yeni Revizyon - {$document->doc_no} / R{$revision->revision_no}",
            ['laboratuvar@aripet.com'], ['kalite@firma.com', 'bakim@firma.com']);

        return back()->with($mailSent ? 'success' : 'warning',
            $mailSent ? 'Revizyon kaydedildi ve bildirim gonderildi.' : 'Revizyon kaydedildi. E-posta bildirimi gonderilemedi; kayit korunuyor.');
    }

    /**
     * Serve the latest file through Laravel instead of public/storage URL.
     * Uses the existing MKWeP documents.view permission; no new DB tables.
     */
    public function viewLatestFile(Document $document)
    {
        $this->ensureDocumentViewPermission();
        $revision = $document->latestRevision;
        abort_unless($revision, 404, 'Bu dokuman icin dosya bulunamadi.');
        return $this->serveRevisionFile($document, $revision);
    }

    public function viewRevisionFile(Document $document, \App\Models\DocumentRevision $revision)
    {
        $this->ensureDocumentViewPermission();
        abort_unless((int) $revision->document_id === (int) $document->getKey(), 404);
        return $this->serveRevisionFile($document, $revision);
    }

    private function ensureDocumentViewPermission(): void
    {
        abort_unless(auth()->check(), 403);
        abort_unless(MkwepAccess::allowed(auth()->user(), 'documents', 'view'), 403,
            'Dokuman goruntuleme yetkiniz bulunmamaktadir.');
    }

    private function serveRevisionFile(Document $document, \App\Models\DocumentRevision $revision)
    {
        $path = str_replace('\\', '/', trim((string) $revision->file_path));
        // Only files written to the legacy documents folder are permitted.
        abort_if(!str_starts_with($path, 'documents/') || str_contains($path, '..') || str_contains($path, "\0"), 404);
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404, 'Dosya depolama alaninda bulunamadi.');

        // No redirects to a public storage URL, no file_path from query string.
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $fileName = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $document->doc_no)
            . '_R' . (int) $revision->revision_no . '.' . $extension;

        $headers = [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($extension === 'pdf') {
            $headers['Content-Type'] = 'application/pdf';
            return response()->file($disk->path($path), $headers);
        }
        if ($extension === 'docx') {
            $headers['Content-Type'] = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            return $disk->download($path, $fileName, $headers);
        }
        abort(404, 'Desteklenmeyen dosya turu.');
    }

    private function sendNotification(string $view, array $data, string $subject, array $to, array $cc = []): bool
    {
        try {
            Mail::send($view, $data, function ($message) use ($subject, $to, $cc) {
                $message->to($to)->subject($subject);
                if ($cc) {
                    $message->cc($cc);
                }
            });
            return true;
        } catch (\Throwable $exception) {
            Log::warning('Document notification failed', [
                'subject' => $subject,
                'message' => $exception->getMessage(),
            ]);
            return false;
        }
    }
}
