// Exercise the real frame bridge with API doubles. Real vendor bundles need
// the separate browser gate; this fixture does not certify their behavior.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const code=readFileSync(new URL('../templates/admin/assets/wysiwyg/alternate-frame.js',import.meta.url),'utf8');
let n=0;
function ck(value,label){assert.ok(value,label);n++;}
async function fixture(engine,missing=false){
  const messages=[],events={},handlers={},node={value:''},scripts=[];
  const parent={postMessage:(message,target)=>messages.push([message,target])};
  const window={parent,addEventListener:(name,fn)=>handlers[name]=fn};
  window.SUNEDITOR={plugins:{paragraphStyle:{},list:{},table:{},link:{}},create(element,options){
    ck(options.buttonList.flat().includes('paragraphStyle')&&!options.buttonList.flat().includes('formatBlock'),'current SunEditor toolbar');
    ck(['fileUpload','fileBrowser','image','video','audio'].every(x=>options.excludedPlugins.includes(x)),'SunEditor upload exclusions');
    return {$:{html:{get:()=>element.value}}};
  }};
  window.Jodit={make(element,options){ck(options.disablePlugins.includes('filebrowser')&&options.uploader.insertImageAsBase64URI===false,'Jodit upload exclusions');return {get value(){return element.value;}};}};
  const document={getElementById:()=>node,createElement:tag=>({tag}),head:{append(el){if(el.tag==='script'){scripts.push(el.src);queueMicrotask(()=>missing?el.onerror():el.onload());}}},addEventListener:(name,fn)=>events[name]=fn};
  const origin='https://fixture.invalid';
  vm.runInNewContext(code,{URL,window,parent,document,location:{href:origin+'/alternate.html?engine='+engine}});
  const send=async(data,source=parent,from=origin)=>{handlers.message({data,source,origin:from});await new Promise(r=>setImmediate(r));};
  ck(messages[0][0].type==='cms-editor-loaded'&&messages[0][1]===origin,'load handshake');
  await send({type:'cms-editor-init',html:'wrong'},parent,'https://foreign.invalid');
  await send({type:'cms-editor-init',html:'wrong'},{},origin);
  await send({type:'cms-editor-read'});
  ck(scripts.length===0&&messages.length===1,'reject spoofed origins/senders and premature read');
  await send({type:'cms-editor-init',html:'<p>Original</p>'});
  ck(scripts.length===1&&scripts[0]===(engine==='jodit'?'/vendor/jodit/es2021/jodit.min.js':'/vendor/suneditor/dist/suneditor.min.js'),'local declared vendor path');
  if(missing){ck(messages.at(-1)[0].type==='cms-editor-error','unavailable engine reports error');return;}
  ck(messages.at(-1)[0].type==='cms-editor-ready'&&node.value==='<p>Original</p>','initialized copy');
  await send({type:'cms-editor-init',html:'Second'});ck(scripts.length===1&&node.value==='<p>Original</p>','second initialization ignored');
  for(const name of ['paste','drop']){let blocked=false,stopped=false;events[name]({[name==='paste'?'clipboardData':'dataTransfer']:{files:[{}]},preventDefault(){blocked=true;},stopImmediatePropagation(){stopped=true;}});ck(blocked&&stopped,'binary '+name+' blocked');}
  node.value='<p>Changed</p>';await send({type:'cms-editor-read'});
  ck(messages.at(-1)[0].type==='cms-editor-result'&&messages.at(-1)[0].html===node.value,'source returned only on read');
}
await fixture('suneditor');await fixture('jodit');await fixture('suneditor',true);
console.log(`PASS: ${n} alternate-editor bridge and vendor API fixture checks.`);
