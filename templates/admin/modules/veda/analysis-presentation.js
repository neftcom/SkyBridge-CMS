// SPDX-License-Identifier: MIT
// Presentation only: one contextual layer strip, no calculation changes.
const planeViews=['horizontal','meridian','vertical','custom'];
const sphereLayers=['panels','planet','sky-grid','local-hud','cities','astrology','bodies','tracks','horizon','equator','ecliptic','terrain','zodiac','aspects','houses','solar-display','solar-surface'];
const planeLayers=['astrology','bodies','tracks','horizon','equator','ecliptic','aspects','plane-rays'];
const controls=[['data-spatial-panel-toggle','panels'],['data-earth-globe','planet'],['data-sky-grid','sky-grid'],['data-local-hud-toggle','local-hud'],['data-earth-places','cities'],['data-astrology-toggle','astrology'],
    ['data-zodiac-toggle','zodiac'],['data-aspect-toggle','aspects'],['data-house-toggle','houses'],
    ['data-solar-display','solar-display'],['data-solar-surface','solar-surface'],['data-plane-rays','plane-rays'],['data-section-ray-toggle','section-rays'],['data-section-shadow-toggle','section-shadow'],['data-terrain-contours','contours'],['data-native-gradient-arrows','gradient-arrows']];

export function analysisLayerVisible(view,key,sectionReady=false,sphereMode='both'){
    if(view==='gradients')return key==='gradient-arrows';
    if(view==='ground')return ['terrain','contours','solar-surface'].includes(key);
    if(view==='terrain')return sectionReady&&['bodies','section-rays','section-shadow'].includes(key);
    if(view==='sphere')return sphereLayers.includes(key)&&!(key==='panels'&&sphereMode==='unified')&&!(['planet','cities'].includes(key)&&sphereMode==='local');
    return planeViews.includes(view)&&planeLayers.includes(key);
}
export function syncAnalysisLayerToolbar(toolbar,view,sectionReady,sphereMode){
    if(!toolbar)return;
    toolbar.hidden=view==='solar'||view==='terrain'&&!sectionReady;
    for(const label of toolbar.querySelectorAll('label')){
        const input=label.querySelector('input');
        const key=input?.dataset.spatialLayer??controls.find(([attr])=>input?.hasAttribute(attr))?.[1];
        label.hidden=!analysisLayerVisible(view,key,sectionReady,sphereMode);
    }
}
export function sectionDirectionsVisible(layers,enabled){
    return enabled===true&&layers?.bodies===true;
}
// Preserve keyboard focus on an existing object across selection/time redraws.
// A removed or hidden object must not regain focus or scroll the workspace.
export function replaceObjectChildren(container,nodes,attribute){
    const active=container.ownerDocument.activeElement;
    const previous=active&&container.contains(active)?active.closest?.('['+attribute+']'):null;
    const id=previous?.getAttribute(attribute);
    container.replaceChildren(...nodes);
    if(id==null)return;
    for(const node of container.querySelectorAll('['+attribute+']')){
        if(node.getAttribute(attribute)===id){node.focus({preventScroll:true});break;}
    }
}
