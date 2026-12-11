// SPDX-License-Identifier: MIT
import {spatialLayerKeys,spatialLayerMask,defaultSpatialLayers} from './renderer-shared.js';

// The calculated site has only the unified scene. The native two-pane
// comparison remains an internal test fixture, never a site mode.
const modes=Object.freeze(['unified','both','earth','local']);
export function spatialPresentation(value){
    const layers=spatialLayerMask(value?.layers);
    if(!layers||!modes.includes(value?.mode))return null;
    return {mode:value.mode,layers};
}
export function initialSpatialPresentation(root){
    return root.dataset.initialView==='unified'?{mode:'unified',layers:{...defaultSpatialLayers(),tracks:false}}:null;
}
export function attachSpatialControls(root,earth,local,signal,initial=null){
    const controls=root.querySelector('[data-spatial-controls]'),layout=root.querySelector('[data-spatial-layout]'),
        unified=root.dataset.initialView==='unified';
    const sections={earth:root.querySelector('[data-spatial-panel="earth"]'),local:root.querySelector('[data-spatial-panel="local"]')};
    if(!controls||!layout||!sections.earth||(unified?!!sections.local:!sections.local))throw Error('Missing spatial controls');
    const adapters={earth,local};
    const toggles=[...controls.querySelectorAll('input[data-spatial-panel-toggle]')],checks=[...controls.querySelectorAll('input[data-spatial-layer]')];
    if((unified?toggles.length!==0:toggles.length!==2||!['earth','local'].every(k=>toggles.filter(b=>b.dataset.spatialPanelToggle===k).length===1))||
        checks.length!==spatialLayerKeys.length||!spatialLayerKeys.every(k=>checks.filter(b=>b.dataset.spatialLayer===k).length===1))
        throw Error('Invalid spatial controls');
    let state={mode:unified?'unified':'both',layers:defaultSpatialLayers()};
    const snapshot=()=>({mode:state.mode,layers:{...state.layers}});
    const notify=()=>root.dispatchEvent(new Event('veda:spatial-presentation'));
    const sync=()=>{
        layout.dataset.spatialLayout=state.mode;root.dataset.sphereMode=state.mode;
        for(const [name,section] of Object.entries(sections))if(section)section.hidden=!unified&&state.mode!=='both'&&state.mode!==name;
        for(const toggle of toggles)toggle.checked=state.mode==='both'||state.mode===toggle.dataset.spatialPanelToggle;
        for(const check of checks){
            check.disabled=check.dataset.spatialLayer==='terrain'&&earth.terrainAvailable===false;
            check.checked=!check.disabled&&state.layers[check.dataset.spatialLayer];
        }
    };
    const set=value=>{
        if(signal.aborted)return false;
        const next=spatialPresentation(value);if(!next||(unified?next.mode!=='unified':next.mode==='unified')){sync();return false;}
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
            if(section&&!section.hidden&&section.querySelector('[data-renderer]')?.clientWidth>0)adapters[name].resize();
        }
        if(layerChanged||next.mode!==previous.mode)notify();
        return true;
    };
    for(const toggle of toggles)toggle.addEventListener('change',()=>{
        const visible=toggles.filter(t=>t.checked).map(t=>t.dataset.spatialPanelToggle);
        if(!visible.length){sync();return;}
        set({...snapshot(),mode:visible.length===2?'both':visible[0]});
    },{signal});
    for(const check of checks)check.addEventListener('change',()=>set({...snapshot(),layers:{...state.layers,[check.dataset.spatialLayer]:check.checked}}),{signal});
    signal.addEventListener('abort',()=>{controls.hidden=true;},{once:true});
    const start=unified?(initial?{...initial,mode:'unified'}:initialSpatialPresentation(root)):initial;
    sync();if(start!==null&&!set(start))throw Error('Invalid restored presentation');
    earth.reliefReady?.then(()=>{if(!signal.aborted)sync();});
    controls.hidden=false;
    return {snapshot,set};
}
