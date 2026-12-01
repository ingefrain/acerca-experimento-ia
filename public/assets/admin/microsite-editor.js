(() => {
    document.querySelectorAll('[data-suggest-slug]').forEach(form => {
        const title = form.querySelector('[data-slug-source]');
        const slug = form.querySelector('[data-slug-target]');
        let manuallyChosen = slug.value !== '';
        slug.addEventListener('input', () => { manuallyChosen = true; });
        const suggest = () => {
            if (!manuallyChosen) slug.value = title.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 255).replace(/-+$/g, '');
        };
        title.addEventListener('input', suggest);
        suggest();
    });
    document.querySelectorAll('[data-color-field]').forEach(field => {
        const hex = field.querySelector('[data-color-hex]');
        const picker = field.querySelector('[data-color-picker]');
        const error = field.querySelector('.editor-error');
        const sample = document.querySelector(`[data-brand-color="${hex.name}"]`);
        const sync = () => {
            const valid = hex.value === '' || /^#[0-9a-f]{6}$/i.test(hex.value);
            hex.setCustomValidity(valid ? '' : 'Usa # y seis caracteres de 0 a 9 o A a F.');
            hex.setAttribute('aria-invalid', String(!valid));
            error.hidden = valid;
            if (valid) {
                picker.value = hex.value || field.dataset.fallback;
                if (sample) sample.style.backgroundColor = picker.value;
            }
        };
        hex.addEventListener('input', sync);
        picker.addEventListener('input', () => { hex.value = picker.value.toUpperCase(); sync(); });
        sync();
    });

    document.querySelectorAll('[data-image-field]').forEach(field => {
        const input = field.querySelector('[data-image-input]');
        const dropzone = field.querySelector('[data-dropzone]');
        const preview = field.querySelector('[data-selected-image]');
        const current = field.querySelector('[data-current-image]');
        const remove = field.querySelector('input[type="checkbox"]');
        const clear = field.querySelector('[data-clear-file]');
        const status = field.querySelector('[data-file-status]');
        const error = field.querySelector('[data-upload-error]');
        let objectUrl;
        const release = () => { if (objectUrl) URL.revokeObjectURL(objectUrl); objectUrl = null; };
        const showCurrent = () => {
            if (current) current.style.opacity = remove?.checked ? '0.35' : '1';
            status.textContent = input.files.length ? `${input.files[0].name} Â· reemplazarÃ¡ la imagen al guardar.`
                : remove?.checked ? 'La imagen guardada se quitarÃ¡ al guardar.'
                    : current ? 'Se conserva la imagen actual.' : 'Sin imagen seleccionada.';
        };
        const reset = () => {
            release(); input.value = ''; input.setCustomValidity(''); preview.hidden = true;
            preview.removeAttribute('src'); clear.hidden = true; error.hidden = true;
            input.removeAttribute('aria-invalid'); showCurrent();
        };
        const reject = message => {
            reset(); error.textContent = message; error.hidden = false;
            input.setAttribute('aria-invalid', 'true');
        };
        const select = () => {
            if (!input.files.length) return;
            const file = input.files[0];
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024) {
                reject('Selecciona un JPG, PNG o WebP de hasta 10 MB.'); return;
            }
            release(); error.hidden = true; input.removeAttribute('aria-invalid');
            if (remove) { remove.checked = false; remove.dispatchEvent(new Event('change', {bubbles:true})); }
            objectUrl = URL.createObjectURL(file); preview.src = objectUrl;
            preview.hidden = false; clear.hidden = false; showCurrent();
        };
        preview.addEventListener('error', () => { if (input.files.length) reject('No se pudo leer la imagen. Selecciona otro archivo.'); });
        input.addEventListener('change', select);
        clear.addEventListener('click', reset);
        remove?.addEventListener('change', () => { if (remove.checked) reset(); else showCurrent(); });
        ['dragover', 'dragenter'].forEach(event => dropzone.addEventListener(event, e => {
            e.preventDefault(); dropzone.classList.add('is-dragging');
        }));
        dropzone.addEventListener('dragleave', () => dropzone.classList.remove('is-dragging'));
        dropzone.addEventListener('drop', event => {
            event.preventDefault(); dropzone.classList.remove('is-dragging');
            if (event.dataTransfer.files.length !== 1) { reject('Selecciona una sola imagen.'); return; }
            try { input.files = event.dataTransfer.files; select(); }
            catch { error.textContent = 'Usa el selector de archivos de tu navegador.'; error.hidden = false; }
        });
        window.addEventListener('pagehide', release);
        showCurrent();
    });

    document.querySelectorAll('[data-link-type]').forEach(type => {
        const form = type.closest('form');
        const label = form.querySelector('[data-link-label]');
        const url = form.querySelector('[data-link-url]');
        let suggestedUrl = null;
        let manualUrl = Boolean(url?.value);
        url?.addEventListener('input', () => { manualUrl = true; });
        const sync = suggest => {
            form.querySelectorAll('[data-icon-type]').forEach(icon => { icon.hidden = icon.dataset.iconType !== type.value; });
            // Never overwrite a label already chosen by the user.
            if (suggest && label && !label.value.trim()) label.value = type.selectedOptions[0].textContent;
            if (suggest && type.value === 'appointment' && form.hasAttribute('data-new-link')
                && form.dataset.agendaUrl && url && !manualUrl && (!url.value || url.value === suggestedUrl)) {
                url.value = suggestedUrl = form.dataset.agendaUrl;
            }
        };
        type.addEventListener('change', () => sync(true));
        sync(false);
    });
})();
