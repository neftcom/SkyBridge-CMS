// SPDX-License-Identifier: MIT
// Presentation only: one contextual layer strip, no calculation changes.
const planeViews=['horizontal','meridian','vertical','custom'];
const sphereLayers=['panels','planet','sky-grid','local-hud','cities','astrology','bodies','tracks','horizon','equator','ecliptic','terrain','zodiac','aspects','houses','solar-display','solar-surface'];
const planeLayers=['astrology','bodies','tracks','horizon','equator','ecliptic','aspects','plane-rays'];
const controls=[['data-spatial-panel-toggle','panels'],['data-earth-globe','planet'],['data-sky-grid','sky-grid'],['data-local-hud-toggle','local-hud'],['data-earth-places','cities'],['data-earth-relief','terrain'],['data-astrology-toggle','astrology'],
    ['data-zodiac-toggle','zodiac'],['data-aspect-toggle','aspects'],['data-house-toggle','houses'],
    ['data-solar-display','solar-display'],['data-solar-surface','solar-surface'],['data-plane-rays','plane-rays'],['data-section-ray-toggle','section-rays'],['data-section-shadow-toggle','section-shadow'],['data-terrain-contours','contours'],['data-native-gradient-arrows','gradient-arrows']];

// The site keeps the observation stage when replacing a preview or a result.
const stageLayerChoices=new WeakMap();

function sceneChoices(root){
    const stage=root.closest?.('[data-observer-stage]')??root;
    if(!stageLayerChoices.has(stage))stageLayerChoices.set(stage,new Map());
    return stageLayerChoices.get(stage);
}

// Restore permitted options before drawing the zodiac and houses for the new instant.
export function attachChartOptions(root,zodiac,houseSystem,signal){
    const choices=sceneChoices(root);
    for(const [key,control] of [['zodiac-mode',zodiac],['house-system',houseSystem]]){
        if(!control||control.disabled)continue;
        const saved=choices.get(key);
        if(saved!==undefined&&[...control.options].some(option=>option.value===saved&&!option.disabled))control.value=saved;
        control.addEventListener('change',()=>{
            if(!control.disabled)choices.set(key,control.value);
        },{signal});
    }
}

function layerKey(input){
    return input?.dataset.spatialLayer??controls.find(([attr])=>input?.hasAttribute(attr))?.[1];
}

export function attachLayerChoices(root,signal){
    const menu=root?.querySelector('[data-display-menu]');
    if(!menu)return;
    const choices=sceneChoices(root),inputs=new Map();
    for(const input of menu.querySelectorAll('input[type="checkbox"]')){
        const key=layerKey(input);
        if(key&&key!=='panels')inputs.set(key,input);
    }
    const restore=key=>{
        const input=inputs.get(key);
        if(!input||input.disabled||!choices.has(key)||input.checked===choices.get(key))return;
        input.checked=choices.get(key);
        // Apply through the renderer's own listener, without recording a user edit.
        input.dispatchEvent(new Event('change'));
    };
    for(const key of choices.keys())restore(key);
    menu.addEventListener('change',event=>{
        const input=event.target,key=layerKey(input);
        if(signal.aborted||inputs.get(key)!==input||input.disabled)return;
        choices.set(key,input.checked);
        if(key==='planet'&&input.checked)restore('cities');
    },{signal});
}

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
        const key=layerKey(input);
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

// Reconcile the direct children of an owned presentation container. A key
// identifies one logical object; a shallow revision describes its exact
// rendered content. Only a changed revision constructs a replacement node.
export function keyedObjectChildren(container,focusAttribute){
    let previous=null;
    return specs=>{
        const next=new Map(),nodes=[];
        const same=(a,b)=>a.length===b.length&&a.every((v,i)=>Object.is(v,b[i]));
        for(const [key,revision,create] of specs){
            if(next.has(key)||!Array.isArray(revision))throw Error('Invalid presentation child identity');
            const old=previous?.get(key);
            const entry=old&&same(old.revision,revision)?old:{revision:[...revision],node:create()};
            next.set(key,entry);nodes.push(entry.node);
        }
        const doc=container.ownerDocument,active=doc.activeElement;
        const focused=active&&container.contains(active)?active.closest?.('['+focusAttribute+']'):null;
        const id=focused?.getAttribute(focusAttribute);
        if(previous===null)container.replaceChildren(...nodes);
        else{
            const keep=new Set(nodes);
            for(const child of [...container.childNodes])if(!keep.has(child))child.remove();
            let cursor=container.firstChild;
            for(const node of nodes){
                if(node===cursor)cursor=cursor.nextSibling;
                else container.insertBefore(node,cursor);
            }
        }
        previous=next;
        // Do not move focus when it survived the update, was outside this
        // container, or its logical object is no longer present.
        if(id==null||doc.activeElement===active)return;
        for(const node of container.querySelectorAll('['+focusAttribute+']')){
            if(node.getAttribute(focusAttribute)===id){node.focus({preventScroll:true});break;}
        }
    };
}

// Retain one row per body/occurrence in the currently admitted timeline.
// The button always names the exact sample of the active epoch, not the
// body's sample from an earlier frame. Repeated visits reuse formatted
// values; weak keys bind them to this observation's source sample objects.
export function createSkySampleTable(tbody,names,locale){
    const renderRows=keyedObjectChildren(tbody,'data-sky-object'),doc=tbody.ownerDocument;
    const decimal=new Intl.NumberFormat(locale,{minimumFractionDigits:3,maximumFractionDigits:3,useGrouping:false});
    const integer=new Intl.NumberFormat(locale,{maximumFractionDigits:0});
    const formatted=new WeakMap(),parts=new WeakMap();
    const text=(node,value)=>{const s=String(value);if(node.textContent!==s)node.textContent=s;};
    return samples=>{
        const occurrences=new Map();
        renderRows(samples.map(sample=>{
            const n=occurrences.get(sample.body)??0;
            occurrences.set(sample.body,n+1);
            return [JSON.stringify([sample.body,n]),[],()=>{
                const tr=doc.createElement('tr'),cell=doc.createElement('td'),button=doc.createElement('button');
                button.type='button';cell.append(button);tr.append(cell);
                const values=Array.from({length:3},()=>doc.createElement('td'));
                tr.append(...values);parts.set(tr,{button,values});return tr;
            }];
        }));
        for(const [i,sample] of samples.entries()){
            const {button,values}=parts.get(tbody.children[i]);
            const raw=[sample.altitude_degrees,sample.azimuth_degrees,sample.distance_km];
            let cached=formatted.get(sample);
            if(!cached||raw.some((v,j)=>!Object.is(v,cached.raw[j]))){
                cached={raw,values:[decimal.format(Number(raw[0])),
                    raw[1]===null?'—':decimal.format(Number(raw[1])),
                    raw[2]===null?'—':integer.format(Number(raw[2]))]};
                formatted.set(sample,cached);
            }
            if(button.dataset.skyObject!==sample.object_id)button.dataset.skyObject=sample.object_id;
            text(button,names.get(sample.body)??sample.body);
            values.forEach((cell,j)=>text(cell,cached.values[j]));
        }
    };
}
