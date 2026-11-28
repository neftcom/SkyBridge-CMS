// A flat preorder tree. All structural edits move complete subtrees.
const defaults={field:'@title',role:'heading',label_field:'',variant:'primary',color:'',size:'normal',icon:'none',action:'open'};
const groupDefaults={role:'group',direction:'column',align:'start',gap:'normal'};
const roles={
  text:['heading','text'],textarea:['heading','text'],number:['text'],date:['text'],
  boolean:['text'],choice:['text'],choices:['text'],html:['rich'],image:['image'],
  url:['button'],email:['button'],file:['button'],reference:['button'],references:['button']
};
export function componentRoles(kind){return Object.hasOwn(roles,kind)?roles[kind]:[];}
export function componentTreeValid(nodes){
  if(!Array.isArray(nodes))return false;
  let groups=0;
  for(const node of nodes){
    if(!node||!Number.isSafeInteger(node.depth)||node.depth<0||node.depth>groups)return false;
    groups=node.depth+(node.role==='group'?1:0);
  }
  return true;
}
function endOf(nodes,i){
  let j=i+1;while(j<nodes.length&&nodes[j].depth>nodes[i].depth)++j;return j;
}
function previousSibling(nodes,i){
  let j=i-1;while(j>=0&&nodes[j].depth>nodes[i].depth)--j;
  return j>=0&&nodes[j].depth===nodes[i].depth?j:-1;
}
function parentOf(nodes,i){
  let j=i-1;while(j>=0&&nodes[j].depth>=nodes[i].depth)--j;return j;
}
export function componentEdit(nodes,i,op){
  if(!componentTreeValid(nodes)||!Number.isInteger(i)||i<0||i>=nodes.length)return nodes;
  const d=nodes[i].depth,end=endOf(nodes,i),prev=previousSibling(nodes,i),parent=parentOf(nodes,i);
  const piece=nodes.slice(i,end);
  if(op==='remove')return [...nodes.slice(0,i),...nodes.slice(end)];
  if(op==='up'&&prev>=0)return [...nodes.slice(0,prev),...piece,...nodes.slice(prev,i),...nodes.slice(end)];
  if(op==='down'&&nodes[end]?.depth===d){
    const nextEnd=endOf(nodes,end);
    return [...nodes.slice(0,i),...nodes.slice(end,nextEnd),...piece,...nodes.slice(nextEnd)];
  }
  if(op==='indent'&&prev>=0&&nodes[prev].role==='group')
    return [...nodes.slice(0,i),...piece.map(n=>({...n,depth:n.depth+1})),...nodes.slice(end)];
  if(op==='outdent'&&parent>=0){
    const parentEnd=endOf(nodes,parent);
    return [...nodes.slice(0,i),...nodes.slice(end,parentEnd),...piece.map(n=>({...n,depth:n.depth-1})),...nodes.slice(parentEnd)];
  }
  return nodes;
}
function start(form){
  const list=form.querySelector('[data-component-elements]'),template=form.querySelector('[data-component-template]');
  const groupTemplate=form.querySelector('[data-component-group-template]');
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
    if(row.dataset.group==='1'){row.dataset.invalid='0';return;}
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
  }
  function nodes(){
    return [...list.children].map(row=>{
      const depth=Number(row.dataset.depth);
      if(row.dataset.group==='1')return {role:'group',depth,...Object.fromEntries(['direction','align','gap'].map(k=>[k,control(row,k).value]))};
      return {depth,...Object.fromEntries(Object.keys(defaults).map(k=>[k,control(row,k).value]))};
    });
  }
  function add(value){
    const group=value.role==='group';
    const row=(group?groupTemplate:template).content.firstElementChild.cloneNode(true);
    row.dataset.group=group?'1':'0';row.dataset.depth=String(value.depth);
    row.style.marginInlineStart=Math.min(value.depth,6)*0.7+'rem'; // indentation display only
    row.querySelector('[data-component-depth]').textContent=String(value.depth+1);
    const values=group?{direction:value.direction??groupDefaults.direction,align:value.align??groupDefaults.align,gap:value.gap??groupDefaults.gap}:Object.fromEntries(Object.keys(defaults).map(k=>[k,value[k]??defaults[k]]));
    for(const [key,val] of Object.entries(values))selectValue(control(row,key),String(val));
    row.addEventListener('change',()=>{refresh(row,true);update();});
    for(const button of row.querySelectorAll('[data-component-edit]'))button.addEventListener('click',()=>{
      const current=nodes(),i=[...list.children].indexOf(row);
      const next=componentEdit(current,i,button.dataset.componentEdit);
      if(next!==current)render(next);
    });
    list.append(row);refresh(row,false);
  }
  function render(items){
    list.replaceChildren();for(const item of items)add(item);update();
  }
  function update(){
    const rows=[...list.children],layout={};
    for(const select of form.querySelectorAll('[data-layout-key]'))layout[select.dataset.layoutKey]=select.value;
    const items=nodes();layout.elements=items;
    data.value=JSON.stringify(layout);
    rows.forEach((row,i)=>{
      const d=items[i].depth,end=endOf(items,i),prev=previousSibling(items,i);
      for(const b of row.querySelectorAll('[data-component-edit]')){
        const op=b.dataset.componentEdit;
        b.disabled=op==='up'?prev<0:op==='down'?items[end]?.depth!==d:
          op==='indent'?prev<0||items[prev].role!=='group':op==='outdent'?d===0:false;
      }
    });
    save.disabled=!componentTreeValid(items)||rows.some(row=>row.dataset.invalid==='1');
  }
  render(initial.elements.map(n=>({...n,depth:n.depth??0})));
  form.querySelector('[data-component-add]').addEventListener('click',()=>render([...nodes(),{depth:0,...defaults}]));
  form.querySelector('[data-component-add-group]').addEventListener('click',()=>render([...nodes(),{depth:0,...groupDefaults}]));
  form.addEventListener('input',update);
  form.addEventListener('submit',e=>{update();if(save.disabled)e.preventDefault();});
}
if(typeof document!=='undefined')for(const form of document.querySelectorAll('[data-component-editor]'))start(form);
