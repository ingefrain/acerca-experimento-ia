<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveMenuCategoryRequest;
use App\Models\Menu;
use App\Models\MenuCategory;
use Illuminate\Http\RedirectResponse;

class MenuCategoryController extends Controller
{
    public function store(SaveMenuCategoryRequest $request, Menu $menu): RedirectResponse
    {
        $menu->categories()->create($request->validated());

        return back()->with('status', 'Categoría creada.');
    }

    public function update(SaveMenuCategoryRequest $request, Menu $menu, MenuCategory $category): RedirectResponse
    {
        $this->ownedCategory($menu, $category)->update($request->validated());

        return back()->with('status', 'Categoría actualizada.');
    }

    public function toggle(Menu $menu, MenuCategory $category): RedirectResponse
    {
        $category = $this->ownedCategory($menu, $category);
        $category->update(['is_active' => ! $category->is_active]);

        return back()->with('status', $category->is_active ? 'Categoría activada.' : 'Categoría desactivada.');
    }

    private function ownedCategory(Menu $menu, MenuCategory $category): MenuCategory
    {
        return $menu->categories()->findOrFail($category->id);
    }
}
