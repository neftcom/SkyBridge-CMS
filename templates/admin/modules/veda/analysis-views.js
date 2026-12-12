// SPDX-License-Identifier: MIT
// Orthographic display of the existing observer-centred ENU directions.
// This is a projection of the validated scene, not an ephemeris, a second
// coordinate engine, a physical distance or an intersection with terrain.
import {spatial,spatialObjectVisible} from './renderer-shared.js';
import {earthLabelLayout,spatialLabelInk} from './renderer-location.js';
import {syncAnalysisLayerToolbar,keyedObjectChildren} from './analysis-presentation.js';

import {analysisAxes,validPlaneAzimuth,prepareAnalysisProjection} from '../../assets/geometry/projections.js';
export {analysisAxes,validPlaneAzimuth,projectAnalysisVector} from '../../assets/geometry/projections.js';
const NS='http://www.w3.org/2000/svg',center=260,scale=210;
const xy=p=>[center+scale*p[0],center-scale*p[1]];
function svgNode(doc,tag,attributes={},text=null){
    const node=doc.createElementNS(NS,tag);
    for(const [k,v] of Object.entries(attributes))node.setAttribute(k,String(v));
    if(text!==null)node.textContent=text;
    return node;
}
function drawPlane(svg,render,view,rows,paths,selected,observerLabel,{rays=false,aspects=[]}={}){
    const doc=svg.ownerDocument,axes=analysisAxes[view],nodes=[];
    const add=(key,tag,attrs,text=null)=>nodes.push([key,[tag,text,...Object.entries(attrs).flat()],()=>svgNode(doc,tag,attrs,text)]);
    add('grid:outer','circle',{cx:center,cy:center,r:scale,fill:'none',stroke:'#9baab7','stroke-width':1});
    for(const r of [.25,.5,.75])add('grid:ring:'+r,'circle',{cx:center,cy:center,r:scale*r,fill:'none',stroke:'#9baab7','stroke-opacity':.3});
    for(const i of [0,1]){
        const a=i===0?[center-scale,center,center+scale,center]:[center,center-scale,center,center+scale];
        add('grid:axis:'+i,'line',{x1:a[0],y1:a[1],x2:a[2],y2:a[3],stroke:'#8294a0','stroke-width':1});
    }
    for(const [x,y,t] of [[center+scale+7,center+4,'+'+axes.labels[0]],[center-scale-7,center+4,'−'+axes.labels[0]],
        [center,center-scale-12,'+'+axes.labels[1]],[center,center+scale+20,'−'+axes.labels[1]]])
        add('grid:label:'+x+':'+y,'text',{x,y,'text-anchor':x>center?'start':x<center?'end':'middle'},t);
    for(const path of paths){
        nodes.push(['path:'+path.id,[path],()=>svgNode(doc,'polyline',{points:path.polyline,
            fill:'none',stroke:path.color,'stroke-width':Math.max(1,path.width*.65),'stroke-opacity':.8})]);
    }
    const visible=rows.filter(r=>r.visible);
    const visibleById=new Map(visible.map(r=>[r.id,r]));
    if(rays)for(const r of visible){
        const [x,y]=xy(r.vector);
        add('ray:'+r.id,'line',{'data-plane-ray':r.id,x1:center,y1:center,x2:x,y2:y,stroke:r.color,'stroke-opacity':.6,'stroke-width':1.25});
    }
    // Aspect links connect only the accepted, currently displayed samples;
    // their projected angle is not a new measurement of an aspect.
    for(const a of aspects){
        const first=visibleById.get(a.a),second=visibleById.get(a.b);
        if(!first||!second)continue;
        const [x1,y1]=xy(first.vector),[x2,y2]=xy(second.vector);
        add('aspect:'+a.a+':'+a.b,'line',{'data-plane-aspect':a.a+':'+a.b,x1,y1,x2,y2,stroke:'#a855f7','stroke-opacity':.8,'stroke-width':1.8,'stroke-dasharray':'5 3'});
    }
    // Same visual anchor as the 3D views, at the exact projected origin.
    nodes.push(['observer',[observerLabel],()=>{
        const person=svgNode(doc,'g',{transform:'translate(260 260)','aria-label':observerLabel});
        for(const [stroke,width] of [['#fff',6],['#c2410c',3]])
            person.append(svgNode(doc,'path',{d:'M0 -16V-8 M-6 -12L0 -16 6 -12 M0 -8L-5 0 M0 -8L5 0',
                fill:'none',stroke,'stroke-width':width,'stroke-linecap':'round','stroke-linejoin':'round'}));
        person.append(svgNode(doc,'circle',{cx:0,cy:-21,r:3.5,fill:'#c2410c',stroke:'#fff','stroke-width':1.5}));
        return person;
    }]);
    const labels=visible.map(r=>{const [x,y]=xy(r.vector);return {id:r.id,x,y,width:Math.min(190,r.label.length*7+12),height:18};});
    const offsets=earthLabelLayout([{id:'observer',x:center,y:center,width:Math.min(190,observerLabel.length*7+12),height:18},...labels],520,520);
    for(const r of visible){
        const [x,y]=xy(r.vector),offset=offsets.get(r.id)??[0,-12],active=r.id===selected;
        nodes.push(['body:'+r.id,[r.label,r.color,r.vector,offset[0],offset[1],active],()=>{
            const g=svgNode(doc,'g',{'data-plane-object':r.id,role:'button',tabindex:'0','aria-label':r.label,
                'aria-pressed':String(active)});
            g.append(svgNode(doc,'circle',{cx:x,cy:y,r:active?7:4,fill:r.color,stroke:active?'#f59e0b':'#fff','stroke-width':active?3:1.5}));
            if(Math.hypot(...offset)>22)g.append(svgNode(doc,'line',{x1:x,y1:y,x2:x+offset[0],y2:y+offset[1],stroke:r.color,'stroke-width':1}));
            g.append(svgNode(doc,'text',{x:x+offset[0],y:y+offset[1]-2,'text-anchor':'middle',
                'paint-order':'stroke',stroke:'#fff','stroke-width':3,fill:spatialLabelInk(r.color)},r.label));
            return g;
        }]);
    }
    render(nodes);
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
    // Prepare geometry only when a plane is opened. Reuse its exact
    // coordinates and path strings across time, selection and layer events.
    // The WeakMap lets superseded custom-angle paths disappear with their
    // projection; nothing is shared with another observation workspace.
    let project=null,pathGeometry=new WeakMap();
    let renderPlane=keyedObjectChildren(svg,'data-plane-object'),renderRows=keyedObjectChildren(data,'data-plane-select');
    const draw=()=>{
        if(!Object.hasOwn(analysisAxes,active)||signal.aborted)return;
        const axes=analysisAxes[active],mask=presentation.snapshot().layers,ids=new Set(panels[1].timeObjects());
        project??=prepareAnalysisProjection([...local.points].filter(([id])=>local.layerOf(id)!=='terrain'),origin,radius);
        const projected=project(active,azimuth);
        let geometry=pathGeometry.get(projected);
        if(!geometry){geometry=new Map();pathGeometry.set(projected,geometry);}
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
            if(!geometry.has(path.id)){
                const points=path.points.map(id=>projected.get(id));
                geometry.set(path.id,points.some(p=>!p)?null:{
                    ...local.appearance.path(path.id),id:path.id,
                    polyline:points.map(p=>xy(p).map(v=>v.toFixed(3)).join(',')).join(' ')
                });
            }
            const shape=geometry.get(path.id);
            if(shape)paths.push(shape);
        }
        const selected=panels[1].selected();
        drawPlane(svg,renderPlane,active,rows,paths,selected,root.dataset.observerLabel||'Observer',{
            rays:rayToggle.checked,aspects:panels[1].activeAspectLinks?.()??[]});
        headings.forEach((h,i)=>{if(h.textContent!==axes.labels[i])h.textContent=axes.labels[i];});
        const doc=data.ownerDocument;
        renderRows(rows.map(row=>[row.id,[row.vector,row.label,row.id===selected],()=>{
            const tr=doc.createElement('tr'),td=doc.createElement('td'),b=doc.createElement('button');
            b.type='button';b.dataset.planeSelect=row.id;b.textContent=row.label;
            b.setAttribute('aria-pressed',String(row.id===selected));td.append(b);tr.append(td);
            for(const v of row.vector){const cell=doc.createElement('td');cell.textContent=format.format(v);tr.append(cell);}
            return tr;
        }]));
    };
    const set=key=>{
        const tab=tabs.find(t=>t.dataset.viewTab===key);
        if(signal.aborted||!tab)return false;
        const projection=Object.hasOwn(analysisAxes,key),panel=projection?'plane':key;
        active=key;root.dataset.activeView=key;
        for(const [id,node] of sections)node.hidden=id!==panel;
        settings.hidden=key!=='custom';
        if(projection){
            const label=tab.getAttribute('aria-label')||tab.textContent;
            title.textContent=label;svg.setAttribute('aria-label',label);plane.setAttribute('aria-labelledby',tab.id);
        }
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
            const next=e.key==='Home'?0:e.key==='End'?last:['ArrowDown','ArrowRight'].includes(e.key)?(i+1)%tabs.length:['ArrowUp','ArrowLeft'].includes(e.key)?(i+last)%tabs.length:-1;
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
    signal.addEventListener('abort',()=>{bar.hidden=true;project=null;pathGeometry=new WeakMap();renderPlane=renderRows=null;},{once:true});
    return {set,active:()=>active,azimuth:()=>azimuth,update:draw};
}
