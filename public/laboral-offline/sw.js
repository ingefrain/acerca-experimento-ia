const CACHE='acerca-labor-offline-shell-7';
const FILES=['index.html','review.html','style.css','app.js','review.js','store.js','shared-controls.css','logo-acerca.png','format.js','preferences.html','preferences.js','manifest.webmanifest','navigation-guard.js'].map(f=>new URL(f,self.registration.scope).href);
self.addEventListener('install',e=>e.waitUntil(caches.open(CACHE).then(c=>c.addAll(FILES))));
self.addEventListener('activate',e=>e.waitUntil(self.clients.claim()));
self.addEventListener('fetch',e=>{const url=new URL(e.request.url);url.hash='';if(e.request.method!=='GET'||!FILES.includes(url.href))return;e.respondWith(caches.open(CACHE).then(async c=>(await c.match(url.href))||fetch(e.request)));});

// Explicit update only; never delete IndexedDB or other applications' caches.
self.addEventListener('message',e=>{if(e.data?.type==='activate-shell')self.skipWaiting()});
// Real Push subscription and notification display remain unavailable until transport approval.
