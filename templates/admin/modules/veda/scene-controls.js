// SPDX-License-Identifier: MIT
import {spatialLayerKeys,spatialLayerMask,defaultSpatialLayers} from './renderer-shared.js';

// One presentation state for both native scenes. Neither the calculation
// input nor the scene/timeline/selection identity participates in UI toggles.
const modes=Object.freeze(['both','earth','local']);
export function spatialPresentation(value){
    const layers=spatialLayerMask(value?.layers);
    if(!layers||!modes.includes(value?.mode))return null;
    return {mode:value.mode,layers};
}
export function initialSpatialPresentation(root){
    return root.dataset.initialView==='earth'?{mode:'earth',layers:{...defaultSpatialLayers(),tracks:false}}:null;
}
export function attachSpatialControls(root,earth,local,signal,initial=null){
    const controls=root.querySelector('[data-spatial-controls]'),layout=root.querySelector('[data-spatial-layout]');
    const sections={earth:root.querySelector('[data-spatial-panel="earth"]'),local:root.querySelector('[data-spatial-panel="local"]')};
    if(!controls||!layout||!sections.earth||!sections.local)throw Error('Missing spatial controls');
    const adapters={earth,local};
    const buttons=[...controls.querySelectorAll('button[data-spatial-view]')],checks=[...controls.querySelectorAll('input[data-spatial-layer]')];
    if(buttons.length!==modes.length||!modes.every(k=>buttons.filter(b=>b.dataset.spatialView===k).length===1)||
        checks.length!==spatialLayerKeys.length||!spatialLayerKeys.every(k=>checks.filter(b=>b.dataset.spatialLayer===k).length===1))
        throw Error('Invalid spatial controls');
    let state={mode:'both',layers:defaultSpatialLayers()};
    const snapshot=()=>({mode:state.mode,layers:{...state.layers}});
    const notify=()=>root.dispatchEvent(new Event('veda:spatial-presentation'));
    const sync=()=>{
        layout.dataset.spatialLayout=state.mode;
        root.dataset.sphereMode=state.mode;
        for(const [name,section] of Object.entries(sections))section.hidden=state.mode!=='both'&&state.mode!==name;
        for(const button of buttons)button.setAttribute('aria-pressed',String(button.dataset.spatialView===state.mode));
        for(const check of checks)check.checked=state.layers[check.dataset.spatialLayer];
    };
    const set=value=>{
        if(signal.aborted)return false;
        const next=spatialPresentation(value);if(!next){sync();return false;}
        const previous=snapshot(),layerChanged=spatialLayerKeys.some(k=>next.layers[k]!==previous.layers[k]);
        if(layerChanged){
            try{
                if(!earth.setSpatialLayers(next.layers)||!local.setSpatialLayers(next.layers))throw Error('Spatial layer rejected');
            }catch{
                earth.setSpatialLayers(previous.layers);local.setSpatialLayers(previous.layers);sync();return false;
            }
        }
        state=next;sync();
        if(next.mode!==previous.mode)for(const [name,section] of Object.entries(sections)){
            if(!section.hidden&&section.querySelector('[data-renderer]')?.clientWidth>0)adapters[name].resize();
        }
        if(layerChanged||next.mode!==previous.mode)notify();
        return true;
    };
    for(const button of buttons)button.addEventListener('click',()=>set({...snapshot(),mode:button.dataset.spatialView}),{signal});
    for(const check of checks)check.addEventListener('change',()=>set({...snapshot(),layers:{...state.layers,[check.dataset.spatialLayer]:check.checked}}),{signal});
    signal.addEventListener('abort',()=>{controls.hidden=true;},{once:true});
    sync();if(initial!==null&&!set(initial))throw Error('Invalid restored presentation');
    controls.hidden=false;
    return {snapshot,set};
}
