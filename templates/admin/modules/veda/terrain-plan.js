// SPDX-License-Identifier: MIT
// Orthographic plan of the existing reviewed ENU display mesh. No DEM
// interpolation, absolute-height estimate, map request or coordinate engine.
import {terrainColorMap,terrainPaletteChanges} from './renderer-shared.js';
import {terrainContourLines} from './terrain-contours.js';

import {terrainPlanColors,terrainPlanGeometry,terrainPlanFrame,terrainPlanColor} from '../../assets/position/terrain-plan.js';
export {terrainPlanGeometry,terrainPlanFrame,terrainPlanColor} from '../../assets/position/terrain-plan.js';
const NS='http://www.w3.org/2000/svg';
function svgNode(doc,tag,attributes,text){
    const node=doc.createElementNS(NS,tag);
    for(const [k,v] of Object.entries(attributes))node.setAttribute(k,String(v));
    if(text!==undefined)node.textContent=text;
    return node;
}
// Navigation changes only the axes and a single transform of the admitted
// mesh. The observer symbol stays in screen coordinates, not mesh scale.
function updateAxes(axes,frame,format){
    const doc=axes.ownerDocument;let i=0;
    const add=(tag,attrs,text)=>{
        const node=axes.children[i++];
        if(!node){axes.append(svgNode(doc,tag,attrs,text));return;}
        for(const [k,v] of Object.entries(attrs))if(node.getAttribute(k)!==String(v))node.setAttribute(k,String(v));
        if(text!==undefined&&node.textContent!==text)node.textContent=text;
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
}
function buildPlan(svg,geometry,base,format,label,contours){
    const doc=svg.ownerDocument,nodes=[],add=(tag,attrs,text)=>{
        const node=svgNode(doc,tag,attrs,text);nodes.push(node);return node;
    };
    const axes=add('g',{'data-terrain-plan-axes':''});
    // A nested SVG clips zoomed/panned geometry to the labelled plot area.
    const plot=add('svg',{x:60,y:48,width:520,height:376,viewBox:'60 48 520 376',overflow:'hidden'});
    const group=svgNode(doc,'g',{'data-terrain-plan-faces':'',stroke:'#466b61','stroke-width':.6}),byId=new Map();plot.append(group);
    for(const [id,f] of geometry.faces){
        const polygon=svgNode(doc,'polygon',{'data-terrain-plan-object':id,
            points:f.points.map(p=>base.project(p).join(',')).join(' '),
            fill:terrainPlanColor(f.meanU,geometry.minU,geometry.maxU),stroke:'#466b61'});
        polygon.append(svgNode(doc,'title',{},id));group.append(polygon);byId.set(id,polygon);
    }
    const lines=svgNode(doc,'g',{'data-terrain-contour-lines':'','pointer-events':'none'});group.append(lines);
    for(const level of contours.levels){
        const d=level.paths.map(path=>path.map((p,i)=>(i?'L':'M')+base.project(p).join(' ')).join(' ')).join(' ');
        const attrs={d,fill:'none','stroke-linecap':'round','stroke-linejoin':'round','vector-effect':'non-scaling-stroke'};
        lines.append(svgNode(doc,'path',{...attrs,stroke:'#f9faf3','stroke-width':level.major?3.2:2.2,'stroke-opacity':.88}));
        const path=svgNode(doc,'path',{...attrs,'data-terrain-contour':level.height,stroke:level.major?'#364335':'#52614b','stroke-width':level.major?1.55:.85});
        path.append(svgNode(doc,'title',{},'U = '+format.format(level.height)+' m'));lines.append(path);
    }
    const [x,y]=base.project([0,0]);
    const observer=svgNode(doc,'g',{'data-terrain-plan-observer':'',transform:`translate(${x} ${y})`,'aria-label':label,'pointer-events':'none'});
    for(const [stroke,width] of [['#fff',6],['#c2410c',3]])observer.append(svgNode(doc,'path',{d:'M0 -16V-8 M-6 -12L0 -16 6 -12 M0 -8L-5 0 M0 -8L5 0',
        fill:'none',stroke,'stroke-width':width,'stroke-linecap':'round','stroke-linejoin':'round'}));
    observer.append(svgNode(doc,'circle',{cx:0,cy:-21,r:3.5,fill:'#c2410c',stroke:'#fff','stroke-width':1.5}));plot.append(observer);
    const heightLegend=add('g',{'data-terrain-height-legend':''});
    const heightNode=(tag,attrs,text)=>heightLegend.append(svgNode(doc,tag,attrs,text));
    heightNode('text',{x:60,y:493},'U (m)');
    const bands=geometry.minU===geometry.maxU?[terrainPlanColors[2]]:terrainPlanColors;
    for(const [i,color] of bands.entries())heightNode('rect',{x:110+i*280/bands.length,y:479,width:280/bands.length,height:16,fill:color});
    heightNode('text',{x:110,y:512},format.format(geometry.minU));
    heightNode('text',{x:390,y:512,'text-anchor':'end'},format.format(geometry.maxU));
    if(contours.levels.length)add('text',{x:580,y:493,'text-anchor':'end'},'ΔU = '+format.format(contours.step)+' m');
    svg.replaceChildren(...nodes);
    return {axes,group,byId,lines,heightLegend,observer};
}
function updatePlanFrame(rendered,base,frame,format,selected){
    const {axes,group,byId,observer}=rendered;
    updateAxes(axes,frame,format);
    const k=frame.scale/base.scale,[x,y]=frame.project([0,0]),[bx,by]=base.project([0,0]);
    group.setAttribute('transform',`translate(${x-k*bx} ${y-k*by}) scale(${k})`);
    // Match the former unscaled plot stroke widths even at maximum zoom.
    group.setAttribute('stroke-width',String(.6/k));
    if(selected&&byId.has(selected))byId.get(selected).setAttribute('stroke-width',String(3/k));
    observer.setAttribute('transform',`translate(${x} ${y})`);
    return k;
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
    chooser.replaceChildren(option);table.replaceChildren();svg.replaceChildren();summary.textContent='';if(heightNotice)heightNotice.hidden=false;
    svg.toggleAttribute('hidden',!base);chooser.disabled=!base;if(missing)missing.hidden=!!base;
    if(nav)nav.hidden=!base;if(toggle)toggle.disabled=true;
    if(!base)return null;
    const locale=root.lang||doc.documentElement.lang||'en';
    const format=new Intl.NumberFormat(locale,{maximumFractionDigits:2,useGrouping:false});
    const plotFormat=new Intl.NumberFormat(locale,{maximumSignificantDigits:5,useGrouping:false});
    const label=root.dataset.observerLabel||'Observer';
    let contours=null,view={zoom:0,e:0,n:0},frame=base,rendered=null,scale=1;
    let last=null,analysisColors=null,painted=null,shown=null,contourShown=null;
    const getContours=()=>contours??=terrainContourLines(geometry);
    const ensureRendered=()=>{
        if(rendered)return;
        const cuts=getContours();
        if(toggle)toggle.disabled=!cuts.levels.length;
        rendered=buildPlan(svg,geometry,base,plotFormat,label,cuts);
        scale=updatePlanFrame(rendered,base,frame,plotFormat,last);
        summary.textContent=`△ ${geometry.faces.size} / ${geometry.faces.size+geometry.omitted} · SHA-256 ${geometry.source}`;
        for(const id of geometry.faces.keys()){
            const option=doc.createElement('option');option.value=id;option.textContent=id;chooser.append(option);
        }
    };
    const draw=()=>{
        if(signal.aborted||root.dataset.activeView!=='ground')return;
        ensureRendered();
        const {group,byId,lines,heightLegend}=rendered,visible=adapter.spatialLayers().terrain===true;
        if(painted!==analysisColors){
            heightLegend.setAttribute('display',analysisColors?'none':'inline');if(heightNotice)heightNotice.hidden=!!analysisColors;
            for(const id of terrainPaletteChanges(painted,analysisColors,byId.keys())){
                const f=geometry.faces.get(id);
                byId.get(id).setAttribute('fill',analysisColors?.get(id)??terrainPlanColor(f.meanU,geometry.minU,geometry.maxU));
            }
            painted=analysisColors;
        }
        if(visible!==shown){group.setAttribute('display',visible?'inline':'none');shown=visible;}
        const cutsVisible=toggle?.checked===true;
        if(cutsVisible!==contourShown){lines.setAttribute('display',cutsVisible?'inline':'none');contourShown=cutsVisible;}
        const id=geometry.faces.has(adapter.selected())?adapter.selected():null;
        if(id===last)return;
        if(last&&byId.has(last)){const p=byId.get(last);p.setAttribute('stroke','#466b61');p.removeAttribute('stroke-width');}
        last=id;chooser.value=id??'';
        if(id){const p=byId.get(id);p.setAttribute('stroke','#f59e0b');p.setAttribute('stroke-width',String(3/scale));group.insertBefore(p,lines);}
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
    const navigate=(key,level)=>{
        if(signal.aborted||root.dataset.activeView!=='ground')return;
        const next={...view};
        if(key==='reset')Object.assign(next,{zoom:0,e:0,n:0});
        else if(key==='zoom'&&Number.isInteger(level)&&level>=0&&level<=5)next.zoom=level;
        else if(key==='in'||key==='out')next.zoom=Math.max(0,Math.min(5,next.zoom+(key==='in'?1:-1)));
        else if(next.zoom>0&&['e','w','n','s'].includes(key)){
            if(key==='e'||key==='w')next.e+=(key==='e'?1:-1)*130/frame.scale;
            else next.n+=(key==='n'?1:-1)*94/frame.scale;
        }else return;
        const factor=1-1/1.5**next.zoom,limitE=260/base.scale*factor,limitN=188/base.scale*factor;
        next.e=Math.max(-limitE,Math.min(limitE,next.e));next.n=Math.max(-limitN,Math.min(limitN,next.n));
        if(next.zoom===view.zoom&&next.e===view.e&&next.n===view.n)return;
        view=next;frame=terrainPlanFrame(geometry.samples,view);
        if(rendered)scale=updatePlanFrame(rendered,base,frame,plotFormat,last);
        draw();syncNav();
        root.dispatchEvent(new Event('veda:terrain-plan-view'));
    };
    for(const b of buttons)b.addEventListener('click',()=>navigate(b.dataset.terrainPlanNav),{signal});
    toggle?.addEventListener('change',draw,{signal});syncNav();
    for(const event of ['veda:selection','veda:spatial-presentation','veda:analysis-view'])root.addEventListener(event,draw,{signal});
    let visibleFrame=null,visibleIds=[];
    const visibleFaces=()=>{
        if(visibleFrame!==frame){
            visibleIds=[...geometry.faces].filter(([,f])=>{
                const xs=f.points.map(p=>p[0]),ys=f.points.map(p=>p[1]);
                return Math.max(...xs)>=frame.west&&Math.min(...xs)<=frame.east&&Math.max(...ys)>=frame.south&&Math.min(...ys)<=frame.north;
            }).map(([id])=>id);
            visibleFrame=frame;
        }
        return visibleIds.slice();
    };
    draw();return {update:draw,geometry,get contours(){return getContours();},view:()=>({...view}),setZoom:level=>navigate('zoom',level),
        visibleFaces,
        setTerrainColors(value){
            const next=terrainColorMap(value,models.local.surface.faces.map(f=>f.id));
            if(next===false)return false;
            analysisColors=next;draw();return true;
        }};
}
