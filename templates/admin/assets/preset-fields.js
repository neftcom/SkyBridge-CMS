import {pickPreset,hasPresets} from '/modules/site-editor/preset-picker.js?v=1';
function button(label,action) {const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',action);return b;}
function changed(field) {
  field.dispatchEvent(new Event('input',{bubbles:true}));
  field.dispatchEvent(new Event('change',{bubbles:true}));
  field.form?.dispatchEvent(new Event('sps-draft-change'));
}
function bind(root) {
  if(typeof HTMLDialogElement==='undefined'||typeof HTMLDialogElement.prototype.showModal!=='function')return;
  for(const select of root.querySelectorAll('select[data-cover-theme]:not([data-preset-bound])')) {
    const items=[...select.options].filter(o=>o.value).map(o=>({path:o.value,label:o.textContent.trim()}));
    if(!items.length)continue;
    select.dataset.presetBound='1';
    const label=select.closest('label')||select;
    const open=button('Выбрать иллюстрацию',async()=>{
      const selected=await pickPreset(null,{items,current:select.value});
      if(selected){select.value=selected.path;changed(select);}
    });
    label.after(open);label.hidden=true;
  }
  for(const field of root.querySelectorAll('input[data-preset-scope]:not([data-preset-bound])')) {
    const scope=field.dataset.presetScope;
    if(!hasPresets(scope))continue;
    field.dataset.presetBound='1';
    const actions=document.createElement('span');actions.className='sps-preset-field-actions';
    actions.append(button('Предустановленные',async()=>{
      const selected=await pickPreset(scope,{current:field.value});
      if(selected){field.value=selected.path;changed(field);}
    }));
    if(scope==='banner')actions.append(button('Автоматически',()=>{field.value='';changed(field);}));
    field.after(actions);
  }
}
bind(document);
document.addEventListener('sps-init-editors',e=>{if(e.detail?.querySelectorAll)bind(e.detail);});
