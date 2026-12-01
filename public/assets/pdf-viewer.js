import * as pdfjsLib from './vendor/pdfjs/pdf.mjs';

pdfjsLib.GlobalWorkerOptions.workerSrc = new URL('./vendor/pdfjs/pdf.worker.mjs', import.meta.url).href;
const assetsBase = new URL('./vendor/pdfjs/', import.meta.url).href;

export function initPdfViewers(root = document) {
    root.querySelectorAll('[data-menu-pdf]').forEach((viewer) => {
        if (viewer.dataset.viewerReady) return;
        viewer.dataset.viewerReady = '1';
        const status = viewer.querySelector('[data-pdf-status]');
        const pageList = viewer.querySelector('[data-pdf-pages]');
        const zoomOut = viewer.querySelector('[data-zoom-out]');
        const zoomIn = viewer.querySelector('[data-zoom-in]');
        const zoomReset = viewer.querySelector('[data-zoom-reset]');
        const pages = new Map();
        const visible = new Set();
        const queue = [];
        let documentProxy = null;
        let activeTask = null;
        let zoom = 1;
        let rendering = false;
        let destroyed = false;

        const setStatus = (message, error = false) => {
            if (!status) return;
            status.textContent = message;
            status.hidden = !message;
            status.style.color = error ? '#9b1c1c' : '';
        };
        const cancelPage = (index) => {
            const entry = pages.get(index);
            if (!entry) return;
            entry.generation++;
            if (entry.task) {
                try { entry.task.cancel(); } catch {}
                entry.task = null;
            }
            if (entry.canvas) {
                entry.canvas.width = 0;
                entry.canvas.height = 0;
                entry.canvas.remove();
                entry.canvas = null;
            }
            entry.rendered = false;
            entry.page?.cleanup();
            entry.page = null;
        };
        const schedule = (index) => {
            if (!visible.has(index) || !pages.has(index)) return;
            const entry = pages.get(index);
            if (entry.rendered || entry.queued) return;
            entry.queued = true;
            queue.push(index);
            void drain();
        };
        const render = async (index) => {
            const entry = pages.get(index);
            if (!entry || !visible.has(index) || destroyed || !documentProxy) return;
            const generation = ++entry.generation;
            const page = await documentProxy.getPage(index);
            if (generation !== entry.generation || !visible.has(index) || destroyed) {
                page.cleanup();
                return;
            }
            entry.page = page;
            const base = page.getViewport({ scale: 1 });
            const width = Math.max(1, viewer.clientWidth || 320);
            const scale = (width * zoom) / base.width;
            const viewport = page.getViewport({ scale });
            entry.element.style.aspectRatio = `${base.width} / ${base.height}`;
            entry.element.style.minHeight = '0';

            const canvas = document.createElement('canvas');
            const ratio = Math.min(window.devicePixelRatio || 1, 1.5);
            canvas.width = Math.ceil(viewport.width * ratio);
            canvas.height = Math.ceil(viewport.height * ratio);
            canvas.style.width = `${viewport.width}px`;
            canvas.style.height = `${viewport.height}px`;
            canvas.setAttribute('aria-label', `Página ${index} de ${documentProxy.numPages}`);
            entry.element.replaceChildren(canvas);
            entry.canvas = canvas;
            entry.rendered = false;
            const context = canvas.getContext('2d', { alpha: false });
            if (!context) throw new Error('El dispositivo no pudo crear una vista previa.');
            const task = page.render({ canvasContext: context, viewport, transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null });
            entry.task = task;
            activeTask = task;
            try {
                await task.promise;
                if (generation === entry.generation && visible.has(index) && !destroyed) entry.rendered = true;
            } finally {
                if (entry.task === task) entry.task = null;
                if (activeTask === task) activeTask = null;
            }
        };
        async function drain() {
            if (rendering || destroyed) return;
            rendering = true;
            while (queue.length && !destroyed) {
                const index = queue.shift();
                const entry = pages.get(index);
                if (!entry) continue;
                entry.queued = false;
                if (!visible.has(index) || entry.rendered) continue;
                try {
                    await render(index);
                } catch (error) {
                    if (error?.name !== 'RenderingCancelledException' && !destroyed) setStatus('No fue posible mostrar una página. Intenta recargar el menú.', true);
                }
            }
            rendering = false;
        }
        const observer = new IntersectionObserver((entries) => {
            for (const item of entries) {
                const index = Number(item.target.dataset.pdfPage);
                if (item.isIntersecting) {
                    visible.add(index);
                    schedule(index);
                } else {
                    visible.delete(index);
                    cancelPage(index);
                }
            }
        }, { root: null, rootMargin: '100% 0px', threshold: 0 });
        const rerenderVisible = () => {
            for (const index of visible) {
                cancelPage(index);
                schedule(index);
            }
            if (zoomReset) zoomReset.textContent = `${Math.round(zoom * 100)} %`;
        };
        zoomOut?.addEventListener('click', () => { zoom = Math.max(.75, +(zoom - .25).toFixed(2)); rerenderVisible(); });
        zoomIn?.addEventListener('click', () => { zoom = Math.min(2.5, +(zoom + .25).toFixed(2)); rerenderVisible(); });
        zoomReset?.addEventListener('click', () => { zoom = 1; rerenderVisible(); });
        const resizeObserver = new ResizeObserver(() => rerenderVisible());
        resizeObserver.observe(viewer);

        const task = pdfjsLib.getDocument({
            url: viewer.dataset.pdfUrl,
            cMapUrl: `${assetsBase}cmaps/`, cMapPacked: true,
            standardFontDataUrl: `${assetsBase}standard_fonts/`, wasmUrl: `${assetsBase}wasm/`,
            disableAutoFetch: true, disableStream: true, disableRange: false, rangeChunkSize: 65536,
            isEvalSupported: false, enableXfa: false, stopAtErrors: true, maxImageSize: 16000000,
        });
        task.promise.then((pdf) => {
            if (pdf.numPages < 1 || pdf.numPages > 20) throw new Error('El PDF debe tener entre 1 y 20 páginas.');
            documentProxy = pdf;
            for (let index = 1; index <= pdf.numPages; index++) {
                const element = document.createElement('div');
                element.className = 'menu-pdf-page';
                element.dataset.pdfPage = String(index);
                element.setAttribute('role', 'img');
                element.setAttribute('aria-label', `Página ${index} del menú`);
                const placeholder = document.createElement('span');
                placeholder.textContent = `Página ${index}`;
                placeholder.style.cssText = 'position:absolute;left:8px;top:8px;font:12px system-ui;color:#666';
                element.append(placeholder);
                pages.set(index, { element, page: null, canvas: null, task: null, generation: 0, rendered: false, queued: false });
                pageList.append(element);
                observer.observe(element);
            }
            setStatus('');
        }).catch((error) => {
            if (error?.name === 'PasswordException') setStatus('Este PDF está protegido con contraseña y no se puede mostrar.', true);
            else setStatus('No se pudo abrir el PDF. Revisa que el archivo sea válido e inténtalo de nuevo.', true);
        });
        viewer.addEventListener('menu-pdf-destroy', () => {
            destroyed = true;
            observer.disconnect();
            resizeObserver.disconnect();
            activeTask?.cancel();
            for (const index of pages.keys()) cancelPage(index);
            documentProxy?.destroy();
            task.destroy();
        }, { once: true });
    });
}
