// SPDX-License-Identifier: MIT
// Native-cell results only: no re-sampling, interpolation or DEM shadow solver.
import {solarWindowReceipts,solarCacheText} from './terrain-solar-windows.js';
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const equal=(a,b)=>JSON.stringify(a)===JSON.stringify(b);
const decimal=(v,min,max)=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=min&&Number(v)<=max;
const states=['sampled-clear','sampled-obstructed','back-facing','sampled-contact','unknown'];
export function nativeSolarPacket(models){
    const p=models?.native_terrain_solar,m=models?.native_terrain_metrics,s=models?.observation?.terrain_surface;
    if(![1,2].includes(p?.format)||!['frames','duration','both'].includes(p.mode)||!['ready','budget','unavailable'].includes(p.state)||
        !digest(p.source_sha256)||p.source_sha256!==s?.source_sha256||p.source_sha256!==models.local?.surface?.source_sha256||
        p.source_sha256!==models.earth?.surface?.source_sha256||!digest(p.dataset_sha256)||p.dataset_sha256!==s?.dataset_sha256||
        !digest(p.observation_sha256)||p.observation_sha256!==models.binding?.observation_sha256||
        !digest(p.track_sha256)||p.track_sha256!==models.observation?.track_sha256||!equal(p.engine,models.observation.engine)||
        !m||!digest(p.plan_sha256)||p.plan_sha256!==m.plan_sha256||p.source_sha256!==m.source_sha256||p.dataset_sha256!==m.dataset_sha256||!equal(p.viewport,m.viewport)||
        p.total_cells!==m.total_cells||!Array.isArray(p.epochs)||!equal(p.epochs,models.timeline?.frames?.map(f=>f.epoch))||
        !Number.isSafeInteger(p.start_utc)||!Number.isSafeInteger(p.end_utc_exclusive)||p.end_utc_exclusive<=p.start_utc||
        !Number.isSafeInteger(p.step_seconds)||p.step_seconds<1||p.epochs[0]!==p.start_utc||p.epochs.at(-1)!==p.end_utc_exclusive-1||
        !Array.isArray(p.frames)||!Array.isArray(p.distances_m)||p.epochs.some((t,i)=>!Number.isSafeInteger(t)||
            (i>0&&(t<=p.epochs[i-1]||t!==Math.min(p.end_utc_exclusive-1,p.epochs[i-1]+p.step_seconds)))))return null;
    if(p.state!=='ready')return p.frames.length===0&&p.duration===null&&p.distances_m.length===0&&
        (p.format===1||p.window_plan===null)&&p.cache===undefined?p:null;
    const v=p.viewport,n=p.total_cells;
    if(!v||!['column_start','column_end','row_start','row_end'].every(k=>Number.isSafeInteger(v[k])&&v[k]>=0)||
        !Number.isSafeInteger(n)||n<1||n>(p.format===2?256:16)||v.column_end<=v.column_start||v.row_end<=v.row_start||
        (v.column_end-v.column_start)*(v.row_end-v.row_start)!==n||!Array.isArray(m.cells)||m.cells.length!==n||
        !digest(m.result_sha256)||!p.distances_m.length||p.distances_m.length>128||
        p.distances_m.some((d,i)=>!decimal(d,1,500000)||(i&&Number(d)<=Number(p.distances_m[i-1]))))return null;
    let index=0;
    for(let row=v.row_start;row<v.row_end;row++)for(let col=v.column_start;col<v.column_end;col++){
        const c=m.cells[index++];if(c?.row!==row||c.column!==col||!decimal(c.center?.latitude,-90,90)||!decimal(c.center?.longitude,-180,180)||
            !['ok','nodata','unavailable-window'].includes(c.state))return null;
    }
    if(p.mode==='duration'?p.frames.length!==0:p.frames.length!==p.epochs.length)return null;
    const bins=p.mode==='frames'?0:Math.ceil((p.end_utc_exclusive-p.start_utc)/p.step_seconds);
    if(p.format===2?!solarWindowReceipts(p):
        bins>96||(p.frames.length+bins)*n>256||(p.frames.length+bins)*n*p.distances_m.length>8192)return null;
    for(const [i,f] of p.frames.entries()){
        if(f?.epoch!==p.epochs[i]||!digest(f.result_sha256)||!Array.isArray(f.cells)||f.cells.length!==n)return null;
        for(const [j,c] of f.cells.entries()){
            if(!c||!states.includes(c.shadow_state)||(m.cells[j].state==='ok'?!decimal(c.incidence_cosine,-1,1):c.incidence_cosine!==null||c.shadow_state!=='unknown'))return null;
            const factor=c.sampled_direct_factor;
            if(c.shadow_state==='sampled-clear'?(!decimal(factor,0,1)||Number(factor)<=0):
                ['sampled-obstructed','back-facing'].includes(c.shadow_state)?!decimal(factor,0,0):factor!==null)return null;
            for(const [key,min,max] of [['solar_altitude_degrees',-90,90],['solar_azimuth_degrees',0,360],['unoccluded_projected_factor',0,1],['sampled_clearance_degrees',-180,180]])
                if(c[key]!==null&&!decimal(c[key],min,max))return null;
            if(!Number.isSafeInteger(c.available_radial_samples)||c.available_radial_samples<0||c.available_radial_samples>p.distances_m.length)return null;
        }
    }
    const duration=p.duration,total=p.end_utc_exclusive-p.start_utc;
    if(p.mode==='frames'){if(duration!==null)return null;}
    else{
        if(!digest(duration?.result_sha256)||duration.bins!==Math.ceil(total/p.step_seconds)||
            !Array.isArray(duration.cells)||duration.cells.length!==n)return null;
        for(const c of duration.cells){
            if(!c)return null;
            const times=[c.sampled_lit_bin_seconds,c.sampled_dark_bin_seconds,c.unknown_bin_seconds];
            if(!times.every(t=>Number.isSafeInteger(t)&&t>=0)||times.reduce((a,b)=>a+b,0)!==total||
                (times[2]===0?!decimal(c.sampled_lit_fraction,0,1):c.sampled_lit_fraction!==null))return null;
        }
    }
    return p;
}
export function solarFrameAt(packet,epoch){
    return packet?.state==='ready'?packet.frames.find(f=>f.epoch===epoch)??null:null;
}
export function solarCellColor(value,state='sampled-clear'){
    if(state==='sampled-contact')return '#a761a5';
    if(value===null||state==='unknown')return '#aeb8bf';
    if(state==='sampled-obstructed')return '#465c91';
    if(state==='back-facing')return '#59636a';
    if(!decimal(value,0,1))return '#aeb8bf';
    return ['#59636a','#9d9968','#d7b85c','#f0c657','#ffe29a'][Math.min(4,Math.floor(Number(value)*5))];
}
function svgNode(doc,tag,attrs,text){
    const n=doc.createElementNS('http://www.w3.org/2000/svg',tag);
    for(const [k,v] of Object.entries(attrs))n.setAttribute(k,String(v));
    if(text!==undefined)n.textContent=text;return n;
}
export function attachNativeSolarMap(root,models,timeline,signal,link=null){
    const host=root.querySelector('[data-native-solar-map]');if(!host||signal.aborted)return null;
    const svg=host.querySelector('svg'),status=host.querySelector('[data-solar-status]'),mode=host.querySelector('[data-solar-map-mode]'),
        table=root.querySelector('[data-solar-cell-rows]'),source=root.querySelector('[data-solar-map-source]'),
        frameHead=root.querySelector('[data-solar-frame-head]'),durationHead=root.querySelector('[data-solar-duration-head]'),
        notice=host.querySelector('[data-solar-map-notice]'),legend=host.querySelector('[data-solar-map-legend]'),
        scroll=host.querySelector('[data-solar-map-scroll]'),frameLegend=host.querySelector('[data-solar-frame-legend]'),durationLegend=host.querySelector('[data-solar-duration-legend]');
    if(!svg||!status||!mode||!table||!source||!frameHead||!durationHead||!notice||!legend||!scroll||!frameLegend||!durationLegend||!timeline)return null;
    const doc=svg.ownerDocument,labels=JSON.parse(host.dataset.states),format=new Intl.NumberFormat(root.lang||doc.documentElement.lang||'en',{maximumFractionDigits:4});
    const receipts=root.querySelector('[data-solar-window-receipts]'),receiptList=receipts?.querySelector('ul');
    const fmt=v=>v===null||v===undefined?'—':format.format(Number(v));
    const clearReceipts=()=>{if(receipts)receipts.hidden=true;receiptList?.replaceChildren();};
    const clear=()=>{clearReceipts();svg.replaceChildren();table.replaceChildren();source.textContent='';mode.disabled=true;frameHead.hidden=true;durationHead.hidden=true;legend.hidden=true;scroll.hidden=true;notice.textContent='';status.textContent=host.dataset.unknown;};
    clear();
    const p=nativeSolarPacket(models);
    if(!p||p.state!=='ready'){if(p?.state==='budget')status.textContent=host.dataset.limit;return null;}
    const v=p.viewport,metrics=models.native_terrain_metrics.cells,size=52,margin=24,w=(v.column_end-v.column_start)*size+2*margin,h=(v.row_end-v.row_start)*size+2*margin;
    svg.setAttribute('viewBox','0 0 '+w+' '+h);svg.setAttribute('width',w);svg.setAttribute('height',h);
    mode.options[0].disabled=!p.frames.length;mode.options[1].disabled=!p.duration;
    mode.value=p.mode==='duration'||(root.dataset.solarMapMode==='duration'&&p.duration)?'duration':'frames';
    mode.disabled=p.mode!=='both';root.dataset.solarMapMode=mode.value;
    // Geometry and keyboard-focusable rows are stable across time changes.
    // Rebuild only for a different result kind (column schema), otherwise
    // update attributes/text in place. Hidden views catch up when revealed.
    let nodes=[],lastFrame=null,lastMode=null,lastSelected=null;
    const setText=(node,value)=>{const text=String(value);if(node.textContent!==text)node.textContent=text;};
    const setAttr=(node,key,value)=>{if(node.getAttribute(key)!==value)node.setAttribute(key,value);};
    const updateSelection=selected=>{
        if(selected===lastSelected)return;
        for(const i of [lastSelected,selected])if(Number.isInteger(i)&&nodes[i]){
            const n=nodes[i],active=i===selected;
            n.group.toggleAttribute('data-solar-cell-active',active);n.row.toggleAttribute('data-native-cell-active',active);
            if(n.button)n.button.setAttribute('aria-pressed',String(active));
        }
        lastSelected=selected;
    };
    const build=(period,windows)=>{
        nodes=[];lastSelected=null;
        const groups=[],rows=[];
        for(const [i,m] of metrics.entries()){
            const key=m.row+'/'+m.column,x=margin+(m.column-v.column_start)*size,y=margin+(v.row_end-1-m.row)*size,linked=link?.cells.has(i);
            const group=svgNode(doc,'g',{'data-native-solar-cell':key,...(linked?{'data-solar-cell-linked':i}:{})}),
                tip=svgNode(doc,'title',{}),rect=svgNode(doc,'rect',{x:x+1,y:y+1,width:size-2,height:size-2,rx:2,stroke:'#59636a','stroke-width':.8}),
                label=svgNode(doc,'text',{x:x+size/2,y:y+size/2+4,'text-anchor':'middle',fill:'#101820','font-size':11,stroke:'#fff','stroke-width':2,'paint-order':'stroke'});
            group.append(tip,rect,label);groups.push(group);
            const row=doc.createElement('tr'),cellId=doc.createElement('td');let button=null;
            if(linked){button=doc.createElement('button');button.type='button';button.textContent=key;
                button.dataset.solarCellSelect=String(i);button.setAttribute('aria-pressed','false');cellId.append(button);}
            else cellId.textContent=key;
            row.append(cellId);
            for(const value of [fmt(m.center.latitude),fmt(m.center.longitude)]){
                const td=doc.createElement('td');td.textContent=value;row.append(td);
            }
            const values=[];
            for(let j=0;j<(period?4:8);j++){const td=doc.createElement('td');row.append(td);values.push(td);}
            rows.push(row);nodes.push({key,group,tip,rect,label,row,button,values});
        }
        if(windows.length>1)for(const window of windows)groups.push(svgNode(doc,'rect',{'data-solar-window':'',
            x:margin+(window.column_start-v.column_start)*size,y:margin+(v.row_end-window.row_end)*size,
            width:(window.column_end-window.column_start)*size,height:(window.row_end-window.row_start)*size,
            fill:'none',stroke:'#273747','stroke-dasharray':'5 3','stroke-width':1.5,'pointer-events':'none'}));
        groups.push(svgNode(doc,'text',{x:margin,y:17},'N ↑'),svgNode(doc,'text',{x:w-margin,y:h-6,'text-anchor':'end'},'E →'));
        svg.replaceChildren(...groups);table.replaceChildren(...rows);
    };
    const draw=()=>{
        if(signal.aborted)return;
        if(lastFrame!==null&&root.dataset.activeView&&root.dataset.activeView!=='solar'&&root.dataset.activeResultTab!=='solar-cells')return;
        const period=mode.value==='duration',epoch=p.epochs[timeline.index()],f=period?p.duration:solarFrameAt(p,epoch);
        const selected=link?.faces.get(link.selected())??null;
        if(!f){clear();mode.disabled=p.mode!=='both';nodes=[];lastFrame=lastMode=lastSelected=null;return;}
        if(f===lastFrame&&mode.value===lastMode){updateSelection(selected);return;}
        const windows=p.format===2?(period?p.window_plan.duration_windows:p.window_plan.frame_windows):[];
        const focused=table.contains(doc.activeElement)?doc.activeElement.dataset.solarCellSelect:null;
        if(lastMode!==mode.value||!nodes.length)build(period,windows);
        mode.disabled=p.mode!=='both';frameHead.hidden=period;durationHead.hidden=!period;
        legend.hidden=false;scroll.hidden=false;frameLegend.hidden=period;durationLegend.hidden=!period;
        notice.textContent=period?host.dataset.durationNotice:host.dataset.frameNotice;
        const date=t=>new Date(t*1000).toISOString();
        status.textContent=period?date(p.start_utc)+' – '+date(p.end_utc_exclusive)+' · '+host.dataset.bins+' '+f.bins:date(epoch);
        source.textContent='SHA-256 · '+f.result_sha256+' · DEM '+p.dataset_sha256+' · '+host.dataset.distances+': '+p.distances_m.join(', ')+' m'+solarCacheText(p.format===2?p.cache:null,host.dataset);
        clearReceipts();
        if(windows.length){
            status.textContent+=' · '+host.dataset.windows+': '+windows.length;
            if(receiptList&&receipts){
                receiptList.replaceChildren(...windows.map((w,i)=>{const li=doc.createElement('li');
                    li.textContent='R '+w.row_start+'–'+(w.row_end-1)+' / C '+w.column_start+'–'+(w.column_end-1)+' · SHA-256 '+f.window_sha256[i];return li;}));
                receipts.hidden=false;
            }
        }
        for(const [i,c] of f.cells.entries()){
            const n=nodes[i],value=period?c.sampled_lit_fraction:c.sampled_direct_factor,state=period?(value===null?'unknown':'sampled-clear'):c.shadow_state;
            setText(n.tip,n.key+' · '+(period?fmt(value):labels[state]+' · '+fmt(value)));
            setAttr(n.rect,'fill',solarCellColor(value,state));setText(n.label,value===null?'×':fmt(value));
            const values=period?[fmt(c.sampled_lit_bin_seconds),fmt(c.sampled_dark_bin_seconds),fmt(c.unknown_bin_seconds),fmt(c.sampled_lit_fraction)]:
                [labels[state],fmt(c.solar_altitude_degrees),fmt(c.solar_azimuth_degrees),c.incidence_cosine===null?'—':fmt(Math.acos(Number(c.incidence_cosine))*180/Math.PI),
                    fmt(c.unoccluded_projected_factor),fmt(c.sampled_direct_factor),fmt(c.sampled_clearance_degrees),fmt(c.available_radial_samples)];
            values.forEach((value,j)=>setText(n.values[j],value));
        }
        updateSelection(selected);
        if(lastMode!==mode.value&&focused!==null&&focused!==undefined)nodes[Number(focused)]?.button?.focus({preventScroll:true});
        lastFrame=f;lastMode=mode.value;
    };
    const choose=index=>{const ids=link?.cells.get(index);if(ids?.length&&!ids.includes(link.selected()))link.select(ids[0]);};
    svg.addEventListener('click',e=>{const node=e.target.closest?.('[data-solar-cell-linked]');if(node)choose(Number(node.dataset.solarCellLinked));},{signal});
    table.addEventListener('click',e=>{const node=e.target.closest?.('[data-solar-cell-select]');if(node)choose(Number(node.dataset.solarCellSelect));},{signal});
    for(const event of ['veda:timeline','veda:selection','veda:analysis-view','veda:result-tab'])root.addEventListener(event,draw,{signal});
    mode.addEventListener('change',()=>{root.dataset.solarMapMode=mode.value;draw();root.dispatchEvent(new Event('veda:solar-map-mode'));},{signal});
    signal.addEventListener('abort',clear,{once:true});draw();return {update:draw};
}
