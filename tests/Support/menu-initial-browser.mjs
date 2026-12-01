// Offline browser contract test: real menu JavaScript, controlled HTTP backend.
// Run with Node 24 and EDGE_BINARY pointing to an installed Chromium/Edge binary.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile, mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { spawn } from 'node:child_process';
const sleep = ms => new Promise(r => setTimeout(r, ms));
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64');
let creations = 0, active = 0, maxActive = 0, requests = 0;
const pages = new Map(), uploads = [];
const editor = `<div data-menu-media-editor data-menu-id="1" data-draft-id="1" data-mode="images" data-policy="immediate" data-version-status="draft" data-max-image-bytes="999999" data-page-url-template="/pages/VERSION"><div data-media-message></div><div data-page-grid></div><div data-upload-queue></div><input type="file" multiple data-page-files></div>`;
const server = createServer(async (req, res) => {
    try {
        if (req.url === '/script.js') { res.setHeader('Content-Type', 'text/javascript'); return res.end(await readFile(new URL('../../public/assets/admin/menu-media.js', import.meta.url))); }
        if (req.url.startsWith('/thumb')) { res.setHeader('Content-Type', 'image/png'); return res.end(png); }
        if (req.method === 'POST') {
            const chunks = []; for await (const chunk of req) chunks.push(chunk);
            const body = Buffer.concat(chunks).toString();
            res.setHeader('Content-Type', 'application/json');
            if (req.url === '/create') {
                assert.match(req.headers['content-type'], /application\/x-www-form-urlencoded/);
                assert.ok(!body.includes('filename') && !body.includes('initial_images'));
                creations++; return res.end(JSON.stringify({ url: '/menu', menu_id: 1 }));
            }
            active++; maxActive = Math.max(active, maxActive); requests++;
            assert.equal((body.match(/filename=/g) || []).length, 1);
            const token = body.match(/name="upload_token"\r\n\r\n([^\r]+)/)[1];
            uploads.push(token);
            if (!pages.has(token)) pages.set(token, { id: pages.size + 1, version_id: 1, url: '/thumb.png', mode: 'images', status: 'published', published: true, pending_changes: false });
            await sleep(30); active--;
            // Provider-like ambiguous failure: saved server-side, response failed.
            if (requests === 2) { res.statusCode = 500; return res.end('{"message":"Simulated response failure"}'); }
            return res.end(JSON.stringify(pages.get(token)));
        }
        res.setHeader('Content-Type', 'text/html');
        res.end(req.url === '/menu' ? editor : `<form action="/create" data-initial-menu-form><input name="name" value="Test"><input type="file" multiple disabled data-initial-images><p data-initial-status></p><button type="submit">Create</button></form><script type="module" src="/script.js"></script>`);
    } catch (e) { res.statusCode = 500; res.end(JSON.stringify({ message: e.message })); }
});
await new Promise(r => server.listen(0, '127.0.0.1', r));
const profile = await mkdtemp(tmpdir() + '/acerca-menu-browser-');
const browser = spawn(process.env.EDGE_BINARY || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', ['--headless=new', '--no-first-run', '--disable-background-networking', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
let ws;
try {
    let port;
    for (let i = 0; i < 100; i++) { try { port = (await readFile(profile + '/DevToolsActivePort', 'utf8')).split('\n')[0]; break; } catch { await sleep(100); } }
    assert.ok(port, 'Browser did not start');
    const tabs = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
    ws = new WebSocket(tabs.find(t => t.type === 'page').webSocketDebuggerUrl);
    await new Promise((r, j) => { ws.onopen = r; ws.onerror = j; });
    let id = 0; const pending = new Map();
    ws.onmessage = e => { const m = JSON.parse(e.data); if (m.id) { pending.get(m.id)?.(m); pending.delete(m.id); } };
    const call = (method, params = {}) => new Promise(r => { pending.set(++id, r); ws.send(JSON.stringify({ id, method, params })); });
    const evaluate = async expression => { const m = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); assert.ok(!m.result?.exceptionDetails, JSON.stringify(m)); return m.result.result.value; };
    const until = async expression => { for (let i = 0; i < 200; i++) { if (await evaluate(expression)) return; await sleep(50); } throw Error('Timeout: ' + expression + '\n' + await evaluate('document.body.innerText')); };
    await call('Page.navigate', { url: `http://127.0.0.1:${server.address().port}/` });
    await until('!!document.querySelector("[data-initial-images]") && !document.querySelector("[data-initial-images]").disabled');
    await evaluate(`{ const d=new DataTransfer(); for(let i=0;i<20;i++) d.items.add(new File(['image'], 'page-'+i+'.png', {type:'image/png',lastModified:i})); document.querySelector('[data-initial-images]').files=d.files; const f=document.querySelector('form'); f.requestSubmit(); f.requestSubmit(); }`);
    await until(`document.querySelectorAll('[data-page-card]').length===19 && [...document.querySelectorAll('button')].some(b=>b.textContent==='Reintentar carga')`);
    assert.equal(creations, 1); assert.equal(requests, 20); assert.equal(pages.size, 20);
    await evaluate(`[...document.querySelectorAll('button')].find(b=>b.textContent==='Reintentar carga').click()`);
    await until(`document.querySelectorAll('[data-page-card]').length===20 && document.querySelector('[data-upload-queue]').children.length===0`);
    assert.equal(requests, 21); assert.equal(uploads[1], uploads[20]); assert.equal(pages.size, 20);
    await evaluate(`{const d=new DataTransfer();d.items.add(new File(['image'],'editor.png',{type:'image/png'}));const input=document.querySelector('[data-page-files]');input.files=d.files;input.dispatchEvent(new Event('change'));}`);
    await until(`document.querySelectorAll('[data-page-card]').length===21 && document.querySelector('[data-upload-queue]').children.length===0`);
    assert.equal(maxActive, 1); assert.equal(creations, 1);
    console.log(JSON.stringify({ passed: true, creations, initialImages: 20, requests, uniquePages: pages.size, maxActive, retrySameToken: true, completedQueueEmpty: true, existingEditor: true }));
    await call('Browser.close');
} finally { ws?.close(); browser.kill(); server.close(); }
