const editors = document.querySelectorAll('[data-menu-media-editor]');

function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    return [...bytes].map((value, index) => `${[4, 6, 8, 10].includes(index) ? '-' : ''}${value.toString(16).padStart(2, '0')}`).join('');
}

function messageFrom(response, body) {
    if (body?.errors) return Object.values(body.errors).flat().join(' ');
    return body?.message || `La solicitud falló (${response.status}).`;
}

export function initMenuEditor(editor) {
    const modeSelect = editor.querySelector('[data-media-mode-select]');
    const startButton = editor.querySelector('[data-start-draft]');
    const workspace = editor.querySelector('[data-media-workspace]');
    const imageWorkspace = editor.querySelector('[data-images-workspace]');
    const pdfWorkspace = editor.querySelector('[data-pdf-workspace]');
    const productsWorkspace = document.querySelector('[data-products-workspace]');
    const imageDropzone = editor.querySelector('[data-image-dropzone]');
    const pdfDropzone = editor.querySelector('[data-pdf-progress]')?.parentElement;
    const grid = editor.querySelector('[data-page-grid]');
    const message = editor.querySelector('[data-media-message]');
    const queue = editor.querySelector('[data-upload-queue]');
    const pageInput = editor.querySelector('[data-page-files]');
    const pdfInput = null;
    const deletePdfButton = editor.querySelector('[data-delete-pdf]');
    const publishButton = editor.querySelector('[data-publish-menu]');
    const policyInputs = [...editor.querySelectorAll('[data-policy-option]')];
    const pendingBanner = editor.querySelector('[data-pending-banner]');
    const immediateNote = editor.querySelector('[data-immediate-note]');
    const draftNote = editor.querySelector('[data-draft-note]');
    const pagesHeading = editor.querySelector('[data-pages-heading]');
    const publishedModeLabel = editor.querySelector('[data-published-mode-label]');
    let selectedMode = modeSelect?.value || (['images', 'pdf'].includes(editor.dataset.mode) ? 'visual' : editor.dataset.mode) || 'visual';
    let draftId = editor.dataset.draftId || '';
    const policyKey = `acerca-menu-policy:${editor.dataset.menuId || editor.dataset.draftId || editor.dataset.publishedMode}`;
    let policy = editor.dataset.pendingChanges === '1' ? 'draft' : (editor.dataset.policy || 'immediate');
    if (editor.dataset.pendingChanges !== '1' && editor.dataset.policyForced !== '1' && editor.dataset.versionStatus === 'draft') {
        try { policy = localStorage.getItem(policyKey) || policy; } catch {}
    }
    if (selectedMode === 'products' && editor.dataset.pendingChanges !== '1') policy = 'immediate';
    let pdfHasFile = editor.dataset.pdfHasFile === '1';
    let uploading = false;
    let savingOrder = false;
    const currentMode = () => modeSelect?.value || selectedMode;

    const endpoint = (name, pageId = '') => editor.dataset[`${name}UrlTemplate`]
        .replace('VERSION', String(draftId)).replace('PAGE', String(pageId));
    const modeLabel = (mode) => (['images', 'pdf', 'visual'].includes(mode) ? 'Menú visual' : mode === 'products' ? 'Productos y categorías' : mode);
    const updateModePanels = () => {
        const mode = currentMode();
        const products = mode === 'products';
        const visual = mode === 'visual';
        const hasSelectedVersion = !!draftId && (visual ? ['images', 'pdf'].includes(editor.dataset.mode) : editor.dataset.mode === mode);
        if (productsWorkspace) productsWorkspace.hidden = !products || policy === 'draft';
        if (workspace) workspace.hidden = products || !hasSelectedVersion;
        if (imageWorkspace) imageWorkspace.hidden = !visual || !hasSelectedVersion;
        if (pdfWorkspace) pdfWorkspace.hidden = !visual || !hasSelectedVersion || (!jobBusy() && editor.dataset.mode !== 'pdf' && !pdfJob?.can_retry);
        if (startButton) startButton.hidden = true;
        const publishProducts = editor.querySelector('[data-publish-products]');
        if (publishProducts) publishProducts.hidden = !products;
    };
    const syncServerState = (state) => {
        if (!state) return;
        const responseVersionId = state.version_id ?? (state.url ? null : state.id);
        if (responseVersionId) { draftId = String(responseVersionId); editor.dataset.draftId = draftId; }
        if (state.status) editor.dataset.versionStatus = state.status;
        if (state.mode) editor.dataset.mode = state.mode;
        if (state.published_mode) {
            editor.dataset.publishedMode = state.published_mode;
            if (publishedModeLabel) publishedModeLabel.textContent = modeLabel(state.published_mode);
        } else if (state.published) {
            editor.dataset.activeVersionId = String(state.id || draftId);
            editor.dataset.publishedMode = state.mode || editor.dataset.mode;
            if (publishedModeLabel) publishedModeLabel.textContent = modeLabel(editor.dataset.publishedMode);
        }
        if (typeof state.pending_changes === 'boolean') editor.dataset.pendingChanges = state.pending_changes ? '1' : '0';
        if (pendingBanner) {
            pendingBanner.hidden = editor.dataset.pendingChanges !== '1';
            const liveLabel = pendingBanner.querySelector('[data-pending-published-label]');
            if (liveLabel) liveLabel.textContent = modeLabel(editor.dataset.publishedMode);
        }
        if (publishButton) {
            publishButton.hidden = policy !== 'draft' || editor.dataset.pendingChanges !== '1';
            publishButton.disabled = uploading || savingOrder || !grid?.children.length;
        }
        updateCardNumbers();
        updateModePanels();
    };
    const setPolicy = (value) => {
        policy = value;
        editor.dataset.policy = value;
        try { localStorage.setItem(policyKey, value); } catch {}
        for (const input of policyInputs) input.checked = input.value === value;
        if (immediateNote) immediateNote.hidden = value !== 'immediate';
        if (draftNote) draftNote.hidden = value !== 'draft';
        if (publishButton) publishButton.hidden = value !== 'draft' || editor.dataset.pendingChanges !== '1';
        if (pagesHeading) pagesHeading.textContent = value === 'draft' ? 'Páginas del borrador' : 'Páginas del menú';
        updateModePanels();
    };
    const setMessage = (text, isError = false) => {
        if (!message) return;
        message.textContent = text;
        message.className = isError ? 'menu-upload-status' : 'menu-upload-status';
        message.style.color = isError ? '#9b1c1c' : '#176b3a';
    };
    const request = async (url, method, payload = null) => {
        const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': editor.dataset.csrf };
        if (payload !== null) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, { method, headers, credentials: 'same-origin', body: payload === null ? undefined : JSON.stringify(payload) });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(messageFrom(response, body));
        return body;
    };
    const tokenFor = (file, kind) => {
        const key = `acerca-menu-upload:${draftId}:${kind}:${file.name}:${file.size}:${file.lastModified}`;
        try {
            let token = sessionStorage.getItem(key);
            if (!token) {
                token = uuid();
                sessionStorage.setItem(key, token);
            }
            return token;
        } catch {
            return uuid();
        }
    };
    const xhrUpload = (url, field, file, token, onProgress, methodOverride = '', policyValue = policy) => new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url, true);
        xhr.responseType = 'json';
        xhr.timeout = 120000; // transfer only, conversion is independent
        xhr.addEventListener('timeout', () => reject(new Error('Se agotó la espera. Comprueba el estado del menú antes de reintentar.')));
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-CSRF-TOKEN', editor.dataset.csrf);
        xhr.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) onProgress(Math.round(event.loaded / event.total * 100));
        });
        xhr.addEventListener('load', () => {
            const body = xhr.response || {};
            if (xhr.status >= 200 && xhr.status < 300) resolve(body);
            else reject(new Error(messageFrom({ status: xhr.status }, body)));
        });
        xhr.addEventListener('error', () => reject(new Error('Se interrumpió la conexión. Puedes reintentar este archivo.')));
        xhr.addEventListener('abort', () => reject(new Error('La carga se interrumpió. Puedes reintentar este archivo.')));
        const data = new FormData();
        data.append(field, file);
        data.append('upload_token', token);
        data.append('policy', policyValue);
        if (methodOverride) data.append('_method', methodOverride);
        xhr.send(data);
    });
    const updateCardNumbers = () => {
        [...grid.querySelectorAll('[data-page-card]')].forEach((card, index) => {
            const number = index + 1;
            const busy = uploading || savingOrder;
            const moveUp = card.querySelector('[data-move-page="-1"]');
            const moveDown = card.querySelector('[data-move-page="1"]');
            const replace = card.querySelector('[data-open-replace]');
            const remove = card.querySelector('[data-delete-page]');
            if (moveUp) { moveUp.disabled = index === 0 || busy; moveUp.setAttribute('aria-label', `Subir posición de imagen ${number}`); moveUp.title = 'Subir posición'; }
            if (moveDown) { moveDown.disabled = index === grid.children.length - 1 || busy; moveDown.setAttribute('aria-label', `Bajar posición de imagen ${number}`); moveDown.title = 'Bajar posición'; }
            if (replace) { replace.disabled = busy; replace.setAttribute('aria-label', `Sustituir imagen ${number}`); replace.title = 'Sustituir imagen'; }
            if (remove) { remove.disabled = busy; remove.setAttribute('aria-label', `Eliminar imagen ${number}`); remove.title = 'Eliminar imagen'; }
            card.querySelector('[data-sort-handle]')?.setAttribute('aria-label', `Arrastrar para mover imagen ${number}`);
        });
        const currentModeReady = ['images', 'pdf'].includes(editor.dataset.mode) && grid.children.length > 0;
        if (publishButton) publishButton.disabled = !currentModeReady || uploading || savingOrder;
        const count = editor.querySelector('[data-page-count]');
        if (count) count.textContent = `${grid.children.length} ${grid.children.length === 1 ? 'página' : 'páginas'}`;
        const empty = editor.querySelector('[data-empty-pages]');
        if (empty) empty.hidden = grid.children.length > 0;
    };
    const cacheBust = (url) => `${url}${url.includes('?') ? '&' : '?'}thumb=${Date.now()}`;
    const verifyThumbnail = (url) => new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => image.naturalWidth > 0 ? resolve(true) : reject(new Error('El servidor devolvió una imagen vacía.'));
        image.onerror = () => reject(new Error('El servidor guardó el archivo, pero no se pudo recuperar la miniatura.'));
        image.src = cacheBust(url);
    });
    const icon = (name) => {
        const paths = {
            'arrow-up': 'M12 19V5M5 12l7-7 7 7',
            'arrow-down': 'M12 5v14M19 12l-7 7-7-7',
            refresh: 'M20 7v5h-5M4 17v-5h5M5.8 9A7 7 0 0 1 18 6l2 1M4 17l2 1a7 7 0 0 0 12.2-3',
            trash: 'M4 7h16M9 7V4h6v3M7 7l1 14h8l1-14M10 11v6M14 11v6',
            drag: 'M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01',
        };
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('width', '18'); svg.setAttribute('height', '18'); svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '1.8');
        svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round'); svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('d', paths[name]); svg.append(path);
        return svg;
    };
    const makeCard = (page) => {
        const card = document.createElement('article');
        card.className = 'menu-media-card'; card.setAttribute('role', 'listitem'); card.dataset.pageCard = ''; card.dataset.pageId = page.id;
        const img = document.createElement('img'); img.src = cacheBust(page.url); img.alt = `Imagen ${grid.children.length + 1} del menú`; img.loading = 'lazy'; img.draggable = false;
        const handle = document.createElement('button'); handle.type = 'button'; handle.className = 'menu-sort-handle'; handle.title = 'Arrastrar para reordenar'; handle.dataset.sortHandle = ''; handle.setAttribute('aria-label', `Arrastrar para mover imagen ${grid.children.length + 1}`); handle.append(icon('drag'));
        const footer = document.createElement('div'); footer.className = 'menu-media-card-footer';
        const actions = document.createElement('div'); actions.className = 'menu-media-card-actions'; actions.setAttribute('aria-label', 'Acciones para la página');
        const actionButton = (name, label, extraClass = '') => {
            const button = document.createElement('button'); button.type = 'button'; button.className = `menu-icon-button ${extraClass}`.trim();
            button.setAttribute('aria-label', label); button.title = label; button.append(icon(name)); return button;
        };
        const moveUp = actionButton('arrow-up', 'Subir'); moveUp.dataset.movePage = '-1';
        const moveDown = actionButton('arrow-down', 'Bajar'); moveDown.dataset.movePage = '1';
        actions.append(moveUp, moveDown);
        const replaceButton = actionButton('refresh', 'Sustituir imagen'); replaceButton.dataset.openReplace = '';
        const replace = document.createElement('input'); replace.type = 'file'; replace.accept = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp'; replace.hidden = true; replace.dataset.replacePage = '';
        const remove = actionButton('trash', 'Eliminar imagen', 'menu-icon-danger'); remove.dataset.deletePage = '';
        actions.append(replaceButton, remove, replace);
        const replaceProgress = document.createElement('progress'); replaceProgress.max = 100; replaceProgress.value = 0; replaceProgress.hidden = true; replaceProgress.dataset.replaceProgress = '';
        footer.append(actions); card.append(img, handle, footer, replaceProgress);
        wireThumbnailRecovery(card, img, page);
        return card;
    };
    const offerThumbnailRetry = (card, img, page, message = 'No se pudo recuperar una miniatura. El archivo permanece guardado; puedes reintentar.') => {
        card.classList.add('is-thumbnail-error');
        img.alt = 'Miniatura no disponible';
        if (!card.querySelector('[data-retry-thumbnail]')) {
            const retry = document.createElement('button'); retry.type = 'button'; retry.className = 'menu-thumbnail-retry'; retry.dataset.retryThumbnail = ''; retry.textContent = 'Reintentar miniatura';
            retry.addEventListener('click', async () => {
                retry.disabled = true;
                try {
                    await verifyThumbnail(page.url);
                    img.src = cacheBust(page.url); card.classList.remove('is-thumbnail-error'); retry.remove(); setMessage('Miniatura recuperada.');
                } catch (error) { retry.disabled = false; setMessage(error.message, true); }
            });
            card.append(retry);
        }
        setMessage(message, true);
    };
    const wireThumbnailRecovery = (card, img, page) => {
        img.dataset.recoveryUrl = page.url;
        if (img.dataset.recoveryBound === '1') return;
        img.dataset.recoveryBound = '1';
        img.addEventListener('error', () => offerThumbnailRetry(card, img, { url: img.dataset.recoveryUrl }));
        if (img.complete && !img.naturalWidth) offerThumbnailRetry(card, img, page);
    };
    const paintPages = (pages) => {
        grid.replaceChildren(...pages.map(makeCard));
        updateCardNumbers();
    };
    const activateVersion = (version) => {
        draftId = String(version.id);
        editor.dataset.draftId = draftId;
        editor.dataset.mode = version.mode;
        if (modeSelect) modeSelect.value = ['images', 'pdf'].includes(version.mode) ? 'visual' : version.mode;
        selectedMode = ['images', 'pdf'].includes(version.mode) ? 'visual' : version.mode;
        paintPages(['images', 'pdf'].includes(version.mode) ? (version.pages || []) : []);
        pdfHasFile = !!version.pdf_pages;
        editor.dataset.pdfHasFile = pdfHasFile ? '1' : '0';
        updatePdfSummary(version);
        if (deletePdfButton) deletePdfButton.hidden = !pdfHasFile;
        if (startButton) startButton.textContent = 'Modalidad lista';
        if (publishButton) publishButton.disabled = !version.ready && !(version.pages || []).length;
        syncServerState(version);
        updateModePanels();
    };

    modeSelect?.addEventListener('change', () => {
        const next = modeSelect.value;
        if (uploading || savingOrder) {
            modeSelect.value = selectedMode;
            setMessage('Espera a que termine la operación actual antes de cambiar de modalidad.', true);
            return;
        }
        if (next === 'products' && policy === 'draft') {
            modeSelect.value = selectedMode;
            setMessage('Los formularios de productos se guardan directamente. Cambia a “Aplicar inmediatamente” para abrirlos; el borrador multimedia seguirá protegido hasta confirmar su publicación.', true);
            return;
        }
        if (next === 'visual' && editor.dataset.versionStatus === 'draft' && !['images', 'pdf'].includes(editor.dataset.mode)) {
            modeSelect.value = selectedMode;
            setMessage(`Hay un borrador de ${modeLabel(editor.dataset.mode)} pendiente. Publícalo antes de preparar otra modalidad.`, true);
            return;
        }
        selectedMode = next;
        updateModePanels();
        if (next === 'products') setMessage('Los formularios de productos y categorías quedan visibles. Sus guardados conservan el comportamiento actual.');
        else if (draftId && ['images', 'pdf'].includes(editor.dataset.mode) && next === 'visual') setMessage(`${modeLabel(next)} lista para editar.`);
        else if (next === 'visual') {
            setMessage(`Activando ${modeLabel(next)}…`);
            const storedVisualMode = ['images', 'pdf'].includes(editor.dataset.publishedMode) ? editor.dataset.publishedMode : 'images';
            request(editor.dataset.startUrl, 'POST', { mode: storedVisualMode }).then(activateVersion).catch((error) => setMessage(error.message, true));
        }
    });

    policyInputs.forEach((input) => input.addEventListener('change', async () => {
        if (!input.checked || input.value === policy) return;
        const next = input.value;
        const pending = editor.dataset.pendingChanges === '1';
        if (next === 'immediate' && pending) {
            const versionMode = editor.dataset.mode;
            if (versionMode !== 'images' && versionMode !== 'pdf') { setPolicy('immediate'); return; }
            const versionReady = ['images', 'pdf'].includes(versionMode) && grid.children.length > 0;
            if (versionReady && !window.confirm('Hay cambios pendientes. ¿Quieres publicarlos ahora? Si cancelas, el borrador se conserva y seguirás trabajando en él.')) {
                setPolicy('draft'); return;
            }
            if (versionReady) {
                try {
                    const result = await request(endpoint('publish'), 'POST');
                    syncServerState({ ...result, id: draftId, status: 'published', pending_changes: false });
                    setMessage('El borrador se publicó. Los siguientes cambios se aplicarán al completarse.');
                } catch (error) { setPolicy('draft'); setMessage(error.message, true); return; }
            } else {
                setMessage('El borrador aún no tiene contenido válido. Se conservará y los siguientes archivos se publicarán al completar su carga.');
            }
        } else if (next === 'draft' && (!draftId || editor.dataset.versionStatus === 'published')) {
            if (currentMode() === 'products') {
                setPolicy('immediate'); setMessage('Los formularios de Productos y categorías conservan su guardado actual; prepara un borrador de imágenes o PDF para trabajar sin publicar.'); return;
            }
            try { activateVersion(await request(editor.dataset.startUrl, 'POST', { mode: 'images' })); }
            catch (error) { setPolicy('immediate'); setMessage(error.message, true); return; }
        }
        setPolicy(next);
        if (next === 'immediate') setMessage('Los siguientes cambios se harán públicos al terminar correctamente cada operación.');
        else setMessage('El borrador se conserva en privado hasta que pulses “Publicar menú”.');
    }));
    const makeQueueRow = (file) => {
        const row = document.createElement('div'); row.className = 'menu-upload-row';
        const info = document.createElement('div');
        const name = document.createElement('strong'); name.textContent = file.name;
        const detail = document.createElement('div'); detail.className = 'menu-upload-status'; detail.textContent = 'Pendiente';
        const progress = document.createElement('progress'); progress.max = 100; progress.value = 0;
        info.append(name, detail, progress); row.append(info);
        return { row, detail, progress };
    };
    const offerQueueRemoval = (row) => {
        if (row.querySelector('[data-remove-upload]')) return;
        const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'secondary'; remove.dataset.removeUpload = ''; remove.textContent = 'Quitar';
        remove.addEventListener('click', () => row.remove());
        row.append(remove);
    };
    const uploadOnePage = async (file, rowState, token) => {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type) && !/\.(jpe?g|png|webp)$/i.test(file.name)) throw new Error('Formato no permitido. Usa JPG, PNG o WebP.');
        if (file.size > Number(editor.dataset.maxImageBytes)) throw new Error(`Esta imagen excede el límite efectivo de ${(Number(editor.dataset.maxImageBytes) / 1024 / 1024).toFixed(1)} MB.`);
        rowState.detail.textContent = 'Cargando…';
        const result = await xhrUpload(endpoint('page'), 'image', file, token, (value) => { rowState.progress.value = value; rowState.detail.textContent = `Cargando · ${value} %`; }, '', policy);
        try { await verifyThumbnail(result.url); }
        catch (error) { error.savedPage = result; throw error; }
        syncServerState(result);
        if (!grid.querySelector(`[data-page-id="${CSS.escape(String(result.id))}"]`)) grid.append(makeCard(result));
        updateCardNumbers();
        return result;
    };

    const zoneState = (zone, state = '', text = '') => {
        if (!zone) return;
        zone.classList.remove('is-dragging', 'is-uploading', 'is-success', 'is-error');
        if (state) zone.classList.add(state);
        zone.setAttribute('aria-busy', state === 'is-uploading' ? 'true' : 'false');
        const status = zone.querySelector('[data-dropzone-status]');
        if (status) { status.textContent = text; status.hidden = !text; }
    };
    const bindDropzone = (zone, input, processFiles, mode) => {
        if (!zone || !input) return;
        zone.addEventListener('click', () => {
            if (!draftId || (mode === 'visual' ? !['images', 'pdf'].includes(editor.dataset.mode) : editor.dataset.mode !== mode)) {
                setMessage(`Primero prepara ${modeLabel(mode)}.`, true);
                return;
            }
            input.click();
        });
        zone.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            zone.click();
        });
        zone.addEventListener('dragenter', (event) => { event.preventDefault(); zone.classList.add('is-dragging'); });
        zone.addEventListener('dragover', (event) => { event.preventDefault(); event.dataTransfer.dropEffect = 'copy'; zone.classList.add('is-dragging'); });
        zone.addEventListener('dragleave', (event) => {
            if (event.relatedTarget && zone.contains(event.relatedTarget)) return;
            zone.classList.remove('is-dragging');
        });
        zone.addEventListener('drop', (event) => {
            event.preventDefault(); zone.classList.remove('is-dragging');
            if (!draftId || (mode === 'visual' ? !['images', 'pdf'].includes(editor.dataset.mode) : editor.dataset.mode !== mode)) { setMessage(`Primero prepara ${modeLabel(mode)}.`, true); return; }
            void processFiles([...event.dataTransfer.files]);
        });
    };
    const processImageFiles = async (files) => {
        if (!files.length || !draftId || !['images', 'pdf'].includes(editor.dataset.mode)) return;
        if (uploading) { setMessage('La cola de imágenes procesa un archivo a la vez. Espera a que termine.', true); return; }
        uploading = true; updateCardNumbers(); setMessage(''); zoneState(imageDropzone, 'is-uploading', `Cargando ${files.length} ${files.length === 1 ? 'imagen' : 'imágenes'} en secuencia…`);
        let hadErrors = false;
        for (const file of files) {
            const state = makeQueueRow(file); queue.append(state.row);
            const token = tokenFor(file, 'image');
            try {
                const result = await uploadOnePage(file, state, token);
                state.row.remove();
            } catch (error) {
                hadErrors = true;
                state.detail.textContent = `Error: ${error.message}`;
                if (/Formato no permitido|excede el límite/.test(error.message)) { offerQueueRemoval(state.row); continue; }
                const retry = document.createElement('button'); retry.type = 'button'; retry.textContent = error.savedPage ? 'Reintentar miniatura' : 'Reintentar carga';
                retry.addEventListener('click', async () => {
                    if (uploading) { setMessage('Espera a que termine la carga actual antes de reintentar.', true); return; }
                    retry.disabled = true; uploading = true; updateCardNumbers();
                    try {
                        let result;
                        if (error.savedPage) {
                            result = error.savedPage;
                            await verifyThumbnail(result.url);
                            if (!grid.querySelector(`[data-page-id="${CSS.escape(String(result.id))}"]`)) grid.append(makeCard(result));
                            syncServerState(result);
                        } else result = await uploadOnePage(file, state, token);
                        state.row.remove(); updateCardNumbers();
                    } catch (retryError) { state.detail.textContent = `Error: ${retryError.message}`; retry.disabled = false; }
                    finally { uploading = false; updateCardNumbers(); }
                });
                state.row.append(retry);
                offerQueueRemoval(state.row);
            }
        }
        uploading = false; updateCardNumbers();
        zoneState(imageDropzone, hadErrors ? 'is-error' : '', hadErrors ? 'Hay imágenes con error; puedes reintentar o quitarlas de la cola.' : '');
    };
    const pdfProgress = editor.querySelector('[data-pdf-progress]');
    const pdfWaiting = editor.querySelector('[data-pdf-waiting]');
    const pdfWaitingLabel = editor.querySelector('[data-pdf-waiting-label]');
    const pdfDiagnostic = editor.querySelector('[data-pdf-diagnostic]');
    const pdfProcessing = editor.querySelector('[data-pdf-processing]');
    const pdfProgressLabel = editor.querySelector('[data-pdf-progress-label]');
    const pdfProgressBar = editor.querySelector('[data-pdf-progress-bar]');
    const pdfProgressPages = editor.querySelector('[data-pdf-progress-pages]');
    const pdfTerminal = editor.querySelector('[data-pdf-terminal]');
    const pdfTerminalMessage = editor.querySelector('[data-pdf-terminal-message]');
    const pdfCloseNote = editor.querySelector('[data-pdf-close-note]');
    const pdfRetry = editor.querySelector('[data-pdf-retry]');
    const pdfLaunchRetry = editor.querySelector('[data-pdf-launch-retry]');
    const localPdfLaunchEnabled = editor.dataset.pdfLaunchEnabled === '1';
    let pdfJob = JSON.parse(editor.dataset.pdfJob || 'null');
    let pollTimer = null;
    let reloading = false;
    let launchFailed = false;
    let attemptedLaunchJobId = null;
    let completionTimer = null;
    let reloadOnComplete = !!pdfJob && ['queued', 'processing', 'retry_wait'].includes(pdfJob.state);
    const jobBusy = () => pdfJob && ['queued', 'processing', 'retry_wait'].includes(pdfJob.state);
    function updatePdfSummary(version) {
        const info = editor.querySelector('[data-pdf-file-info]');
        const summary = editor.querySelector('[data-pdf-summary]');
        const valid = version?.mode === 'pdf' && version.conversion_state === 'ready'
            && Number(version.pdf_pages) > 0 && !!version.pdf_name && !!version.thumbnail_url;
        if (info) info.hidden = !valid;
        if (summary) {
            const pages = Number(version?.pdf_pages || 0);
            summary.textContent = valid
                ? `Último PDF convertido: ${version.pdf_name} · ${pages} ${pages === 1 ? 'página incorporada' : 'páginas incorporadas'}`
                : '';
        }
    }
    const paintJob = () => {
        if (!pdfJob) return;
        const busy = jobBusy();
        const waiting = busy && (pdfJob.state !== 'processing' || !Number(pdfJob.total_pages));
        const converting = pdfJob.state === 'processing' && Number(pdfJob.total_pages) > 0;
        const failed = ['failed', 'expired'].includes(pdfJob.state);
        uploading = !!busy;
        if (imageDropzone) imageDropzone.hidden = !!busy;
        if (grid) grid.inert = !!busy;
        if (deletePdfButton) deletePdfButton.hidden = !!busy || !pdfHasFile;
        const fileInfo = editor.querySelector('[data-pdf-file-info]');
        const summary = editor.querySelector('[data-pdf-summary]');
        if (fileInfo) fileInfo.hidden = !!busy || !summary?.textContent.trim();
        if (modeSelect) modeSelect.disabled = !!busy;
        policyInputs.forEach(input => { input.disabled = !!busy; });
        pdfProgress.hidden = !(waiting || converting || failed);
        if (pdfWaiting) pdfWaiting.hidden = !waiting;
        if (pdfProcessing) pdfProcessing.hidden = !converting;
        if (pdfTerminal) pdfTerminal.hidden = !failed;
        if (pdfDiagnostic) pdfDiagnostic.hidden = !waiting || !pdfJob.consumer_stalled;
        if (pdfWaitingLabel) pdfWaitingLabel.textContent = pdfJob.state === 'retry_wait'
            ? 'Preparando el reintento'
            : (pdfJob.consumer_stalled && localPdfLaunchEnabled ? 'Iniciando el procesamiento' : 'Preparando tu menú');
        if (pdfProgressLabel) pdfProgressLabel.textContent = 'Convirtiendo páginas';
        const total = Math.max(0, Number(pdfJob.total_pages) || 0);
        const completed = Math.min(total, Math.max(0, Number(pdfJob.completed_pages) || 0));
        const percent = total ? Math.floor(100 * completed / total) : 0;
        if (pdfProgressBar) pdfProgressBar.value = percent;
        if (pdfProgressPages) pdfProgressPages.textContent = total
            ? `${completed} de ${total} páginas verificadas · ${percent} %`
            : '';
        if (pdfCloseNote) pdfCloseNote.hidden = !busy;
        if (pdfTerminalMessage) pdfTerminalMessage.textContent = pdfJob.state === 'expired'
            ? 'El documento temporal caducó. Carga el PDF de nuevo.'
            : (pdfJob.error || 'La conversión no pudo completarse. Puedes reintentar.');
        pdfRetry.hidden = !pdfJob.can_retry;
        if (pdfLaunchRetry) pdfLaunchRetry.hidden = !(launchFailed || (pdfJob.consumer_stalled && localPdfLaunchEnabled)) || !jobBusy();
        if (pdfJob.error) setMessage(pdfJob.error, true);
        updateCardNumbers();
        updateModePanels();
        if (pdfJob.state === 'completed' && reloadOnComplete && !reloading) {
            reloading = true;
            const count = Math.max(0, Number(pdfJob.completed_pages) || 0);
            setMessage(`PDF convertido. ${count} ${count === 1 ? 'página incorporada' : 'páginas incorporadas'}.`);
            if (completionTimer === null) completionTimer = window.setTimeout(() => window.location.reload(), 700);
        }
    };
    const launchKey = () => `acerca-menu-pdf-launch:${editor.dataset.menuId}:${pdfJob?.id}`;
    const launchLocalJob = async (manual = false) => {
        if (!localPdfLaunchEnabled || !pdfJob?.id || !jobBusy()) return;
        const availableAt = pdfJob.available_at ? Date.parse(pdfJob.available_at) : 0;
        if (pdfJob.state === 'retry_wait' && availableAt > Date.now()) return;
        if (pdfJob.state === 'retry_wait') {
            attemptedLaunchJobId = null;
            try { sessionStorage.removeItem(launchKey()); } catch {}
        }
        if (pdfJob.state === 'processing' && !pdfJob.consumer_stalled) return;
        let key = launchKey();
        if (!manual && attemptedLaunchJobId === pdfJob.id) return;
        try {
            if (manual) sessionStorage.removeItem(key);
            if (!manual && sessionStorage.getItem(key)) return;
            sessionStorage.setItem(key, 'requested');
        } catch {}
        attemptedLaunchJobId = pdfJob.id;
        launchFailed = false;
        if (pdfLaunchRetry) pdfLaunchRetry.hidden = true;
        try {
            const url = editor.dataset.pdfLaunchUrlTemplate.replace('JOB', encodeURIComponent(pdfJob.id));
            const result = await request(url, 'POST');
            if (result.job) pdfJob = result.job;
            reloadOnComplete = true;
            paintJob();
        } catch {
            launchFailed = true;
            setMessage('No pudimos iniciar el procesamiento. El PDF sigue guardado; puedes reintentarlo.', true);
            if (pdfLaunchRetry) pdfLaunchRetry.hidden = false;
        }
    };
    const pollJob = async () => {
        clearTimeout(pollTimer);
        try {
            const result = await request(editor.dataset.pdfJobUrl, 'GET');
            pdfJob = result.job;
            paintJob();
            if (jobBusy()) {
                await launchLocalJob();
                pollTimer = setTimeout(pollJob, 10000);
            }
        } catch {
            setMessage('No se pudo consultar el progreso. El trabajo continúa; reintentaremos la consulta.', true);
            pollTimer = setTimeout(pollJob, 10000);
        }
    };
    pdfLaunchRetry?.addEventListener('click', async () => {
        launchFailed = false;
        await launchLocalJob(true);
        if (jobBusy()) pollTimer = setTimeout(pollJob, 10000);
    });
    pdfRetry?.addEventListener('click', async () => {
        pdfRetry.disabled = true;
        try {
            const result = await request(editor.dataset.pdfRetryUrl.replace('JOB', pdfJob.id), 'POST');
            pdfJob = result.job; reloadOnComplete = true; paintJob(); void launchLocalJob(); pollTimer = setTimeout(pollJob, 10000);
        } catch (error) { setMessage(error.message, true); }
        finally { pdfRetry.disabled = false; }
    });
    const processPdfFile = async (file) => {
        if (!file || !draftId || !['images', 'pdf'].includes(editor.dataset.mode)) return;
        if (uploading || jobBusy()) { setMessage('Hay una carga o conversión pendiente.', true); return; }
        if (!/\.pdf$/i.test(file.name) || file.size > Number(editor.dataset.maxPdfBytes)) {
            setMessage('Selecciona un PDF dentro del tamaño permitido.', true); return;
        }
        uploading = true; updateCardNumbers();
        if (imageDropzone) imageDropzone.hidden = true; pdfProgress.hidden = false; pdfRetry.hidden = true;
        if (pdfWaiting) pdfWaiting.hidden = true;
        if (pdfProcessing) pdfProcessing.hidden = false;
        if (pdfTerminal) pdfTerminal.hidden = true;
        if (pdfCloseNote) pdfCloseNote.hidden = true;
        pdfProgressLabel.textContent = 'Cargando PDF…'; pdfProgressBar.value = 0; pdfProgressPages.textContent = '';
        try {
            const result = await xhrUpload(endpoint('pdf'), 'pdf', file, tokenFor(file, 'pdf'), (value) => {
                pdfProgressBar.value = value;
                pdfProgressLabel.textContent = value === 100 ? 'Carga completa; preparando el documento…' : `Cargando PDF · ${value} %`;
            }, '', policy);
            pdfJob = result.job; reloadOnComplete = true;
            paintJob(); void launchLocalJob(); pollTimer = setTimeout(pollJob, 10000);
        } catch (error) {
            uploading = false; if (imageDropzone) imageDropzone.hidden = false; pdfProgress.hidden = true;
            if (pdfWaiting) pdfWaiting.hidden = false;
            if (pdfProcessing) pdfProcessing.hidden = true;
            setMessage(error.message, true);
            await pollJob();
        } finally { updateCardNumbers(); }
    };
    paintJob();
    if (jobBusy()) {
        void launchLocalJob();
        pollTimer = setTimeout(pollJob, 10000);
    }
    const processVisualFiles = async (files) => {
        if (!files.length) return;
        const images = [];
        const pdfs = [];
        const maxImage = Number(editor.dataset.maxImageBytes);
        const maxPdf = Number(editor.dataset.maxPdfBytes);
        for (const file of files) {
            const ext = file.name.split('.').pop()?.toLowerCase();
            if (['jpg', 'jpeg', 'png', 'webp'].includes(ext) && (!file.type || ['image/jpeg', 'image/png', 'image/webp'].includes(file.type))) {
                if (!file.size || file.size > maxImage) { setMessage(`${file.name} excede el límite de ${(maxImage / 1048576).toFixed(1)} MB.`, true); return; }
                images.push(file);
            } else if (ext === 'pdf' && (!file.type || file.type === 'application/pdf')) {
                if (!file.size || file.size > maxPdf) { setMessage(`${file.name} excede el límite de ${(maxPdf / 1048576).toFixed(1)} MB.`, true); return; }
                pdfs.push(file);
            } else { setMessage(`${file.name}: formato no válido. Usa JPG, PNG, WebP o PDF.`, true); return; }
        }
        if (pdfs.length > 1) { setMessage('Carga un solo PDF a la vez; puedes agregar imágenes junto con él.', true); return; }
        if (images.length) await processImageFiles(images);
        if (!uploading && pdfs.length) await processPdfFile(pdfs[0]);
    };
    bindDropzone(imageDropzone, pageInput, processVisualFiles, 'visual');

    if (window.Sortable && grid) {
        window.Sortable.create(grid, {
            animation: 140, handle: '[data-sort-handle]', draggable: '[data-page-card]',
            delay: 120, delayOnTouchOnly: true, touchStartThreshold: 4, fallbackOnBody: true, swapThreshold: .65,
            onEnd: async (event) => {
                if (event.oldIndex === event.newIndex) return;
                updateCardNumbers();
                savingOrder = true; updateCardNumbers(); setMessage('Guardando el orden…');
                try { syncServerState(await request(endpoint('reorder'), 'PUT', { ids: [...grid.querySelectorAll('[data-page-card]')].map((item) => Number(item.dataset.pageId)), policy })); setMessage(policy === 'immediate' ? 'Orden actualizado en el menú público.' : 'Orden guardado en el borrador.'); }
                catch (error) { setMessage(error.message, true); window.location.reload(); }
                finally { savingOrder = false; updateCardNumbers(); }
            },
        });
    }

    startButton?.addEventListener('click', async () => {
        if (uploading) return;
        try {
            if (currentMode() === 'products') {
                if (policy === 'draft') { setMessage('Los formularios de Productos y categorías conservan su guardado actual. Para trabajar en privado, prepara un borrador de imágenes o PDF.'); return; }
                if (!window.confirm(`¿Mostrar ahora Productos y categorías en el menú público?${editor.dataset.pendingChanges === '1' ? ' El borrador multimedia se conservará sin publicar.' : ''}`)) return;
                await request(editor.dataset.productsPublishUrl, 'POST');
                editor.dataset.publishedMode = 'products';
                if (publishedModeLabel) publishedModeLabel.textContent = modeLabel('products');
                setMessage('Se publicó la modalidad Productos y categorías.');
                window.location.reload();
                return;
            }
            const version = await request(editor.dataset.startUrl, 'POST', { mode: 'images' });
            activateVersion(version);
            if (policy === 'immediate' && version.ready && version.mode !== editor.dataset.publishedMode) {
                if (window.confirm(`Hay contenido válido de ${modeLabel(version.mode)}. ¿Quieres cambiar ahora la modalidad pública?`)) {
                    const published = await request(endpoint('publish'), 'POST');
                    syncServerState({ ...published, id: version.id, status: 'published', pending_changes: false });
                    setMessage(`Modalidad ${modeLabel(version.mode)} aplicada al menú público.`);
                } else {
                    setPolicy('draft');
                    setMessage('El contenido se conserva en borrador; el menú público no cambió.');
                }
            } else setMessage(policy === 'immediate' ? 'Modalidad preparada. Los cambios nuevos se harán públicos al completarse.' : 'Borrador listo; el público seguirá viendo la versión publicada.');
        } catch (error) {
            if (error.savedPage) offerThumbnailRetry(card, card.querySelector('img'), error.savedPage, error.message);
            setMessage(error.message, true);
        }
    });

    pageInput?.addEventListener('change', async () => {
        const files = [...pageInput.files];
        pageInput.value = '';
        await processVisualFiles(files);
    });

    grid?.addEventListener('click', async (event) => {
        const card = event.target.closest('[data-page-card]');
        if (!card) return;
        if (event.target.closest('[data-open-replace]')) {
            if (!uploading && !savingOrder) card.querySelector('[data-replace-page]')?.click();
            return;
        }
        const move = event.target.closest('[data-move-page]');
        if (move) {
            const children = [...grid.querySelectorAll('[data-page-card]')];
            const before = children.slice();
            const index = children.indexOf(card);
            const target = index + Number(move.dataset.movePage);
            if (target < 0 || target >= children.length) return;
            grid.insertBefore(card, target > index ? (children[target].nextSibling) : children[target]);
            savingOrder = true; updateCardNumbers(); setMessage('Guardando el orden…');
            try { syncServerState(await request(endpoint('reorder'), 'PUT', { ids: [...grid.querySelectorAll('[data-page-card]')].map((item) => Number(item.dataset.pageId)), policy })); setMessage(policy === 'immediate' ? 'Orden actualizado en el menú público.' : 'Orden guardado en el borrador.'); }
            catch (error) { before.forEach((item) => grid.append(item)); updateCardNumbers(); setMessage(error.message, true); }
            finally { savingOrder = false; updateCardNumbers(); }
            return;
        }
        if (event.target.closest('[data-delete-page]')) {
            if (!window.confirm(policy === 'immediate' ? '¿Quitar esta página del menú público?' : '¿Quitar esta página del borrador?')) return;
            try {
                const result = await request(endpoint('deletePage', card.dataset.pageId), 'DELETE', { policy });
                card.remove(); syncServerState(result); updateCardNumbers(); setMessage(policy === 'immediate' ? 'Página quitada del menú público.' : 'Página quitada del borrador.');
            } catch (error) { setMessage(error.message, true); }
        }
    });
    grid?.addEventListener('change', async (event) => {
        const input = event.target.closest('[data-replace-page]');
        const file = input?.files?.[0];
        if (!input || !file) return;
        input.value = '';
        if (file.size > Number(editor.dataset.maxImageBytes)) { setMessage(`Esta imagen excede el límite efectivo de ${(Number(editor.dataset.maxImageBytes) / 1024 / 1024).toFixed(1)} MB.`, true); return; }
        const card = input.closest('[data-page-card]');
        const progress = card.querySelector('[data-replace-progress]');
        progress.hidden = false; progress.value = 0;
        uploading = true; updateCardNumbers();
        try {
            const body = await xhrUpload(endpoint('replacePage', card.dataset.pageId), 'image', file, tokenFor(file, `replace:${card.dataset.pageId}`), (value) => { progress.value = value; }, 'PUT', policy);
            try { await verifyThumbnail(body.url); }
            catch (error) { error.savedPage = body; throw error; }
            const image = card.querySelector('img');
            image.src = cacheBust(body.url);
            wireThumbnailRecovery(card, image, body);
            syncServerState(body); setMessage(body.duplicate ? 'Esta sustitución ya estaba guardada.' : (policy === 'immediate' ? 'Página sustituida y publicada.' : 'Página sustituida en el borrador.'));
        } catch (error) { setMessage(error.message, true); }
        finally { progress.hidden = true; uploading = false; updateCardNumbers(); }
    });

    deletePdfButton?.addEventListener('click', async () => {
        if (!draftId || !pdfHasFile) return;
        const prompt = policy === 'immediate'
            ? '¿Eliminar el PDF publicado? El menú volverá a Productos y categorías.'
            : '¿Eliminar el PDF del borrador? El menú público seguirá sin cambios.';
        if (!window.confirm(prompt)) return;
        deletePdfButton.disabled = true;
        try {
            const result = await request(endpoint('pdfDelete'), 'DELETE', { policy });
            pdfHasFile = false;
            editor.dataset.pdfHasFile = '0';
            updatePdfSummary(null);
            deletePdfButton.hidden = true;
            syncServerState(result);
            if (result.published_mode === 'products') {
                if (modeSelect) modeSelect.value = 'products'; selectedMode = 'products';
                if (!modeSelect) { window.location.reload(); return; }
                setMessage('PDF eliminado. El menú público volvió a Productos y categorías.');
            } else setMessage('PDF eliminado del borrador. La modalidad pública no cambió.');
            if (pdfDropzone) zoneState(pdfDropzone, '', '');
        } catch (error) { setMessage(error.message, true); }
        finally { deletePdfButton.disabled = false; updateModePanels(); }
    });

    editor.querySelector('[data-publish-products]')?.addEventListener('click', async () => {
        if (!window.confirm(`¿Cambiar la publicación a Productos y categorías?${editor.dataset.pendingChanges === '1' ? ' El borrador de imágenes/PDF se conservará sin publicar.' : ''}`)) return;
        try { await request(editor.dataset.productsPublishUrl, 'POST'); window.location.reload(); }
        catch (error) { setMessage(error.message, true); }
    });
    publishButton?.addEventListener('click', async () => {
        if (uploading) { setMessage('Espera a que termine la cola de imágenes.', true); return; }
        if (!window.confirm('¿Publicar esta versión del menú? Reemplazará lo que ven actualmente los comensales.')) return;
        publishButton.disabled = true;
        try {
            const result = await request(endpoint('publish'), 'POST');
            syncServerState({ ...result, id: draftId, status: 'published', pending_changes: false });
            setMessage('Publicación completada. El menú público ya muestra este contenido.');
        } catch (error) { setMessage(error.message, true); updateCardNumbers(); }
    });

    if (editor.dataset.pendingChanges !== '1' && editor.dataset.policyForced !== '1' && editor.dataset.versionStatus === 'draft') {
        try { policy = localStorage.getItem(policyKey) || policy; } catch {}
    }
    setPolicy(policy);
    if (currentMode() !== 'products' && (!draftId || (policy === 'draft' && editor.dataset.versionStatus === 'published'))) {
        request(editor.dataset.startUrl, 'POST', { mode: 'images' }).then(activateVersion).catch((error) => setMessage(error.message, true));
    }
    grid?.querySelectorAll('[data-page-card]').forEach((card) => {
        const image = card.querySelector('img');
        if (image) wireThumbnailRecovery(card, image, { url: image.getAttribute('src') });
    });
    if (grid && window.Sortable) updateCardNumbers();
    const prepareMode = async (mode) => activateVersion(await request(editor.dataset.startUrl, 'POST', { mode }));
    return { processImageFiles, processPdfFile, processVisualFiles, prepareMode };
}


