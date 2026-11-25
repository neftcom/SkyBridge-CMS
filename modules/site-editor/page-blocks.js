(() => {
  function init(root) {
    for (const picker of root.querySelectorAll('[data-page-blocks]')) {
      if (picker.dataset.ready) continue;
      picker.dataset.ready='1';
      const input=picker.querySelector('[data-block-values]'), list=picker.querySelector('[data-block-list]');
      const choice=picker.querySelector('[data-block-choice]'), add=picker.querySelector('[data-block-add]');
      const labels=new Map([...choice.options].map(o=>[o.value,o.textContent.trim()]));
      let items=JSON.parse(input.value);
      function draw() {
        input.value=JSON.stringify(items);
        list.replaceChildren();
        for (const [i,key] of items.entries()) {
          const row=picker.querySelector('[data-block-template]').content.firstElementChild.cloneNode(true);
          row.dataset.index=String(i);row.querySelector('[data-block-label]').textContent=labels.get(key)||key;
          row.querySelector('[data-block-move="-1"]').disabled=i===0;
          row.querySelector('[data-block-move="1"]').disabled=i===items.length-1;
          list.append(row);
        }
        for (const opt of choice.options) opt.disabled=items.includes(opt.value);
        if (choice.selectedOptions[0]?.disabled) choice.value=[...choice.options].find(o=>!o.disabled)?.value||'';
        add.disabled=!choice.value;
      }
      function change() { draw();input.dispatchEvent(new Event('change',{bubbles:true})); }
      input.addEventListener('sps-restore-blocks',()=>{items=JSON.parse(input.value);draw();});
      add.onclick=()=>{if(choice.value && !items.includes(choice.value)){items.push(choice.value);change();}};
      list.addEventListener('click',e=>{
        const button=e.target.closest('button'),row=button?.closest('li');
        if(!row || button.disabled)return;
        const i=Number(row.dataset.index);
        if(button.hasAttribute('data-block-remove'))items.splice(i,1);
        else {const j=i+Number(button.dataset.blockMove);if(j>=0&&j<items.length)[items[i],items[j]]=[items[j],items[i]];}
        change();
      });
      draw();
    }
  }
  init(document);
  document.addEventListener('sps-init-editors',e=>init(e.detail||document));
})();
