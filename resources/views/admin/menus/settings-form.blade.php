@can('operate')
<form id="menu-status-form" method="POST" action="{{ route('admin.menus.status', $menu) }}" data-menu-status-form>
    @csrf
</form>
<form class="menu-settings-form" method="POST" action="{{ route('admin.menus.update', $menu) }}">
    @formStart(hash('sha256', route('admin.menus.update', $menu).'|resources/views/admin/menus/settings-form.blade.php:0'))
    @csrf @method('PUT')
    @error('menu')<p class="menu-settings-draft-notice" role="alert">{{ $message }}</p>@enderror
    <div class="menu-settings-heading"><h2>Configuración</h2><div class="menu-status-control"><x-admin.switch :required="true" name="is_active" label="Estado" :checked="$menu->is_active" id="is_active" on="Activo" off="Inactivo" form="menu-status-form" data-menu-status-toggle /><span class="menu-status-feedback" data-menu-status-feedback role="status" aria-live="polite">Guardado automático</span></div></div>
    @if($draftMediaVersion)
        <p class="menu-settings-draft-notice" role="status">Hay un borrador de {{ in_array($draftMediaVersion->mode, ['images', 'pdf'], true) ? 'menú visual' : 'Productos y categorías' }}. Los cambios pendientes se conservan hasta publicarlos.</p>
    @endif
    <div class="grid">
        @if(auth()->user()?->is_super_admin)
            <div><label for="organization_id">Organización *</label><select id="organization_id" name="organization_id" required @fieldAttributes('organization_id', true)><option value="">Selecciona una organización</option>@foreach($organizations as $organization)<option value="{{ $organization->id }}" @selected($formState->old('organization_id', $menu->organization_id) == $organization->id)>{{ $organization->name }}</option>@endforeach</select>@fieldError('organization_id')</div>
        @else
            <div><input type="hidden" name="organization_id" value="{{ $organizations->first()?->id }}"><span class="field-label">Organización</span><p>{{ $organizations->first()?->name }}</p></div>
        @endif
        <div><label for="branch_id">Sucursal opcional</label><select id="branch_id" name="branch_id" @fieldAttributes('branch_id', true)><option value="">Sin sucursal</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($formState->old('branch_id', $menu->branch_id) == $branch->id)>{{ $branch->organization->name }} · {{ $branch->name }}</option>@endforeach</select>@fieldError('branch_id')</div>
        <div><label for="name">Nombre *</label><input id="name" name="name" value="{{ $formState->old('name', $menu->name) }}" required maxlength="255" @fieldAttributes('name', true)>@fieldError('name')</div>
        <div><label for="slug">Enlace público *</label><input id="slug" name="slug" value="{{ $formState->old('slug', $menu->slug) }}" required maxlength="255" @fieldAttributes('slug', true)>@fieldError('slug')</div>
        <div><label for="currency">Moneda *</label><select id="currency" name="currency" required @fieldAttributes('currency', true)><option value="MXN" @selected($formState->old('currency', $menu->currency) === 'MXN')>MXN</option></select>@fieldError('currency')</div>
    </div>
    <label for="description">Descripción</label><textarea id="description" name="description" @fieldAttributes('description', true)>{{ $formState->old('description', $menu->description) }}</textarea>@fieldError('description')

    <div class="menu-settings-publication">
        <div><label for="display_mode">Modalidad del menú</label><select id="display_mode" name="display_mode" required @fieldAttributes('display_mode', true)>
            <option value="visual" @selected($formState->old('display_mode', $settingsMode) === 'visual')>Menú visual (imágenes y PDF)</option>
            <option value="products" @selected($formState->old('display_mode', $settingsMode) === 'products')>Productos y categorías</option>
        </select>@fieldError('display_mode')</div>
        <fieldset class="menu-edit-policy">
            <legend>Estrategia de publicación</legend>
            <label><input type="radio" name="publication_policy" value="immediate" @checked($formState->old('publication_policy', $settingsPolicy) === 'immediate') @fieldAttributes('publication_policy', true)> Aplicar inmediatamente</label>
            <label><input type="radio" name="publication_policy" value="draft" @checked($formState->old('publication_policy', $settingsPolicy) === 'draft') @fieldAttributes('publication_policy', true)> Trabajar en borrador</label>
            @fieldError('publication_policy')
            <p class="menu-media-note">La modalidad Productos y categorías conserva su guardado inmediato. Los borradores multimedia no reemplazan la carta pública hasta publicarlos.</p>
        </fieldset>
    </div>
    <div class="actions form-actions">
        <button type="submit">Guardar configuración</button>
        @can('delete', $menu)<button type="button" class="btn btn-danger" data-menu-delete-open aria-haspopup="dialog" aria-controls="menu-delete-dialog">Eliminar menú</button>@endcan
        <a class="btn btn-secondary" href="{{ route('admin.menus.show', $menu) }}">Cancelar</a>
    </div>
</form>
@can('delete', $menu)
<dialog class="menu-delete-dialog" id="menu-delete-dialog" data-menu-delete-dialog aria-labelledby="menu-delete-title" aria-describedby="menu-delete-description">
    <h2 id="menu-delete-title">¿Eliminar este menú?</h2>
    <p id="menu-delete-description">Se eliminarán «{{ $menu->name }}», sus páginas, versiones y trabajos PDF. Esta acción no se puede deshacer.</p>
    @if($menu->published_media_version_id)<p>El menú está publicado; su enlace público dejará de funcionar.</p>@endif
    <form method="POST" action="{{ route('admin.menus.destroy', $menu) }}" data-menu-delete-form>
        @csrf @method('DELETE')
        <div class="menu-delete-dialog-actions"><button type="button" class="btn btn-secondary" data-menu-delete-cancel>Cancelar</button><button type="submit" class="btn btn-danger">Eliminar menú</button></div>
    </form>
</dialog>
<script src="{{ asset('assets/admin/menu-delete.js') }}?v={{ filemtime(public_path('assets/admin/menu-delete.js')) }}" defer></script>
@endcan
@endcan
