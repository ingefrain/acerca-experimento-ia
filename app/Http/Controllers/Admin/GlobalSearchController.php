<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'min:2', 'max:120']]);
        $term = trim($data['q'] ?? '');
        $results = null;
        if (mb_strlen($term) >= 2) {
            // Fixed UNION projections deliberately omit private notes, passwords, tokens and hashes.
            $union = null;
            $definitions = [
                ['organizations', 'organization', 'name', 'id', ['name', 'slug', 'contact_name', 'email', 'phone']],
                ['smart_links', 'smart-link', 'code', 'organization_id', ['code', 'name']],
                ['leads', 'lead', 'name', 'organization_id', ['name', 'business_name', 'email', 'phone']],
                ['appointments', 'appointment', 'customer_name', 'organization_id', ['customer_name', 'customer_email', 'customer_phone']],
            ];
            if ($request->user()->isCommercialExecutive()) { $definitions = [$definitions[0]]; }
            foreach ($definitions as [$table, $kind, $title, $org, $columns]) {
                $query = DB::table($table)->selectRaw("id, '$kind' AS kind, $title AS title, $org AS organization_id")
                    ->where(function ($q) use ($columns, $term) {
                        foreach ($columns as $column) {
                            $q->orWhereLike($column, '%'.$term.'%');
                        }
                    });
                $union ? $union->unionAll($query) : $union = $query;
            }
            $results = DB::query()->fromSub($union, 'matches')->orderBy('kind')->orderBy('title')->orderBy('id')->paginate(20)->withQueryString();
        }

        return view('admin.operations.search', compact('results', 'term'));
    }
}
