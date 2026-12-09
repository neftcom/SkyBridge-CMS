// SPDX-License-Identifier: MIT
import {mountVisualizerWorkspace} from './workspace.js';
import {fetchViewport} from './viewport-transport.js';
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
async function updateViewport(request){
    const {form,view,region,button,orbit,context,signal,stillCurrent}=request;
    const response=await fetchViewport(form,view,button.dataset.viewportPhysical,region,signal);
    if(leaving||!stillCurrent())return;
    const current=state;if(!current)return;
    current.dispose();state=null;
    button.dataset.sourceSha256=response.source;button.dataset.regionCameraFit=JSON.stringify(response.faces);
    form.elements.namedItem('region_viewport').value=JSON.stringify(response.viewport);
    form.elements.namedItem('region_stride').value='0';
    form.elements.namedItem('region_camera_state').value=JSON.stringify({context,orbit});
    form.elements.namedItem('region_spec').dispatchEvent(new Event('input'));
    for(const node of form.querySelectorAll('[data-viewport-detail]'))node.textContent=String(response.detail[Number(node.dataset.viewportDetail)]);
    try {
        const next=await mountVisualizerWorkspace(root,response.model,{onViewport:updateViewport});
        if(leaving){next.dispose();return;}state=next;
    }catch{fail();}
}
if(root&&template&&status&&fallback){
    try{
        const model=JSON.parse(template.content.textContent);template.remove();
        state=await mountVisualizerWorkspace(root,model,{onViewport:updateViewport});
        if(leaving){state.dispose();fail();}
        else {status.hidden=true;fallback.open=false;}
    }catch(e){fail();}
}else fail();
