import assert from 'node:assert/strict';
import fs from 'node:fs';
import {gunzipSync} from 'node:zlib';
import vm from 'node:vm';
import {File} from 'node:buffer';
import {createHash,webcrypto} from 'node:crypto';
const src=fs.readFileSync(new URL('../templates/admin/assets/core/site-editor/media-client.js',import.meta.url),'utf8');
const {editorMediaScope,withMediaLock,uploadQueue}=await import('data:text/javascript;base64,'+
 Buffer.from(src.replace("import {libraryPath} from '../file_manager/choose.js';","const libraryPath=()=>true;")).toString('base64'));
function form(kind){
  const flags=new Set(['data-sps-editor']);
  const id={readOnly:false,value:'news-id'},fields={csrf:{value:'token'},[kind]:id};
  return {id,flags,elements:{namedItem:key=>fields[key]||null},hasAttribute:key=>flags.has(key),
    setAttribute:key=>flags.add(key),removeAttribute:key=>flags.delete(key),dispatchEvent(){}};
}
const fields={new_cfg_id_page:'page',id_news:'',id_jobs:'',id_development:'',id_event:''};
for(const [field,kind] of Object.entries(fields))assert.equal(editorMediaScope(form(field)),kind);
assert.equal(editorMediaScope(form('unknown')),'');
const news=form('new_cfg_id_page');
await withMediaLock(news,async()=>{
  assert.equal(news.hasAttribute('data-uploading'),true);assert.equal(news.id.readOnly,false);
  await assert.rejects(()=>withMediaLock(news,async()=>{}));
});
assert.equal(news.hasAttribute('data-uploading'),false);assert.equal(news.id.readOnly,false);
await assert.rejects(()=>withMediaLock(news,async()=>{throw Error('failure');}));
assert.equal(news.hasAttribute('data-uploading'),false);
const files=[{name:'a'},{name:'b'},{name:'c'}],stored=[],progress=[];
const queue=await uploadQueue(files,async file=>{if(file.name==='b')throw Error('retry');return {path:file.name};},
  result=>stored.push(result.path),event=>progress.push(event.index));
assert.deepEqual(stored,['a','c']);assert.deepEqual(progress,[1,2,3]);assert.equal(queue.done,2);
assert.deepEqual(queue.failed,[{file:files[1],message:'retry'}]);
console.log('PASS: page editor scope and rejection of obsolete scopes, busy lock and failure cleanup, ordered upload and retry subset.');

const resumeCode=fs.readFileSync(new URL('../templates/admin/assets/core/file_manager/resume.js',import.meta.url),'utf8');
function catalog(name){
  const text=new URL('../system/core/file_manager/locales/'+name,import.meta.url),packed=new URL(text.href+'.gz');
  assert.notEqual(fs.existsSync(text),fs.existsSync(packed));
  return (fs.existsSync(text)?fs.readFileSync(text):gunzipSync(fs.readFileSync(packed))).toString('utf8');
}
const fmIds=JSON.parse(catalog('ids.json'));
const fmRows=catalog('ru.txt').split('\n');
const fmLocale=JSON.stringify(Object.fromEntries(Object.entries(fmIds).filter(([,v])=>v>0).map(([k,v])=>[k,fmRows[v-1]])));
class Element {}
const file=new File(['abcdefghijkl'],'test.txt');
const hash=b=>createHash('sha256').update(b).digest();
const expected=hash(Buffer.concat(['abcd','efgh','ijkl'].map(hash))).toString('hex');
let resumeChecks=0;
function resumeCheck(value){assert.ok(value);resumeChecks++;}
function resumeFixture(replies,block=4){
  let callback,reloads=0,removed=0;
  const input={files:[file],disabled:false},submit={disabled:false},status={textContent:''},requests=[];
  const editor=Object.assign(new Element(),{dataset:{block:String(block),limit:'100',resumeFolder:'test'},elements:{csrf:{value:'token'}},closest:()=>editor,
    querySelector:s=>s==='[type=file]'?input:s==='output'?status:submit,append(){}});
  const document={documentElement:{dataset:{fmLocale}},addEventListener:(n,f)=>{callback=f;},createElement:()=>({remove:()=>removed++,setAttribute(){}})};
  vm.runInNewContext(resumeCode,{Element,document,crypto:webcrypto,fetch:async(url,opts)=>{
    resumeCheck(input.disabled&&submit.disabled&&editor.dataset.busy==='1');
    requests.push(opts.body);const reply=replies.shift();
    if(!reply)throw Error('unexpected request');
    return {status:200,ok:true,json:async()=>reply};
  },FormData,AbortController,DOMException,Uint8Array,location:{reload:()=>reloads++}});
  async function run(canceled=false){
    const event={target:editor,defaultPrevented:canceled,preventDefault(){this.defaultPrevented=true;}};
    await callback(event);return event;
  }
  return {run,requests,input,submit,status,editor,read:()=>({reloads,removed})};
}
const success=resumeFixture([{offset:4,done:false},{offset:8,done:false},{offset:12,done:true}]);
await success.run();
resumeCheck(success.requests.length===3);
resumeCheck(success.requests.every(r=>r.get('signature')===expected));
resumeCheck(success.requests[1].get('offset')==='4');
resumeCheck(await success.requests[1].get('chunk').text()==='efgh');
resumeCheck(success.read().reloads===1&&success.read().removed===1);
resumeCheck(!success.input.disabled&&!success.submit.disabled&&!success.editor.dataset.busy);
const backward=resumeFixture([{offset:8,done:false},{offset:4,done:false}]);
await backward.run();
resumeCheck(backward.requests.length===2&&backward.read().reloads===0);
resumeCheck(backward.status.textContent.includes('Сервер не подтвердил'));
resumeCheck(!backward.input.disabled&&!backward.submit.disabled);
const canceled=resumeFixture([]);
await canceled.run(true);
resumeCheck(canceled.requests.length===0&&canceled.read().removed===0);
const invalid=resumeFixture([],-1);
const event=await invalid.run();
resumeCheck(!event.defaultPrevented&&invalid.requests.length===0);
console.log(resumeChecks+' resumable upload client checks PASS');
