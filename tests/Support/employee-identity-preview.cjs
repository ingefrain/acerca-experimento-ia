// Read-only previews of actual Laravel test responses, with fictitious data; no app or DB.
const http=require('node:http'), fs=require('node:fs'), path=require('node:path');
const root=path.resolve(__dirname,'../..'), ui=path.join(root,'docs/asistencia/evidencias/da01b-ui'), assets=path.join(root,'public/assets');
const pages=['login','invitacion','invitacion-correo','recuperar','vencida','perfil','cuenta','codigos','verificar','gestion','qr','restablecer','revision','evidencia'];
const mime={'.html':'text/html; charset=utf-8','.css':'text/css','.js':'text/javascript','.png':'image/png','.ico':'image/x-icon','.svg':'image/svg+xml','.woff2':'font/woff2'};
http.createServer((req,res)=>{
  if(!['GET','HEAD'].includes(req.method)){res.writeHead(405);res.end();return;}
  const url=new URL(req.url,'http://127.0.0.1'), name=url.pathname.slice(1).replace(/\.html$/,'');
  if(name.startsWith('movil/') && pages.includes(name.slice(6))){
    res.writeHead(200,{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'});
    res.end(`<html lang="es"><head><title>Vista móvil · DA-01B</title></head><body style="margin:0;background:#e2e8f0;display:grid;place-items:start center"><iframe title="Vista móvil ficticia 390 × 844" src="/${name.slice(6)}" style="border:0;width:390px;height:844px;background:white"></iframe></body></html>`);return;
  }
  let file;
  if(url.pathname.startsWith('/assets/')){
    file=path.resolve(assets,'.'+url.pathname.slice(7));
    if(!file.startsWith(assets+path.sep)){res.writeHead(404);res.end();return;}
  }else if(name==='fixture-logo.png')file=path.join(ui,name);
  else if(pages.includes(name))file=path.join(ui,name+'.html');
  else {res.writeHead(404);res.end();return;}
  if(!fs.existsSync(file)||!fs.statSync(file).isFile()){res.writeHead(404);res.end();return;}
  res.writeHead(200,{'Content-Type':mime[path.extname(file)]||'application/octet-stream','Cache-Control':'no-store'});
  if(req.method==='HEAD')res.end();else fs.createReadStream(file).pipe(res);
}).listen(8785,'127.0.0.1',()=>process.stdout.write('DA-01B preview http://127.0.0.1:8785/login (GET/HEAD only, no database)\n'));
