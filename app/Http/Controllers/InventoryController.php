<?php
namespace App\Http\Controllers;

use App\Models\Inventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    private const TYPES = ['Kimyasal', 'CRM', 'Cihaz', 'Sarf Malzeme', 'Diğer'];
    private const UNITS = ['kg', 'L', 'adet', 'g', 'mL', 'm', 'kutu', 'paket', 'set'];

    public function index(Request $request)
    {
        $query = Inventory::with('technicalSpecification')->withCount('purchaseRequestItems')->orderBy('product_code');
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function($q) use ($search) {
                $q->where('product_code', 'like', '%'.addcslashes($search, '%_\\').'%')
                  ->orWhere('product_name', 'like', '%'.addcslashes($search, '%_\\').'%');
            });
        }
        if (in_array($request->query('stock_filter'), ['critical','normal','unknown'], true)) {
            $query->where('planning_stock_status', $request->query('stock_filter'));
        }
        $inventories = $query->paginate(50)->withQueryString();
        return view('envanter.index', compact('inventories'));
    }

    public function create() { return view('envanter.create'); }

    private function validated(Request $request, ?Inventory $inventory = null): array
    {
        $unique = Rule::unique('inventories', 'product_code');
        if ($inventory) $unique->ignore($inventory->id);
        $data = $request->validate([
            'product_code' => ['required','string','max:255', $unique],
            'product_name' => ['required','string','max:255'],
            'type' => ['required',Rule::in(self::TYPES)],
            'type_other' => ['nullable','required_if:type,Diğer','string','max:255'],
            'description' => ['nullable','string','max:10000'],
            'stock_unit' => ['nullable',Rule::in(self::UNITS)],
            'planning_stock_quantity' => ['nullable','numeric','min:0','max:999999999999'],
            'minimum_stock_quantity' => ['nullable','numeric','min:0','max:999999999999'],
        ]);
        $data['product_code'] = trim($data['product_code']);
        $data['product_name'] = trim($data['product_name']);
        if ($data['type'] !== 'Diğer') $data['type_other'] = null;
        // Do not interpret an unknown planning balance as zero or as a live warehouse balance.
        $q = $data['planning_stock_quantity'] ?? null;
        $min = $data['minimum_stock_quantity'] ?? null;
        if (($q !== null || $min !== null) && empty($data['stock_unit'])) {
            throw ValidationException::withMessages(['stock_unit' => 'Planlama stok miktarı veya alt limit girildiğinde stok birimi zorunludur.']);
        }
        $data['planning_stock_status'] = ($q === null || $min === null) ? 'unknown' : ((float)$q <= (float)$min ? 'critical' : 'normal');
        return $data;
    }

    public function store(Request $request)
    {
        Inventory::create($this->validated($request));
        return redirect()->route('inventories.index')->with('success','Envanter kaydı eklendi.');
    }

    public function show(Inventory $inventory)
    {
        $inventory->load('technicalSpecification')->loadCount('purchaseRequestItems');
        return view('envanter.show', compact('inventory'));
    }

    public function edit(Inventory $inventory) { return view('envanter.edit', compact('inventory')); }

    public function update(Request $request, Inventory $inventory)
    {
        $inventory->update($this->validated($request, $inventory));
        return redirect()->route('inventories.show', $inventory)->with('success','Envanter kaydı güncellendi.');
    }

    public function destroy(Inventory $inventory)
    {
        if (DB::table('purchase_request_items')->where('inventory_id', $inventory->id)->exists()) {
            return back()->withErrors(['inventory' => 'Bu envanter satın alma kalemlerinde kullanılmış; geçmiş kayıtlar korunması için silinemez.']);
        }
        $inventory->delete();
        return redirect()->route('inventories.index')->with('success','Envanter kaydı silindi.');
    }
}
