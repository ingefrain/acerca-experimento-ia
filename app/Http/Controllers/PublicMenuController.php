<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Services\PublicServiceUnavailable;
use App\Services\SubscriptionStatusService;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicMenuController extends Controller
{
    public function __invoke(string $slug, SubscriptionStatusService $access, PublicServiceUnavailable $unavailable): View|Response
    {
        $menu = Menu::with(['organization.currentSubscription', 'publishedMediaVersion.pages'])->where('slug', $slug)->firstOrFail();
        if (! $access->canUseSolution($menu->organization, 'menu')) {
            return $unavailable->response();
        }
        if (! $menu->is_active) {
            return $this->stateResponse($menu, 'Menú inactivo', 'Este menú no está disponible por el momento');
        }

        if ($menu->display_mode === 'products') {
            $menu->load(['categories' => fn ($query) => $query->where('is_active', true)
                ->whereHas('items', fn ($items) => $items->where('is_active', true))
                ->orderBy('sort_order')->orderBy('id'),
                'categories.items' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')]);
            if ($menu->categories->isEmpty()) {
                return $this->stateResponse($menu, 'Menú sin contenido', 'Este menú aún no tiene contenido disponible');
            }
        } else {
            if (! $menu->published_media_version_id) {
                return $this->stateResponse($menu, 'Menú sin contenido', 'Este menú aún no tiene contenido disponible');
            }

            abort_unless($menu->publishedMediaVersion?->menu_id === $menu->id
                && $menu->publishedMediaVersion?->status === 'published'
                && $menu->publishedMediaVersion->mode === $menu->display_mode, 404);

            $version = $menu->publishedMediaVersion;
            $hasPublishedContent = $version->pages->isNotEmpty()
                || ($version->mode === 'pdf' && $version->conversion_state === null && $version->pdf_path && $version->pdf_pages > 0);
            if (! $hasPublishedContent) {
                return $this->stateResponse($menu, 'Menú sin contenido', 'Este menú aún no tiene contenido disponible');
            }
        }

        return response()->view('menus.show', compact('menu'))->header('Cache-Control', 'private, no-store');
    }

    private function stateResponse(Menu $menu, string $title, string $message): Response
    {
        return response()->view('public-menu-state', compact('menu', 'title', 'message'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
