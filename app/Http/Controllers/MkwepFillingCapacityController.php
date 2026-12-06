<?php
namespace App\Http\Controllers;
use App\Services\MkwepFillingCapacity;
use Illuminate\Http\Request;
class MkwepFillingCapacityController extends Controller {
 public function show(Request $request){
  $d=$request->validate(['filling_line_id'=>'required|integer|exists:production_lines,id','filling_start_at'=>'required|date','filling_end_at'=>'required|date|after_or_equal:filling_start_at','exclude_order_id'=>'nullable|integer|min:1']);
  return response()->json(MkwepFillingCapacity::report((int)$d['filling_line_id'],$d['filling_start_at'],$d['filling_end_at'],isset($d['exclude_order_id'])?(int)$d['exclude_order_id']:null));
 }
}
