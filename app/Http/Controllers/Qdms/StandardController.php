<?php
namespace App\Http\Controllers\Qdms;
use App\Http\Controllers\Controller;
use App\Models\Qdms\Standard;
use Illuminate\Http\Request;
class StandardController extends Controller {
    public function index(){return view('qdms.standards',['standards'=>Standard::orderBy('code')->orderBy('edition')->get()]);}
    public function store(Request $request){
        $v=$request->validate(['code'=>'required|string|max:80','edition'=>'required|string|max:40','name'=>'required|string|max:255','publisher'=>'nullable|string|max:255']);
        $exists=Standard::where('code',$v['code'])->where('edition',$v['edition'])->exists();
        if($exists)return back()->withErrors(['code'=>'Bu standart ve baski zaten kayitli.'])->withInput();
        Standard::create($v);return back()->with('success','Standart tanimlandi.');
    }
}
