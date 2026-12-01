<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommercialServiceLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CommercialServiceLevelController extends Controller
{
    public function update(Request $request, CommercialServiceLevel $level)
    {
        Gate::authorize('internal');
        $data = $request->validate(['name' => 'required|string|max:100', 'monthly_price' => 'required|numeric|decimal:0,2|min:0|max:9999999999.99', 'is_active' => 'required|boolean']);
        DB::transaction(function () use ($level, $data) {
            CommercialServiceLevel::whereKey($level->id)->lockForUpdate()->firstOrFail()->update($data);
        });
        return back()->with('status', 'Nivel actualizado. Los contratos y suplementos acordados se conservan.');
    }
}
