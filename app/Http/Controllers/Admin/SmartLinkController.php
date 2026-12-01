<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveSmartLinkRequest;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\SmartLink;
use App\Services\SmartLinkCodeService;
use App\Services\SmartLinkQrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SmartLinkController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'code' => ['nullable', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'is_active' => ['nullable', Rule::in(['0', '1'])],
        ]);

        return view('admin.smart-links.index', [
            'links' => SmartLink::with(['organization', 'branch'])
                ->withCount(['analyticsEvents', 'analyticsEvents as nfc_visits_count' => fn ($query) => $query->where('source', 'nfc'),
                    'analyticsEvents as qr_visits_count' => fn ($query) => $query->where('source', 'qr')])
                ->withMax('analyticsEvents', 'created_at')
                ->when($filters['code'] ?? null, fn ($query, $value) => $query->whereRaw('LOWER(code) LIKE ?', ['%'.mb_strtolower($value).'%']))
                ->when($filters['name'] ?? null, fn ($query, $value) => $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($value).'%']))
                ->when($filters['organization_id'] ?? null, fn ($query, $value) => $query->where('organization_id', $value))
                ->when(isset($filters['is_active']), fn ($query) => $query->where('is_active', $filters['is_active']))
                ->orderBy('code')->paginate(20)->withQueryString(),
            'organizations' => Organization::orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new SmartLink);
    }

    public function store(SaveSmartLinkRequest $request, SmartLinkCodeService $codes): RedirectResponse
    {
        $data = $request->validated();
        $link = $codes->locked(function () use ($codes, $data) {
            $data['code'] = ($data['code'] ?? null) ?: $codes->next();

            return SmartLink::create($data);
        });

        return redirect()->route('admin.smart-links.show', $link)->with('status', 'Smart Link creado.');
    }

    public function show(Request $request, SmartLink $smartLink): View
    {
        $filters = $request->validate(['group' => ['nullable', Rule::in(['day', 'week', 'month'])]]);
        $smartLink->load(['organization', 'branch']);

        return view('admin.smart-links.show', [
            'link' => $smartLink,
            'statistics' => app(\App\Services\SmartLinkStatistics::class)->forLink($smartLink, $filters['group'] ?? 'day'),
            'visitCount' => $smartLink->analyticsEvents()->count(),
            'nfcVisitCount' => $smartLink->analyticsEvents()->where('source', 'nfc')->count(),
            'qrVisitCount' => $smartLink->analyticsEvents()->where('source', 'qr')->count(),
            'lastVisit' => $smartLink->analyticsEvents()->max('created_at'),
            'visits' => $smartLink->analyticsEvents()->latest('created_at')->limit(20)->get(),
        ]);
    }

    public function edit(SmartLink $smartLink): View
    {
        return $this->form($smartLink);
    }

    public function update(SaveSmartLinkRequest $request, SmartLink $smartLink): RedirectResponse
    {
        $smartLink->update($request->validated());

        return redirect()->route('admin.smart-links.show', $smartLink)->with('status', 'Smart Link actualizado.');
    }

    public function nextCode(SmartLinkCodeService $codes): JsonResponse
    {
        return response()->json(['code' => $codes->next()]);
    }

    public function toggle(SmartLink $smartLink): RedirectResponse
    {
        $smartLink->update(['is_active' => ! $smartLink->is_active]);

        return back()->with('status', $smartLink->is_active ? 'Smart Link activado.' : 'Smart Link desactivado.');
    }

    public function duplicate(SmartLink $smartLink, SmartLinkCodeService $codes): RedirectResponse
    {
        $copy = $codes->locked(function () use ($smartLink, $codes) {
            return SmartLink::create([
                'organization_id' => $smartLink->organization_id,
                'branch_id' => $smartLink->branch_id,
                'code' => $codes->next(),
                'name' => $smartLink->name.' copia',
                'destination_type' => $smartLink->destination_type,
                'destination_url' => $smartLink->destination_url,
                'is_active' => $smartLink->is_active,
            ]);
        });

        return redirect()->route('admin.smart-links.show', $copy)->with('status', 'Smart Link duplicado.');
    }

    public function qr(SmartLink $smartLink, SmartLinkQrService $qr): Response
    {
        return response($qr->png($smartLink), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function downloadQr(SmartLink $smartLink, SmartLinkQrService $qr): Response
    {
        return response($qr->png($smartLink), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="acerca-link-'.$smartLink->id.'-qr.png"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function form(SmartLink $link): View
    {
        return view('admin.smart-links.form', [
            'link' => $link,
            'organizations' => Organization::orderBy('name')->get(),
            'branches' => Branch::with('organization')->orderBy('name')->get(),
        ]);
    }
}
