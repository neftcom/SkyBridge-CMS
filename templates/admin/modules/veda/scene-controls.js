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
    const adapters={earth,local},single=root.dataset.initialView==='earth';
    const toggles=[...controls.querySelectorAll('input[data-spatial-panel-toggle]')],checks=[...controls.querySelectorAll('input[data-spatial-layer]')];
    if(toggles.length!==2||!['earth','local'].every(k=>toggles.filter(b=>b.dataset.spatialPanelToggle===k).length===1)||
        checks.length!==spatialLayerKeys.length||!spatialLayerKeys.every(k=>checks.filter(b=>b.dataset.spatialLayer===k).length===1))
        throw Error('Invalid spatial controls');
    let state={mode:'both',layers:defaultSpatialLayers()};
    const snapshot=()=>({mode:state.mode,layers:{...state.layers}});
    const notify=()=>root.dispatchEvent(new Event('veda:spatial-presentation'));
    const sync=()=>{
        layout.dataset.spatialLayout=state.mode;
        root.dataset.sphereMode=state.mode;
        for(const [name,section] of Object.entries(sections))section.hidden=state.mode!=='both'&&state.mode!==name;
        for(const toggle of toggles)toggle.checked=state.mode==='both'||state.mode===toggle.dataset.spatialPanelToggle;
        for(const check of checks)check.checked=state.layers[check.dataset.spatialLayer];
    };
    const set=value=>{
        if(signal.aborted)return false;
        const next=spatialPresentation(value);if(!next||(single&&next.mode==='both')){sync();return false;}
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
    for(const toggle of toggles)toggle.addEventListener('change',()=>{
        if(single){if(toggle.checked)set({...snapshot(),mode:toggle.dataset.spatialPanelToggle});else sync();return;}
        const visible=toggles.filter(t=>t.checked).map(t=>t.dataset.spatialPanelToggle);
        if(!visible.length){sync();return;}
        set({...snapshot(),mode:visible.length===2?'both':visible[0]});
    },{signal});
    for(const check of checks)check.addEventListener('change',()=>set({...snapshot(),layers:{...state.layers,[check.dataset.spatialLayer]:check.checked}}),{signal});
    signal.addEventListener('abort',()=>{controls.hidden=true;},{once:true});
    // Older saved two-pane presentation is mapped to the combined globe
    // on the site; diagnostic workspaces may retain the comparison mode.
    const start=single?(initial?.mode==='both'?{...initial,mode:'earth'}:initial??initialSpatialPresentation(root)):initial;
    sync();if(start!==null&&!set(start))throw Error('Invalid restored presentation');
    controls.hidden=false;
    return {snapshot,set};
}
