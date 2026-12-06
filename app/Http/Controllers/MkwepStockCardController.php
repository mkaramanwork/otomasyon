<?php

namespace App\Http\Controllers;

use App\Models\MkwepStockCard;
use App\Models\Product;
use App\Models\Formula;
use App\Models\PhysicalFormula;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MkwepStockCardController extends Controller
{
    private function authorizeManage(): void
    {
        abort_unless(Auth::check() && Auth::user()->hasRole('admin'), 403, 'Stok kartını değiştirmek için MKWeP yönetici yetkisi gerekiyor.');
    }

    public function index(Request $request)
    {
        $query = MkwepStockCard::with(['product','chemicalFormula','physicalFormula'])->latest('id');
        if ($request->filled('q')) {
            $q = trim($request->input('q'));
            $query->where(fn ($builder) => $builder->where('stock_code', 'like', '%'.$q.'%')
                ->orWhere('stock_name', 'like', '%'.$q.'%'));
        }
        $cards = $query->paginate(20)->withQueryString();
        return view('stock_cards.index', compact('cards'));
    }

    // Salt okunur stok kartı detay ekranı; tüm oturum açmış kullanıcılar görüntüleyebilir.
    public function show(MkwepStockCard $stockCard)
    {
        $stockCard->load([
            'product',
            'chemicalFormula.details.rawMaterial',
            'physicalFormula.details.parameter',
        ]);

        return view('stock_cards.show', compact('stockCard'));
    }

    public function create()
    {
        $this->authorizeManage();
        return $this->formView(new MkwepStockCard());
    }

    public function edit(MkwepStockCard $stockCard)
    {
        $this->authorizeManage();
        return $this->formView($stockCard);
    }

    private function formView(MkwepStockCard $card)
    {
        // Yalnızca seçili değerler yüklenir; 10.000 reçete form HTML'ine aktarılmaz.
        $product = $card->product_id ? Product::find($card->product_id) : null;
        $chemical = $card->chemical_formula_id ? Formula::find($card->chemical_formula_id) : null;
        $physical = $card->physical_formula_id ? PhysicalFormula::find($card->physical_formula_id) : null;
        return view('stock_cards.form', compact('card', 'product', 'chemical', 'physical'));
    }

    public function lookup(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'kind' => ['required', Rule::in(['product','chemical','physical'])],
            'q' => ['nullable','string','max:100'],
            'selected_id' => ['nullable','integer','min:1'],
        ]);
        $kind = $data['kind'];
        $term = trim($data['q'] ?? '');
        if (mb_strlen($term) < 2) {
            return response()->json(['items'=>[], 'hint'=>'Aramak için en az 2 karakter yazın.']);
        }
        // LIKE jokerlerini kaçır; 20 satır sınırı ile sorgu yükünü azalt.
        $like = '%'.str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $term).'%';
        if ($kind === 'product') {
            $rows = Product::query()
                ->where(fn($q) => $q->where('code','like',$like)->orWhere('name','like',$like))
                ->orderBy('code')->limit(20)->get(['id','code','name']);
            $items = $rows->map(fn($r) => ['id'=>$r->id,'text'=>trim(($r->code ?: '#'.$r->id).' — '.$r->name),'active'=>true]);
        } elseif ($kind === 'chemical') {
            $rows = Formula::query()->where('is_active',true)
                ->where(fn($q) => $q->where('recipe_code','like',$like)->orWhere('name','like',$like))
                ->orderBy('recipe_code')->limit(20)->get(['id','recipe_code','name','revision']);
            $items = $rows->map(fn($r) => ['id'=>$r->id,'text'=>trim(($r->recipe_code ?: '#'.$r->id).' — '.$r->name.' (Rev. '.($r->revision ?: '00').')'),'active'=>true]);
        } else {
            $rows = PhysicalFormula::query()->where('is_active',true)
                ->where(fn($q) => $q->where('recipe_code','like',$like)->orWhere('formula_name','like',$like))
                ->orderBy('recipe_code')->limit(20)->get(['id','recipe_code','formula_name','revision']);
            $items = $rows->map(fn($r) => ['id'=>$r->id,'text'=>trim(($r->recipe_code ?: '#'.$r->id).' — '.($r->formula_name ?: 'Fiziksel reçete').' (Rev. '.($r->revision ?: '00').')'),'active'=>true]);
        }
        return response()->json(['items'=>$items->values(), 'hint'=>'İlk 20 eşleşme gösteriliyor; aramayı daraltabilirsiniz.']);
    }

    public function preview(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'kind' => ['required', Rule::in(['chemical','physical'])],
            'id' => ['required','integer','min:1'],
        ]);
        if ($data['kind'] === 'chemical') {
            $recipe = Formula::with(['details.rawMaterial'])->findOrFail($data['id']);
            $items = $recipe->details->take(500)->map(fn($d) => [
                'code' => $d->rawMaterial?->stock_code ?: '-',
                'name' => $d->rawMaterial?->name ?: 'Silinmiş malzeme',
                'quantity' => $d->percentage,
                'unit' => '%',
            ]);
            $name = $recipe->name;
        } else {
            $recipe = PhysicalFormula::with(['details.parameter'])->findOrFail($data['id']);
            $items = $recipe->details->take(500)->map(fn($d) => [
                'code' => $d->parameter?->stock_code ?: '-',
                'name' => $d->parameter?->name ?: 'Silinmiş malzeme',
                'quantity' => $d->quantity,
                'unit' => $d->parameter?->unit ?: ($recipe->unit ?: 'adet'),
            ]);
            $name = $recipe->formula_name ?: ($recipe->product_name ?: 'Fiziksel reçete');
        }
        return response()->json([
            'code' => $recipe->recipe_code ?: '#'.$recipe->id,
            'name' => $name,
            'revision' => $recipe->revision ?: '00',
            'active' => (bool)$recipe->is_active,
            'description' => $recipe->description,
            'items' => $items->values(),
            'truncated' => $recipe->details->count() > 500,
        ]);
    }

    private function validated(Request $request, ?MkwepStockCard $card = null): array
    {
        $data = $request->validate([
            'product_id' => ['required','integer','exists:products,id'],
            'stock_code' => ['required','string','max:80', Rule::unique('mkwep_stock_cards','stock_code')->ignore($card?->id)],
            'stock_name' => ['required','string','max:255'],
            'base_unit' => ['required', Rule::in(['KG','L','ADET'])],
            'density_kg_l' => ['nullable','numeric','gt:0','max:999999'],
            'packaging_liters' => ['nullable','numeric','gt:0','max:999999'],
            'gtip' => ['nullable','string','max:32'],
            'currency' => ['required',Rule::in(['TRY','USD','EUR','GBP'])],
            'unit_price' => ['required','numeric','min:0','max:999999999999'],
            'description' => ['nullable','string','max:5000'],
            'chemical_formula_id' => ['nullable','integer','exists:formulas,id'],
            'physical_formula_id' => ['nullable','integer','exists:physical_formulas,id'],
            'is_active' => ['sometimes','boolean'],
        ]);
        $chem = !empty($data['chemical_formula_id']) ? Formula::find($data['chemical_formula_id']) : null;
        $phys = !empty($data['physical_formula_id']) ? PhysicalFormula::find($data['physical_formula_id']) : null;
        if ($chem && !$chem->is_active) {
            throw ValidationException::withMessages(['chemical_formula_id'=>'Pasif kimyasal reçete bağlanamaz.']);
        }
        if ($phys && !$phys->is_active) {
            throw ValidationException::withMessages(['physical_formula_id'=>'Pasif fiziksel reçete bağlanamaz.']);
        }
        if ($chem && $chem->product_id && (int)$chem->product_id !== (int)$data['product_id']) {
            throw ValidationException::withMessages(['chemical_formula_id'=>'Kimyasal reçete başka bir ürüne bağlı.']);
        }
        $data['chemical_formula_id'] = $chem?->id;
        $data['physical_formula_id'] = $phys?->id;
        $data['stock_code'] = mb_strtoupper(trim($data['stock_code']), 'UTF-8');
        $data['stock_name'] = trim($data['stock_name']);
        if ($data['stock_name'] === '') {
            throw ValidationException::withMessages(['stock_name' => 'Stok adı zorunludur.']);
        }
        // Normalize before unique check: e.g. ' stk-1 ' and 'STK-1' must not coexist.
        if (MkwepStockCard::where('stock_code', $data['stock_code'])
            ->when($card, fn ($q) => $q->where('id', '!=', $card->id))->exists()) {
            throw ValidationException::withMessages(['stock_code' => 'Bu stok kodu zaten kayıtlı.']);
        }
        $data['is_active'] = $request->boolean('is_active');
        $data['stock_type'] = 'finished';
        return $data;
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        $data = $this->validated($request);
        $data['created_by'] = Auth::id();
        try {
            MkwepStockCard::create($data);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['stock_code' => 'Bu stok kodu başka bir kullanıcı tarafından kaydedilmiş.']);
        }
        return redirect()->route('stock-cards.index')->with('success', 'Stok kartı oluşturuldu.');
    }

    public function update(Request $request, MkwepStockCard $stockCard)
    {
        $this->authorizeManage();
        try {
            $stockCard->update($this->validated($request, $stockCard));
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['stock_code' => 'Bu stok kodu başka bir kullanıcı tarafından kaydedilmiş.']);
        }
        return redirect()->route('stock-cards.index')->with('success', 'Stok kartı güncellendi.');
    }

    public function checkCode(Request $request)
    {
        $this->authorizeManage();
        $request->validate(['code'=>'required|string|max:80', 'ignore_id'=>'nullable|integer']);
        $code = mb_strtoupper(trim($request->input('code')), 'UTF-8');
        $query = MkwepStockCard::where('stock_code', $code);
        if ($request->filled('ignore_id')) $query->where('id','!=', $request->integer('ignore_id'));
        $existing = $query->first(['id','stock_code','stock_name']);
        return response()->json(['available' => !$existing, 'existing' => $existing]);
    }
}
