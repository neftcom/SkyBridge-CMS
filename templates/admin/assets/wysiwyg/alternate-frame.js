(() => {
  if(window.parent===window)return;
  const origin=new URL(location.href).origin;
  const id=new URL(location.href).searchParams.get('engine');
  const notify=(type,html)=>parent.postMessage({type,html},origin);
  let reader=null,started=false;
  const node=document.getElementById('editor');
  // Do not upload, drop local files or paste binary data into the alternate editor.
  for(const name of ['paste','drop'])document.addEventListener(name,e=>{
    const data=e.clipboardData||e.dataTransfer;
    if(data?.files?.length){e.preventDefault();e.stopImmediatePropagation();}
  },true);
  function script(src){return new Promise((ok,fail)=>{const s=document.createElement('script');s.src=src;s.onload=ok;s.onerror=fail;document.head.append(s);});}
  async function init(html){
    if(started||!['jodit','suneditor'].includes(id)||typeof html!=='string')return;started=true;
    try{
      const path=id==='jodit'?'/vendor/jodit/es2021/jodit.min.':'/vendor/suneditor/dist/suneditor.min.';
      const css=document.createElement('link');css.rel='stylesheet';css.href=path+'css';document.head.append(css);
      const skin=document.createElement('link');skin.rel='stylesheet';skin.href='/templates/admin/assets/wysiwyg/vendor-skin.css?v=1';document.head.append(skin);
      await script(path+'js');node.value=html;
      if(id==='jodit'){
        const editor=window.Jodit.make(node,{height:350,buttons:['bold','italic','underline','strikethrough','ul','ol','paragraph','table','link','undo','redo','source'],disablePlugins:['file','filebrowser','image','image-processor','video','media','paste-storage','speech-recognize','ai-assistant'],uploader:{insertImageAsBase64URI:false}});
        reader=()=>editor.value;
      }else{
        const editor=window.SUNEDITOR.create(node,{value:html,height:'350px',plugins:window.SUNEDITOR.plugins,excludedPlugins:['image','video','audio','file','imageGallery','videoGallery','audioGallery','fileGallery','fileUpload','fileBrowser','drawing'],buttonList:[['undo','redo'],['bold','italic','underline','strike'],['paragraphStyle','list','table','link'],['codeView']]});
        reader=()=>editor.$.html.get();
      }
      notify('cms-editor-ready');
    }catch(error){notify('cms-editor-error');}
  }
  window.addEventListener('message',event=>{
    if(event.source!==parent||event.origin!==origin||!event.data)return;
    const data=event.data;
    if(data.type==='cms-editor-init')void init(data.html);
    if(data.type==='cms-editor-read'&&reader){try{notify('cms-editor-result',reader());}catch(error){notify('cms-editor-error');}}
  });
  notify('cms-editor-loaded');
})();
