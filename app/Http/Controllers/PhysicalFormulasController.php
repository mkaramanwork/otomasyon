<?php
namespace App\Http\Controllers;
use App\Models\PhysicalFormula;
use App\Models\PhysicalFormulaDetail;
use App\Models\PhysicalParameter;
use App\Models\Formula;
use App\Models\MkwepStockCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PhysicalFormulasController extends Controller
{
 public function index() {
  $formulas=PhysicalFormula::orderByDesc('id')->get();
  return view('physcial_formula.index',compact('formulas'));
 }
 public function create(Request $request) {
  $parameters=PhysicalParameter::where('is_active',true)->whereNotNull('stock_code')->orderBy('group')->orderBy('stock_code')->get(['id','stock_code','name','group','unit']);
  return view('physcial_formula.create',compact('parameters'));
 }
 private function rules(?PhysicalFormula $formula=null): array {
  return [
   'recipe_code'=>['required','string','max:80',Rule::unique('physical_formulas','recipe_code')->ignore($formula?->id)],
   'formula_name'=>'required|string|max:255',
   'revision'=>'required|string|max:20', 'is_active'=>'required|boolean',
   'unit'=>'nullable|string|max:50','description'=>'nullable|string',
  ];
 }
 private function normalizedCode(string $code): string { return mb_strtoupper(trim($code),'UTF-8'); }
 private function values(array $data, ?PhysicalFormula $current=null): array {
  $code=$this->normalizedCode($data['recipe_code']);
  if (Formula::where('recipe_code',$code)->exists() ||
     PhysicalFormula::where('recipe_code',$code)->when($current,fn($q)=>$q->where('id','!=',$current->id))->exists())
     throw ValidationException::withMessages(['recipe_code'=>'Bu reçete kodu kullanılıyor.']);
  return [
   'recipe_code'=>$code,'formula_name'=>$data['formula_name'],'revision'=>$data['revision'],'is_active'=>$data['is_active'],
   'unit'=>$data['unit']??'adet','description'=>$data['description']??null,
  ];
 }
 public function store(Request $request) {
  $request->merge(['recipe_code' => $this->normalizedCode((string)$request->input('recipe_code',''))]);
  $data=$request->validate(array_merge($this->rules(), [
   'materials'=>'required|array|min:1',
   'materials.*.physical_parameter_id'=>'required|integer|distinct|exists:physical_parameters,id',
   'materials.*.quantity'=>'required|numeric|gt:0',
  ]));

  $materialIds=collect($data['materials'])->pluck('physical_parameter_id')->map(fn($v)=>(int)$v)->all();
  $materials=PhysicalParameter::whereIn('id',$materialIds)->get()->keyBy('id');
  foreach($materialIds as $i=>$id) {
   $material=$materials->get($id);
   if(!$material || !$material->is_active || !filled($material->stock_code)) {
    throw ValidationException::withMessages([
      'materials.'.$i.'.physical_parameter_id'=>'Yalnızca stok kodu bulunan aktif fiziksel malzemeler seçilebilir.'
    ]);
   }
  }
  $formula=DB::transaction(function() use ($data,$materials) {
   $formula=PhysicalFormula::create($this->values($data));
   foreach($data['materials'] as $item) {
    $material=$materials->get((int)$item['physical_parameter_id']);
    PhysicalFormulaDetail::create([
      'physical_formula_id'=>$formula->id,
      'physical_parameter_id'=>$material->id,
      'selection_label'=>trim($material->stock_code.' - '.$material->name),
      'quantity'=>$item['quantity'],
    ]);
   }
   return $formula;
  });
  return redirect()->route('physcial_formula.details',['id'=>$formula->id])
    ->with('success','Fiziksel reçete ve tüm malzemeleri kaydedildi.');
 }
 public function edit(PhysicalFormula $physcial_formula) {
  return view('physcial_formula.edit',compact('physcial_formula'));
 }
 public function update(Request $request, PhysicalFormula $physcial_formula) {
  $data=$request->validate($this->rules($physcial_formula));
  $physcial_formula->update($this->values($data,$physcial_formula));
  return redirect()->route('physcial_formula.index')->with('success','Fiziksel reçete güncellendi.');
 }
 public function destroy(PhysicalFormula $physcial_formula) {
  if (MkwepStockCard::where('physical_formula_id',$physcial_formula->id)->exists())
     return back()->withErrors(['delete'=>'Stok kartına bağlı fiziksel reçete silinemez.']);
  if ($physcial_formula->details()->exists())
     return back()->withErrors(['delete'=>'Malzemeleri bulunan reçeteyi silmek yerine pasife alın.']);
  $physcial_formula->delete();
  return redirect()->route('physcial_formula.index')->with('success','Fiziksel reçete silindi.');
 }
 public function details($id) {
  $formula=PhysicalFormula::findOrFail($id);
  $details=$formula->details()->with('parameter')->get();
  $totalQuantity=$details->sum('quantity');
  return view('physcial_formula.details',compact('formula','details','totalQuantity'));
 }
 public function addDetail($id) {
  $formula=PhysicalFormula::findOrFail($id);
  $parameters=PhysicalParameter::where(fn($q)=>$q->where('is_active',true)->whereNotNull('stock_code'))
    ->orWhereIn('id',$formula->details()->select('physical_parameter_id'))
    ->orderBy('group')->orderBy('stock_code')->get();
  return view('physcial_formula.add_detail',compact('formula','parameters'));
 }
 public function storeDetail(Request $request) {
  $data=$request->validate([
   'physical_formula_id'=>'required|exists:physical_formulas,id',
   'physical_parameter_id'=>'required|exists:physical_parameters,id',
   'quantity'=>'required|numeric|gt:0'
  ]);
  $formula=PhysicalFormula::findOrFail($data['physical_formula_id']);
  if (!$formula->is_active) throw ValidationException::withMessages(['physical_formula_id'=>'Pasif reçeteye malzeme eklenemez.']);
  $material=PhysicalParameter::findOrFail($data['physical_parameter_id']);
  if (!$material->stock_code || !$material->is_active)
    throw ValidationException::withMessages(['physical_parameter_id'=>'Malzeme aktif olmalı ve stok kodu bulunmalı.']);
  if (PhysicalFormulaDetail::where('physical_formula_id',$formula->id)->where('physical_parameter_id',$material->id)->exists())
    throw ValidationException::withMessages(['physical_parameter_id'=>'Bu malzeme zaten reçetede var.']);
  PhysicalFormulaDetail::create([
   ...$data,'selection_label'=>trim($material->stock_code.' - '.$material->name)
  ]);
  return redirect()->route('physcial_formula.details',['id'=>$formula->id])->with('success','Malzeme eklendi.');
 }
}
