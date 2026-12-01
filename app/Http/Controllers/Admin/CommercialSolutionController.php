<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommercialSolution;
use App\Services\CommercialCapabilities;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommercialSolutionController extends Controller
{
    public function index()
    {
        return view('admin.commercial.catalog', ['solutions' => CommercialSolution::where('slug', '!=', 'leads')->with('levels')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        CommercialSolution::create($this->validated($request));

        return back()->with('status', 'Solución creada.');
    }

    public function update(Request $request, CommercialSolution $solution)
    {
        $solution->update($this->validated($request, $solution));

        return back()->with('status', 'Solución actualizada. Los contratos conservan sus condiciones.');
    }

    private function validated(Request $request, ?CommercialSolution $solution = null): array
    {
        if (! $solution) {
            abort_if($request->input('capability') === 'leads' || $request->input('slug') === 'leads', 422, 'Leads es una funcionalidad incluida; no se vende como solución independiente.');
            $request->validate(['capability' => ['required', Rule::in([...array_keys(CommercialCapabilities::CATALOG), 'custom'])]]);
            if ($request->input('capability') !== 'custom') {
                $request->merge(['slug' => $request->input('capability')]);
            }
        }

        return $request->validate([
            'name' => 'required|string|max:255',
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9-]*$/D', Rule::unique('commercial_solutions')->ignore($solution?->id), ...($solution ? [Rule::in([$solution->slug])] : [])],
            'commercial_layer' => ['required', Rule::in(array_keys(CommercialSolution::LAYERS))],
            'description' => 'nullable|string|max:5000', 'is_active' => 'required|boolean',
        ]);
    }
}
