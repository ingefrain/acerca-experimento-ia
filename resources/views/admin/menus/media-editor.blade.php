@php
    $pdfJob = \App\Models\MenuPdfJob::where('menu_id', $menu->id)->latest('created_at')->latest('id')->first();
    $pdfBusy = $pdfJob && in_array($pdfJob->state, \App\Models\MenuPdfJob::ACTIVE, true);
    $mediaLimits = app(\App\Services\MenuUploadLimits::class);
    $workingMediaVersion = $draftMediaVersion ?? $publishedMediaVersion;
    $draftHasChanges = app(\App\Services\MenuMediaService::class)->hasChanges($menu, $draftMediaVersion);
    $selectedMode = $workingMediaVersion?->mode ?? ($menu->categories->isNotEmpty() ? 'products' : ($menu->display_mode === 'products' ? 'images' : $menu->display_mode));
    $selectedAdminMode = in_array($selectedMode, ['images', 'pdf'], true) ? 'visual' : 'products';
    $selectedPolicy = $initialPolicy ?? ($draftHasChanges ? 'draft' : 'immediate');
@endphp
<section class="card menu-media-editor" data-menu-media-editor
    data-pdf-job="{{ json_encode($pdfJob?->payload()) }}"
    data-pdf-job-url="{{ route('admin.menus.media.pdf.job', $menu) }}"
    data-pdf-retry-url="{{ route('admin.menus.media.pdf.retry', [$menu, 'JOB']) }}"
    data-pdf-launch-enabled="{{ ($localPdfLaunchEnabled ?? false) ? '1' : '0' }}"
    data-pdf-launch-url-template="{{ route('admin.menus.media.pdf.launch', [$menu, 'JOB']) }}"
    data-menu-id="{{ $menu->id }}"
    data-csrf="{{ csrf_token() }}"
    data-mode="{{ $selectedMode }}"
    data-policy="{{ $selectedPolicy }}"
    data-published-mode="{{ $menu->display_mode }}"
    data-draft-id="{{ $workingMediaVersion?->id }}"
    data-version-status="{{ $workingMediaVersion?->status ?? 'none' }}"
    data-pdf-has-file="{{ $workingMediaVersion?->pdf_pages ? '1' : '0' }}"
    data-pending-changes="{{ $draftHasChanges ? '1' : '0' }}"
    data-policy-forced="{{ isset($initialPolicy) && $initialPolicy ? '1' : '0' }}"
    data-start-url="{{ route('admin.menus.media.drafts.store', $menu) }}"
    data-page-url-template="{{ route('admin.menus.media.pages.store', [$menu, 'VERSION']) }}"
    data-pdf-url-template="{{ route('admin.menus.media.pdf.store', [$menu, 'VERSION']) }}"
    data-pdf-delete-url-template="{{ route('admin.menus.media.pdf.destroy', [$menu, 'VERSION']) }}"
    data-reorder-url-template="{{ route('admin.menus.media.pages.order', [$menu, 'VERSION']) }}"
    data-publish-url-template="{{ route('admin.menus.media.publish', [$menu, 'VERSION']) }}"
    data-products-publish-url="{{ route('admin.menus.media.products.publish', $menu) }}"
    data-delete-page-url-template="{{ route('admin.menus.media.pages.destroy', [$menu, 'VERSION', 'PAGE']) }}"
    data-replace-page-url-template="{{ route('admin.menus.media.pages.replace', [$menu, 'VERSION', 'PAGE']) }}"
    data-max-image-bytes="{{ $mediaLimits->imageBytes() }}"
    data-max-pdf-bytes="{{ $mediaLimits->pdfBytes() }}">
    <div class="menu-media-heading">
        <h2>Menú digital <span class="menu-media-separator">·</span> Publicado: <span data-published-mode-label>{{ in_array($menu->display_mode, ['images', 'pdf'], true) ? 'Menú visual' : 'Productos y categorías' }}</span></h2>
        <button type="button" class="secondary" data-start-draft hidden>Preparar modalidad</button>
    </div>
    @if($showConfiguration ?? true)
    <div class="menu-configuration-controls">
        <div class="menu-mode-control">
            <label for="menu-media-mode">Modalidad a editar</label>
            <select id="menu-media-mode" data-media-mode-select>
                <option value="visual" @selected($selectedAdminMode === 'visual')>Menú visual</option>
                <option value="products" @selected($selectedAdminMode === 'products')>Productos y categorías</option>
            </select>
        </div>
        <fieldset class="menu-edit-policy" data-edit-policy>
            <legend>Estrategia de publicación</legend>
            <label><input type="radio" name="menu-edit-policy-{{ $menu->id }}" value="immediate" @checked($selectedPolicy === 'immediate') data-policy-option> Aplicar inmediatamente <span>(recomendado)</span></label>
            <label><input type="radio" name="menu-edit-policy-{{ $menu->id }}" value="draft" @checked($selectedPolicy === 'draft') data-policy-option> Trabajar en borrador</label>
        </fieldset>
    </div>
    @endif
    <div data-pending-banner class="menu-media-pending" role="status" @if(! $draftHasChanges) hidden @endif>
        <strong>Borrador sin publicar.</strong>
        El público sigue viendo <span data-pending-published-label>{{ in_array($menu->display_mode, ['images', 'pdf'], true) ? 'Menú visual' : 'Productos y categorías' }}</span>.
        <button type="button" class="secondary" data-publish-menu @if(! $draftMediaVersion || ! app(\App\Services\MenuMediaService::class)->isReady($draftMediaVersion)) disabled @endif>Publicar menú</button>
    </div>
    <p class="menu-media-note" data-immediate-note @if($selectedPolicy !== 'immediate') hidden @endif>Los cambios multimedia se publican al confirmarse.</p>
    <p class="menu-media-note" data-draft-note @if($selectedPolicy !== 'draft') hidden @endif>Las imágenes y el PDF quedan privados hasta publicar. Los formularios de productos conservan su guardado habitual.</p>
    <div class="menu-media-toolbar">
        @if($menu->display_mode !== 'products')<button type="button" class="secondary" data-publish-products @if($selectedMode !== 'products') hidden @endif>Publicar productos</button>@endif
    </div>
    <div data-media-message role="status" aria-live="polite"></div>
    <div data-media-workspace @if(! $workingMediaVersion || $selectedMode === 'products') hidden @endif>
        <div data-images-workspace @if($selectedAdminMode !== 'visual') hidden @endif>
            <div class="menu-dropzone" data-image-dropzone role="button" tabindex="0" aria-label="Agregar imágenes del menú">
                <span class="menu-dropzone-icon"><x-admin.icon name="plus" size="22" /></span>
                <strong>Arrastra imágenes o un PDF, o selecciona archivos</strong>
                <span>JPG, PNG, WebP y PDF · imágenes individuales y páginas convertidas</span>
                <span class="menu-dropzone-status" data-dropzone-status role="status" aria-live="polite" hidden></span>
            </div>
            <input id="menu-page-files" class="menu-file-input" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" multiple aria-label="Seleccionar imágenes o PDF" data-page-files>
            <p class="menu-media-note">Máximo {{ number_format($mediaLimits->imageBytes() / 1024 / 1024, 1) }} MB por imagen, {{ number_format($mediaLimits->pdfBytes() / 1024 / 1024, 1) }} MB por PDF y 40 páginas combinadas.</p>
            <div data-upload-queue aria-live="polite"></div>
            <div class="menu-pages-heading"><h3 data-pages-heading>{{ $selectedPolicy === 'draft' ? 'Páginas del borrador' : 'Páginas del menú' }}</h3><span data-page-count>{{ in_array($workingMediaVersion?->mode, ['images', 'pdf'], true) ? $workingMediaVersion->pages->count() : 0 }} páginas</span></div>
            <p data-empty-pages class="menu-media-empty" @if($workingMediaVersion?->pages->isNotEmpty()) hidden @endif>Aún no hay páginas de imagen.</p>
            <div class="menu-media-grid" data-page-grid role="list">
                @if(in_array($workingMediaVersion?->mode, ['images', 'pdf'], true))
                    @foreach($workingMediaVersion->pages as $index => $page)
                    <article class="menu-media-card" role="listitem" data-page-card data-page-id="{{ $page->id }}">
                        <img src="{{ route('admin.menus.media.preview-image', [$menu, $workingMediaVersion, $page]) }}" alt="Página {{ $index + 1 }} del menú visual" loading="lazy" draggable="false">
                        <button type="button" class="menu-sort-handle" data-sort-handle aria-label="Arrastrar para mover imagen {{ $index + 1 }}" title="Arrastrar para reordenar"><x-admin.icon name="drag" size="18" /></button>
                        <div class="menu-media-card-footer">
                            <div class="menu-media-card-actions" aria-label="Acciones para imagen {{ $index + 1 }}">
                                <button type="button" class="menu-icon-button" data-move-page="-1" aria-label="Subir posición de imagen {{ $index + 1 }}" title="Subir posición" @disabled($loop->first)><x-admin.icon name="arrow-up" size="18" /></button>
                                <button type="button" class="menu-icon-button" data-move-page="1" aria-label="Bajar posición de imagen {{ $index + 1 }}" title="Bajar posición" @disabled($loop->last)><x-admin.icon name="arrow-down" size="18" /></button>
                                <button type="button" class="menu-icon-button" data-open-replace aria-controls="replace-image-{{ $page->id }}" aria-label="Sustituir imagen {{ $index + 1 }}" title="Sustituir"><x-admin.icon name="refresh" size="18" /></button>
                                <input id="replace-image-{{ $page->id }}" class="menu-replace-input" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-replace-page hidden>
                                <button type="button" class="menu-icon-button menu-icon-danger" data-delete-page aria-label="Eliminar imagen {{ $index + 1 }}" title="Eliminar"><x-admin.icon name="trash" size="18" /></button>
                            </div>
                        </div>
                        <progress max="100" value="0" data-replace-progress hidden></progress>
                    </article>
                    @endforeach
                @endif
            </div>
        </div>
        <div data-pdf-workspace @if(! $pdfBusy && ! ($workingMediaVersion?->mode === 'pdf' && $workingMediaVersion?->pdf_pages)) hidden @endif>
            <div class="menu-dropzone menu-pdf-progress" data-pdf-progress role="status" aria-live="polite" @if(! $pdfBusy) hidden @endif>
                <div class="menu-pdf-waiting" data-pdf-waiting hidden>
                    <span class="menu-pdf-spinner" aria-hidden="true"></span>
                    <div class="menu-pdf-state-copy">
                        <strong data-pdf-waiting-label>Preparando tu menú</strong>
                        <span>Documento recibido. La conversión comenzará automáticamente.</span>
                        <span data-pdf-diagnostic hidden>El procesamiento está tardando más de lo esperado.</span>
                    </div>
                </div>
                <div class="menu-pdf-processing" data-pdf-processing hidden>
                    <strong data-pdf-progress-label>Convirtiendo páginas</strong>
                    <progress data-pdf-progress-bar max="100" value="0" aria-label="Páginas verificadas"></progress>
                    <span data-pdf-progress-pages></span>
                </div>
                <div class="menu-pdf-terminal" data-pdf-terminal hidden>
                    <strong data-pdf-terminal-message></strong>
                </div>
                <span class="menu-pdf-close-note" data-pdf-close-note>Puedes cerrar esta pestaña; el trabajo continuará en el servidor.</span>
                <button type="button" class="secondary" data-pdf-retry hidden>Reintentar conversión</button>
                <button type="button" class="secondary" data-pdf-launch-retry hidden>Reintentar inicio</button>
            </div>
            @php
                $completedPdf = $workingMediaVersion
                    && $workingMediaVersion->mode === 'pdf'
                    && $workingMediaVersion->conversion_state === 'ready'
                    && $workingMediaVersion->hasPdfDerivatives()
                    && $workingMediaVersion->pdf_name
                    && $workingMediaVersion->pdf_pages > 0;
            @endphp
            <div class="menu-pdf-file-info" data-pdf-file-info role="status" aria-live="polite" @if(! $completedPdf) hidden @endif>
                <span data-pdf-summary>@if($completedPdf)Último PDF convertido: {{ $workingMediaVersion->pdf_name }} · {{ $workingMediaVersion->pdf_pages }} {{ $workingMediaVersion->pdf_pages === 1 ? 'página incorporada' : 'páginas incorporadas' }}@endif</span>
            </div>
        </div>
    </div>
</section>
@push('scripts')
<script src="{{ asset('assets/vendor/sortablejs/Sortable.min.js') }}" defer></script>
<script type="module" src="{{ asset('assets/admin/menu-media.js') }}?v={{ filemtime(public_path('assets/admin/menu-media.js')) }}"></script>
@endpush
