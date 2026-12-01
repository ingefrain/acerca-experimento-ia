const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname,'../../public/assets/loyalty-binding.js'),'utf8');
function fixture(online=true) {
 const buttons=['12','34','56'].map(text=>({textContent:text,name:'selection',value:text,disabled:false,attributes:{},classes:[],setAttribute(k,v){this.attributes[k]=v},classList:{add(k){this.owner.classes.push(k)}}}));
 buttons.forEach(b=>b.classList.owner=b);
 const form={attributes:{},children:[],addEventListener(name,fn){this.submit=fn},setAttribute(k,v){this.attributes[k]=v},append(el){this.children.push(el)},querySelectorAll(){return buttons}};
 const network={hidden:true}, events={}, navigations=[];
 const document={addEventListener:(k,fn)=>events[k]=fn,querySelectorAll:()=>[form],createElement:()=>({}),querySelector:s=>s==='[data-network-message]'?network:null};
 vm.runInNewContext(source,{document,navigator:{onLine:online},window:{addEventListener:(k,fn)=>events[k]=fn},location:{href:'/admin/loyalty/bindings',replace:url=>navigations.push(url)},setInterval(){}});
 return {buttons,form,network,events,navigations};
}
let f=fixture();let prevented=false;
f.form.submit({submitter:f.buttons[1],preventDefault(){prevented=true}});
assert.equal(prevented,false);assert.equal(f.form.attributes['aria-busy'],'true');
assert.deepEqual(f.buttons.map(b=>b.textContent),['12','34','56']);
assert.deepEqual(f.buttons.map(b=>b.disabled),[true,true,true]);
assert.deepEqual(f.buttons.map(b=>b.classes.includes('is-loading')),[false,true,false]);
assert.equal(f.buttons[1].attributes['aria-busy'],'true');assert.equal(f.buttons[1].attributes['aria-label'],'34');
assert.equal(f.form.children[0].name,'selection');assert.equal(f.form.children[0].value,'34');
f.form.submit({submitter:f.buttons[2],preventDefault(){prevented=true}});assert.equal(prevented,true);assert.equal(f.form.children.length,1);
f.events.pageshow({persisted:true});assert.deepEqual(f.navigations,['/admin/loyalty/bindings']);assert.ok(f.buttons.every(b=>b.disabled));
f=fixture(false);prevented=false;f.form.submit({submitter:f.buttons[0],preventDefault(){prevented=true}});assert.equal(prevented,true);assert.equal(f.form.children.length,0);assert.equal(f.network.hidden,false);
f=fixture();f.form.submit({submitter:null,preventDefault(){}});assert.equal(f.form.children.length,0);
console.log('OK: selected spinner, preserved labels/selection, disabled choices, duplicate suppression, safe GET recovery, offline and missing submitter.');

f=fixture(); f.events['loyalty:inbox-updated'](); f.form.submit({submitter:f.buttons[0],preventDefault(){}}); assert.equal(f.form.children.length,1);

f=fixture(); f.form.dataset={cookieReady:'false'}; prevented=false; f.form.submit({submitter:f.buttons[0],preventDefault(){prevented=true}}); assert.equal(prevented,true); assert.equal(f.form.children.length,0); assert.equal(f.form.attributes['aria-busy'],undefined);
f.form.dataset.cookieReady='true'; prevented=false; f.form.submit({submitter:f.buttons[0],preventDefault(){prevented=true}}); assert.equal(prevented,false); assert.equal(f.form.attributes['aria-busy'],'true');
console.log('OK: cookie verification blocks submission before loading state and permits it after success.');