for (const editor of editors) initMenuEditor(editor);

for (const form of document.querySelectorAll('[data-initial-menu-form]')) {
    const input = form.querySelector('[data-initial-images]');
    const status = form.querySelector('[data-initial-status]');
    const submit = form.querySelector('[type="submit"]');
    const modeSelect = form.querySelector('[data-initial-mode]');
    const zone = form.querySelector('[data-initial-dropzone]');
    const fileList = form.querySelector('[data-initial-file-list]');
    const label = form.querySelector('[data-initial-file-label]');
    const displayMode = form.querySelector('[data-initial-display-mode]');
    const emptyChoice = form.querySelector('[data-create-empty]');
    const imageLimit = Number(form.dataset.maxImageBytes);
    const pdfLimit = Number(form.dataset.maxPdfBytes);
    let busy = false;
    let createdUrl = null;
    let files = [];
    let creationBody = null;
    input.disabled = false;

    const renderFiles = () => {
        fileList.replaceChildren();
        files.forEach((file, index) => {
            const row = document.createElement('li');
            const name = document.createElement('span');
            name.textContent = `${file.name} · ${(file.size / 1024 / 1024).toFixed(2)} MB`;
            const remove = document.createElement('button');
            remove.type = 'button'; remove.textContent = 'Quitar'; remove.className = 'secondary';
            remove.addEventListener('click', () => { files.splice(index, 1); renderFiles(); });
            row.append(name, remove); fileList.append(row);
        });
    };
    const setMode = () => {};
    const validFile = (file) => {
        const extension = file.name.split('.').pop()?.toLowerCase();
        const pdf = extension === 'pdf' && (!file.type || file.type === 'application/pdf');
        const image = ['jpg','jpeg','png','webp'].includes(extension) && (!file.type || ['image/jpeg','image/png','image/webp'].includes(file.type));
        const limit = pdf ? pdfLimit : imageLimit;
        if (!pdf && !image) return { ok: false, reason: 'Formato no permitido. Usa JPG, PNG, WebP o PDF.' };
        if (file.size <= 0 || file.size > limit) return { ok: false, reason: `El archivo excede el tamaño permitido (${(limit / 1024 / 1024).toFixed(1)} MB por ${pdf ? 'PDF' : 'imagen'}).` };
        return { ok: true };
    };
    const addFiles = async (incoming) => {
        const selected = [...incoming];
        const errors = selected.map(file => ({ file, ...validFile(file) })).filter(item => !item.ok);
        const valid = selected.filter(file => validFile(file).ok);
        if (files.filter(file => file.name.toLowerCase().endsWith('.pdf')).length + valid.filter(file => file.name.toLowerCase().endsWith('.pdf')).length > 1) { status.textContent = 'Selecciona un solo PDF por menú; puedes combinarlo con imágenes.'; return; }
        if (files.length + valid.length > 40) { status.textContent = 'Puedes seleccionar hasta 40 archivos por envío.'; return; }
        files = [...files, ...valid];
        const pdfFiles = files.filter(file => file.name.toLowerCase().endsWith('.pdf'));
        if (pdfFiles.length) {
            const file = pdfFiles[0];
            try {
                const start = new TextDecoder().decode(await file.slice(0, 1024).arrayBuffer());
                const tail = new TextDecoder().decode(await file.slice(Math.max(0, file.size - 2048)).arrayBuffer());
                if (!start.includes('%PDF-') || !tail.includes('%%EOF')) throw new Error('El archivo no parece ser un PDF completo.');
            } catch (error) { files = files.filter(item => item !== file); status.textContent = `${file.name}: ${error.message || 'No se pudo validar el PDF.'}`; renderFiles(); return; }
        }
        renderFiles();
        status.textContent = errors.length ? errors.map(item => `${item.file.name}: ${item.reason}`).join(' ') : `${files.length} archivo(s) válido(s).`;
    };
    modeSelect?.addEventListener('change', setMode);
    zone.addEventListener('click', () => input.click());
    zone.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); input.click(); }
    });
    input.addEventListener('change', () => { addFiles(input.files); input.value = ''; });
    for (const type of ['dragenter','dragover']) zone.addEventListener(type, event => { event.preventDefault(); zone.classList.add('is-dragging'); });
    for (const type of ['dragleave','drop']) zone.addEventListener(type, event => { event.preventDefault(); zone.classList.remove('is-dragging'); });
    zone.addEventListener('drop', event => addFiles(event.dataTransfer.files));
    setMode();
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        submit.disabled = true;
        const selectedFiles = [...files];
        // Validate again synchronously before any request can create a menu.
        const invalid = selectedFiles.find(file => !validFile(file).ok);
        if (invalid) { status.textContent = validFile(invalid).reason; busy = false; submit.disabled = false; return; }
        if (!selectedFiles.length && !emptyChoice.checked) {
            status.textContent = 'Selecciona archivos válidos o marca “Crear el menú vacío, sin archivos”.';
            busy = false; submit.disabled = false; return;
        }
            if (!creationBody) creationBody = new URLSearchParams(new FormData(form));
            creationBody.set('display_mode', 'visual');
        status.textContent = createdUrl ? 'El menú ya está creado. Abriendo el gestor…' : 'Creando menú…';
        try {
            if (!createdUrl) {
                const response = await fetch(form.action, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: creationBody,
                });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) {
                    // Validation is definite: allow correcting fields and selecting files again.
                    if (response.status === 422) creationBody = null;
                    throw new Error(messageFrom(response, body));
                }
                if (typeof body.url !== 'string' || !body.url) throw new Error('Respuesta de creación no válida. Reintenta.');
                const url = new URL(body.url, location.href);
                if (url.origin !== location.origin) throw new Error('Enlace de menú no válido.');
                createdUrl = url.href;
            }
            if (!selectedFiles.length) { location.assign(createdUrl); return; }
            status.textContent = 'Menú creado. Preparando la carga visual…';
            const response = await fetch(createdUrl, { credentials: 'same-origin' });
            if (!response.ok) throw new Error('No se pudo abrir el gestor. El menú sigue creado. Reintenta.');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const editor = html.querySelector('[data-menu-media-editor]');
            if (!editor) throw new Error('El menú está creado, pero no se pudo cargar el gestor. Reintenta o abre su detalle.');
            editor.dataset.policy = 'immediate';
            editor.dataset.policyForced = '1';
            const section = document.createElement('section');
            const notice = document.createElement('p');
            notice.textContent = 'Menú creado. Las imágenes se cargan en secuencia y el PDF se procesa en segundo plano. Si algún archivo falla, puedes reintentarlo desde el editor.';
            const link = document.createElement('a'); link.href = createdUrl; link.textContent = 'Abrir detalle del menú';
            section.append(notice, link, editor);
            form.replaceWith(section);
            // The existing editor owns XHR, upload tokens, retries and its single-transfer lock.
            const manager = initMenuEditor(editor);
            await manager.prepareMode('images');
            await manager.processVisualFiles(selectedFiles);
        } catch (error) {
            status.textContent = error.message;
            if (createdUrl && !status.querySelector('a')) {
                const link = document.createElement('a'); link.href = createdUrl; link.textContent = ' Abrir menú creado'; status.append(link);
            }
            submit.textContent = createdUrl ? 'Reintentar abrir gestor' : 'Reintentar creación';
        } finally {
            busy = false;
            submit.disabled = false;
        }
    });
}
