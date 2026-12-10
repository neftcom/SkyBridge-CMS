// SPDX-License-Identifier: MIT
// Orthographic display of the existing observer-centred ENU directions.
// This is a projection of the validated scene, not an ephemeris, a second
// coordinate engine, a physical distance or an intersection with terrain.
import {spatial,spatialObjectVisible} from './renderer-shared.js';
import {earthLabelLayout,spatialLabelInk} from './renderer-location.js';
import {syncAnalysisLayerToolbar,replaceObjectChildren} from './analysis-presentation.js';

export const analysisAxes=Object.freeze({
    horizontal:Object.freeze({indices:Object.freeze([0,1,2]),labels:Object.freeze(['E','N','U'])}),
    meridian:Object.freeze({indices:Object.freeze([1,2,0]),labels:Object.freeze(['N','U','E'])}),
    vertical:Object.freeze({indices:Object.freeze([0,2,1]),labels:Object.freeze(['E','U','N'])}),
    custom:Object.freeze({labels:Object.freeze(['A','U','R'])})
});
export function validPlaneAzimuth(value){
    return typeof value==='number'&&Number.isInteger(value)&&value>=0&&value<360;
}
export function projectAnalysisVector(point,origin,radius,view,azimuth=45){
    const axes=Object.hasOwn(analysisAxes,view)?analysisAxes[view]:null;
    if(!axes||!Array.isArray(point)||!Array.isArray(origin)||point.length!==3||origin.length!==3||
        !point.every(Number.isFinite)||!origin.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return null;
    const values=point.map((x,i)=>(x-origin[i])/radius);
    if(!values.every(Number.isFinite)||Math.hypot(...values)>1.000001)return null;
    // A is the horizontal direction clockwise from geodetic north;
    // R is the horizontal normal 90 degrees clockwise from A.
    if(view==='custom'&&!validPlaneAzimuth(azimuth))return null;
    const a=azimuth*Math.PI/180,[e,n,u]=values;
    const projected=view==='custom'?[e*Math.sin(a)+n*Math.cos(a),u,e*Math.cos(a)-n*Math.sin(a)]:axes.indices.map(i=>values[i]);
    return projected.map(x=>Math.abs(x)<1e-12?0:x);
}
const NS='http://www.w3.org/2000/svg',center=260,scale=210;
const xy=p=>[center+scale*p[0],center-scale*p[1]];
function svgNode(doc,tag,attributes={},text=null){
    const node=doc.createElementNS(NS,tag);
    for(const [k,v] of Object.entries(attributes))node.setAttribute(k,String(v));
    if(text!==null)node.textContent=text;
    return node;
}
function drawPlane(svg,view,rows,paths,selected,observerLabel,{rays=false,aspects=[]}={}){
    const doc=svg.ownerDocument,axes=analysisAxes[view],nodes=[];
    const add=(tag,attrs,text)=>nodes.push(svgNode(doc,tag,attrs,text));
    add('circle',{cx:center,cy:center,r:scale,fill:'none',stroke:'#9baab7','stroke-width':1});
    for(const r of [.25,.5,.75])add('circle',{cx:center,cy:center,r:scale*r,fill:'none',stroke:'#9baab7','stroke-opacity':.3});
    for(const i of [0,1]){
        const a=i===0?[center-scale,center,center+scale,center]:[center,center-scale,center,center+scale];
        add('line',{x1:a[0],y1:a[1],x2:a[2],y2:a[3],stroke:'#8294a0','stroke-width':1});
    }
    for(const [x,y,t] of [[center+scale+7,center+4,'+'+axes.labels[0]],[center-scale-7,center+4,'−'+axes.labels[0]],
        [center,center-scale-12,'+'+axes.labels[1]],[center,center+scale+20,'−'+axes.labels[1]]])
        add('text',{x,y,'text-anchor':x>center?'start':x<center?'end':'middle'},t);
    for(const path of paths){
        if(path.points.length<2)continue;
        add('polyline',{points:path.points.map(p=>xy(p).map(v=>v.toFixed(3)).join(',')).join(' '),
            fill:'none',stroke:path.color,'stroke-width':Math.max(1,path.width*.65),'stroke-opacity':.8});
    }
    const visible=rows.filter(r=>r.visible);
    const visibleById=new Map(visible.map(r=>[r.id,r]));
    if(rays)for(const r of visible){
        const [x,y]=xy(r.vector);
        add('line',{'data-plane-ray':r.id,x1:center,y1:center,x2:x,y2:y,stroke:r.color,'stroke-opacity':.6,'stroke-width':1.25});
    }
    // Aspect links connect only the accepted, currently displayed samples;
    // their projected angle is not a new measurement of an aspect.
    for(const a of aspects){
        const first=visibleById.get(a.a),second=visibleById.get(a.b);
        if(!first||!second)continue;
        const [x1,y1]=xy(first.vector),[x2,y2]=xy(second.vector);
        add('line',{'data-plane-aspect':a.a+':'+a.b,x1,y1,x2,y2,stroke:'#a855f7','stroke-opacity':.8,'stroke-width':1.8,'stroke-dasharray':'5 3'});
    }
    // Same visual anchor as the 3D views, at the exact projected origin.
    const person=svgNode(doc,'g',{transform:'translate(260 260)','aria-label':observerLabel});
    for(const [stroke,width] of [['#fff',6],['#c2410c',3]])
        person.append(svgNode(doc,'path',{d:'M0 -16V-8 M-6 -12L0 -16 6 -12 M0 -8L-5 0 M0 -8L5 0',
            fill:'none',stroke,'stroke-width':width,'stroke-linecap':'round','stroke-linejoin':'round'}));
    person.append(svgNode(doc,'circle',{cx:0,cy:-21,r:3.5,fill:'#c2410c',stroke:'#fff','stroke-width':1.5}));
    nodes.push(person);
    const labels=visible.map(r=>{const [x,y]=xy(r.vector);return {id:r.id,x,y,width:Math.min(190,r.label.length*7+12),height:18};});
    const offsets=earthLabelLayout([{id:'observer',x:center,y:center,width:Math.min(190,observerLabel.length*7+12),height:18},...labels],520,520);
    for(const r of visible){
        const [x,y]=xy(r.vector),offset=offsets.get(r.id)??[0,-12],active=r.id===selected;
        const g=svgNode(doc,'g',{'data-plane-object':r.id,role:'button',tabindex:'0','aria-label':r.label,
            'aria-pressed':String(active)});
        g.append(svgNode(doc,'circle',{cx:x,cy:y,r:active?7:4,fill:r.color,stroke:active?'#f59e0b':'#fff','stroke-width':active?3:1.5}));
        if(Math.hypot(...offset)>22)g.append(svgNode(doc,'line',{x1:x,y1:y,x2:x+offset[0],y2:y+offset[1],stroke:r.color,'stroke-width':1}));
        g.append(svgNode(doc,'text',{x:x+offset[0],y:y+offset[1]-2,'text-anchor':'middle',
            'paint-order':'stroke',stroke:'#fff','stroke-width':3,fill:spatialLabelInk(r.color)},r.label));
        nodes.push(g);
    }
    replaceObjectChildren(svg,nodes,'data-plane-object');
}

export function attachAnalysisViews(root,models,panels,results,presentation,select,signal){
    const bar=root.querySelector('[data-view-tabs]');
    if(!bar)return null;
    const tabs=[...bar.querySelectorAll('[data-view-tab]')];
    const sections=new Map([...root.querySelectorAll('[data-view-panel]')].map(p=>[p.dataset.viewPanel,p]));
    const plane=sections.get('plane'),svg=plane?.querySelector('[data-plane-svg]'),title=plane?.querySelector('[data-plane-title]');
    const data=root.querySelector('[data-plane-data]');
    const headings=['x','y','normal'].map(k=>root.querySelector('[data-plane-'+k+']'));
    if(!svg||!title||!data||headings.some(x=>!x)||!sections.has('sphere')||!results||
        !tabs.length||new Set(tabs.map(t=>t.dataset.viewTab)).size!==tabs.length||
        tabs.some(t=>!Object.hasOwn(analysisAxes,t.dataset.viewTab)&&!sections.has(t.dataset.viewTab)))
        throw Error('Invalid analysis workspace');
    const local=spatial(models.local,'local-ENU-m'),origin=local.points.get('observer'),radius=Number(models.observation?.display_radius_m);
    if(!origin||!Number.isFinite(radius)||radius<=0)throw Error('Missing observation plane origin');
    const names=new Map(models.legend.map(v=>[v.id,v.label]));
    const samples=new Map(models.samples.map(s=>[s.object_id,s]));
    const format=new Intl.NumberFormat(root.lang||document.documentElement.lang||'en',{maximumFractionDigits:6,useGrouping:false});
    const toolbar=root.querySelector('[data-layer-toolbar]'),settings=plane.querySelector('[data-custom-plane-settings]'),
        angleInput=plane.querySelector('input[data-plane-azimuth]'),angleOutput=plane.querySelector('[data-plane-azimuth-value]'),
        exact=plane.querySelector('input[data-plane-azimuth-exact]'),rayToggle=root.querySelector('[data-plane-rays]'),
        presets=[...plane.querySelectorAll('button[data-plane-preset]')],
        sectionPreset=plane.querySelector('button[data-plane-section-bearing]');
    if(!settings||!angleInput||!angleOutput||!exact||!rayToggle||presets.length!==4)throw Error('Missing plane presentation controls');
    let active=null,azimuth=Number(root.dataset.savedPlaneAzimuth??45);
    if(!validPlaneAzimuth(azimuth))azimuth=45;
    const syncAngle=()=>{
        angleInput.value=exact.value=String(azimuth);
        angleOutput.textContent=String(azimuth)+'° / '+String((azimuth+180)%360)+'°';
        root.dataset.savedPlaneAzimuth=String(azimuth);
        for(const b of presets)b.setAttribute('aria-pressed',String(Number(b.dataset.planePreset)===azimuth));
        if(sectionPreset)sectionPreset.setAttribute('aria-pressed',String(Number(sectionPreset.dataset.planeSectionBearing)===azimuth));
    };
    syncAngle();
    const syncToolbar=()=>{
        const section=root.querySelector('[data-section-overlay]');
        syncAnalysisLayerToolbar(toolbar,active,!!section&&!section.hidden,presentation.snapshot().mode);
    };
    const draw=()=>{
        if(!Object.hasOwn(analysisAxes,active)||signal.aborted)return;
        const axes=analysisAxes[active],mask=presentation.snapshot().layers,ids=new Set(panels[1].timeObjects());
        const projected=new Map();
        for(const [id,p] of local.points){
            if(local.layerOf(id)==='terrain')continue;
            const v=projectAnalysisVector(p,origin,radius,active,azimuth);
            if(v)projected.set(id,v);
        }
        const rows=[];
        for(const id of ids){
            const sample=samples.get(id),vector=projected.get(id);
            if(!sample||!vector)continue;
            rows.push({id,vector,label:names.get(sample.body)??sample.body,color:local.appearance.point(id).color,
                visible:spatialObjectVisible(id,mask,ids,local.layerOf)});
        }
        const paths=[];
        for(const path of models.local.paths){
            const layer=local.layerOf(path.id);
            if(!layer||layer==='terrain'||!spatialObjectVisible(path.id,mask,ids,local.layerOf))continue;
            const points=path.points.map(id=>projected.get(id));
            if(points.some(p=>!p))continue;
            paths.push({...local.appearance.path(path.id),points});
        }
        const selected=panels[1].selected();
        drawPlane(svg,active,rows,paths,selected,root.dataset.observerLabel||'Observer',{
            rays:rayToggle.checked,aspects:panels[1].activeAspectLinks?.()??[]});
        headings.forEach((h,i)=>h.textContent=axes.labels[i]);
        const doc=data.ownerDocument,trs=[];
        for(const row of rows){
            const tr=doc.createElement('tr'),td=doc.createElement('td'),b=doc.createElement('button');
            b.type='button';b.dataset.planeSelect=row.id;b.textContent=row.label;
            b.setAttribute('aria-pressed',String(row.id===selected));td.append(b);tr.append(td);
            for(const v of row.vector){const cell=doc.createElement('td');cell.textContent=format.format(v);tr.append(cell);}
            trs.push(tr);
        }
        replaceObjectChildren(data,trs,'data-plane-select');
    };
    const set=key=>{
        const tab=tabs.find(t=>t.dataset.viewTab===key);
        if(signal.aborted||!tab)return false;
        const projection=Object.hasOwn(analysisAxes,key),panel=projection?'plane':key;
        active=key;root.dataset.activeView=key;
        for(const [id,node] of sections)node.hidden=id!==panel;
        settings.hidden=key!=='custom';
        if(projection){title.textContent=tab.textContent;svg.setAttribute('aria-label',tab.textContent);plane.setAttribute('aria-labelledby',tab.id);}
        for(const t of tabs){const on=t===tab;t.setAttribute('aria-selected',String(on));t.tabIndex=on?0:-1;}
        syncToolbar();
        if(key==='sphere'){
            for(const [i,name] of [[0,'earth'],[1,'local']]){
                const host=root.querySelector('[data-spatial-panel="'+name+'"]');
                if(host&&!host.hidden)panels[i].resize();
            }
        }
        draw();
        if(!results.setContext(key))throw Error('Missing analysis results');
        root.dispatchEvent(new Event('veda:analysis-view'));
        return true;
    };
    for(const t of tabs){
        t.addEventListener('click',()=>set(t.dataset.viewTab),{signal});
        t.addEventListener('keydown',e=>{
            const i=tabs.indexOf(t),last=tabs.length-1;
            const next=e.key==='Home'?0:e.key==='End'?last:e.key==='ArrowRight'?(i+1)%tabs.length:e.key==='ArrowLeft'?(i+last)%tabs.length:-1;
            if(next<0)return;e.preventDefault();set(tabs[next].dataset.viewTab);tabs[next].focus();
        },{signal});
    }
    const choose=e=>{
        const node=e.target.closest?.('[data-plane-object],[data-plane-select]');
        const id=node?.dataset.planeObject??node?.dataset.planeSelect;
        if(id&&samples.has(id)&&panels[1].timeObjects().includes(id))select(id);
    };
    svg.addEventListener('click',choose,{signal});
    svg.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();choose(e);}},{signal});
    data.addEventListener('click',choose,{signal});
    const changeAngle=value=>{
        if(signal.aborted||active!=='custom'||!validPlaneAzimuth(value)){syncAngle();return false;}
        azimuth=value;syncAngle();draw();return true;
    };
    angleInput.addEventListener('input',()=>changeAngle(Number(angleInput.value)),{signal});
    const commitExact=()=>changeAngle(exact.value.trim()===''?NaN:exact.valueAsNumber);
    exact.addEventListener('change',commitExact,{signal});
    exact.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();commitExact();}},{signal});
    for(const button of presets)button.addEventListener('click',()=>changeAngle(Number(button.dataset.planePreset)),{signal});
    if(sectionPreset){
        const section=root.querySelector('[data-section-overlay]'),bearing=Number(sectionPreset.dataset.planeSectionBearing);
        // Only a previously admitted section may supply this presentation
        // shortcut. It never writes to the physical observation form.
        sectionPreset.disabled=!section||section.dataset.sectionDigest!==models.observation.section_sha256||
            section.dataset.sectionBearing!==String(bearing)||!validPlaneAzimuth(bearing)||bearing>=180||bearing%5!==0;
        sectionPreset.addEventListener('click',()=>{if(!sectionPreset.disabled)changeAngle(bearing);},{signal});
    }
    rayToggle.addEventListener('change',draw,{signal});
    for(const event of ['veda:timeline','veda:selection','veda:astrology-presentation'])root.addEventListener(event,draw,{signal});
    root.addEventListener('veda:spatial-presentation',()=>{syncToolbar();draw();},{signal});
    root.addEventListener('veda:section-availability',()=>{
        syncToolbar();
        if(active==='terrain')results.setContext(active);
    },{signal});
    bar.hidden=false;set(root.dataset.activeView||'sphere')||set('sphere');
    signal.addEventListener('abort',()=>{bar.hidden=true;},{once:true});
    return {set,active:()=>active,azimuth:()=>azimuth,update:draw};
}
