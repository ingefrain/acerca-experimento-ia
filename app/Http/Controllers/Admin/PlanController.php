<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePlanRequest;
use App\Models\Plan;

class PlanController extends Controller
{
    public function index()
    {
        return view('admin.saas.plans', ['plans' => Plan::with(['solutions.commercialSolution'])->commercialOrder()->get(),
            'solutions' => \App\Models\CommercialSolution::orderBy('name')->get()]);
    }

    public function featured(\Illuminate\Http\Request $request, Plan $plan)
    {
        \Illuminate\Support\Facades\Gate::authorize('internal');
        abort_if($plan->slug === \App\Services\FreeTrial::PLAN, 422, 'La oferta de prueba es interna.');
        $data = $request->validate(['is_featured' => 'required|boolean']);
        // Assign the requested state; retries never invert it or touch commercial terms.
        $plan->forceFill(['is_featured' => (bool) $data['is_featured']])->save();
        return back()->with('status', $data['is_featured'] ? 'Plan fijado.' : 'Plan desfijado.');
    }

    public function store(SavePlanRequest $request)
    {
        Plan::create($request->validated());

        return back()->with('status', 'Plan creado.');
    }

    public function update(SavePlanRequest $request, Plan $plan)
    {
        abort_if($plan->slug === \App\Services\FreeTrial::PLAN, 422, 'La oferta de prueba es interna.');
        $plan->update($request->validated());

        return back()->with('status', 'Plan actualizado. Los contratos existentes conservan sus importes.');
    }
}
