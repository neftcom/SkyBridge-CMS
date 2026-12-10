// SPDX-License-Identifier: MIT
// Native DEM index-space presentation, not a metric map or a second solver.
import {nativeTerrainMetrics} from './terrain-metrics.js';

const size=40,margin=24;
const colors=['#e7ecec','#d1e5c1','#9dcc99','#edcf87','#df9975','#ab655c'];
export function gradientBand(value){
    if(typeof value!=='number'||!Number.isFinite(value)||value<0||value>90)return null;
    return value===0?0:value<5?1:value<15?2:value<30?3:value<45?4:5;
}
export function gradientArrow(azimuth){
    if(typeof azimuth!=='number'||!Number.isFinite(azimuth)||azimuth<0||azimuth>=360)return null;
    const a=azimuth*Math.PI/180,dx=Math.sin(a),dy=-Math.cos(a);
    return [[-10*dx,-10*dy],[10*dx,10*dy],[4*dx-4*dy,4*dy+4*dx],[4*dx+4*dy,4*dy-4*dx]];
}
export function gradientGeometry(models){
    const m=nativeTerrainMetrics(models);if(!m||m.result_sha256===null)return null;
    const v=m.viewport,columns=v.column_end-v.column_start,rows=v.row_end-v.row_start;
    return {width:columns*size+2*margin,height:rows*size+2*margin,metrics:m,cells:m.cells.map((c,index)=>({
        index,key:c.row+'/'+c.column,x:margin+(c.column-v.column_start)*size,y:margin+(v.row_end-1-c.row)*size,
        band:c.state==='ok'?gradientBand(Number(c.slope_degrees)):null,
        arrow:c.state==='ok'&&c.aspect_degrees!==null?gradientArrow(Number(c.aspect_degrees)):null,cell:c}))};
}
function svgNode(doc,tag,attributes,text){
    const n=doc.createElementNS('http://www.w3.org/2000/svg',tag);
    for(const [k,v] of Object.entries(attributes))n.setAttribute(k,String(v));
    if(text!==undefined)n.textContent=text;return n;
}
export function attachNativeGradientMap(root,models,signal){
    const host=root.querySelector('[data-native-gradient-map]');if(!host||signal.aborted)return null;
    const svg=host.querySelector('svg'),scroll=host.querySelector('[data-gradient-scroll]'),chooser=host.querySelector('[data-gradient-chooser]'),
        status=host.querySelector('[data-gradient-status]'),detail=host.querySelector('[data-gradient-detail]'),
        legend=host.querySelector('[data-gradient-legend]'),toggle=root.querySelector('[data-native-gradient-arrows]'),
        rows=root.querySelector('[data-native-metrics-rows]');
    if(!svg||!scroll||!chooser||!status||!detail||!legend||!toggle)return null;
    const doc=svg.ownerDocument,option=doc.createElement('option');option.value='';option.textContent='—';
    const clear=()=>{
        svg.replaceChildren();chooser.replaceChildren(option);chooser.disabled=true;toggle.disabled=true;
        scroll.hidden=true;legend.hidden=true;detail.textContent='';status.textContent=host.dataset.unknown;
        for(const row of rows?.children??[])row.removeAttribute('data-native-cell-active');
    };
    clear();const model=nativeTerrainMetrics(models),geometry=gradientGeometry(models);
    if(!geometry){if(model?.state==='zoom-required')status.textContent=host.dataset.limit;return null;}
    const format=new Intl.NumberFormat(root.lang||doc.documentElement.lang||'en',{maximumSignificantDigits:9,useGrouping:false});
    const fmt=v=>v===null?'—':format.format(Number(v));
    const describe=c=>c.row+'/'+c.column+' · '+fmt(c.center.latitude)+'°, '+fmt(c.center.longitude)+'° · '+
        (c.state==='ok'?host.dataset.slope+' '+fmt(c.slope_degrees)+'° · '+host.dataset.aspect+' '+
            (c.aspect_degrees===null?host.dataset.flat:fmt(c.aspect_degrees)+'°'):host.dataset.unknown);
    svg.setAttribute('viewBox','0 0 '+geometry.width+' '+geometry.height);
    svg.setAttribute('width',geometry.width);svg.setAttribute('height',geometry.height);
    const nodes=new Map();
    for(const g of geometry.cells){
        const {x,y,cell,key,band,arrow}=g,cx=x+size/2,cy=y+size/2;
        const group=svgNode(doc,'g',{'data-gradient-cell':key});
        group.append(svgNode(doc,'title',{},describe(cell)),svgNode(doc,'rect',{'data-gradient-rect':'',x:x+1,y:y+1,width:size-2,height:size-2,rx:2,
            fill:band===null?'#f8fafc':colors[band],stroke:'#85939a','stroke-width':.8}));
        if(band===null)group.append(svgNode(doc,'path',{'data-gradient-missing':'',d:`M${cx-8} ${cy-8}L${cx+8} ${cy+8}M${cx+8} ${cy-8}L${cx-8} ${cy+8}`,stroke:'#596b7b','stroke-width':2,fill:'none'}));
        else if(arrow===null)group.append(svgNode(doc,'circle',{'data-gradient-flat':'',cx,cy,r:3,fill:'#42534f'}));
        else{
            const p=arrow.map(([dx,dy])=>[cx+dx,cy+dy].map(v=>v.toFixed(4)).join(' '));
            const d='M'+p[0]+'L'+p[1]+'M'+p[2]+'L'+p[1]+'L'+p[3];
            group.append(svgNode(doc,'path',{'data-gradient-arrow':'',d,fill:'none',stroke:'#fff','stroke-width':4}),
                svgNode(doc,'path',{'data-gradient-arrow':'',d,fill:'none',stroke:'#263746','stroke-width':2}));
        }
        svg.append(group);nodes.set(key,{...g,group});
        const choice=doc.createElement('option');choice.value=key;choice.textContent=describe(cell);chooser.append(choice);
    }
    svg.append(svgNode(doc,'text',{x:margin,y:17},'N ↑'),svgNode(doc,'text',{x:geometry.width-margin,y:geometry.height-6,'text-anchor':'end'},'E →'));
    status.textContent=geometry.metrics.available_cells+' / '+geometry.metrics.total_cells;
    scroll.hidden=false;legend.hidden=false;chooser.disabled=false;toggle.disabled=!geometry.cells.some(c=>c.arrow!==null);
    const arrows=()=>svg.setAttribute('data-arrows-visible',String(toggle.checked));arrows();
    let selected=null;
    const select=key=>{
        if(signal.aborted||key!==''&&!nodes.has(key))return false;
        if(selected){selected.group.removeAttribute('data-gradient-active');rows?.children[selected.index]?.removeAttribute('data-native-cell-active');}
        selected=nodes.get(key)??null;chooser.value=key;detail.textContent=selected?describe(selected.cell):'';
        if(selected){selected.group.setAttribute('data-gradient-active','');rows?.children[selected.index]?.setAttribute('data-native-cell-active','');}
        return true;
    };
    svg.addEventListener('click',e=>{const key=e.target.closest?.('[data-gradient-cell]')?.getAttribute('data-gradient-cell');if(key)select(key);},{signal});
    chooser.addEventListener('change',()=>select(chooser.value),{signal});toggle.addEventListener('change',arrows,{signal});
    signal.addEventListener('abort',clear,{once:true});
    return {select,selected:()=>signal.aborted?null:selected?.key??null};
}
