import {pickFile} from '../file_manager/choose.js';
for(const root of document.querySelectorAll('[data-publication-cover]')) {
  const field=root.querySelector('#inputimg'),select=root.querySelector('[data-cover-theme]'),preview=root.querySelector('[data-cover-preview]');
  const choices=new Set([...select.options].map(o=>o.value));
  function update() {
    const value=field.value.trim();
    select.value=choices.has(value)?value:'';
    let url=root.dataset.fallback;
    if(value.startsWith('/files/'))url='/vid/media-preview.php?path='+encodeURIComponent(value);
    else if(choices.has(value)&&value)url=value;
    else if(/^https?:\/\//i.test(value)) {
      try {const u=new URL(value);if(!u.username&&!u.password)url=u.href;}catch(_){}
    }
    preview.src=url;
  }
  const change=value=>{field.value=value;field.dispatchEvent(new Event('input',{bubbles:true}));};
  select.onchange=()=>change(select.value);
  root.querySelector('[data-cover-auto]').onclick=()=>change('');
  root.querySelector('[data-cover-pick]').onclick=async()=>{const picked=await pickFile('image');if(picked)change(picked.path);};
  field.addEventListener('input',update);
  preview.onerror=()=>{if(preview.getAttribute('src')!==root.dataset.fallback)preview.src=root.dataset.fallback;};
  update();
}
