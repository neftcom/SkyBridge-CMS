// Exercise the real frame bridge with API doubles. Real vendor bundles need
// the separate browser gate; this fixture does not certify their behavior.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const code=readFileSync(new URL('../templates/admin/assets/wysiwyg/alternate-frame.js',import.meta.url),'utf8');
let n=0;
function ck(value,label){assert.ok(value,label);n++;}
async function fixture(engine,language='en',missing=false){
  const messages=[],events={},handlers={},node={value:''},scripts=[];
  const parent={postMessage:(message,target)=>messages.push([message,target])};
  const window={parent,addEventListener:(name,fn)=>handlers[name]=fn};
  window.SUNEDITOR={plugins:{paragraphStyle:{},list:{},table:{},link:{}},create(element,options){
    ck(options.buttonList.flat().includes('paragraphStyle')&&!options.buttonList.flat().includes('formatBlock'),'current SunEditor toolbar');
     ck(options.lang.code===language,'native SunEditor language object');
    ck(['fileUpload','fileBrowser','image','video','audio'].every(x=>options.excludedPlugins.includes(x)),'SunEditor upload exclusions');
    return {$:{html:{get:()=>element.value}}};
  }};
  window.Jodit={make(element,options){ck(options.disablePlugins.includes('filebrowser')&&options.uploader.insertImageAsBase64URI===false,'Jodit upload exclusions');ck(options.language===language&&typeof options.i18n[language]['Type something']==='string','native Jodit language object');return {get value(){return element.value;}};}};
  let context;
  const document={documentElement:{lang:'en'},getElementById:()=>node,createElement:tag=>({tag}),head:{append(el){
    if(el.tag!=='script')return;
    scripts.push(el.src);
    queueMicrotask(()=>{
      const path=new URL(el.src,origin).pathname;
      const localePrefix='/templates/admin/assets/wysiwyg/vendor-i18n/'+engine+'/';
      if(path.startsWith(localePrefix)){
        ck(['en','ru','be','de','fr','it'].some(lang=>path===localePrefix+lang+'.js'),'fixed local locale asset');
        vm.runInContext(readFileSync(new URL('..'+path,import.meta.url),'utf8'),context);
        el.onload();
      }else if(missing)el.onerror();
      else el.onload();
    });
  }},addEventListener:(name,fn)=>events[name]=fn};
  const origin='https://fixture.invalid';
  context=vm.createContext({URL,window,parent,document,location:{href:origin+'/alternate.html?engine='+engine}});
  vm.runInContext(code,context);
  const send=async(data,source=parent,from=origin)=>{handlers.message({data,source,origin:from});await new Promise(r=>setImmediate(r));};
  ck(messages[0][0].type==='cms-editor-loaded'&&messages[0][1]===origin,'load handshake');
  await send({type:'cms-editor-init',html:'wrong'},parent,'https://foreign.invalid');
  await send({type:'cms-editor-init',html:'wrong'},{},origin);
  await send({type:'cms-editor-read'});
  ck(scripts.length===0&&messages.length===1,'reject spoofed origins/senders and premature read');
  await send({type:'cms-editor-init',html:'<p>Original</p>',language});
  const localeBase='/templates/admin/assets/wysiwyg/vendor-i18n/'+engine+'/';
  const expected=[localeBase+'en.js',...(language==='en'?[]:[localeBase+language+'.js']),
    engine==='jodit'?'/vendor/jodit/es2021/jodit.min.js':'/vendor/suneditor/dist/suneditor.min.js'];
  ck(JSON.stringify(scripts.map(src=>new URL(src,origin).pathname))===JSON.stringify(expected),'fixed local locale and vendor paths');
  ck(document.documentElement.lang===language,'frame language');
  if(missing){ck(messages.at(-1)[0].type==='cms-editor-error','unavailable engine reports error');return;}
  ck(messages.at(-1)[0].type==='cms-editor-ready'&&node.value==='<p>Original</p>','initialized copy');
  await send({type:'cms-editor-init',html:'Second'});ck(scripts.length===expected.length&&node.value==='<p>Original</p>','second initialization ignored');
  for(const name of ['paste','drop']){let blocked=false,stopped=false;events[name]({[name==='paste'?'clipboardData':'dataTransfer']:{files:[{}]},preventDefault(){blocked=true;},stopImmediatePropagation(){stopped=true;}});ck(blocked&&stopped,'binary '+name+' blocked');}
  node.value='<p>Changed</p>';await send({type:'cms-editor-read'});
  ck(messages.at(-1)[0].type==='cms-editor-result'&&messages.at(-1)[0].html===node.value,'source returned only on read');
}
for(const language of ['en','ru','be','de','fr','it']){await fixture('suneditor',language);await fixture('jodit',language);}
await fixture('suneditor','de',true);
console.log(`PASS: ${n} alternate-editor bridge and vendor API fixture checks.`);
