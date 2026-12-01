<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveMenuRequest;
use App\Models\Branch;
use App\Models\Menu;
use App\Models\Organization;
use App\Services\MenuMediaService;
use App\Services\LocalMenuPdfWorker;
use App\Services\MenuDeletionService;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function destroy(Menu $menu, MenuDeletionService $deletion): RedirectResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('delete', $menu);

        try {
            $audit = $deletion->delete($menu, (int) request()->user()->id);
        } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $exception) {
            return back()->withErrors(['menu' => $exception->getMessage()]);
        }

        $message = $audit->cleanup_paths
            ? 'El menú se eliminó. Algunos archivos propios quedaron pendientes de limpieza y se registraron para revisión.'
            : 'El menú y sus archivos se eliminaron correctamente.';

        return redirect()->route('admin.menus.index')->with('status', $message);
    }

    public function index(): View|RedirectResponse
    {
        $context = app(OrganizationContext::class);
        $tenantView = ! $context->user?->is_super_admin;
        abort_unless(! $tenantView || $context->id(), 403);

        $query = Menu::query();
        $visibleCount = (clone $query)->count();

        if ($tenantView && $visibleCount === 0 && Gate::allows('create', Menu::class) && Gate::allows('contracted-module', 'menus')) {
            return $this->form(new Menu, true);
        }

        if ($tenantView && $visibleCount === 1) {
            $menu = (clone $query)->firstOrFail();
            Gate::authorize('view', $menu);

            return redirect()->route('admin.menus.show', $menu);
        }

        $menus = $query
            ->with([
                'organization',
                'branch',
                'publishedMediaVersion' => fn ($version) => $version->with(['pages' => fn ($pages) => $pages->orderBy('sort_order')->orderBy('id')->limit(1)]),
                'categories' => fn ($categories) => $categories->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
                'categories.items' => fn ($items) => $items->where('is_active', true)->whereNotNull('image_path')->orderBy('sort_order')->orderBy('id'),
            ])
            ->orderBy('name')
            ->paginate(20);

        return view('admin.menus.index', [
            'menus' => $menus,
            'canCreateMenu' => Gate::allows('create', Menu::class) && Gate::allows('contracted-module', 'menus'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Menu, Menu::count() === 0);
    }

    public function store(SaveMenuRequest $request, MenuMediaService $media): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $organization = Organization::findOrFail($data['organization_id']);
        $branchId = $data['branch_id'] ?? null;
        $slug = $this->creationSlug($organization, $data['name'], $branchId, $data['slug'] ?? null);
        // Keep the existing persisted representation; “visual” is the unified UI name.
        $storageMode = in_array($data['display_mode'] ?? 'visual', ['images', 'pdf'], true) ? $data['display_mode'] : 'images';

        if ($existing = Menu::query()->where('slug', $slug)->first()) {
            return $this->existingCreation($existing, $organization, $branchId, $data['name']);
        }

        try {
            $menu = DB::transaction(function () use ($request, $data, $organization, $branchId, $slug, $media, $storageMode) {
                $menu = Menu::create([
                    'organization_id' => $organization->id,
                    'branch_id' => $branchId,
                    'slug' => $slug,
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'currency' => 'MXN',
                    'is_active' => true,
                    'display_mode' => $storageMode,
                ]);
                $media->startDraft($menu, $storageMode, (int) $request->user()->id);

                return $menu;
            });
        } catch (QueryException $exception) {
            if (in_array($exception->errorInfo[0] ?? $exception->getCode(), ['23000', '23505'], true)) {
                $existing = Menu::query()->where('slug', $slug)->first();
                if ($existing) {
                    return $this->existingCreation($existing, $organization, $branchId, $data['name']);
                }
            }

            throw $exception;
        }

        return $this->creationResponse($menu);
    }

    public function show(Request $request, Menu $menu, LocalMenuPdfWorker $localPdfWorker): View
    {
        $draft = $menu->mediaVersions()->where('status', 'draft')->with('pages')->latest('id')->first();
        $published = $menu->publishedMediaVersion()->with('pages')->first();
        $selectedMode = in_array($draft?->mode ?? $menu->display_mode, ['images', 'pdf'], true)
            ? 'visual'
            : ($draft?->mode ?? $menu->display_mode);

        $menu->load(['organization', 'branch']);
        if ($selectedMode === 'products') {
            $menu->load([
                'categories' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
                'categories.items' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            ]);
        }

        return view('admin.menus.show', [
            'menu' => $menu,
            'draftMediaVersion' => $draft,
            'publishedMediaVersion' => $published,
            'adminSelectedMode' => $selectedMode,
            'initialMediaPolicy' => session('menu_media_policy'),
            'localPdfLaunchEnabled' => $localPdfWorker->isAvailable($request),
            'categoryCount' => $selectedMode === 'products' ? $menu->categories->count() : 0,
            'itemCount' => $selectedMode === 'products' ? $menu->categories->sum(fn ($category) => $category->items->count()) : 0,
        ]);
    }

    public function edit(Menu $menu): View
    {
        return $this->form($menu);
    }

    public function updateStatus(Request $request, Menu $menu): JsonResponse
    {
        Gate::authorize('update', $menu);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $menu->update(['is_active' => (bool) $data['is_active']]);

        return response()->json(['ok' => true, 'is_active' => $menu->fresh()->is_active]);
    }

    public function update(SaveMenuRequest $request, Menu $menu, MenuMediaService $media): RedirectResponse
    {
        $data = $request->validated();
        $policy = $data['publication_policy'] ?? 'immediate';
        $draft = $menu->mediaVersions()->where('status', 'draft')->latest('id')->first();
        $requestedMode = $data['display_mode'] ?? null;
        $selectedMode = $requestedMode === 'visual'
            ? (in_array($draft?->mode ?? $menu->display_mode, ['images', 'pdf'], true) ? ($draft?->mode ?? $menu->display_mode) : 'images')
            : ($requestedMode ?? $draft?->mode ?? $menu->display_mode);
        $hasPendingChanges = $draft && $media->hasChanges($menu, $draft);

        if ($hasPendingChanges && $selectedMode !== $draft->mode) {
            throw ValidationException::withMessages([
                'display_mode' => 'Hay cambios pendientes en el borrador. Publícalo o elimínalo antes de cambiar la modalidad.',
            ]);
        }
        if ($hasPendingChanges && $policy === 'immediate') {
            throw ValidationException::withMessages([
                'publication_policy' => 'Publica o descarta primero el borrador pendiente desde el detalle; la configuración no lo publica automáticamente.',
            ]);
        }
        if ($selectedMode === 'products' && $policy === 'draft') {
            throw ValidationException::withMessages([
                'publication_policy' => 'Productos y categorías conserva su guardado inmediato; selecciona “Aplicar inmediatamente”.',
            ]);
        }

        unset($data['display_mode'], $data['publication_policy'], $data['initial_images']);

        DB::transaction(function () use ($menu, $data, $selectedMode, $draft, $hasPendingChanges, $media, $request) {
            $locked = $menu->newQuery()->lockForUpdate()->findOrFail($menu->id);
            $locked->update($data);

            if ($draft && ! $hasPendingChanges && $selectedMode !== $draft->mode) {
                $locked->mediaVersions()->whereKey($draft->id)->where('status', 'draft')->update(['status' => 'archived']);
            }

            if ($selectedMode === 'products') {
                if ($locked->fresh()->display_mode !== 'products') {
                    $media->publishProducts($locked);
                }

                return;
            }

            $currentDraft = $locked->mediaVersions()->where('status', 'draft')->latest('id')->first();
            if ($currentDraft?->mode !== $selectedMode && $locked->fresh()->display_mode !== $selectedMode) {
                $media->startDraft($locked, $selectedMode, (int) $request->user()->id);
            }
        });

        return redirect()->route('admin.menus.show', $menu)
            ->with('status', 'Configuración guardada.')
            ->with('menu_media_policy', $policy);
    }

    private function form(Menu $menu, bool $initial = false): View
    {
        $context = app(OrganizationContext::class);
        $organizations = $context->user?->is_super_admin
            ? Organization::orderBy('name')->get()
            : Organization::whereKey($context->id())->orderBy('name')->get();
        $branches = Branch::with('organization')
            ->whereIn('organization_id', $organizations->modelKeys())
            ->orderBy('name')
            ->get();

        $draft = $menu->exists ? $menu->mediaVersions()->where('status', 'draft')->with('pages')->latest('id')->first() : null;

        return view('admin.menus.form', [
            'menu' => $menu,
            'organizations' => $organizations,
            'branches' => $branches,
            'initialCreate' => $initial,
            'draftMediaVersion' => $draft,
            'settingsMode' => in_array($draft?->mode ?? $menu->display_mode ?? 'images', ['images', 'pdf'], true) ? 'visual' : ($draft?->mode ?? $menu->display_mode ?? 'visual'),
            'settingsPolicy' => session('menu_media_policy', $draft && app(MenuMediaService::class)->hasChanges($menu, $draft) ? 'draft' : 'immediate'),
            'mediaLimits' => app(\App\Services\MenuUploadLimits::class),
        ]);
    }

    private function creationSlug(Organization $organization, string $name, ?int $branchId, ?string $requested): string
    {
        if (filled($requested)) {
            return $requested;
        }

        $base = Str::slug(implode('-', array_filter([
            $organization->slug ?: 'organizacion-'.$organization->id,
            $branchId ? 'sucursal-'.$branchId : null,
            $name,
        ])));

        return mb_substr($base ?: 'menu-'.$organization->id, 0, 255);
    }

    private function existingCreation(Menu $existing, Organization $organization, ?int $branchId, string $name): RedirectResponse|JsonResponse
    {
        if ((int) $existing->organization_id !== (int) $organization->id
            || (int) ($existing->branch_id ?? 0) !== (int) ($branchId ?? 0)
            || $existing->name !== $name) {
            throw ValidationException::withMessages(['slug' => 'Este enlace público ya está asignado a otro menú.']);
        }

        return $this->creationResponse($existing);
    }

    private function creationResponse(Menu $menu): RedirectResponse|JsonResponse
    {
        return request()->expectsJson()
            ? response()->json(['url' => route('admin.menus.show', $menu), 'menu_id' => $menu->id])
            : redirect()->route('admin.menus.show', $menu)->with('status', 'Menú creado. Agrega las imágenes desde el gestor.');
    }
}
