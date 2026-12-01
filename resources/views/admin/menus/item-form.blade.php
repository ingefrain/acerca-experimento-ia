@cannot('operate')@if($item)<p>{{ $item->description }}</p><p>{{ $item->price !== null ? '$'.number_format((float)$item->price,2).' MXN' : 'Sin precio' }} · Orden {{ $item->sort_order }}</p>@if($item->image_path)<img class="item-image-preview" src="{{ asset('storage/'.$item->image_path) }}" alt="{{ $item->name }}">@endif @endif @endcannot
@can('operate')<form method="POST" enctype="multipart/form-data" action="{{ $item ? route('admin.menus.items.update', [$menu, $category, $item]) : route('admin.menus.items.store', [$menu, $category]) }}">
@formStart(hash('sha256', ($item ? route('admin.menus.items.update', [$menu, $category, $item]) : route('admin.menus.items.store', [$menu, $category])).'|resources/views/admin/menus/item-form.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>

    @csrf @if($item) @method('PUT') @endif
    <div class="grid">
        <div><label for="item-name-{{ $item?->id ?? 'new-'.$category->id }}">Producto *</label><input id="item-name-{{ $item?->id ?? 'new-'.$category->id }}" name="name" value="{{ $formState->old('name', ($item?->name)) }}" required @fieldAttributes('name', true)>@fieldError('name')</div>
        <div><label for="item-price-{{ $item?->id ?? 'new-'.$category->id }}">Precio MXN</label><input id="item-price-{{ $item?->id ?? 'new-'.$category->id }}" name="price" type="number" step="0.01" min="0" value="{{ $formState->old('price', ($item?->price)) }}" @fieldAttributes('price', true)>@fieldError('price')</div>
        <div><label for="item-order-{{ $item?->id ?? 'new-'.$category->id }}">Orden *</label><input id="item-order-{{ $item?->id ?? 'new-'.$category->id }}" name="sort_order" type="number" value="{{ $formState->old('sort_order', ($item?->sort_order ?? 0)) }}" required @fieldAttributes('sort_order', true)>@fieldError('sort_order')</div>
        <div><x-admin.switch :required="true" :form-state="$formState" name="is_active" label="Estado" id="item-active-{{ $item?->id ?? 'new-'.$category->id }}" :checked="$item?->is_active ?? true" on="Activo" off="Inactivo" /></div>
    </div>
    <label for="item-description-{{ $item?->id ?? 'new-'.$category->id }}">Descripción</label><textarea id="item-description-{{ $item?->id ?? 'new-'.$category->id }}" name="description" @fieldAttributes('description', true)>{{ $formState->old('description', ($item?->description)) }}</textarea>@fieldError('description')
    <label for="item-image-{{ $item?->id ?? 'new-'.$category->id }}">Imagen (JPG, PNG o WebP; máximo 10 MB)</label>
    @if($item?->image_path)<p><img class="item-image-preview" src="{{ asset('storage/'.$item->image_path) }}" alt="Imagen actual de {{ $item->name }}"></p><x-admin.switch :form-state="$formState" name="remove_image" label="Quitar imagen" :checked="$formState->old('remove_image', false)" on="Sí, al guardar" off="Conservar" />@endif
    <input id="item-image-{{ $item?->id ?? 'new-'.$category->id }}" name="image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @fieldAttributes('image', true)>@fieldError('image')
    <p><button type="submit">{{ $item ? 'Guardar producto' : 'Agregar producto' }}</button></p>
</form>@endcan
