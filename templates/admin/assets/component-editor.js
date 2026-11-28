// Ordered field bindings only; the PHP contract is authoritative.
const defaults={field:'@title',role:'heading',label_field:'',variant:'primary',color:'',size:'normal',icon:'none',action:'open'};
const roles={
  text:['heading','text'],textarea:['heading','text'],number:['text'],date:['text'],
  boolean:['text'],choice:['text'],choices:['text'],html:['rich'],image:['image'],
  url:['button'],email:['button'],file:['button'],reference:['button'],references:['button']
};
export function componentRoles(kind){return Object.hasOwn(roles,kind)?roles[kind]:[];}
function start(form){
  const list=form.querySelector('[data-component-elements]'),template=form.querySelector('[data-component-template]');
  const data=form.querySelector('[data-component-json]'),save=form.querySelector('[data-component-save]');
  const initial=JSON.parse(data.value);
  const control=(row,k)=>row.querySelector('[data-element-key="'+k+'"]');
  function selectValue(select,value){
    if(select.tagName==='SELECT'&&![...select.options].some(o=>o.value===value)){
      const opt=document.createElement('option');opt.value=value;opt.textContent=value;opt.dataset.missing='1';select.append(opt);
    }
    select.value=value;
  }
  function refresh(row,change){
    const field=control(row,'field'),role=control(row,'role'),label=control(row,'label_field'),action=control(row,'action');
    const kind=field.selectedOptions[0]?.dataset.kind??'';
    const allowed=componentRoles(kind);
    for(const o of role.options)o.disabled=!allowed.includes(o.value);
    if(change&&!allowed.includes(role.value)&&allowed.length)role.value=allowed[0];
    const valid=allowed.includes(role.value);
    const captionAllowed=['button','image'].includes(role.value)&&kind!=='references';
    if(change&&(!captionAllowed||label.selectedOptions[0]?.dataset.missing))label.value='';
    for(const opt of action.options)opt.disabled=opt.value==='download'&&kind!=='file';
    if(change&&(role.value!=='button'||action.selectedOptions[0]?.disabled))action.value='open';
    for(const el of row.querySelectorAll('[data-for-role]')){
      el.hidden=!el.dataset.forRole.split(' ').includes(role.value)||(el.contains(label)&&!captionAllowed);
    }
    const invalid=!valid||!!label.selectedOptions[0]?.dataset.missing||
      (!captionAllowed&&label.value!=='')||(role.value!=='button'&&action.value!=='open')||!!action.selectedOptions[0]?.disabled;
    row.querySelector('[data-component-field-error]').hidden=!invalid;
    row.dataset.invalid=invalid?'1':'0';
    update();
  }
  function add(value){
    const row=template.content.firstElementChild.cloneNode(true);
    for(const [key,val] of Object.entries({...defaults,...value}))selectValue(control(row,key),String(val));
    row.addEventListener('change',()=>refresh(row,true));
    row.querySelector('[data-component-remove]').addEventListener('click',()=>{row.remove();update();});
    for(const b of row.querySelectorAll('[data-component-move]'))b.addEventListener('click',()=>{
      if(b.dataset.componentMove==='up'&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);
      if(b.dataset.componentMove==='down'&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);
      update();
    });
    list.append(row);refresh(row,false);
  }
  function update(){
    const rows=[...list.children],layout={};
    for(const select of form.querySelectorAll('[data-layout-key]'))layout[select.dataset.layoutKey]=select.value;
    layout.elements=rows.map(row=>Object.fromEntries(Object.keys(defaults).map(k=>[k,control(row,k).value])));
    data.value=JSON.stringify(layout);
    rows.forEach((row,i)=>{
      row.querySelector('[data-component-move="up"]').disabled=i===0;
      row.querySelector('[data-component-move="down"]').disabled=i===rows.length-1;
    });
    save.disabled=rows.some(row=>row.dataset.invalid==='1');
  }
  for(const item of initial.elements)add(item);
  form.querySelector('[data-component-add]').addEventListener('click',()=>add(defaults));
  form.addEventListener('input',update);
  form.addEventListener('submit',e=>{update();if(save.disabled)e.preventDefault();});
  update();
}
if(typeof document!=='undefined')for(const form of document.querySelectorAll('[data-component-editor]'))start(form);
