<?php

namespace App\Http\Controllers;

use App\Models\PhysicalParameter;
use Illuminate\Http\Request;
use App\Support\MkwepMaterialCode;

class PhysicalParameterController extends Controller
{
    // Listeleme
    public function index()
    {
        $parameters = PhysicalParameter::orderBy('group')->get();
        return view('physical_parameter.index', compact('parameters'));
    }

    // Yeni parametre formu
    public function create()
    {
        return view('physical_parameter.create');
    }

    // Kaydetme
    public function store(Request $request)
    {
        $validated = $request->validate([
            'stock_code' => 'required|string|max:80',
            'name' => 'required|string|max:255',
            'revision' => 'required|string|max:20',
            'is_active' => 'required|boolean',
            'unit' => 'required|string|in:adet,kg,L,m2',
            'group' => 'required|string|max:100',
            'description' => 'nullable|string',
        ]);

        $validated['stock_code'] = MkwepMaterialCode::normalize($validated['stock_code']);
        MkwepMaterialCode::check($validated['stock_code'], 'physical_parameters');
        PhysicalParameter::create($validated);
        return redirect()->route('physical_parameter.index')->with('success', 'Parametre başarıyla eklendi.');
    }

    // Düzenleme formu
    public function edit(PhysicalParameter $physical_parameter)
    {
        return view('physical_parameter.edit', ['physicalParameter' => $physical_parameter]);
    }

    // Güncelleme
    public function update(Request $request, PhysicalParameter $physical_parameter)
    {
        $validated = $request->validate([
            'stock_code' => 'required|string|max:80',
            'name' => 'required|string|max:255',
            'revision' => 'required|string|max:20',
            'is_active' => 'required|boolean',
            'unit' => 'required|string|in:adet,kg,L,m2',
            'group' => 'required|string|max:100',
            'description' => 'nullable|string',
        ]);

        $validated['stock_code'] = MkwepMaterialCode::normalize($validated['stock_code']);
        MkwepMaterialCode::check($validated['stock_code'], 'physical_parameters', $physical_parameter->id);
        $physical_parameter->update($validated);
        return redirect()->route('physical_parameter.index')->with('success', 'Parametre güncellendi.');
    }

    // Silme
    public function destroy(PhysicalParameter $physical_parameter)
    {
        if ($physical_parameter->details()->exists()) return back()->withErrors(['delete'=>'Reçetede kullanılan fiziksel parametre silinemez; pasife alın.']);
        $physical_parameter->delete();
        return redirect()->route('physical_parameter.index')->with('success', 'Parametre silindi.');
    }
}