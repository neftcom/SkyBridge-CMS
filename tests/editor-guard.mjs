import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const handlers=()=>({events:new Map(),addEventListener(name,fn){this.events.set(name,fn);},emit(name,event){this.events.get(name)?.(event);}});
const window=handlers(),document=handlers(),form=handlers();
const field=(name,value,type='text')=>({name,value,type,tagName:'INPUT'});
const text=field('title','Original'),hidden=field('layout','[]','hidden'),check={...field('visible','1','checkbox'),checked:true};
form.elements=[text,hidden,check];let requests=0,modal=false,uploading=false;
form.hasAttribute=name=>name==='data-uploading'&&uploading;
form.requestSubmit=()=>requests++;
document.readyState='complete';
document.querySelector=selector=>selector==='form[data-sps-editor]'?form:selector==='dialog[open]'&&modal?{}:null;
vm.runInNewContext(fs.readFileSync(new URL('../templates/admin/assets/core/site-editor/editor-guard.js',import.meta.url),'utf8'),{window,document});
const event=(extra={})=>({target:form,defaultPrevented:false,preventDefault(){this.defaultPrevented=true;},...extra});
const leave=()=>{const e=event();window.emit('beforeunload',e);return e.defaultPrevented;};
assert.equal(leave(),false);
uploading=true;assert.equal(leave(),true);const busy=event();window.emit('submit',busy);assert.equal(busy.defaultPrevented,true);uploading=false;
hidden.value='[1]';assert.equal(leave(),true);hidden.value='[]';assert.equal(leave(),false);
check.checked=false;assert.equal(leave(),true);check.checked=true;
form.elements.push(field('tab_id[]','new','hidden'));assert.equal(leave(),true);form.elements.pop();
text.value='Edited';assert.equal(leave(),true);
window.emit('submit',event({defaultPrevented:true}));assert.equal(leave(),true);
const key=event({ctrlKey:true,key:'s'});document.emit('keydown',key);assert.equal(key.defaultPrevented,true);assert.equal(requests,1);
document.emit('keydown',event({ctrlKey:true,key:'s',repeat:true}));assert.equal(requests,1);
modal=true;form.emit('sps-editor-save',event());assert.equal(requests,1);modal=false;
form.emit('sps-editor-save',event());assert.equal(requests,2);
window.emit('submit',event());assert.equal(leave(),false);
const double=event();window.emit('submit',double);assert.equal(double.defaultPrevented,true);
window.emit('pageshow',event());assert.equal(leave(),true);
console.log('PASS: editor guard, dynamic/hidden controls, canceled and duplicate submits, shortcut, modal and history navigation.');

 // Canceled submission must not destructively remove the saved tab controls.
const tabForm=handlers();
const rows=handlers();rows.children=[{id:'retained'}];rows.replaceChildren=()=>{rows.children=[];};
const source={value:'Original'};
const mode={value:'simple',form:tabForm};
const merge=handlers(),add=handlers();
const tabs={querySelector:s=>({'[data-tab-rows]':rows,'[data-merge-tabs]':merge,'[data-add]':add}[s]??null)};
const plain={querySelector:()=>source};
const doc={
  getElementById:id=>({'page-view':mode,'page-tabs-editor':tabs,'plain-page-body':plain}[id]||null)
};
vm.runInNewContext(fs.readFileSync(new URL('../templates/admin/assets/core/site-editor/page-tabs.js',import.meta.url),'utf8'),{document:doc});
const names=['tab_title[]','tab_id[]','tab_html[]','tab_blocks[]','tab_appearance[]','tab_uid[]'];
function payload(){
  const data=new Map(names.map(name=>[name,'retained']));
  data.set('editor',source.value);
  tabForm.emit('formdata',{formData:data});
  return data;
}
assert.equal(payload().size,7);
source.value='Edited';
tabForm.emit('submit',event({target:tabForm,defaultPrevented:true}));
assert.equal(rows.children.length,1);
assert.deepEqual([...payload()],[...names.map(name=>[name,'retained']),['editor','Edited']]);
assert.equal(rows.children.length,1);
source.value='Original';
assert.equal(payload().size,7);
source.value='Edited';mode.value='tabs';
assert.equal(payload().size,7);
console.log('PASS: non-destructive tab projection in six canceled-submit and mode cases.');
