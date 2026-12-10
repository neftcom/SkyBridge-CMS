// SPDX-License-Identifier: MIT
// Metric display of already reviewed section vertices and current celestial
// directions. No DEM acquisition, interpolation, new shadow computation,
// or physical position of a celestial body is inferred from this figure.
import {spatial,validDigest} from './renderer-shared.js';
import {projectAnalysisVector,validPlaneAzimuth} from './analysis-views.js';
import {earthLabelLayout} from './renderer-location.js';
import {sectionDirectionsVisible,replaceObjectChildren} from './analysis-presentation.js';
import {sectionSolarColor,attachSectionSolarTimeline} from './section-solar-timeline.js';

export function metricSectionProjection(point,origin,bearing){
    if(!validPlaneAzimuth(bearing)||!Array.isArray(point)||!Array.isArray(origin)||
        point.length!==3||origin.length!==3||!point.every(Number.isFinite)||!origin.every(Number.isFinite))return null;
    const a=bearing*Math.PI/180,[e,n,u]=point.map((x,i)=>x-origin[i]);
    return [e*Math.sin(a)+n*Math.cos(a),u,e*Math.cos(a)-n*Math.sin(a)].map(x=>Math.abs(x)<1e-10?0:x);
}
export function metricSectionGeometry(model,sectionDigest,bearing){
    if(!validDigest(sectionDigest)||model?.observation?.section_sha256!==sectionDigest||
        !validPlaneAzimuth(bearing)||bearing>=180||bearing%5!==0)return null;
    const local=spatial(model.local,'local-ENU-m'),origin=local.points.get('observer');
    if(!origin)return null;
    const samples=new Map();
    for(const [id,p] of local.points)if(/^section-point-[0-9]+$/.test(id)){
        const v=metricSectionProjection(p,origin,bearing);
        if(!v||Math.hypot(...v)>2e7||samples.size>=33||Number(id.slice('section-point-'.length))>32)return null;
        samples.set(id,v);
    }
    const paths=[],used=new Set();
    for(const p of model.local.paths)if(/^terrain-section-[0-9]+$/.test(p.id)){
        if(p.points.length<2||p.points.some(id=>!samples.has(id)||used.has(id)))return null;
        // The server splits runs at missing sample indices. Reject any
        // attempt to silently connect across missing terrain observations.
        const indices=p.points.map(id=>Number(id.slice('section-point-'.length)));
        if(indices.some((n,i)=>i>0&&n!==indices[i-1]+1))return null;
        for(const id of p.points)used.add(id);
        paths.push({id:p.id,points:p.points.map(id=>samples.get(id))});
    }
    if(!samples.size)return null;
    return {origin,samples,paths,local};
}
export function metricSectionExtent(samples){
    const points=[...samples.values()];
    if(!points.length||points.some(p=>!Array.isArray(p)||p.length!==3||!p.every(Number.isFinite)))return null;
    // One metric scale; retain the observer at the centre, including
    // cases with all known terrain above/below or on only one side.
    const extent=Math.max(1,...points.flatMap(p=>[Math.abs(p[0]),Math.abs(p[1])*1.5]));
    return {x:extent*1.12,y:extent*1.12*170/255};
}
export function clipSectionDirection(vector,extent){
    if(!Array.isArray(vector)||vector.length!==3||!vector.every(Number.isFinite)||
        Math.hypot(...vector)>1.000001||!extent||![extent.x,extent.y].every(x=>Number.isFinite(x)&&x>0))return null;
    const [a,u]=vector;
    if(Math.hypot(a,u)<1e-10)return null; // exactly perpendicular to plane
    const t=Math.min(a===0?Infinity:extent.x/Math.abs(a),u===0?Infinity:extent.y/Math.abs(u));
    return [a*t,u*t];
}
const NS='http://www.w3.org/2000/svg',cx=320,cy=220;
function element(doc,tag,attributes={},text=null){
    const node=doc.createElementNS(NS,tag);
    for(const [k,v] of Object.entries(attributes))node.setAttribute(k,String(v));
    if(text!==null)node.textContent=text;
    return node;
}
function render(svg,section,rows,extent,selected,showRays,format,bearing,observerLabel,shadow=null){
    const doc=svg.ownerDocument,nodes=[],scale=255/extent.x;
    const xy=p=>[cx+p[0]*scale,cy-p[1]*scale];
    const add=(tag,attrs,text)=>nodes.push(element(doc,tag,attrs,text));
    add('rect',{x:65,y:50,width:510,height:340,fill:'none',stroke:'#9baab7','stroke-width':1});
    for(const v of [-1,-.5,0,.5,1]){
        const x=cx+v*255,y=cy-v*170;
        add('line',{x1:x,y1:50,x2:x,y2:390,stroke:'#94a3b8','stroke-opacity':v===0?.85:.22});
        add('line',{x1:65,y1:y,x2:575,y2:y,stroke:'#94a3b8','stroke-opacity':v===0?.85:.22});
        add('text',{x,y:410,'text-anchor':'middle'},format.format(v*extent.x));
        add('text',{x:60,y:y+4,'text-anchor':'end'},format.format(v*extent.y));
    }
    add('text',{x:320,y:435,'text-anchor':'middle'},'A (m) · '+bearing+'° / '+(bearing+180)+'°');
    add('text',{x:65,y:34,'text-anchor':'start'},'U (m)');
    for(const path of section.paths)add('polyline',{'data-section-trace':path.id,points:path.points.map(p=>xy(p).map(v=>v.toFixed(3)).join(',')).join(' '),
        fill:'none',stroke:'#16837a','stroke-width':2.5});
    for(const [id,p] of section.samples){
        const [x,y]=xy(p),state=shadow?.points.get(id),color=sectionSolarColor(state);
        add('circle',{'data-section-sample':id,...(color?{'data-section-shadow-state':state}:{}),cx:x,cy:y,r:color?5:3,fill:color??'#16837a',stroke:'#fff','stroke-width':1});
    }
    // Brackets delimit adjacent opposite sampled states only. No surface
    // segment between those points is classified as light or shadow.
    for(const [a,b] of shadow?.boundaries??[]){
        if(!section.samples.has(a)||!section.samples.has(b))continue;
        const x=xy(section.samples.get(a))[0],z=xy(section.samples.get(b))[0];
        add('path',{'data-section-shadow-boundary':'',d:`M${x} 377V386H${z}V377`,fill:'none',stroke:'#9a3412','stroke-width':1.7,'stroke-dasharray':'3 2'});
    }
    const endpoints=[];
    if(showRays)for(const r of rows){
        const p=clipSectionDirection(r.vector,extent);if(!p)continue;
        const [x,y]=xy(p);endpoints.push({...r,x,y});
    }
    const offsets=earthLabelLayout(endpoints.map(r=>({id:r.id,x:r.x,y:r.y,width:Math.min(190,r.label.length*7+12),height:18})),640,440);
    for(const r of endpoints){
        const active=r.id===selected,offset=offsets.get(r.id)??[0,-12],g=element(doc,'g',{'data-section-object':r.id,role:'button',
            tabindex:0,'aria-label':r.label,'aria-pressed':String(active)});
        g.append(element(doc,'line',{x1:cx,y1:cy,x2:r.x,y2:r.y,stroke:active?'#f59e0b':r.color,'stroke-width':active?3:1.75,'stroke-dasharray':'7 4'}));
        if(shadow&&r.body==='sun'){
            const dx=r.x-cx,dy=r.y-cy,l=Math.hypot(dx,dy),ux=dx/l,uy=dy/l,x=cx+.25*dx,y=cy+.25*dy;
            // Incoming arrow on the existing projected direction; it is
            // not a ray/terrain intersection or an in-plane solar path.
            g.append(element(doc,'path',{'data-section-solar-incoming':'',d:`M${x+ux*12-uy*5} ${y+uy*12+ux*5}L${x} ${y}L${x+ux*12+uy*5} ${y+uy*12-ux*5}`,
                fill:'none',stroke:r.color,'stroke-width':2.5}));
        }
        g.append(element(doc,'circle',{cx:r.x,cy:r.y,r:4,fill:r.color,stroke:'#fff','stroke-width':1}));
        g.append(element(doc,'text',{x:r.x+offset[0],y:r.y+offset[1]-2,'text-anchor':'middle',
            'paint-order':'stroke',stroke:'#fff','stroke-width':3,fill:'#243746'},r.label));
        nodes.push(g);
    }
    const person=element(doc,'g',{transform:'translate(320 220)','aria-label':observerLabel});
    for(const [stroke,width] of [['#fff',6],['#c2410c',3]])person.append(element(doc,'path',{d:'M0 -16V-8 M-6 -12L0 -16 6 -12 M0 -8L-5 0 M0 -8L5 0',
        fill:'none',stroke,'stroke-width':width,'stroke-linecap':'round','stroke-linejoin':'round'}));
    person.append(element(doc,'circle',{cx:0,cy:-21,r:3.5,fill:'#c2410c',stroke:'#fff','stroke-width':1.5}));nodes.push(person);
    replaceObjectChildren(svg,nodes,'data-section-object');
}
export function attachSectionOverlay(root,models,localAdapter,select,signal,timeline=null){
    const host=root.querySelector('[data-section-overlay]');
    if(!host)return null;
    const missing=root.querySelector('[data-section-overlay-missing]'),svg=host.querySelector('[data-section-overlay-svg]'),
        table=root.querySelector('[data-section-rays-data]'),toggle=root.querySelector('input[data-section-ray-toggle]'),
        tab=root.querySelector('[data-result-tab="section-rays"]');
    const publish=ready=>{
        if(tab)tab.disabled=!ready;
        root.dispatchEvent(new Event('veda:section-availability'));
    };
    const rawBearing=host.dataset.sectionBearing;
    const bearing=/^(?:0|[1-9][0-9]{0,2})$/.test(rawBearing??'')?Number(rawBearing):NaN;
    const section=metricSectionGeometry(models,host.dataset.sectionDigest,bearing);
    const extent=section&&metricSectionExtent(section.samples),radius=Number(models.observation?.display_radius_m);
    if(!section||!extent||!svg||!table||!toggle||!Number.isFinite(radius)||radius<=0){
        if(missing)missing.hidden=false;
        host.hidden=true;svg?.replaceChildren();table?.replaceChildren();publish(false);return null;
    }
    host.hidden=false;if(missing)missing.hidden=true;
    const labels=new Map(models.legend.map(v=>[v.id,v.label])),samples=new Map(models.samples.map(s=>[s.object_id,s]));
    const number=new Intl.NumberFormat(root.lang||document.documentElement.lang||'en',{maximumFractionDigits:6,useGrouping:false});
    const metres=new Intl.NumberFormat(root.lang||document.documentElement.lang||'en',{maximumFractionDigits:2,useGrouping:false});
    let solar=null;
    const draw=()=>{
        if(signal.aborted||root.dataset.activeView!=='terrain')return;
        const rows=[];
        for(const id of localAdapter.timeObjects()){
            const s=samples.get(id),point=section.local.points.get(id);
            if(!s||!point)continue;
            const vector=projectAnalysisVector(point,section.origin,radius,'custom',bearing);
            if(vector)rows.push({id,body:s.body,vector,label:labels.get(s.body)??s.body,color:section.local.appearance.point(id).color});
        }
        const selected=localAdapter.selected();
        render(svg,section,rows,extent,selected,sectionDirectionsVisible(localAdapter.spatialLayers(),toggle.checked),metres,bearing,root.dataset.observerLabel||'Observer',solar?.update()??null);
        const doc=table.ownerDocument,trs=[];
        for(const r of rows){
            const tr=doc.createElement('tr'),td=doc.createElement('td'),b=doc.createElement('button');
            b.type='button';b.dataset.sectionSelect=r.id;b.textContent=r.label;
            b.setAttribute('aria-pressed',String(r.id===selected));td.append(b);tr.append(td);
            for(const x of r.vector){const cell=doc.createElement('td');cell.textContent=number.format(x);tr.append(cell);}
            trs.push(tr);
        }
        replaceObjectChildren(table,trs,'data-section-select');
    };
    solar=attachSectionSolarTimeline(root,models,section,bearing,timeline,signal,draw);
    const choose=e=>{
        const target=e.target.closest?.('[data-section-object],[data-section-select]'),id=target?.dataset.sectionObject??target?.dataset.sectionSelect;
        if(id&&samples.has(id)&&localAdapter.timeObjects().includes(id))select(id);
    };
    svg.addEventListener('click',choose,{signal});
    svg.addEventListener('keydown',e=>{if((e.key==='Enter'||e.key===' ')&&e.target.closest?.('[data-section-object]')){e.preventDefault();choose(e);}},{signal});
    table.addEventListener('click',choose,{signal});toggle.addEventListener('change',draw,{signal});
    for(const event of ['veda:timeline','veda:selection','veda:analysis-view','veda:spatial-presentation'])root.addEventListener(event,draw,{signal});
    signal.addEventListener('abort',()=>{host.hidden=true;},{once:true});
    draw();publish(true);
    return {update:draw,bearing,sectionDigest:host.dataset.sectionDigest};
}
