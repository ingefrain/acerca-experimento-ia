import { cp, mkdir, copyFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const pdfSource = path.join(root, 'node_modules/pdfjs-dist');
const pdfTarget = path.join(root, 'public/assets/vendor/pdfjs');
const sortSource = path.join(root, 'node_modules/sortablejs');
const sortTarget = path.join(root, 'public/assets/vendor/sortablejs');

await mkdir(pdfTarget, { recursive: true });
await mkdir(sortTarget, { recursive: true });
await copyFile(path.join(pdfSource, 'legacy/build/pdf.min.mjs'), path.join(pdfTarget, 'pdf.mjs'));
await copyFile(path.join(pdfSource, 'legacy/build/pdf.worker.min.mjs'), path.join(pdfTarget, 'pdf.worker.mjs'));
await copyFile(path.join(pdfSource, 'LICENSE'), path.join(pdfTarget, 'LICENSE'));
for (const directory of ['cmaps', 'standard_fonts', 'wasm', 'image_decoders']) {
    await cp(path.join(pdfSource, directory), path.join(pdfTarget, directory), { recursive: true, force: true });
}
await copyFile(path.join(sortSource, 'Sortable.min.js'), path.join(sortTarget, 'Sortable.min.js'));
await copyFile(path.join(sortSource, 'LICENSE'), path.join(sortTarget, 'LICENSE'));
