const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/admin/microsite-editor.js', 'utf8');

// Small event/DOM adapter: execute the actual editor, without browser or dependencies.
class Element {
    constructor(props = {}) { Object.assign(this, {dataset:{}, style:{}, handlers:{}, attrs:{}, files:[], hidden:false, value:'', checked:false}, props); }
    addEventListener(name, fn) { (this.handlers[name] ||= []).push(fn); }
    dispatchEvent(event) { (this.handlers[event.type] || []).forEach(fn => fn(event)); }
    fire(type, data = {}) { this.dispatchEvent({type, preventDefault(){}, ...data}); }
    setAttribute(name, value) { this.attrs[name] = value; }
    removeAttribute(name) { delete this.attrs[name]; }
    setCustomValidity(value) { this.validationMessage = value; }
    querySelector(selector) { return this.children?.[selector] || null; }
}
function setup({currentImage = false, slugValue = '', newMicrosite = true, agendaUrl = '', newLink = true, urlValue = ''} = {}) {
    const hex = new Element({name:'primary_color'}), picker = new Element(), colorError = new Element(), sample = new Element();
    const color = new Element({dataset:{fallback:'#7A3CFF'}, children:{'[data-color-hex]':hex,'[data-color-picker]':picker,'.editor-error':colorError}});
    const input = new Element(), preview = new Element(), clear = new Element(), status = new Element(), error = new Element();
    const current = currentImage ? new Element() : null, remove = currentImage ? new Element() : null;
    const dropzone = new Element({classList:{add(){},remove(){}}});
    const field = new Element({children:{'[data-image-input]':input,'[data-dropzone]':dropzone,'[data-selected-image]':preview,'[data-current-image]':current,'input[type="checkbox"]':remove,'[data-clear-file]':clear,'[data-file-status]':status,'[data-upload-error]':error}});
    const icons = ['url','menu'].map(type => new Element({dataset:{iconType:type}}));
    const label = new Element(), type = new Element({value:'url', selectedOptions:[{textContent:'Sitio web / enlace'}]});
    const url = new Element({value:urlValue});
    type.closest = () => ({dataset:{agendaUrl},hasAttribute:()=>newLink,querySelector:s=>s==='[data-link-label]'?label:url,querySelectorAll:()=>icons});
    const title = new Element(), slug = new Element({value:slugValue});
    const slugForm = new Element({children:{'[data-slug-source]':title,'[data-slug-target]':slug}});
    const revoked = [];
    vm.runInNewContext(source, {document:{querySelectorAll:s => ({'[data-suggest-slug]':newMicrosite?[slugForm]:[],'[data-color-field]':[color],'[data-image-field]':[field],'[data-link-type]':[type]})[s],querySelector:() => sample},window:{addEventListener(){}},URL:{createObjectURL:() => 'blob:preview',revokeObjectURL:url=>revoked.push(url)},Event:class {constructor(type){this.type=type;}}});
    return {title,slug,url,hex,picker,colorError,sample,input,preview,clear,status,error,current,remove,dropzone,type,label,icons,revoked};
}
test('colors synchronize both ways, reject invalid hex and restore default when empty', () => {
    const x=setup(); x.hex.value='#123456'; x.hex.fire('input'); assert.equal(x.picker.value,'#123456');
    x.picker.value='#abcdef'; x.picker.fire('input'); assert.equal(x.hex.value,'#ABCDEF');
    x.hex.value='rojo'; x.hex.fire('input'); assert.equal(x.colorError.hidden,false); assert.ok(x.hex.validationMessage);
    x.hex.value=''; x.hex.fire('input'); assert.equal(x.picker.value,'#7A3CFF'); assert.equal(x.colorError.hidden,true);
});
test('file selection previews and clearing releases URL without deleting stored image', () => {
    const x=setup({currentImage:true}); x.input.files=[{name:'logo.png',type:'image/png',size:100}]; x.input.fire('change');
    assert.equal(x.preview.src,'blob:preview'); assert.equal(x.clear.hidden,false); assert.equal(x.remove.checked,false);
    x.input.files=[]; x.clear.fire('click'); assert.equal(x.preview.hidden,true); assert.deepEqual(x.revoked,['blob:preview']); assert.equal(x.remove.checked,false);
});
test('drop accepts one image and rejects multiple, wrong type and oversized files', () => {
    const x=setup(); const drop=files=>x.dropzone.fire('drop',{dataTransfer:{files}});
    drop([{name:'cover.webp',type:'image/webp',size:2048}]); assert.equal(x.preview.hidden,false);
    drop([{},{}]); assert.match(x.error.textContent,/una sola/);
    drop([{type:'image/svg+xml',size:10}]); assert.match(x.error.textContent,/JPG/);
    drop([{type:'image/jpeg',size:10485761}]); assert.equal(x.error.hidden,false); assert.equal(x.preview.hidden,true);
});
test('removing current image clears pending selection and is reversible before saving', () => {
    const x=setup({currentImage:true}); x.remove.checked=true; x.remove.fire('change'); assert.equal(x.current.style.opacity,'0.35');
    x.remove.checked=false; x.remove.fire('change'); assert.equal(x.current.style.opacity,'1');
});
test('type controls icon and suggests label only when empty', () => {
    const x=setup(); x.type.value='menu'; x.type.selectedOptions=[{textContent:'MenÃº'}]; x.type.fire('change');
    assert.equal(x.icons[0].hidden,true); assert.equal(x.icons[1].hidden,false); assert.equal(x.label.value,'MenÃº');
    x.label.value='Carta de temporada'; x.type.value='url'; x.type.fire('change'); assert.equal(x.label.value,'Carta de temporada');
});


test('new slug normalizes accents and punctuation until the user chooses a destination', () => {
    const x=setup(); x.title.value='¡Café, Arte & Diseño!'; x.title.fire('input'); assert.equal(x.slug.value,'cafe-arte-diseno');
    x.title.value='Nuevo nombre'; x.title.fire('input'); assert.equal(x.slug.value,'nuevo-nombre');
    x.slug.value='mi-enlace'; x.slug.fire('input'); x.title.value='Otro'; x.title.fire('input'); assert.equal(x.slug.value,'mi-enlace');
    x.slug.value=''; x.slug.fire('input'); x.title.fire('input'); assert.equal(x.slug.value,'');
});
test('stored and recovered manually entered slugs are never suggested again', () => {
    for(const opts of [{newMicrosite:false,slugValue:'publicado'},{slugValue:'manual'}]) {
        const x=setup(opts); x.title.value='Título cambiado'; x.title.fire('input'); assert.equal(x.slug.value,opts.slugValue);
    }
});
test('Agenda prefills only covered new links and preserves edited and historical destinations', () => {
    const choose=x=>{x.type.value='appointment'; x.type.selectedOptions=[{textContent:'Agenda'}]; x.type.fire('change');};
    const x=setup({agendaUrl:'https://example.test/book/negocio'}); choose(x); assert.equal(x.url.value,'https://example.test/book/negocio');
    x.url.value='https://example.test/personal'; x.url.fire('input'); choose(x); assert.equal(x.url.value,'https://example.test/personal');
    for(const opts of [{agendaUrl:''},{agendaUrl:'https://example.test/book/negocio',newLink:false},{agendaUrl:'https://example.test/book/negocio',urlValue:'https://example.test/existing'}]) {
        const y=setup(opts); choose(y); assert.equal(y.url.value,opts.urlValue || '');
    }
});
