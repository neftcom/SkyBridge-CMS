// SPDX-License-Identifier: MIT
// Only row selection convenience. The server independently revalidates the
// source profile digest, row ordinals, ownership and workspace policy.
export function regionalEvidenceRow(key,total) {
    if(typeof key!=='string'||!Number.isInteger(total)||total<1) return '';
    const match=/^station-(0|[1-9][0-9]{0,2})$/.exec(key);
    if(!match||Number(match[1])>=total) return '';
    return String(Number(match[1])+1);
}
export function regionalCellEvidenceRow(key,total) {
    if(typeof key!=='string'||!Number.isInteger(total)||total<1) return '';
    const match=/^cell-(0|[1-9][0-9]{0,2})$/.exec(key);
    if(!match||Number(match[1])>=total) return '';
    return String(Number(match[1])+1);
}
// Ground-lattice navigator: local drag/wheel draft, one authorized POST
// when the gesture settles. The server validates the viewport and selects
// LOD again; browser scene pixels never become geographic coordinates.
export function regionalViewportTransform(view,columns,rows,factor=1,dx=0,dy=0,ax=0.5,ay=0.5) {
    if(!view||![columns,rows].every(n=>Number.isInteger(n)&&n>=1&&n<=1023)||
       ![factor,dx,dy,ax,ay].every(Number.isFinite)||factor<=0||ax<0||ax>1||ay<0||ay>1) return null;
    const clamp=(n,lo,hi)=>Math.max(lo,Math.min(hi,n));
    const out={};
    for(const [axis,n,shift,pivot] of [['column',columns,dx,ax],['row',rows,dy,ay]]) {
        const a=view[axis+'_start'],b=view[axis+'_end'];
        if(!Number.isInteger(a)||!Number.isInteger(b)||a<0||a>=b||b>n) return null;
        const size=b-a;
        let next=clamp(Math.round(size*factor),1,n);
        if(factor<1&&size>1) next=Math.min(size-1,next);
        if(factor>1&&size<n) next=Math.max(size+1,next);
        const first=clamp(Math.round(a+(size-next)*pivot+shift),0,n-next);
        out[axis+'_start']=first;out[axis+'_end']=first+next;
    }
    return out;
}
// Conservative camera-visible face bounds in the original native lattice.
// This is a display request only; never interpolate coordinates or heights.
// Build a private native-lattice index for the lifetime of one admitted
// scene. The caller must create a new index for any replacement mesh.
export function prepareRegionalFaceViewport(faces,columns,rows) {
    if(![columns,rows].every(n=>Number.isInteger(n)&&n>=2&&n<=1024)||
       !Array.isArray(faces)||faces.length<1||faces.length>1000)return null;
    const bounds=[];
    for(const f of faces){
        if(!Array.isArray(f)||f.length!==3||new Set(f).size!==3)return null;
        let x0=columns,x1=0,y0=rows,y1=0;
        for(const n of f){
            if(!Number.isInteger(n)||n<0||n>=columns*rows)return null;
            const x=n%columns,y=Math.floor(n/columns);
            x0=Math.min(x0,x);x1=Math.max(x1,x);y0=Math.min(y0,y);y1=Math.max(y1,y);
        }
        bounds.push([x0,x1,y0,y1]);
    }
    let previous=null,result=null;
    const rectangle=(x0,x1,y0,y1)=>x0<x1&&y0<y1?{column_start:x0,column_end:x1,row_start:y0,row_end:y1}:null;
    const faceIndex=id=>typeof id==='string'&&/^face-(0|[1-9][0-9]{0,2})$/.test(id)?Number(id.slice(5)):-1;
    return visible=>{
        if(!Array.isArray(visible)||visible.length<1||visible.length>bounds.length)return null;
        // A selected single face must not evict the last camera rectangle.
        if(visible.length===1){const b=bounds[faceIndex(visible[0])];return b?rectangle(...b):null;}
        if(previous&&visible.length===previous.length&&previous.every((id,i)=>visible[i]===id))
            return result?{...result}:null;
        let x0=columns,x1=0,y0=rows,y1=0;const seen=new Set(),ids=[];
        for(const id of visible){
            const i=faceIndex(id),b=bounds[i];if(!b||seen.has(i))return null;
            seen.add(i);ids.push(id);
            x0=Math.min(x0,b[0]);x1=Math.max(x1,b[1]);y0=Math.min(y0,b[2]);y1=Math.max(y1,b[3]);
        }
        previous=ids;result=rectangle(x0,x1,y0,y1);
        return result?{...result}:null;
    };
}
// Stateless callers retain fresh validation of all supplied native faces.
export function regionalVisibleViewport(faces,visible,columns,rows) {
    return prepareRegionalFaceViewport(faces,columns,rows)?.(visible)??null;
}
// Camera navigation is a display hint on the already admitted native lattice.
// A padded visible rectangle admits adjacent cells; zoom-out can expand it.
// Never derive a height, a source id or a geographic coordinate from the camera.
export function regionalCameraViewport(view,visible,columns,rows,before,after) {
    if(![columns,rows].every(n=>Number.isInteger(n)&&n>=2&&n<=1024))return null;
    const nx=columns-1,ny=rows-1;
    const current=regionalViewportTransform(view,nx,ny);
    if(!current)return null;
    const vec=v=>Array.isArray(v)&&v.length===3&&v.every(Number.isFinite);
    const span=o=>o&&vec(o.position)&&vec(o.target)?Math.hypot(...o.position.map((n,i)=>n-o.target[i])):0;
    const a=span(before),b=span(after);
    if(!Number.isFinite(a)||!Number.isFinite(b)||a<=0||b<=0)return null;
    const ratio=b/a,pan=Math.hypot(...after.target.map((n,i)=>n-before.target[i]));
    const full={column_start:0,column_end:nx,row_start:0,row_end:ny};
    // Recover a clipped surface after a significant pan or zoom-out; a
    // rotation with no visible face must not trigger an arbitrary request.
    if(visible===null)return (ratio>=1.15||pan>=a*.05)?full:null;
    const box=regionalViewportTransform(visible,nx,ny);
    if(!box)return null;
    const grown=ratio>=1.15?regionalViewportTransform(current,nx,ny,Math.min(4,ratio)):null;
    const next={};let expand=false,shrink=false;
    for(const [axis,limit] of [['column',nx],['row',ny]]) {
        const lo=axis+'_start',hi=axis+'_end',size=current[hi]-current[lo];
        const margin=Math.max(1,Math.ceil((box[hi]-box[lo])/8));
        next[lo]=Math.max(0,box[lo]-margin);next[hi]=Math.min(limit,box[hi]+margin);
        if(grown){next[lo]=Math.min(next[lo],grown[lo],current[lo]);next[hi]=Math.max(next[hi],grown[hi],current[hi]);}
        expand||=next[lo]<current[lo]||next[hi]>current[hi];
        shrink||=next[hi]-next[lo]<=size*.75;
    }
    return expand||shrink?next:current;
}
// ENU orbit coordinates are display-only and bounded by the renderer's orbit domain.
export function regionalCameraOrbit(raw,center,distance) {
    const vec=v=>Array.isArray(v)&&v.length===3&&v.every(n=>typeof n==='number'&&Number.isFinite(n));
    if(!raw||!vec(raw.position)||!vec(raw.target)||!vec(center)||!Number.isFinite(distance)||distance<=0)return null;
    const norm=(a,b)=>Math.hypot(...a.map((v,i)=>v-b[i]));
    const span=norm(raw.position,raw.target);
    if(span<Math.max(.001,distance/100)*.999||span>distance*8.001||norm(raw.target,center)>distance*2.001)return null;
    return {position:[...raw.position],target:[...raw.target]};
}
export function attachRegionalGroundNavigator(section) {
    const form=section.querySelector('[data-region-navigation-form]')??section.querySelector('#cms-region-form');
    const nav=section.querySelector('[data-region-ground-navigator]');
    const svg=nav?.querySelector('svg'),box=nav?.querySelector('[data-region-ground-box]');
    const label=nav?.querySelector('[data-region-ground-size]');
    const spec=form?.elements.namedItem('region_spec'),input=form?.elements.namedItem('region_viewport');
    const stride=form?.elements.namedItem('region_stride');
    if(!svg||!box||!label||!spec||!input||!stride) return;
    let dims=null,view=null,drag=null,timer=null;
    const stop=()=>{if(timer!==null) clearTimeout(timer);timer=null;};
    const render=()=>{
        if(!view||!dims) return;
        const [nx,ny]=dims;
        box.setAttribute('x',String(100*view.column_start/nx));
        box.setAttribute('y',String(100*(ny-view.row_end)/ny));
        box.setAttribute('width',String(100*(view.column_end-view.column_start)/nx));
        box.setAttribute('height',String(100*(view.row_end-view.row_start)/ny));
        label.textContent=(view.column_end-view.column_start)+' × '+(view.row_end-view.row_start);
    };
    const reset=()=>{
        stop();drag=null;view=null;dims=null;nav.hidden=true;
        try {
            const region=JSON.parse(spec.value).region;
            const nx=region.columns-1,ny=region.rows-1;
            const initial=input.value===''?{column_start:0,column_end:nx,row_start:0,row_end:ny}:JSON.parse(input.value);
            if(!Number.isInteger(region.columns)||!Number.isInteger(region.rows)) return;
            view=regionalViewportTransform(initial,nx,ny);
            if(view===null) return;
            dims=[nx,ny];nav.hidden=false;render();
        } catch {return;}
    };
    const commit=()=>{
        stop();if(!view||!dims) return;
        const next=JSON.stringify(view);
        if(input.value===next&&stride.value==='0') return;
        const event=new CustomEvent('cms:region-viewport-request',{cancelable:true,detail:{viewport:{...view}}});
        if(!form.dispatchEvent(event)){reset();return;}
        input.value=next;stride.value='0';
        form.requestSubmit();
    };
    const equal=(a,b)=>a&&b&&JSON.stringify(a)===JSON.stringify(b);
    spec.addEventListener('input',reset);
    svg.addEventListener('pointerdown',e=>{
        if(!view||!dims||!e.isPrimary||e.button!==0) return;
        stop();e.preventDefault();
        const r=svg.getBoundingClientRect();
        if(r.width<=0||r.height<=0) return;
        drag={id:e.pointerId,x:e.clientX,y:e.clientY,view:{...view},width:r.width,height:r.height};
        svg.setPointerCapture(e.pointerId);
    });
    svg.addEventListener('pointermove',e=>{
        if(!drag||drag.id!==e.pointerId||!dims) return;
        const next=regionalViewportTransform(drag.view,...dims,1,
            (e.clientX-drag.x)*dims[0]/drag.width,-(e.clientY-drag.y)*dims[1]/drag.height);
        if(next){view=next;render();}
    });
    svg.addEventListener('pointerup',e=>{
        if(!drag||drag.id!==e.pointerId) return;
        const changed=!equal(view,drag.view);
        drag=null;if(changed) commit();
    });
    svg.addEventListener('pointercancel',e=>{
        if(!drag||drag.id!==e.pointerId) return;
        view=drag.view;drag=null;render();
    });
    svg.addEventListener('lostpointercapture',e=>{
        if(!drag||drag.id!==e.pointerId) return;
        view=drag.view;drag=null;render();
    });
    svg.addEventListener('wheel',e=>{
        if(!view||!dims||drag||e.deltaY===0||!Number.isFinite(e.deltaY)) return;
        const r=svg.getBoundingClientRect();if(r.width<=0||r.height<=0) return;
        e.preventDefault();
        const clamp=n=>Math.max(0,Math.min(1,n));
        const x=(e.clientX-r.left)*dims[0]/r.width;
        const y=(1-(e.clientY-r.top)/r.height)*dims[1];
        const ax=clamp((x-view.column_start)/(view.column_end-view.column_start));
        const ay=clamp((y-view.row_start)/(view.row_end-view.row_start));
        const next=regionalViewportTransform(view,...dims,e.deltaY<0?0.8:1.25,0,0,ax,ay);
        if(next&&!equal(next,view)){view=next;render();stop();timer=setTimeout(commit,240);}
    },{passive:false});
    form.addEventListener('submit',stop);
    reset();
}
// One immutable result, many time slices. Only presentation changes;
// the summary map, selected cell ids and evidence digests stay untouched.
export function regionalSolarTimeIndex(raw,count) {
    if(typeof raw!=='string'||!/^(0|[1-9][0-9]?)$/.test(raw)||!Number.isInteger(count)||count<1||count>96) return null;
    const i=Number(raw);return i<count?i:null;
}
export function attachRegionalSolarTimeline(section) {
    for(const timeline of section.querySelectorAll('[data-region-solar-timeline]')) {
        const input=timeline.querySelector('[data-region-solar-time]');
        const controls=timeline.querySelector('[data-region-solar-time-controls]');
        const output=timeline.querySelector('[data-region-solar-time-output]');
        const bins=[...timeline.querySelectorAll('[data-region-solar-bin]')];
        if(!input||!controls||!output||bins.length<1||bins.length>96||
            bins.some((b,i)=>b.dataset.regionSolarBin!==String(i))) continue;
        const show=()=>{
            const i=regionalSolarTimeIndex(input.value,bins.length);
            if(i===null) return;
            bins.forEach((b,j)=>{b.hidden=j!==i;});
            output.textContent=bins[i].dataset.sampleTime;
            input.setAttribute('aria-valuetext',output.textContent);
        };
        input.addEventListener('input',show);show();controls.hidden=false;
    }
}
export function attachRegionalSection(section){
    if(section.dataset.regionAttached)return;
    section.dataset.regionAttached='1';
    attachRegionalGroundNavigator(section);
    attachRegionalSolarTimeline(section);
    const input=section.querySelector('[data-region-evidence-rows="profile"]');
    if(input) section.addEventListener('cms:visualizer-selection-group-change',e=>{
        input.value=regionalEvidenceRow(e.detail.key,Number(input.dataset.total));
    });
    const metric=section.querySelector('[data-region-metric]');
    const cells=metric?.querySelector('[data-region-evidence-rows="surface"]');
    const panel=metric?.querySelector('[data-visualizer-panel]');
    if(cells&&panel) panel.addEventListener('cms:visualizer-view-change',e=>{
        if(e.target!==panel||e.detail.scene_sha256!==panel.dataset.sceneSha256) return;
        cells.value=regionalCellEvidenceRow(e.detail.selected,Number(cells.dataset.total));
    });
}
if(typeof document!=='undefined')document.querySelectorAll('[data-region-terrain]').forEach(attachRegionalSection);
