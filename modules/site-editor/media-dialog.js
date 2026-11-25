import {geometry,paint,encode} from './photo.js';
import {libraryPath,pickFile} from '../file_manager/choose.js?v=20261126-2';
import {pickPreset,hasPresets} from './preset-picker.js?v=2';
const formats={'image/jpeg':'jpg','image/png':'png','image/webp':'webp'};
const bytes=n=>n>=1048576?(n/1048576).toFixed(1)+' МБ':Math.ceil(n/1024)+' КБ';
export function editPhoto({current='',cover=false,send,presetScope=null}) {
  return new Promise(resolve => {
    const opener=document.activeElement;
    const dialog=document.createElement('dialog');
    dialog.setAttribute('aria-label','Подготовка фотографии');
    dialog.style.cssText='max-width:min(800px,92vw);max-height:90vh;overflow:auto;box-sizing:border-box';
    dialog.innerHTML=`
      <h2>Фотография</h2>
      <label>С устройства <input type="file" data-local accept="image/jpeg,image/png,image/webp,image/gif"></label>
      <button type="button" data-library>Из файлов сайта</button>
      <button type="button" data-preset hidden>Предустановленные иллюстрации</button>
      <fieldset hidden><legend>Обработка</legend>
      <label>Режим <select data-mode>
        <option value="original">Без обработки</option><option value="crop">Обрезать под размер</option>
        <option value="fit">Вписать с сохранением пропорций</option><option value="stretch">Растянуть до размера</option>
      </select></label>
      <div data-settings><label>Ширина, пикс. <input data-width type="number" min="1" step="1" style="width:6em"></label>
        <label>Высота, пикс. <input data-height type="number" min="1" step="1" style="width:6em"></label>
        <label>Формат <select data-format><option value="image/jpeg">JPEG</option><option value="image/webp">WebP</option><option value="image/png">PNG</option></select></label>
        <label data-quality-label>Качество <input type="range" min="1" max="100" value="85" data-quality><output data-percent>85%</output></label>
      </div>
      <div><label data-x-label>Кадр по горизонтали <input data-x type="range" min="0" max="100" value="50"></label>
        <label data-y-label>Кадр по вертикали <input data-y type="range" min="0" max="100" value="50"></label></div>
      <canvas aria-label="Предпросмотр фотографии" style="display:block;max-width:100%;height:auto;margin:.5em 0"></canvas>
      <output data-info></output></fieldset><p role="status"></p>
      <button type="button" data-apply disabled>Использовать фото</button> <button type="button" data-cancel>Отмена</button>`;
    const q=s=>dialog.querySelector(s), field=key=>q('[data-'+key+']');
    const mode=field('mode'), width=field('width'),height=field('height'),format=field('format');
    const x=field('x'),y=field('y'),quality=field('quality'),apply=field('apply'),status=q('[role=status]');
    let input=null,image=null,selection=null,objectURL='',request=0,busy=false,g=null;
    function refresh() {
      if (!image) return;
      g=null; apply.disabled=true; status.textContent='';
      field('settings').hidden=mode.value==='original';
      field('quality-label').hidden=format.value==='image/png';
      field('percent').textContent=quality.value+'%';
      try {
        g=geometry(image.naturalWidth,image.naturalHeight,mode.value,width.valueAsNumber,height.valueAsNumber,x.value/100,y.value/100);
        field('x-label').hidden=mode.value!=='crop' || g.sw>=image.naturalWidth;
        field('y-label').hidden=mode.value!=='crop' || g.sh>=image.naturalHeight;
        paint(q('canvas'),image,g,mode.value==='original'?'original':format.value,true);
        field('info').textContent='Исходник '+image.naturalWidth+' × '+image.naturalHeight+' · '+bytes(input.blob.size)+' → '+g.w+' × '+g.h+' пикс.';
        if(input.blob.type==='image/gif' && mode.value!=='original') status.textContent='При обработке GIF сохранится один кадр.';
        apply.disabled=false;
      } catch(error) { field('info').textContent=''; status.textContent=error.message; }
    }
    async function load(source) {
      const seq=++request;
      apply.disabled=true; image=null; input=null; q('fieldset').hidden=true; status.textContent='Открывается фото…';
      let url='';
      try {
        let blob=source.file;
        if(!blob) {
          if(!libraryPath(source.path)) throw Error('Выберите фото из папки файлов сайта.');
          const res=await fetch('/vid/media-preview.php?path='+encodeURIComponent(source.path),{redirect:'error'});
          if(!res.ok) throw Error('Не удалось открыть файл.');
          blob=await res.blob();
        }
        if(!['image/jpeg','image/png','image/webp','image/gif'].includes(blob.type)) throw Error('Поддерживаются JPEG, PNG, WebP и GIF.');
        url=URL.createObjectURL(blob);
        const img=new Image(); img.src=url; await img.decode();
        if(seq!==request || !dialog.open) return;
        URL.revokeObjectURL(objectURL); objectURL=url; url='';
        image=img; input={...source,blob};
        // Preserve bytes for images that already fit; only larger photos need a new copy.
        mode.value=cover&&(img.naturalWidth>1440||img.naturalHeight>810)?'fit':'original';
        width.value=cover?Math.min(1440,img.naturalWidth):img.naturalWidth; height.value=cover?Math.min(810,img.naturalHeight):img.naturalHeight;
        format.value=formats[blob.type]?blob.type:'image/png'; x.value=y.value=50;
        q('fieldset').hidden=false; refresh();
      } catch(error) { if(seq===request) status.textContent=error.message || 'Фото не удалось открыть.'; }
      finally { if(url) URL.revokeObjectURL(url); }
    }
    field('local').onchange=e=>{const file=e.target.files[0]; if(file) load({file,name:file.name}); e.target.value='';};
    field('library').onclick=async()=>{const found=await pickFile('image'); if(found && dialog.open) load(found);};
    field('preset').hidden=!presetScope||!hasPresets(presetScope);
    field('preset').onclick=async()=>{
      if(busy)return;
      const found=await pickPreset(presetScope,{current});
      if(found&&dialog.open){selection={...found,summary:'Предустановленная иллюстрация · '+found.name};dialog.close();}
    };
    q('fieldset').oninput=refresh;
    apply.onclick=async()=>{
      if(busy || !image || !g) return;
      busy=true; apply.disabled=true; q('fieldset').disabled=true; field('preset').disabled=field('library').disabled=field('local').disabled=field('cancel').disabled=true;
      status.textContent='Подготовка фотографии…';
      let canvas=null;
      try {
        if(mode.value==='original' && input.path) selection={path:input.path,name:input.name,bytes:input.blob.size};
        else {
          let file=input.file;
          if(mode.value!=='original') {
            canvas=document.createElement('canvas'); paint(canvas,image,g,format.value);
            const blob=await encode(canvas,format.value,Number(quality.value));
            const name=input.name.replace(/\.[^.]*$/,'')+'-'+g.w+'x'+g.h+'.'+formats[format.value];
            file=new File([blob],name,{type:blob.type});
          }
          // A local original is uploaded separately before a transformed copy.
          // Existing library originals are never changed or downloaded/re-uploaded.
          let originalPath=input.path;
          if(mode.value!=='original' && input.file && !originalPath) {
            status.textContent='Сохранение исходной фотографии…';
            const original=await send(input.file,'image');
            originalPath=original.path;
          }
          status.textContent='Сохранение выбранного изображения…';
          selection=await send(file,'image');
          selection.originalPath=originalPath||selection.path;
          selection.bytes=file.size;
        }
        selection.summary=g.w+' × '+g.h+' пикс. · '+bytes(selection.bytes)+(selection.originalPath&&selection.originalPath!==selection.path?' · исходник сохранен':'');
        dialog.close();
      } catch(error) { status.textContent=error.message; }
      finally {
        if(canvas) canvas.width=canvas.height=1;
        busy=false; apply.disabled=false; q('fieldset').disabled=false; field('preset').disabled=field('library').disabled=field('local').disabled=field('cancel').disabled=false;
      }
    };
    field('cancel').onclick=()=>dialog.close();
    dialog.addEventListener('cancel',e=>{if(busy)e.preventDefault();});
    dialog.addEventListener('close',()=>{request++; if(objectURL)URL.revokeObjectURL(objectURL); dialog.remove(); if(opener?.isConnected) opener.focus(); resolve(selection);},{once:true});
    document.body.append(dialog); dialog.showModal();
    if(libraryPath(current)) {
      let name=current.split('/').pop();
      try { name=decodeURIComponent(name); } catch { /* Legacy filename with a literal percent sign. */ }
      load({path:current,name});
    }
  });
}
