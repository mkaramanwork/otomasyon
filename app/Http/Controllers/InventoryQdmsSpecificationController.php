<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Qdms\Document;
use App\Models\Qdms\System;
use App\Support\QdmsAccess;
use App\Support\QdmsContentIntegrity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryQdmsSpecificationController extends Controller
{
    /** Only a published, integrity-verified version is usable. */
    private function published(Document $doc)
    {
        $version = $doc->versions()->where('status', 'published')->orderByDesc('id')->first();
        if (!$version || !is_array($version->content) ||
            !QdmsContentIntegrity::matches($version->content, $version->content_sha256)) {
            return null;
        }
        return $version;
    }

    /** A dedicated screen avoids modifying QDMS or existing inventory forms. */
    public function edit(Inventory $inventory)
    {
        $systems = System::query()->where('status', 'active')->get()
            ->filter(fn ($system) => QdmsAccess::can($system))->values();

        $options = collect();
        foreach ($systems as $system) {
            $documents = Document::query()->with('type')
                ->where('system_id', $system->id)->whereHas('type', function ($q) {
                    $q->where(function ($t) {
                        $t->where('code', 'TS')->orWhere('name', 'like', '%Şartname%')
                          ->orWhere('name', 'like', '%Specification%');
                    });
                })->whereHas('versions', fn ($q) => $q->where('status', 'published'))
                ->orderBy('doc_no')->get();
            foreach ($documents as $doc) {
                $version = $this->published($doc);
                if (!$version) continue;
                $options->push((object) [
                    'system_id' => $system->id, 'system_name' => $system->name,
                    'document_id' => $doc->id, 'doc_no' => $doc->doc_no,
                    'title' => $doc->title, 'version_id' => $version->id,
                    'revision' => $version->revision_no,
                ]);
            }
        }
        return view('envanter.qdms_spec', compact('inventory', 'options'));
    }

    public function update(Request $request, Inventory $inventory)
    {
        $v = $request->validate([
            'qdms_system_id' => 'required|integer|min:1',
            'qdms_document_id' => 'required|integer|min:1',
        ]);
        $system = System::where('status', 'active')->findOrFail($v['qdms_system_id']);
        QdmsAccess::check($system);
        $doc = Document::query()->with('type')->where('system_id', $system->id)
            ->findOrFail($v['qdms_document_id']);
        $type = $doc->type;
        if (!$type || !(strtoupper((string) $type->code) === 'TS' ||
            str_contains(mb_strtolower((string) $type->name), 'şartname') ||
            str_contains(strtolower((string) $type->name), 'specification'))) {
            throw ValidationException::withMessages(['qdms_document_id' => 'Yalnızca QDMS teknik şartname türü seçilebilir.']);
        }
        if (!$this->published($doc)) {
            throw ValidationException::withMessages(['qdms_document_id' => 'Bu dokümanın yayınlı ve doğrulanmış sürümü yok.']);
        }
        DB::table('inventories')->where('id', $inventory->id)->update([
            'qdms_system_id' => $system->id, 'qdms_document_id' => $doc->id,
            'updated_at' => now(),
        ]);
        return redirect()->route('inventories.show', $inventory->id)
            ->with('success', 'QDMS teknik şartname bağlantısı kaydedildi.');
    }

    public function destroy(Inventory $inventory)
    {
        $systemId = (int) ($inventory->qdms_system_id ?? 0);
        if ($systemId) {
            $system = System::findOrFail($systemId);
            QdmsAccess::check($system);
        }
        DB::table('inventories')->where('id', $inventory->id)->update([
            'qdms_system_id' => null, 'qdms_document_id' => null, 'updated_at' => now(),
        ]);
        return redirect()->route('inventories.show', $inventory->id)
            ->with('success', 'QDMS bağlantısı kaldırıldı. QDMS dokümanı korunuyor.');
    }
}
