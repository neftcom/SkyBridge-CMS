// SPDX-License-Identifier: MIT
// One admitted lattice, shared by camera, plan and native analysis views.
// This only chooses display rectangles; Position selects the actual stride.
import {regionalViewportTransform,regionalVisibleViewport} from '../../assets/core/terrain-region-selection.js';
import {solarWindowPlan} from './terrain-solar-windows.js';
import {viewportFaceBounds} from './viewport-transport.js';
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const same=(a,b)=>JSON.stringify(a)===JSON.stringify(b);
const area=v=>(v.column_end-v.column_start)*(v.row_end-v.row_start);
const within=(a,b)=>a.column_start>=b.column_start&&a.column_end<=b.column_end&&a.row_start>=b.row_start&&a.row_end<=b.row_end;
const integer=(n,min,max)=>Number.isSafeInteger(n)&&n>=min&&n<=max;
export function terrainDetailPacket(models){
    const p=models?.terrain_detail,s=models?.observation?.terrain_surface,m=models?.native_terrain_metrics;
    if(p?.format!==1||!s||!m||!digest(p.plan_sha256)||p.plan_sha256!==m.plan_sha256||
        !digest(p.dataset_sha256)||p.dataset_sha256!==s.dataset_sha256||p.dataset_sha256!==m.dataset_sha256||
        !digest(p.source_sha256)||p.source_sha256!==s.source_sha256||p.source_sha256!==m.source_sha256||
        p.source_sha256!==models.local?.surface?.source_sha256||p.source_sha256!==models.earth?.surface?.source_sha256||
        !digest(p.observation_sha256)||p.observation_sha256!==models.binding?.observation_sha256||
        !integer(p.region?.columns,2,1024)||!integer(p.region?.rows,2,1024)||
        !integer(p.stride,1,1024)||p.stride!==s.stride||!integer(p.faces,1,1000)||p.faces!==s.faces||
        !integer(p.represented_cells,0,1046529)||p.represented_cells!==s.represented_cells||
        !integer(p.omitted_cells,0,1046529)||p.omitted_cells!==s.omitted_cells||
        !integer(p.total_cells,1,1046529)||p.represented_cells+p.omitted_cells!==p.total_cells||
        p.total_cells!==m.total_cells||!same(p.viewport,m.viewport))return null;
    const v=regionalViewportTransform(p.viewport,p.region.columns-1,p.region.rows-1);
    if(!v||!same(v,p.viewport)||area(v)!==p.total_cells)return null;
    if(p.solar!==null){
        const q=p.solar,solar=models.native_terrain_solar;
        if(!q||!solar||solar.plan_sha256!==p.plan_sha256||solar.dataset_sha256!==p.dataset_sha256||
            solar.source_sha256!==p.source_sha256||solar.observation_sha256!==p.observation_sha256||!same(solar.viewport,p.viewport)||
            !['frames','duration','both'].includes(q.mode)||q.mode!==solar.mode||
            q.start_utc!==solar.start_utc||q.end_utc_exclusive!==solar.end_utc_exclusive||
            q.step_seconds!==solar.step_seconds||!same(q.epochs,solar.epochs)||
            !same(q.epochs,models.timeline?.frames?.map(f=>f.epoch))||
            !Array.isArray(q.distances_m)||!q.distances_m.length||q.distances_m.length>128||
            q.distances_m.some((d,i)=>typeof d!=='string'||d.trim()!==d||!d||!Number.isFinite(Number(d))||
                Number(d)<1||Number(d)>500000||(i&&Number(d)<=Number(q.distances_m[i-1])))||
            (solar.state==='ready'&&!same(q.distances_m,solar.distances_m)))return null;
    }else if(models.native_terrain_solar)return null;
    return p;
}
export function terrainDetailFits(packet,view){
    if(!packet||!view||!same(view,regionalViewportTransform(view,packet.region.columns-1,packet.region.rows-1)))return false;
    const count=area(view);
    return count<=256&&(packet.solar===null||!!solarWindowPlan({...packet.solar,viewport:view,total_cells:count}));
}
export function terrainDetailCandidate(packet,visible=null,pivot=null){
    if(!packet)return null;
    const v=packet.viewport,r=packet.region;
    let box=visible&&regionalViewportTransform(visible,r.columns-1,r.rows-1);
    if(box){
        box={column_start:Math.max(v.column_start,box.column_start),column_end:Math.min(v.column_end,box.column_end),
            row_start:Math.max(v.row_start,box.row_start),row_end:Math.min(v.row_end,box.row_end)};
        if(box.column_start>=box.column_end||box.row_start>=box.row_end)box=null;
    }
    if(!box)box=v;
    if(terrainDetailFits(packet,box))return {...box};
    const width=box.column_end-box.column_start,height=box.row_end-box.row_start;
    let w=width,h=height;
    // Keep the focus inside the current admitted rectangle. No new
    // geographic coordinates or terrain are inferred from display pixels.
    const cx=Number.isFinite(pivot?.column)?Math.max(box.column_start,Math.min(box.column_end,pivot.column)):(box.column_start+box.column_end)/2;
    const cy=Number.isFinite(pivot?.row)?Math.max(box.row_start,Math.min(box.row_end,pivot.row)):(box.row_start+box.row_end)/2;
    const cap=Math.min(1,Math.sqrt(256/(w*h)));
    w=Math.max(1,Math.floor(w*cap));h=Math.max(1,Math.floor(h*cap));
    const at=(lo,hi,size,centre)=>Math.max(lo,Math.min(hi-size,Math.floor(centre-size/2)));
    for(let i=0;i<64;i++){
        const c=at(box.column_start,box.column_end,w,cx),row=at(box.row_start,box.row_end,h,cy);
        const next={column_start:c,column_end:c+w,row_start:row,row_end:row+h};
        if(terrainDetailFits(packet,next))return next;
        if(w===1&&h===1)return null;
        if(w>1)w=Math.max(1,Math.floor(w*.8));
        if(h>1)h=Math.max(1,Math.floor(h*.8));
    }
    return null;
}
// An inward camera gesture may select a smaller calculation-ready
// rectangle. Panning and zooming out must never snap back to fine detail.
export function terrainDetailCameraCandidate(packet,proposal,before,after){
    if(!packet||!proposal||!same(proposal,regionalViewportTransform(proposal,packet.region.columns-1,packet.region.rows-1)))return proposal;
    const span=o=>Array.isArray(o?.position)&&Array.isArray(o?.target)&&o.position.length===3&&o.target.length===3&&
        [...o.position,...o.target].every(Number.isFinite)?Math.hypot(...o.position.map((n,i)=>n-o.target[i])):0;
    const a=span(before),b=span(after);
    if(!(a>0&&b>0&&b/a<=.8)||!within(proposal,packet.viewport)||area(proposal)>=area(packet.viewport)||terrainDetailFits(packet,proposal))return proposal;
    return terrainDetailCandidate(packet,proposal)??proposal;
}
export function terrainDetailNavigate(packet,action){
    if(!packet)return null;
    const v=packet.viewport,nx=packet.region.columns-1,ny=packet.region.rows-1;
    if(action==='reset')return {column_start:0,column_end:nx,row_start:0,row_end:ny};
    if(!['zoom-in','zoom-out','left','right','up','down'].includes(action))return null;
    // Match the existing server form navigator exactly, including rounding.
    const out={};
    for(const [axis,n,minus,plus] of [['column',nx,'left','right'],['row',ny,'down','up']]){
        const a=v[axis+'_start'],size=v[axis+'_end']-a;
        let lo=a,next=size;
        if(action==='zoom-in')next=Math.max(1,Math.floor(size*.8));
        if(action==='zoom-out')next=Math.min(n,Math.max(size+1,Math.ceil(size*1.25)));
        if(next!==size)lo+=Math.floor((size-next)/2);
        if(action===minus)lo-=Math.max(1,Math.ceil(size*.15));
        if(action===plus)lo+=Math.max(1,Math.ceil(size*.15));
        lo=Math.max(0,Math.min(n-next,lo));out[axis+'_start']=lo;out[axis+'_end']=lo+next;
    }
    return out;
}
export function attachTerrainDetail(root,models,adapter,plan,signal){
    const host=root.querySelector('[data-terrain-detail]');
    if(!host||signal.aborted)return null;
    const p=terrainDetailPacket(models),scope=root.closest('[data-veda-observer]'),
        form=scope?.querySelector('[data-region-navigation-form]'),controls=scope?.querySelector('[data-region-navigation-controls]'),
        mount=host.querySelector('[data-terrain-detail-navigation]'),summary=host.querySelector('[data-terrain-detail-summary]'),
        status=host.querySelector('[data-terrain-detail-status]'),refine=host.querySelector('[data-terrain-detail-refine]'),
        density=host.querySelector('[data-terrain-map-density-choice]'),densityLabel=host.querySelector('[data-terrain-density-control]'),
        camera=scope?.querySelector('[data-region-camera-fit]');
    const field=form?.elements.namedItem('region_viewport'),spec=form?.elements.namedItem('region_spec'),stride=form?.elements.namedItem('region_stride');
    if(!p||!form?.id||!controls||!mount||!summary||!status||!refine||!density||!densityLabel||!field||!spec||!stride||!camera)return null;
    let faces=null;
    try{
        const r=JSON.parse(spec.value).region;
        if(r.columns!==p.region.columns||r.rows!==p.region.rows||form.elements.namedItem('sky_region_plan')?.value!==p.plan_sha256||
            !same(JSON.parse(field.value),p.viewport)||camera.dataset.sourceSha256!==p.source_sha256)return null;
        faces=JSON.parse(camera.dataset.regionCameraFit);
        if(!Array.isArray(faces)||faces.length!==p.faces)return null;
        if(!viewportFaceBounds(faces,r,p.viewport,p.stride))return null;
    }catch{return null;}
    const home=controls.parentNode,after=controls.nextSibling;
    const buttons=[...controls.querySelectorAll('button[name="region_navigation"]')];
    for(const button of buttons)button.setAttribute('form',form.id);
    mount.append(controls);
    const physical=()=>JSON.stringify([...new FormData(form)].filter(([k])=>!k.startsWith('veda_evidence_')&&!k.startsWith('veda_display_')&&!['region_viewport','region_stride','region_camera_state','region_camera_auto','sky_section_time'].includes(k)));
    const initial=physical();let stale=false,submitting=false,observer=null;
    const candidate=()=>{
        let visible=null,pivot=null;
        if(root.dataset.activeView==='ground'&&(plan?.view()?.zoom??0)>0)
            visible=regionalVisibleViewport(faces,plan.visibleFaces(),p.region.columns,p.region.rows);
        else if(root.dataset.activeView==='sphere'&&!root.querySelector('[data-spatial-panel="'+(root.dataset.initialView==='unified'?'earth':'local')+'"]')?.hidden&&adapter.spatialLayers?.().terrain)
            visible=regionalVisibleViewport(faces,adapter.visibleSurfaceFaces(),p.region.columns,p.region.rows);
        const id=adapter.selected();
        if(/^face-(0|[1-9][0-9]{0,2})$/.test(id??'')){
            const selected=regionalVisibleViewport(faces,[id],p.region.columns,p.region.rows);
            if(selected)pivot={column:(selected.column_start+selected.column_end)/2,row:(selected.row_start+selected.row_end)/2};
        }
        return terrainDetailCandidate(p,visible,pivot);
    };
    const sync=()=>{
        if(signal.aborted)return;
        const view=root.dataset.activeView||'sphere',active=['sphere','ground','gradients','solar'].includes(view);
        host.hidden=!active;densityLabel.hidden=!['gradients','solar'].includes(view);
        const busy=submitting||camera.getAttribute('aria-busy')==='true';
        stale||=physical()!==initial;
        const fit=terrainDetailFits(p,p.viewport),next=candidate();
        summary.textContent=(p.stride===1?host.dataset.native:host.dataset.overview+' · '+p.stride)+' · '+p.represented_cells+' / '+p.total_cells;
        status.textContent=stale?host.dataset.stale:busy?host.dataset.busy:!fit?host.dataset.budget:
            p.omitted_cells?host.dataset.cells+': '+p.represented_cells+' / '+p.total_cells:'';
        controls.inert=stale||busy;
        refine.disabled=stale||busy||!next||same(next,p.viewport);
        for(const b of buttons){const next=terrainDetailNavigate(p,b.value);b.disabled=stale||busy||!next||same(next,p.viewport);}
    };
    const request=view=>{
        if(!view||!same(view,regionalViewportTransform(view,p.region.columns-1,p.region.rows-1))||signal.aborted||stale||submitting||camera.getAttribute('aria-busy')==='true'||physical()!==initial||same(view,p.viewport))return false;
        if(!form.reportValidity())return false;
        const event=new CustomEvent('cms:region-viewport-request',{cancelable:true,detail:{viewport:view}});
        if(!form.dispatchEvent(event)){sync();return true;}
        field.value=JSON.stringify(view);stride.value='0';form.requestSubmit();return true;
    };
    for(const b of buttons)b.addEventListener('click',e=>{e.preventDefault();request(terrainDetailNavigate(p,b.value));},{signal});
    refine.addEventListener('click',()=>request(candidate()),{signal});
    density.value=root.dataset.nativeMapDensity==='cells'?'cells':'fit';
    const grids=[...root.querySelectorAll('[data-gradient-scroll]>svg,[data-solar-map-scroll]>svg')];
    const densitySync=()=>{
        for(const svg of grids){
            const w=svg.viewBox.baseVal.width,screen=svg.getBoundingClientRect().width;
            const cell=svg.closest('[data-solar-map-scroll]')?52:40;
            svg.dataset.cellLabels=w>0&&screen>0&&screen*cell/w<24?'compact':'full';
        }
    };
    const densityObserver=new ResizeObserver(densitySync);for(const svg of grids)densityObserver.observe(svg);
    const applyDensity=()=>{root.dataset.nativeMapDensity=density.value;densitySync();};
    density.addEventListener('change',applyDensity,{signal});applyDensity();
    const onForm=e=>{if(e.target.name==='sky_section_time')stale=true;sync();};
    for(const event of ['input','change'])form.addEventListener(event,onForm,{signal});
    form.addEventListener('submit',()=>{submitting=true;sync();},{signal});
    for(const event of ['veda:analysis-view','veda:selection','veda:terrain-plan-view'])root.addEventListener(event,sync,{signal});
    observer=new MutationObserver(sync);observer.observe(camera,{attributes:true,attributeFilter:['aria-busy']});
    signal.addEventListener('abort',()=>{
        observer?.disconnect();densityObserver.disconnect();host.hidden=true;controls.inert=false;
        for(const button of buttons){button.removeAttribute('form');button.disabled=false;}
        if(home.isConnected)home.insertBefore(controls,after?.parentNode===home?after:null);
    },{once:true});
    sync();return {candidate,request};
}
