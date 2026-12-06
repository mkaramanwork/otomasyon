<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\System;
use App\Support\{QdmsControl,QdmsPresetCatalog};
use Illuminate\Http\Request;

class PresetController extends Controller
{
    public function install(Request $request, System $system)
    {
        QdmsControl::manager($system);
        $request->validate(['confirmed'=>'required|accepted']);
        $result=QdmsPresetCatalog::install($system);
        QdmsControl::audit($system,'system',$system->id,'preset_installation',$result);
        return redirect()->route('qdms.types.index',$system)
            ->with('success',"Başlangıç seti: {$result['types']} tür, {$result['templates']} şablon eklendi. Var olanlar korunmuştur.");
    }
}
