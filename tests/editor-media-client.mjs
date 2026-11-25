import assert from 'node:assert/strict';
import fs from 'node:fs';
const src=fs.readFileSync(new URL('../modules/site-editor/media-client.js',import.meta.url),'utf8');
const {editorMediaScope,withMediaLock,uploadQueue}=await import('data:text/javascript;base64,'+
 Buffer.from(src.replace("import {libraryPath} from '../file_manager/choose.js';","const libraryPath=()=>true;")).toString('base64'));
function form(kind){
  const flags=new Set(['data-sps-editor']);
  const id={readOnly:false,value:'news-id'},fields={csrf:{value:'token'},[kind]:id};
  return {id,flags,elements:{namedItem:key=>fields[key]||null},hasAttribute:key=>flags.has(key),
    setAttribute:key=>flags.add(key),removeAttribute:key=>flags.delete(key),dispatchEvent(){}};
}
const fields={new_cfg_id_page:'page',id_news:'newstape',id_jobs:'jobs',id_development:'scientific',id_event:'events'};
for(const [field,kind] of Object.entries(fields))assert.equal(editorMediaScope(form(field)),kind);
assert.equal(editorMediaScope(form('unknown')),'');
const news=form('id_news');
await withMediaLock(news,async()=>{
  assert.equal(news.hasAttribute('data-uploading'),true);assert.equal(news.id.readOnly,true);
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
console.log('PASS: five editor scopes, busy lock and failure cleanup, ordered upload and retry subset.');
