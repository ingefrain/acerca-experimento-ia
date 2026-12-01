const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/admin/loyalty.js', 'utf8');
function run({newVisit = false, reward = false, completed = false, reduced = false, undo = false} = {}) {
    const state = {stamp: false, open: false, pieces: 0, removed: false, focused: false, timers: [], listeners: {}};
    const button = {focus: () => {state.focused = true;}};
    state.undoNotice = {hidden:false, contains:() => false, addEventListener() {}};
    const stamp = {classList: {add: () => {state.stamp = true;}}};
    const dialog = {dataset: {completed: String(completed)}, addEventListener: (event, fn) => { (state.listeners[event] ||= []).push(fn); }, showModal: () => {state.open = true;}, append: node => {state.pieces = node.children.length;}};
    const card = {querySelector: selector => selector === '[data-new-visit]' ? (newVisit ? stamp : null) : button};
    const document = {
        getElementById: id => id === 'loyalty-celebration' && (reward || completed) ? dialog : null,
        querySelector: selector => selector === '[data-loyalty-card]' ? card : selector === '[data-loyalty-undo]' && undo ? state.undoNotice : null,
        querySelectorAll: () => [],
        createElement: () => ({children: [], style: {setProperty() {}}, setAttribute() {}, append(node) {this.children.push(node);}, remove() {state.removed = true;}})
    };
    vm.runInNewContext(source, {document, window: {matchMedia: () => ({matches: reduced, addEventListener() {}}), setTimeout: (fn, ms) => state.timers.push({fn, ms})}});
    return state;
}
const ordinary = run({newVisit:true});
assert.equal(ordinary.stamp, true); assert.equal(ordinary.open, false); assert.equal(ordinary.pieces, 0);
const idle = run(); assert.equal(idle.stamp, false); assert.equal(idle.open, false);
const reward = run({newVisit:true,reward:true}); assert.equal(reward.open, true); assert.equal(reward.pieces, 0);
const completion = run({newVisit:true,completed:true}); assert.equal(completion.open, true); assert.equal(completion.pieces, 28);
assert.equal(completion.timers[0].ms, 2000); completion.timers[0].fn(); assert.equal(completion.removed, true);
completion.listeners.close.forEach(fn => fn()); assert.equal(completion.focused, true);
const reduced = run({newVisit:true,completed:true,reward:true,reduced:true});
assert.equal(reduced.open, true); assert.equal(reduced.stamp, false); assert.equal(reduced.pieces, 0); assert.equal(reduced.timers.length, 0);
const undoNormal = run({newVisit:true,undo:true});
assert.equal(undoNormal.timers[0].ms, 20000); assert.equal(undoNormal.undoNotice.hidden, false);
undoNormal.timers[0].fn(); assert.equal(undoNormal.undoNotice.hidden, true);
const undoReward = run({newVisit:true,reward:true,undo:true});
assert.equal(undoReward.timers.length, 0);
undoReward.listeners.close.forEach(fn => fn()); assert.equal(undoReward.timers[0].ms, 20000);
console.log('Loyalty presentation: 7 scenarios passed (normal visit, idle/retry, reward, completion/cleanup/focus, reduced motion, undo timeout, undo after celebration).');

// The sharing modal has no authority to write visits or rewards.
const sharingSource = source.slice(source.indexOf('// Sharing only;'));
async function sharing({clipboard = true, native = false, cancelled = false, clipboardFails = false} = {}) {
    const events = {}, state = {copied:null, shared:null, selected:false, focused:false, status:'', open:false, hidden:true};
    const input = {value:'https://example.test/fidelizacion/' + 'a'.repeat(64), focus(){state.focused=true;}, select(){state.selected=true;}};
    const status = {set textContent(value){state.status=value;}};
    const copy = {addEventListener(event,callback){events.copy=callback;}};
    const share = {set hidden(value){state.hidden=value;}, addEventListener(event,callback){events.share=callback;}};
    const close = {focus(){state.focused=true;}};
    const opener = {addEventListener(event,callback){events.open=callback;}, focus(){state.focused=true;}};
    const dialog = {hasAttribute(){return false;},showModal(){state.open=true;},addEventListener(event,callback){events.close=callback;},querySelector(selector){return selector==='[data-dialog-cancel]'?close:selector==='.loyalty-share-status'?status:selector==='[data-loyalty-copy]'?copy:share;}};
    const navigator = {};
    if(clipboard) navigator.clipboard = {async writeText(value){if(clipboardFails) throw new Error('denied'); state.copied=value;}};
    if(native) navigator.share = async data=>{if(cancelled) throw Object.assign(new Error('cancel'),{name:'AbortError'});state.shared=data;};
    vm.runInNewContext(sharingSource,{navigator,document:{getElementById:id=>id==='loyalty-share'?dialog:input,querySelectorAll:()=>[opener],querySelector:selector=>selector==='[data-loyalty-share-open]'?opener:null}});
    events.open({preventDefault(){}}); assert.equal(state.open,true); assert.equal(state.focused,true);
    await events.copy(); if(native) await events.share();
    return state;
}
(async()=>{
    const copy=await sharing(); assert.match(copy.copied,/https:\/\/example.test\/fidelizacion\/[a]{64}$/); assert.equal(copy.status,'Enlace copiado.'); assert.equal(copy.hidden,true);
    const fallback=await sharing({clipboard:false}); assert.equal(fallback.selected,true); assert.match(fallback.status,/Usa Copiar/);
    const denied=await sharing({clipboardFails:true}); assert.equal(denied.selected,true);
    const native=await sharing({native:true}); assert.equal(native.hidden,false); assert.equal(native.shared.url,native.copied); assert.equal(native.status,'Enlace compartido.');
    const cancelled=await sharing({native:true,cancelled:true}); assert.equal(cancelled.shared,null); assert.equal(cancelled.status,'Enlace copiado.');
    console.log('Loyalty sharing: 5 scenarios passed (copy, unavailable clipboard, denied clipboard, native share, cancelled share).');
})().catch(error=>{console.error(error);process.exitCode=1;});
