<?php
namespace App\Http\Controllers;
use App\Models\ProductionCustomer;
use App\Support\ProductionNumberGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class ProductionCustomerController extends Controller {
 public function index(Request $request){
  $q=ProductionCustomer::query();
  if ($v=trim((string)$request->query('q',''))) $q->where(fn($w)=>$w->where('customer_code','like','%'.$v.'%')->orWhere('name','like','%'.$v.'%')->orWhere('contact_person','like','%'.$v.'%'));
  if ($request->query('status')==='active') $q->where('is_active',true);
  if ($request->query('status')==='inactive') $q->where('is_active',false);
  $customers=$q->withCount('orders')->latest('id')->paginate(25)->withQueryString();
  return view('production_customers.index',compact('customers'));
 }
 public function create(){return view('production_customers.form',['customer'=>new ProductionCustomer()]);}
 private function validated(Request $request):array {return $request->validate([
  'name'=>'required|string|max:255','contact_person'=>'nullable|string|max:255','phone'=>'nullable|string|max:50','mobile'=>'nullable|string|max:50',
  'email'=>'nullable|email|max:255','tax_office'=>'nullable|string|max:255','tax_number'=>'nullable|string|max:30',
  'country'=>'nullable|string|max:100','city'=>'nullable|string|max:100','address'=>'nullable|string|max:5000',
  'currency'=>['required',Rule::in(['TRY','USD','EUR'])], 'notes'=>'nullable|string|max:5000','is_active'=>'required|boolean',
 ]);}
 public function store(Request $request){
  $data=$this->validated($request);
  $customer=DB::transaction(function()use($data){
   $data['customer_code']=ProductionNumberGenerator::next('customer','CR');
   return ProductionCustomer::create($data);
  },3);
  return redirect()->route('production-customers.show',$customer)->with('success','Cari oluşturuldu: '.$customer->customer_code);
 }
 public function edit(ProductionCustomer $productionCustomer){return view('production_customers.form',['customer'=>$productionCustomer]);}
 public function update(Request $request,ProductionCustomer $productionCustomer){
  $productionCustomer->update($this->validated($request));
  return redirect()->route('production-customers.show',$productionCustomer)->with('success','Cari güncellendi.');
 }
 public function show(Request $request,ProductionCustomer $productionCustomer){
  $q=$productionCustomer->orders()->withCount('items');
  if ($v=trim((string)$request->query('q',''))) {
    $q->where(function($w)use($v){$w->where('production_order_code','like','%'.$v.'%')->orWhere('customer_reference','like','%'.$v.'%')->orWhereHas('items.stockCard',function($s)use($v){$s->where('stock_code','like','%'.$v.'%')->orWhere('stock_name','like','%'.$v.'%');});});
  }
  if(in_array($request->query('status'),['pending','approved','rejected'],true)) $q->where('status',$request->query('status'));
  if($request->filled('start')) $q->whereDate('created_at','>=',$request->query('start'));
  if($request->filled('end')) $q->whereDate('created_at','<=',$request->query('end'));
  $orders=$q->latest()->paginate(25)->withQueryString();
  return view('production_customers.show',compact('productionCustomer','orders'));
 }
 public function lookup(Request $request){
  $v=trim((string)$request->query('q',''));
  if(mb_strlen($v)<2) return response()->json(['items'=>[]]);
  $items=ProductionCustomer::where('is_active',true)->where(fn($q)=>$q->where('customer_code','like','%'.$v.'%')->orWhere('name','like','%'.$v.'%'))
   ->orderBy('customer_code')->limit(20)->get(['id','customer_code','name','email']);
  return response()->json(['items'=>$items]);
 }
}
