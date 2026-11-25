(() => {
  const form=document.querySelector('[data-snippet-editor]'),type=form?.elements.namedItem('type');
  if(!form||!type)return;
  function update(){
    for(const section of form.querySelectorAll('[data-snippet-type]')){
      section.hidden=section.dataset.snippetType!==type.value;
      for(const field of section.querySelectorAll('input,textarea'))field.disabled=section.hidden;
    }
  }
  type.addEventListener('change',update);update();
})();
