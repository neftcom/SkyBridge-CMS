// SPDX-License-Identifier: MIT
// Browser-only viewport/selection state. No renderer, network, storage,
// permission decision or geographic calculation is implemented here.
export function visualizerBox(box, width, height, action) {
    const [x,y,w,h]=box;
    if(action==='reset') return [0,0,width,height];
    const factor=action==='zoom-in'?0.8:action==='zoom-out'?1.25:1;
    const minFactor=Math.max(1/width,1/height);
    const scale=Math.max(minFactor,Math.min(1,w/width*factor));
    const nw=width*scale,nh=height*scale;
    let nx=x+(w-nw)/2,ny=y+(h-nh)/2;
    if(action==='left') nx-=w*.15;
    if(action==='right') nx+=w*.15;
    if(action==='up') ny-=h*.15;
    if(action==='down') ny+=h*.15;
    return [Math.max(0,Math.min(width-nw,nx)),Math.max(0,Math.min(height-nh,ny)),nw,nh];
}
// Canonical decimal transport for the server's view validator. Rounding
// width first and clamping origin avoids an out-of-bounds decimal sum.
export function visualizerEntry(scene,box,width,height,layers,selected) {
    const d=n=>Number(n.toFixed(8));
    const text=n=>d(n).toFixed(8).replace(/\.?0+$/,'')||'0';
    const w=d(Math.min(width,Math.max(1,box[2]))),h=d(Math.min(height,Math.max(1,box[3])));
    const x=Math.min(d(Math.max(0,box[0])),d(width-w)),y=Math.min(d(Math.max(0,box[1])),d(height-h));
    return {scene_sha256:scene,view:{x:text(x),y:text(y),width:text(w),height:text(h),
        visible_layers:layers,selected:selected||null,selection_scene_sha256:selected?scene:null}};
}
export function attachVisualizer(panel) {
    if(panel.dataset.visualizerReady) return;
    const canvas=panel.querySelector('[data-visualizer-canvas]'),svg=canvas?.querySelector('svg');
    const width=Number(panel.dataset.width),height=Number(panel.dataset.height);
    if(!svg||!Number.isFinite(width)||!Number.isFinite(height)||width<1||height<1) return;
    panel.dataset.visualizerReady='1';
    const layers=new Map([...svg.querySelectorAll('g[data-layer-id]')].map(e=>[e.dataset.layerId,e]));
    const objects=new Map([...svg.querySelectorAll('[data-object-id]')].map(e=>[e.dataset.objectId,e]));
    const checks=[...panel.querySelectorAll('[data-visualizer-layer]')];
    const select=panel.querySelector('[data-visualizer-selection]'),scaleLabel=panel.querySelector('[data-visualizer-scale]');
    const view=JSON.parse(panel.dataset.initialView),defaults=JSON.parse(panel.dataset.defaultView);
    const initial=new Map(checks.map(c=>[c.dataset.visualizerLayer,defaults.visible_layers.includes(c.dataset.visualizerLayer)]));
    let box=[view.x,view.y,view.width,view.height].map(Number),selected='';
    const entry=panel.querySelector('[data-visualizer-entry]');
    const visible=id=>layers.has(id)&&layers.get(id).getAttribute('display')!=='none';
    const selectable=id=>objects.has(id)&&visible(objects.get(id).closest('g[data-layer-id]')?.dataset.layerId);
    function updateEntry() {
        if(entry) entry.value=JSON.stringify(visualizerEntry(panel.dataset.sceneSha256,box,width,height,[...layers.keys()].filter(visible),selected));
    }
    function emit() {
        updateEntry();
        panel.dispatchEvent(new CustomEvent('cms:visualizer-view-change',{bubbles:true,detail:{
            scene_sha256:panel.dataset.sceneSha256,viewBox:[...box],
            visible_layers:[...layers.keys()].filter(visible),selected:selected||null
        }}));
    }
    function drawSelection(id) {
        if(selected&&objects.has(selected)) objects.get(selected).removeAttribute('data-selected');
        selected=id&&selectable(id)?id:'';
        if(selected) objects.get(selected).setAttribute('data-selected','true');
        select.value=selected;
    }
    function drawLayers() {
        for(const c of checks) {
            const layer=layers.get(c.dataset.visualizerLayer);
            if(!layer) continue;
            if(c.checked) layer.removeAttribute('display');else layer.setAttribute('display','none');
        }
        for(const option of select.options) if(option.value) option.disabled=!selectable(option.value);
        drawSelection(selected);
    }
    function action(name) {
        if(name==='reset') {
            for(const c of checks) c.checked=initial.get(c.dataset.visualizerLayer);
            drawLayers();drawSelection('');
        }
        box=visualizerBox(box,width,height,name);
        svg.setAttribute('viewBox',box.join(' '));
        scaleLabel.textContent=Math.round(width/box[2]*100)+'%';
        emit();
    }
    panel.addEventListener('click',e=>{
        const button=e.target.closest?.('[data-visualizer-action]');
        if(button&&panel.contains(button)) action(button.dataset.visualizerAction);
        else if(canvas.contains(e.target)) {
            const object=e.target.closest?.('[data-object-id]');
            if(object&&svg.contains(object)) {drawSelection(object.dataset.objectId);emit();}
        }
    });
    panel.addEventListener('change',e=>{
        if(e.target.matches('[data-visualizer-layer]')) {drawLayers();emit();}
        else if(e.target===select) {drawSelection(select.value);emit();}
    });
    canvas.addEventListener('keydown',e=>{
        const name=({'ArrowLeft':'left','ArrowRight':'right','ArrowUp':'up','ArrowDown':'down',
            '+':'zoom-in','=':'zoom-in','-':'zoom-out','Home':'reset'})[e.key];
        if(name) {e.preventDefault();action(name);}
    });
    // Linked panels can select only existing visible objects in this exact
    // scene. Do not emit a second change event (no feedback loop).
    panel.addEventListener('cms:visualizer-linked-selection',e=>{
        if(e.target!==panel||e.detail?.scene_sha256!==panel.dataset.sceneSha256) return;
        drawSelection(e.detail.selected||'');updateEntry();
    });
    drawLayers();drawSelection(view.selected||'');updateEntry();
    panel.querySelector('[data-visualizer-save]')?.addEventListener('submit',updateEntry);
}
// Client mapping is presentation only, on a server-validated link set.
// Null/unbound selection clears the other pane; stale hashes do nothing.
export function visualizerLinkedSelection(binding,side,scene,selected) {
    if(side!=='source'&&side!=='target') return undefined;
    const other=side==='source'?'target':'source';
    if(scene!==binding[side+'_sha256']) return undefined;
    const link=binding.links.find(x=>x[side+'_id']===selected);
    return {scene_sha256:binding[other+'_sha256'],selected:link?link[other+'_id']:null};
}
export function attachVisualizerLinked(wrapper) {
    if(wrapper.dataset.visualizerLinkedReady) return;
    const a=wrapper.querySelector('[data-visualizer-side="source"] [data-visualizer-panel]');
    const b=wrapper.querySelector('[data-visualizer-side="target"] [data-visualizer-panel]');
    if(!a||!b) return;
    const binding=JSON.parse(wrapper.dataset.binding);
    if(binding.source_sha256!==a.dataset.sceneSha256||binding.target_sha256!==b.dataset.sceneSha256) return;
    wrapper.dataset.visualizerLinkedReady='1';
    wrapper.addEventListener('cms:visualizer-view-change',e=>{
        const side=e.target===a?'source':e.target===b?'target':null;
        if(!side) return;
        const target=side==='source'?b:a;
        const detail=visualizerLinkedSelection(binding,side,e.detail.scene_sha256,e.detail.selected);
        if(detail&&detail.scene_sha256===target.dataset.sceneSha256)
            target.dispatchEvent(new CustomEvent('cms:visualizer-linked-selection',{detail}));
    });
}
// A revision-bound cursor selects exact supplied epochs, never invents
// intermediate observations or reveals hidden layers.
export function visualizerTimeFrame(model,index,digests) {
    if(model.format!==1||model.scene_sha256.length!==digests.length||
        model.scene_sha256.some((h,i)=>h!==digests[i])||!Number.isInteger(index)||index<0||index>=model.frames.length) return null;
    return model.frames[index];
}
export function attachVisualizerTimeline(wrapper) {
    if(wrapper.dataset.visualizerTimelineReady) return;
    const model=JSON.parse(wrapper.dataset.timeline),panels=[...wrapper.querySelectorAll('[data-visualizer-panel]')];
    const digests=panels.map(p=>p.dataset.sceneSha256),input=wrapper.querySelector('[data-time-index]');
    const output=wrapper.querySelector('[data-time-label]');
    if(!input||!output||!visualizerTimeFrame(model,0,digests)) return;
    const objects=panels.map(p=>new Map([...p.querySelectorAll('svg [data-object-id]')].map(e=>[e.dataset.objectId,e])));
    const reverse=panels.map(()=>new Map()),marks=[];
    for(const [index,frame] of model.frames.entries()) for(const b of frame.objects) {
        const element=objects[b.panel]?.get(b.object_id);
        if(!element||reverse[b.panel].has(b.object_id)) return;
        reverse[b.panel].set(b.object_id,index);marks.push(element);
    }
    wrapper.dataset.visualizerTimelineReady='1';
    let index=0,active=[];
    function render(next) {
        const frame=visualizerTimeFrame(model,next,digests);
        if(!frame) return;
        for(const e of active) e.removeAttribute('data-time-active');
        active=[];
        for(const b of frame.objects) {
            const e=objects[b.panel].get(b.object_id);
            e.setAttribute('data-time-active','true');active.push(e);
        }
        index=next;input.value=String(index);
        const utc=new Date(frame.epoch*1000).toISOString();
        output.title=utc;
        output.textContent=utc.replace('T',' ').replace('.000Z',' UTC');
        for(const button of wrapper.querySelectorAll('[data-time-step]'))
            button.disabled=index+Number(button.dataset.timeStep)<0||index+Number(button.dataset.timeStep)>=model.frames.length;
    }
    input.addEventListener('input',()=>render(Number(input.value)));
    for(const button of wrapper.querySelectorAll('[data-time-step]'))
        button.addEventListener('click',()=>render(index+Number(button.dataset.timeStep)));
    wrapper.addEventListener('cms:visualizer-view-change',e=>{
        const i=panels.indexOf(e.target);
        if(i<0||e.detail.scene_sha256!==digests[i]) return;
        const next=reverse[i].get(e.detail.selected);
        if(next!==undefined) render(next);
    });
    render(0);
}
// The same revision-bound selection mechanism works for any 1–4 panels.
export function visualizerGroupIndex(binding,digests,objectSets) {
    if(binding?.format!==1||!Array.isArray(binding.scene_sha256)||
        binding.scene_sha256.length!==digests.length||digests.length!==objectSets.length||
        binding.scene_sha256.some((h,i)=>h!==digests[i])||!Array.isArray(binding.groups)) return null;
    const index=digests.map(()=>new Map()),keys=new Set();
    for(const g of binding.groups) {
        if(typeof g.key!=='string'||keys.has(g.key)||!Array.isArray(g.members)||g.members.length<2) return null;
        keys.add(g.key);const perPanel=new Set();
        for(const m of g.members) {
            if(!Number.isInteger(m.panel)||!objectSets[m.panel]?.has(m.object_id)||
                perPanel.has(m.panel)||index[m.panel].has(m.object_id)) return null;
            perPanel.add(m.panel);index[m.panel].set(m.object_id,g);
        }
    }
    return index;
}
export function visualizerGroupSelection(index,digests,panel,scene,selected) {
    if(!index||!Number.isInteger(panel)||!index[panel]||scene!==digests[panel]) return null;
    const group=index[panel].get(selected);
    return digests.flatMap((h,i)=>i===panel?[]:[{panel:i,scene_sha256:h,
        selected:group?.members.find(m=>m.panel===i)?.object_id??null}]);
}
export function attachVisualizerSelectionGroup(wrapper) {
    if(wrapper.dataset.visualizerSelectionReady) return;
    const panels=[...wrapper.querySelectorAll('[data-visualizer-panel]')];
    const digests=panels.map(p=>p.dataset.sceneSha256);
    const objects=panels.map(p=>new Set([...p.querySelectorAll('svg [data-object-id]')].map(e=>e.dataset.objectId)));
    const index=visualizerGroupIndex(JSON.parse(wrapper.dataset.binding),digests,objects);
    if(!index) return;
    wrapper.dataset.visualizerSelectionReady='1';
    wrapper.addEventListener('cms:visualizer-view-change',e=>{
        const i=panels.indexOf(e.target);
        const targets=visualizerGroupSelection(index,digests,i,e.detail.scene_sha256,e.detail.selected);
        if(!targets) return;
        for(const {panel,...detail} of targets)
            panels[panel].dispatchEvent(new CustomEvent('cms:visualizer-linked-selection',{detail}));
        wrapper.dispatchEvent(new CustomEvent('cms:visualizer-selection-group-change',{bubbles:true,
            detail:{key:index[i].get(e.detail.selected)?.key??null}}));
    });
}
export function attachVisualizerDocument(scope=document) {
    scope.querySelectorAll('[data-visualizer-panel]').forEach(attachVisualizer);
    scope.querySelectorAll('[data-visualizer-linked]').forEach(attachVisualizerLinked);
    scope.querySelectorAll('[data-visualizer-timeline]').forEach(attachVisualizerTimeline);
    scope.querySelectorAll('[data-visualizer-selection-group]').forEach(attachVisualizerSelectionGroup);
}
if(typeof document!=='undefined')attachVisualizerDocument();

