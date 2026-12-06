<?php
namespace App\Http\Controllers;
use App\Models\Formula;
use App\Models\FormulaDetail;
use App\Models\RawMaterial;
use App\Models\ProductionFormulaDetail;
use App\Services\CostCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormulaController extends Controller
{
 public function index() {
  $formulas = Formula::with(['addedBy','details.rawMaterial'])->latest()->get();
  return view('formulas.index',compact('formulas'));
 }
 public function create(Request $request) {
  $materials = RawMaterial::where('is_active',true)->whereNotNull('stock_code')->orderBy('stock_code')->get();
  $productId = $request->get('product_id');
  return view('formulas.create',compact('materials','productId'));
 }
 private function rules(?Formula $formula = null): array {
  return [
   'name'=>'required|string|max:255',
   'recipe_code'=>['required','string','max:80',Rule::unique('formulas','recipe_code')->ignore($formula?->id)],
   'product_id'=>'nullable|integer|exists:products,id',
   'revision'=>'required|string|max:20','is_active'=>'required|boolean',
   'type'=>'required|string', 'description'=>'nullable|string',
   'materials'=>'required|array|min:1',
   'materials.*.raw_material_id'=>'required|distinct|exists:raw_materials,id',
   'materials.*.percentage'=>'required|numeric|min:0.000001|max:100',
   'materials.*.unit'=>'nullable|string|max:10',
   'packaging_cost'=>'nullable|numeric|min:0','labor_cost'=>'nullable|numeric|min:0',
   'shipping_cost'=>'nullable|numeric|min:0','tax'=>'nullable|numeric|min:0',
   'profit_margin'=>'nullable|numeric|min:0','vat'=>'nullable|numeric|min:0',
  ];
 }
 private function checkComposition(array $data): void {
  $sum=collect($data['materials'])->sum(fn($row)=>(float)$row['percentage']);
  if (abs($sum-100)>0.0001) throw ValidationException::withMessages(['materials'=>'Hammadde oranları toplamı %100 olmalı.']);
  $ids=collect($data['materials'])->pluck('raw_material_id');
  if (RawMaterial::whereIn('id',$ids)->whereNull('stock_code')->exists()) throw ValidationException::withMessages(['materials'=>'Hammadde stok kodu eksik.']);
  if (RawMaterial::whereIn('id',$ids)->where('is_active',false)->exists()) throw ValidationException::withMessages(['materials'=>'Pasif hammadde yeni reçetede kullanılamaz.']);
 }
 private function normalizedCode(string $value): string { return mb_strtoupper(trim($value),'UTF-8'); }
 private function verifyCode(string $code, ?Formula $current=null): void {
  if (Formula::where('recipe_code',$code)->when($current,fn($q)=>$q->where('id','!=',$current->id))->exists() ||
      \App\Models\PhysicalFormula::where('recipe_code',$code)->exists())
      throw ValidationException::withMessages(['recipe_code'=>'Bu reçete kodu kimyasal veya fiziksel reçetede kullanılıyor.']);
 }
 private function saveDetails(Formula $formula,array $materials): void {
  foreach($materials as $item) $formula->details()->create([
   'raw_material_id'=>$item['raw_material_id'],
   'percentage'=>$item['percentage'], 'unit'=>$item['unit']??'kg'
  ]);
  $formula->load('details.rawMaterial');
  $costs=(new CostCalculator())->calculate($formula);
  $formula->update(['total_cost'=>$costs['totalCost']]);
 }
 public function store(Request $request) {
  $data=$request->validate($this->rules());
  $this->checkComposition($data);
  $code=$this->normalizedCode($data['recipe_code']);
  $this->verifyCode($code);
  DB::transaction(function()use($data,$code){
   $formula=Formula::create([
    'name'=>$data['name'],'recipe_code'=>$code,
    'revision'=>$data['revision'],'is_active'=>$data['is_active'],
    'product_id'=>$data['product_id']??null,
    'type'=>$data['type'],'description'=>$data['description']??null,
    'packaging_cost'=>$data['packaging_cost']??0,'labor_cost'=>$data['labor_cost']??0,
    'shipping_cost'=>$data['shipping_cost']??0,'tax'=>$data['tax']??0,
    'profit_margin'=>$data['profit_margin']??0,'vat'=>$data['vat']??20,'added_by'=>auth()->id()
   ]);
   $this->saveDetails($formula,$data['materials']);
  });
  return redirect()->route('formulas.index')->with('success','Kimyasal reçete kaydedildi.');
 }
 public function edit($id) {
  $formula=Formula::with('details')->findOrFail($id);
  $materials=RawMaterial::where(function($query){ $query->where('is_active',true)->whereNotNull('stock_code'); })->orWhereIn('id',$formula->details->pluck('raw_material_id'))->orderBy('stock_code')->get();
  return view('formulas.edit',compact('formula','materials'));
 }
 public function update(Request $request,$id) {
  $formula=Formula::findOrFail($id);
  // Reçete eski iş emrinde kullanıldıysa detaylar değiştirilmez.
  $data=$request->validate($this->rules($formula));
  $this->checkComposition($data);
  if (ProductionFormulaDetail::whereIn('formula_detail_id',$formula->details()->select('id'))->exists()) {
   throw ValidationException::withMessages(['materials'=>'Bu reçete bir iş emrinde kullanılıyor. Eski detayları değiştirmek yerine yeni reçete/revizyon oluşturun.']);
  }
  $code=$this->normalizedCode($data['recipe_code']);
  $this->verifyCode($code,$formula);
  DB::transaction(function()use($formula,$data,$code){
   $formula->update([
    'name'=>$data['name'],'recipe_code'=>$code,
    'revision'=>$data['revision'],'is_active'=>$data['is_active'],
    'product_id'=>$data['product_id']??$formula->product_id,
    'type'=>$data['type'],'description'=>$data['description']??null,
    'packaging_cost'=>$data['packaging_cost']??0,'labor_cost'=>$data['labor_cost']??0,
    'shipping_cost'=>$data['shipping_cost']??0,'tax'=>$data['tax']??0,
    'profit_margin'=>$data['profit_margin']??0,'vat'=>$data['vat']??20
   ]);
   $formula->details()->delete();
   $this->saveDetails($formula,$data['materials']);
  });
  return redirect()->route('formulas.index')->with('success','Kimyasal reçete güncellendi.');
 }
 public function destroy($id) {
  $formula=Formula::findOrFail($id);
  if (\App\Models\MkwepStockCard::where('chemical_formula_id',$formula->id)->exists()) return back()->withErrors(['delete'=>'Stok kartına bağlı reçete silinemez, önce bağlantısını kaldırın.']);
  if ($formula->productionOrders()->exists()) return back()->withErrors(['delete'=>'İş emrinde kullanılan reçete silinemez, pasife alın.']);
  $formula->details()->delete();$formula->delete();
  return redirect()->route('formulas.index')->with('success','Kimyasal reçete silindi.');
 }
}
