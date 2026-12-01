const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/assets/loyalty-auto-access.js'), 'utf8');
function fixture() {
    const message = {}, button = {disabled: false}, events = {}, navigator = {onLine:true};
    let tick, cleared=false, posts=0, submit;
    const form = {querySelector:s=>s.includes('message')?message:button, addEventListener:(n,f)=>submit=f,
        requestSubmit:b=>{assert.equal(b,button);posts++;submit({defaultPrevented:false});}};
    const document={hidden:false,querySelector:()=>form};
    vm.runInNewContext(source,{document,navigator,window:{addEventListener:(n,f)=>events[n]=f},
        setInterval:f=>{tick=f;return 1},clearInterval:()=>cleared=true});
    return {message,button,document,navigator,events,submit:()=>submit({defaultPrevented:false}),tick:n=>{for(let i=0;i<n;i++)if(!cleared)tick()},posts:()=>posts};
}
let f=fixture();f.tick(9);assert.equal(f.posts(),0);f.tick(1);assert.equal(f.posts(),1);f.tick(50);assert.equal(f.posts(),1);
f=fixture();f.tick(3);f.submit();f.tick(20);assert.equal(f.posts(),0);
f=fixture();f.document.hidden=true;f.tick(20);assert.equal(f.posts(),0);f.document.hidden=false;f.navigator.onLine=false;f.tick(20);assert.equal(f.posts(),0);f.navigator.onLine=true;f.tick(10);assert.equal(f.posts(),1);
f=fixture();f.events.pagehide();f.tick(20);assert.equal(f.posts(),0);
f=fixture();f.button.disabled=true;f.tick(20);assert.equal(f.posts(),0);
console.log('Auto access: 10 seconds, one POST, manual cancellation, visibility, offline and exit passed.');
