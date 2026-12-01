<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\CommercialTerms;
use Illuminate\Http\Request;

class CommercialTermsController extends Controller
{
    public function plan(Request $request, Plan $plan, CommercialTerms $terms)
    {
        $terms->savePlan($plan, $request->all());

        return back()->with('status', 'Soluciones del plan guardadas. Los contratos existentes conservan sus condiciones.');
    }
}