// Index explicit spatial-layer membership before hiding auxiliary points from picking.
export function visualizerSpatialLayerIndex(layers,frame,objects){
    if(layers?.format!==1||layers.frame!==frame||typeof layers.source_sha256!=='string'||
        !/^[a-f0-9]{64}$/.test(layers.source_sha256)||!Array.isArray(layers.groups)||layers.groups.length>128)
        throw new Error('Invalid spatial layer source');
    const groups=new Set(),index=new Map();
    for(const group of layers.groups){
        if(typeof group?.id!=='string'||!/^[a-z][a-z0-9_-]{0,63}$/.test(group.id)||groups.has(group.id)||
            !Array.isArray(group.objects)||group.objects.length>2176)throw new Error('Invalid spatial layer');
        groups.add(group.id);
        for(const id of group.objects){
            if(!objects.has(id)||index.has(id))throw new Error('Invalid spatial layer member');
            index.set(id,group.id);
        }
    }
    return index;
}

const idPattern=/^[a-z][a-z0-9_-]{0,63}$/;
const digestPattern=/^[a-f0-9]{64}$/;
export const validId=v=>typeof v==='string'&&idPattern.test(v);
export const validDigest=v=>typeof v==='string'&&digestPattern.test(v);

export function selectionState(digest,ids,paint,timePaint=()=>{}){
    let selected=null,disposed=false,active=new Set();
    return {
        scene_sha256:digest,objectIds:()=>new Set(ids),selected:()=>selected,
        setSelection(e){
            if(disposed||e?.scene_sha256!==digest||(e.selected!==null&&!ids.has(e.selected)))return false;
            if(e.selected!==selected){paint(selected,e.selected);selected=e.selected;}
            return true;
        },
        timeObjects:()=>[...active],
        setTimeObjects(e){
            if(disposed||e?.scene_sha256!==digest||!Array.isArray(e.objects)||e.objects.length>512||
                e.objects.some(id=>!ids.has(id))||new Set(e.objects).size!==e.objects.length)return false;
            const next=new Set(e.objects);timePaint(active,next);active=next;return true;
        },
        endSelection(){disposed=true;}
    };
}
// Same selection-group index as the SVG panes. The captured observation
// revision and exact renderer digest must both match; no feedback/replay.
export function visualizerVendorController(binding,panels,onChange=()=>{}){
    if(!validDigest(binding?.observation_sha256)||!Array.isArray(panels)||panels.length<1||panels.length>4)
        throw new Error('Invalid observation binding');
    const digests=panels.map(p=>p.scene_sha256),sets=panels.map(p=>p.objectIds());
    const index=visualizerGroupIndex(binding,digests,sets);
    if(!index)throw new Error('Invalid renderer binding');
    let busy=false,closed=false;
    return {
        select(panel,event){
            if(closed||busy||event?.observation_sha256!==binding.observation_sha256||!Number.isInteger(panel)||
                !sets[panel]||event.scene_sha256!==digests[panel]||(event.selected!==null&&!sets[panel].has(event.selected)))return false;
            const targets=visualizerGroupSelection(index,digests,panel,event.scene_sha256,event.selected);
            if(!targets)return false;
            busy=true;
            try{
                if(!panels[panel].setSelection(event))return false;
                for(const {panel:i,...detail} of targets)
                    if(!panels[i].setSelection(detail))return false;
                onChange({observation_sha256:binding.observation_sha256,key:index[panel].get(event.selected)?.key??null});
                return true;
            }finally{busy=false;}
        },
        dispose(){closed=true;}
    };
}
// One timeline over the existing exact-scene frame contract. Moving the
// cursor highlights existing samples only, never calculates new positions.
export function visualizerVendorTimeline(model,panels,onChange=()=>{}){
    const digests=panels.map(p=>p.scene_sha256),sets=panels.map(p=>p.objectIds());
    if(!Array.isArray(model?.frames)||model.frames.length<1||model.frames.length>512||!visualizerTimeFrame(model,0,digests))
        throw new Error('Invalid vendor timeline');
    const reverse=panels.map(()=>new Map());let previous=null;
    for(const [i,frame] of model.frames.entries()){
        if(!Number.isSafeInteger(frame.epoch)||(previous!==null&&frame.epoch<=previous)||!Array.isArray(frame.objects))throw new Error('Invalid timeline frame');
        previous=frame.epoch;
        for(const b of frame.objects){
            if(!sets[b.panel]?.has(b.object_id)||reverse[b.panel].has(b.object_id))throw new Error('Invalid timeline member');
            reverse[b.panel].set(b.object_id,i);
        }
    }
    let index=-1,closed=false;
    const setFrame=next=>{
        if(closed)return false;
        const frame=visualizerTimeFrame(model,next,digests);if(!frame)return false;
        const groups=panels.map(()=>[]);
        for(const b of frame.objects)groups[b.panel].push(b.object_id);
        for(let i=0;i<panels.length;i++)if(!panels[i].setTimeObjects({scene_sha256:digests[i],objects:groups[i]}))return false;
        index=next;onChange({index,epoch:frame.epoch});return true;
    };
    return {setFrame,index:()=>index,selectObject(panel,event){
        if(closed||event?.scene_sha256!==digests[panel])return false;
        const i=reverse[panel]?.get(event.selected);return i===undefined?false:setFrame(i);
    },dispose(){closed=true;}};
}
