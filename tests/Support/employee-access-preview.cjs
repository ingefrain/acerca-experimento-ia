// Read-only preview of HTML exported by EmployeeAccessViewsTest. No Laravel bootstrap or database.
const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const ui = path.join(root, 'docs/asistencia/evidencias/ui');
const assets = path.join(root, 'public/assets');
const pages = ['perfil', 'organizaciones', 'seguridad', 'historico', 'aceptacion', 'gestion', 'revocado'];
const mime = {'.html':'text/html; charset=utf-8','.css':'text/css','.js':'text/javascript','.png':'image/png','.ico':'image/x-icon','.svg':'image/svg+xml','.woff2':'font/woff2'};
const server = http.createServer((req,res) => {
  if (req.method !== 'GET' && req.method !== 'HEAD') {res.writeHead(405);res.end();return;}
  const pathname = new URL(req.url, 'http://127.0.0.1').pathname;
  let file;
  if (pathname.startsWith('/assets/')) {
    file = path.resolve(assets, '.' + pathname.slice('/assets'.length));
    if (!file.startsWith(assets + path.sep)) {res.writeHead(404);res.end();return;}
  } else {
    const page = pathname === '/' ? 'perfil' : pathname.replace(/^\//, '').replace(/\.html$/, '');
    if (!pages.includes(page)) {res.writeHead(404);res.end();return;}
    file = path.join(ui, page + '.html');
  }
  if (!fs.existsSync(file) || !fs.statSync(file).isFile()) {res.writeHead(404);res.end();return;}
  res.writeHead(200, {'Content-Type': mime[path.extname(file)] || 'application/octet-stream', 'Cache-Control':'no-store'});
  if (req.method === 'HEAD') res.end(); else fs.createReadStream(file).pipe(res);
});
server.listen(8784, '127.0.0.1', () => process.stdout.write('Local: http://127.0.0.1:8784\nRead-only fictitious UI preview; no database.\n'));
