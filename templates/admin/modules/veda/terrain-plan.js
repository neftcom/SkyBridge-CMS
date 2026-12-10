// SPDX-License-Identifier: MIT
// Orthographic plan of the existing reviewed ENU display mesh. No DEM
// interpolation, absolute-height estimate, map request or coordinate engine.
import {spatial,validDigest,terrainColorMap,terrainPaletteChanges} from './renderer-shared.js';
import {terrainContourLines} from './terrain-contours.js';

export function terrainPlanGeometry(models){
    const receipt=models?.observation?.terrain_surface,local=models?.local,earth=models?.earth;
    if(!validDigest(receipt?.source_sha256)||!validDigest(receipt.dataset_sha256)||
        !Number.isInteger(receipt.faces)||receipt.faces<1||receipt.faces>1000||
        local?.surface?.source_sha256!==receipt.source_sha256||earth?.surface?.source_sha256!==receipt.source_sha256||
        local.surface.faces?.length!==receipt.faces||earth.surface.faces?.length!==receipt.faces)return null;
    try{
        const scene=spatial(local,'local-ENU-m'),origin=scene.points.get('observer');
        if(!origin||!scene.surface)return null;
        const vertices=scene.surface.vertices.map(p=>p.map((v,i)=>v-origin[i]));
        if(vertices.some(p=>!p.every(Number.isFinite)||Math.hypot(...p)>2e7))return null;
        const faces=new Map(),used=new Set();let omitted=0;
        for(const [i,f] of scene.surface.faces.entries()){
            const other=earth.surface.faces[i];
            if(f.id!==`face-${i}`||other?.id!==f.id||f.indices.some((v,j)=>v!==other[['a','b','c'][j]]))return null;
            const points=f.indices.map(j=>vertices[j]),[a,b,c]=points;
            const area=(b[0]-a[0])*(c[1]-a[1])-(b[1]-a[1])*(c[0]-a[0]);
            if(Math.abs(area)<1e-10){omitted++;continue;}
            for(const j of f.indices)used.add(j);
            faces.set(f.id,{points,indices:f.indices,meanU:points.reduce((s,p)=>s+p[2],0)/3});
        }
        if(!faces.size)return null;
        const samples=[...used].map(i=>vertices[i]),values=samples.map(p=>p[2]);
        return {faces,samples,omitted,minU:Math.min(...values),maxU:Math.max(...values),source:receipt.source_sha256};
    }catch{return null;}
}
export function terrainPlanFrame(samples,view={zoom:0,e:0,n:0}){
    if(!Array.isArray(samples)||!samples.length||samples.some(p=>!Array.isArray(p)||p.length!==3||!p.every(Number.isFinite)))return null;
    const e=samples.map(p=>p[0]),n=samples.map(p=>p[1]);
    const west=Math.min(0,...e),east=Math.max(0,...e),south=Math.min(0,...n),north=Math.max(0,...n);
    if(!Number.isInteger(view.zoom)||view.zoom<0||view.zoom>5||![view.e,view.n].every(Number.isFinite))return null;
    const baseScale=Math.min(500/Math.max(1,east-west),360/Math.max(1,north-south));
    const scale=baseScale*1.5**view.zoom;
    const centerE=(west+east)/2+view.e,centerN=(south+north)/2+view.n;
    return {scale,project:p=>[320+(p[0]-centerE)*scale,236-(p[1]-centerN)*scale],
        west:centerE-260/scale,east:centerE+260/scale,south:centerN-188/scale,north:centerN+188/scale};
}
const colors=['#d9ece7','#a8d1b3','#73aa86','#ad9d70','#805c49'];
export function terrainPlanColor(value,min,max){
    if(![value,min,max].every(Number.isFinite)||min>max)return null;
    const k=min===max?2:Math.min(4,Math.max(0,Math.floor(5*(value-min)/(max-min))));
    return colors[k];
}
const NS='http://www.w3.org/2000/svg';
function svgNode(doc,tag,attributes,text){
    const node=doc.createElementNS(NS,tag);
    for(const [k,v] of Object.entries(attributes))node.setAttribute(k,String(v));
    if(text!==undefined)node.textContent=text;
    return node;
}
function buildPlan(svg,geometry,frame,format,label,contours){
    const doc=svg.ownerDocument,nodes=[],add=(tag,attrs,text)=>{
        const node=svgNode(doc,tag,attrs,text);nodes.push(node);return node;
    };
    const km=Math.max(...[frame.west,frame.east,frame.south,frame.north].map(Math.abs))>=10000;
    const unit=km?'km':'m',axis=v=>format.format(v/(km?1000:1));
    add('rect',{x:60,y:48,width:520,height:376,fill:'none',stroke:'#9baab7'});
    for(let i=0;i<=4;i++){
        const e=frame.west+(frame.east-frame.west)*i/4,n=frame.south+(frame.north-frame.south)*i/4;
        const x=frame.project([e,0])[0],y=frame.project([0,n])[1];
        add('line',{x1:x,y1:48,x2:x,y2:424,stroke:'#9baab7','stroke-opacity':.35});
        add('line',{x1:60,y1:y,x2:580,y2:y,stroke:'#9baab7','stroke-opacity':.35});
        add('text',{x,y:444,'text-anchor':'middle'},axis(e));
        add('text',{x:54,y:y+4,'text-anchor':'end'},axis(n));
    }
    add('text',{x:320,y:465,'text-anchor':'middle'},'E ('+unit+')');
    add('text',{x:60,y:31},'N ('+unit+') ↑');
    // A nested SVG clips zoomed/panned geometry to the labelled plot area.
    const plot=add('svg',{x:60,y:48,width:520,height:376,viewBox:'60 48 520 376',overflow:'hidden'});
    const group=svgNode(doc,'g',{'data-terrain-plan-faces':''}),byId=new Map();plot.append(group);
    for(const [id,f] of geometry.faces){
        const polygon=svgNode(doc,'polygon',{'data-terrain-plan-object':id,
            points:f.points.map(p=>frame.project(p).map(v=>v.toFixed(5)).join(',')).join(' '),
            fill:terrainPlanColor(f.meanU,geometry.minU,geometry.maxU),stroke:'#466b61','stroke-width':.6});
        polygon.append(svgNode(doc,'title',{},id));group.append(polygon);byId.set(id,polygon);
    }
    const lines=svgNode(doc,'g',{'data-terrain-contour-lines':'','pointer-events':'none'});group.append(lines);
    for(const level of contours.levels){
        const d=level.paths.map(path=>path.map((p,i)=>(i?'L':'M')+frame.project(p).map(v=>v.toFixed(5)).join(' ')).join(' ')).join(' ');
        const attrs={d,fill:'none','stroke-linecap':'round','stroke-linejoin':'round','vector-effect':'non-scaling-stroke'};
        lines.append(svgNode(doc,'path',{...attrs,stroke:'#f9faf3','stroke-width':level.major?3.2:2.2,'stroke-opacity':.88}));
        const path=svgNode(doc,'path',{...attrs,'data-terrain-contour':level.height,stroke:level.major?'#364335':'#52614b','stroke-width':level.major?1.55:.85});
        path.append(svgNode(doc,'title',{},'U = '+format.format(level.height)+' m'));lines.append(path);
    }
    const [x,y]=frame.project([0,0]);
    const observer=svgNode(doc,'g',{'data-terrain-plan-observer':'',transform:`translate(${x} ${y})`,'aria-label':label,'pointer-events':'none'});
    for(const [stroke,width] of [['#fff',6],['#c2410c',3]])observer.append(svgNode(doc,'path',{d:'M0 -16V-8 M-6 -12L0 -16 6 -12 M0 -8L-5 0 M0 -8L5 0',
        fill:'none',stroke,'stroke-width':width,'stroke-linecap':'round','stroke-linejoin':'round'}));
    observer.append(svgNode(doc,'circle',{cx:0,cy:-21,r:3.5,fill:'#c2410c',stroke:'#fff','stroke-width':1.5}));plot.append(observer);
    const heightLegend=add('g',{'data-terrain-height-legend':''});
    const heightNode=(tag,attrs,text)=>heightLegend.append(svgNode(doc,tag,attrs,text));
    heightNode('text',{x:60,y:493},'U (m)');
    const bands=geometry.minU===geometry.maxU?[colors[2]]:colors;
    for(const [i,color] of bands.entries())heightNode('rect',{x:110+i*280/bands.length,y:479,width:280/bands.length,height:16,fill:color});
    heightNode('text',{x:110,y:512},format.format(geometry.minU));
    heightNode('text',{x:390,y:512,'text-anchor':'end'},format.format(geometry.maxU));
    if(contours.levels.length)add('text',{x:580,y:493,'text-anchor':'end'},'ΔU = '+format.format(contours.step)+' m');
    svg.replaceChildren(...nodes);
    return {group,byId,lines,heightLegend};
}
export function attachTerrainPlan(root,models,adapter,select,signal){
    const host=root.querySelector('[data-terrain-plan]');if(!host)return null;
    const svg=host.querySelector('svg'),missing=host.querySelector('[data-terrain-plan-missing]'),
        chooser=root.querySelector('[data-terrain-plan-face]'),table=root.querySelector('[data-terrain-plan-vertices]'),
        summary=host.querySelector('[data-terrain-plan-summary]'),toggle=root.querySelector('[data-terrain-contours]'),
        nav=host.querySelector('[data-terrain-plan-navigation]'),heightNotice=host.querySelector('[data-terrain-height-notice]');
    const geometry=terrainPlanGeometry(models),base=geometry&&terrainPlanFrame(geometry.samples);
    if(!svg||!chooser||!table||!summary)return null;
    const doc=svg.ownerDocument,option=doc.createElement('option');option.value='';option.textContent='—';
    chooser.replaceChildren(option);table.replaceChildren();svg.replaceChildren();summary.textContent='';
    svg.toggleAttribute('hidden',!base);chooser.disabled=!base;if(missing)missing.hidden=!!base;
    if(nav)nav.hidden=!base;if(toggle)toggle.disabled=true;
    if(!base)return null;
    const locale=root.lang||doc.documentElement.lang||'en';
    const format=new Intl.NumberFormat(locale,{maximumFractionDigits:2,useGrouping:false});
    const plotFormat=new Intl.NumberFormat(locale,{maximumSignificantDigits:5,useGrouping:false});
    const contours=terrainContourLines(geometry),label=root.dataset.observerLabel||'Observer';
    if(toggle)toggle.disabled=!contours.levels.length;
    let view={zoom:0,e:0,n:0},frame=base,rendered=buildPlan(svg,geometry,frame,plotFormat,label,contours);
    summary.textContent=`△ ${geometry.faces.size} / ${geometry.faces.size+geometry.omitted} · SHA-256 ${geometry.source}`;
    for(const id of geometry.faces.keys()){
        const option=doc.createElement('option');option.value=id;option.textContent=id;chooser.append(option);
    }
    let last=null,analysisColors=null,painted=null,paintedRender=null;
    const draw=()=>{
        if(signal.aborted||root.dataset.activeView!=='ground')return;
        const {group,byId,lines,heightLegend}=rendered,visible=adapter.spatialLayers().terrain===true;
        heightLegend.setAttribute('display',analysisColors?'none':'inline');if(heightNotice)heightNotice.hidden=!!analysisColors;
        const changed=paintedRender!==rendered?[...byId.keys()]:terrainPaletteChanges(painted,analysisColors,byId.keys());
        for(const id of changed){
            const f=geometry.faces.get(id);
            byId.get(id).setAttribute('fill',analysisColors?.get(id)??terrainPlanColor(f.meanU,geometry.minU,geometry.maxU));
        }
        painted=analysisColors;paintedRender=rendered;
        group.setAttribute('display',visible?'inline':'none');
        lines.setAttribute('display',toggle?.checked?'inline':'none');
        const id=geometry.faces.has(adapter.selected())?adapter.selected():null;
        if(id===last)return;
        if(last&&byId.has(last)){const p=byId.get(last);p.setAttribute('stroke','#466b61');p.setAttribute('stroke-width','.6');}
        last=id;chooser.value=id??'';
        if(id){const p=byId.get(id);p.setAttribute('stroke','#f59e0b');p.setAttribute('stroke-width','3');group.insertBefore(p,lines);}
        const rows=(geometry.faces.get(id)?.points??[]).map((point,i)=>{
            const tr=doc.createElement('tr');for(const v of [i+1,...point]){
                const td=doc.createElement('td');td.textContent=format.format(v);tr.append(td);
            }return tr;
        });
        table.replaceChildren(...rows);
    };
    svg.addEventListener('click',e=>{
        const id=e.target.closest?.('[data-terrain-plan-object]')?.dataset.terrainPlanObject;
        if(adapter.spatialLayers().terrain&&geometry.faces.has(id))select(id);
    },{signal});
    chooser.addEventListener('change',()=>{
        const id=chooser.value;if(id===''||geometry.faces.has(id))select(id||null);
    },{signal});
    const buttons=[...nav?.querySelectorAll('button[data-terrain-plan-nav]')??[]];
    const syncNav=()=>{
        for(const b of buttons){const key=b.dataset.terrainPlanNav;
            b.disabled=key==='in'?view.zoom===5:key==='out'?view.zoom===0:key==='reset'?
                view.zoom===0&&view.e===0&&view.n===0:view.zoom===0;
        }
    };
    const navigate=key=>{
        if(signal.aborted||root.dataset.activeView!=='ground')return;
        const next={...view};
        if(key==='reset')Object.assign(next,{zoom:0,e:0,n:0});
        else if(key==='in'||key==='out')next.zoom=Math.max(0,Math.min(5,next.zoom+(key==='in'?1:-1)));
        else if(next.zoom>0&&['e','w','n','s'].includes(key)){
            if(key==='e'||key==='w')next.e+=(key==='e'?1:-1)*130/frame.scale;
            else next.n+=(key==='n'?1:-1)*94/frame.scale;
        }else return;
        const factor=1-1/1.5**next.zoom,limitE=260/base.scale*factor,limitN=188/base.scale*factor;
        next.e=Math.max(-limitE,Math.min(limitE,next.e));next.n=Math.max(-limitN,Math.min(limitN,next.n));
        view=next;frame=terrainPlanFrame(geometry.samples,view);
        rendered=buildPlan(svg,geometry,frame,plotFormat,label,contours);last=null;draw();syncNav();
        root.dispatchEvent(new Event('veda:terrain-plan-view'));
    };
    for(const b of buttons)b.addEventListener('click',()=>navigate(b.dataset.terrainPlanNav),{signal});
    toggle?.addEventListener('change',draw,{signal});syncNav();
    for(const event of ['veda:selection','veda:spatial-presentation','veda:analysis-view'])root.addEventListener(event,draw,{signal});
    draw();return {update:draw,geometry,contours,view:()=>({...view}),
        visibleFaces:()=>[...geometry.faces].filter(([,f])=>{
            const xs=f.points.map(p=>p[0]),ys=f.points.map(p=>p[1]);
            return Math.max(...xs)>=frame.west&&Math.min(...xs)<=frame.east&&Math.max(...ys)>=frame.south&&Math.min(...ys)<=frame.north;
        }).map(([id])=>id),
        setTerrainColors(value){
            const next=terrainColorMap(value,models.local.surface.faces.map(f=>f.id));
            if(next===false)return false;
            analysisColors=next;draw();return true;
        }};
}
