// SPDX-License-Identifier: MIT
import {mountVisualizerWorkspace} from './visualizer-workspace.js';
const root=document.querySelector('[data-visualizer-workspace]'),template=document.querySelector('template[data-visualizer-model]'),
    fallback=document.querySelector('[data-visualizer-fallback]'),status=document.querySelector('[data-visualizer-status]');
let state=null,leaving=false;
function fail(){
    if(root)root.hidden=true;
    if(fallback)fallback.open=true;
    if(status){status.hidden=false;status.textContent=status.dataset.failure;}
}
window.addEventListener('pagehide',()=>{
    leaving=true;state?.dispose();fail();
});
if(root&&template&&status&&fallback){
    try{
        const model=JSON.parse(template.content.textContent);template.remove();
        state=await mountVisualizerWorkspace(root,model);
        if(leaving){state.dispose();fail();}
        else {status.hidden=true;fallback.open=false;}
    }catch(e){fail();}
}else fail();
