<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveMenuItemRequest;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Services\MenuItemImageService;
use Illuminate\Http\RedirectResponse;

class MenuItemController extends Controller
{
    public function store(SaveMenuItemRequest $request, Menu $menu, MenuCategory $category, MenuItemImageService $images): RedirectResponse
    {
        $category = $this->ownedCategory($menu, $category);
        $data = $request->validated();

        $item = $category->items()->make($data);
        $images->update($item, [], $request);

        return back()->with('status', 'Producto creado.');
    }

    public function update(SaveMenuItemRequest $request, Menu $menu, MenuCategory $category, MenuItem $item, MenuItemImageService $images): RedirectResponse
    {
        $item = $this->ownedItem($menu, $category, $item);
        $images->update($item, $request->validated(), $request);

        return back()->with('status', 'Producto actualizado.');
    }

    public function toggle(Menu $menu, MenuCategory $category, MenuItem $item): RedirectResponse
    {
        $item = $this->ownedItem($menu, $category, $item);
        $item->update(['is_active' => ! $item->is_active]);

        return back()->with('status', $item->is_active ? 'Producto activado.' : 'Producto desactivado.');
    }

    private function ownedCategory(Menu $menu, MenuCategory $category): MenuCategory
    {
        return $menu->categories()->findOrFail($category->id);
    }

    private function ownedItem(Menu $menu, MenuCategory $category, MenuItem $item): MenuItem
    {
        return $this->ownedCategory($menu, $category)->items()->findOrFail($item->id);
    }
}
