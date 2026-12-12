// SPDX-License-Identifier: MIT
// Presentation of already calculated, exact UTC solar ray results. Never
// extrapolate a shadow between points or between time samples.
import {solarCacheStats,solarCacheText} from './terrain-solar-windows.js';
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const equal=(a,b)=>JSON.stringify(a)===JSON.stringify(b);
const decimal=(v,lo,hi)=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=lo&&Number(v)<=hi;
const colors=Object.freeze({'sampled-clear':'#c88a16','sampled-obstructed':'#465c91','sampled-contact':'#a761a5','unknown':'#89919c'});
const knownPair=v=>v==='sampled-clear'||v==='sampled-obstructed';
export function sectionSolarColor(state){return Object.hasOwn(colors,state)?colors[state]:null;}
export function sectionSolarBoundaries(rows){
    const pairs=[];
    for(let i=1;i<rows.length;i++){
        const a=rows[i-1].solar_state,b=rows[i].solar_state;
        if(knownPair(a)&&knownPair(b)&&a!==b)pairs.push([i-1,i]);
    }
    return pairs;
}
export function sectionSolarPacket(models,section,bearing){
    const p=models?.section_solar_timeline,o=models?.observation;
    if(p?.format!==1||!['ready','budget','unavailable'].includes(p.state)||
        !digest(p.plan_sha256)||!digest(p.dataset_sha256)||!digest(p.terrain_sha256)||p.terrain_sha256!==o?.terrain_sha256||
        (o?.terrain_surface&&p.dataset_sha256!==o.terrain_surface.dataset_sha256)||
        !digest(p.section_sha256)||p.section_sha256!==o?.section_sha256||
        !digest(p.track_sha256)||p.track_sha256!==o?.track_sha256||
        !digest(p.observation_sha256)||p.observation_sha256!==models.binding?.observation_sha256||
        !equal(p.engine,o?.engine)||o?.mode!=='topocentric-geometric'||p.bearing!==bearing||
        !Number.isSafeInteger(bearing)||bearing<0||bearing>=180||bearing%5!==0||
        !(section?.samples instanceof Map)||!Array.isArray(p.points)||!p.points.length||p.points.length>33||
        !Array.isArray(p.epochs)||!p.epochs.length||!equal(p.epochs,models.timeline?.frames?.map(f=>f.epoch))||
        p.epochs.some((t,i)=>!Number.isSafeInteger(t)||(i&&t<=p.epochs[i-1]))||
        !Array.isArray(p.frames)||!Array.isArray(p.distances_m))return null;
    const ids=new Set();
    for(const [i,row] of p.points.entries()){
        if(!row||!decimal(row.distance_m,-500000,500000)||!decimal(row.latitude,-90,90)||!decimal(row.longitude,-180,180)||
            (i&&Number(row.distance_m)<=Number(p.points[i-1].distance_m))||typeof row.state!=='string'||!row.state)return null;
        if(row.state==='ok'){
            if(row.point_id!=='section-point-'+i||!section.samples.has(row.point_id)||!decimal(row.height_m,-10000,12000))return null;
            ids.add(row.point_id);
        }else if(row.point_id!==null||row.height_m!==null)return null;
    }
    if(ids.size!==section.samples.size||[...section.samples.keys()].some(id=>!ids.has(id)))return null;
    if(p.state!=='ready')return p.frames.length===0&&p.distances_m.length===0&&p.cache===undefined?p:null;
    if(p.cache!==undefined&&!solarCacheStats(p.cache,p.epochs.length-1))return null;
    const count=p.epochs.length*p.points.length,radials=p.distances_m.length;
    if(count>2048||radials<1||radials>128||count*radials>65536||p.frames.length!==p.epochs.length||
        p.distances_m.some((d,i)=>!decimal(d,1,500000)||(i&&Number(d)<=Number(p.distances_m[i-1]))))return null;
    for(const [i,f] of p.frames.entries()){
        if(f?.epoch!==p.epochs[i]||!digest(f.result_sha256)||!Array.isArray(f.rows)||f.rows.length!==p.points.length)return null;
        for(const [j,row] of f.rows.entries()){
            if(!row||!sectionSolarColor(row.solar_state)||!Number.isSafeInteger(row.available_samples)||
                row.available_samples<0||row.available_samples>radials)return null;
            for(const [key,lo,hi] of [['solar_altitude_degrees',-90,90],['solar_azimuth_degrees',0,360],
                ['maximum_sampled_altitude_degrees',-90,90],['sampled_clearance_degrees',-180,180],['peak_distance_m',1,500000]])
                if(row[key]!==null&&!decimal(row[key],lo,hi))return null;
            if(p.points[j].point_id===null&&(row.solar_state!=='unknown'||row.available_samples!==0||
                ['solar_altitude_degrees','solar_azimuth_degrees','maximum_sampled_altitude_degrees','sampled_clearance_degrees','peak_distance_m'].some(k=>row[k]!==null)))return null;
            if(row.solar_state!=='unknown'&&(row.solar_altitude_degrees===null||row.solar_azimuth_degrees===null||
                row.maximum_sampled_altitude_degrees===null||row.sampled_clearance_degrees===null||row.available_samples<1))return null;
            if(['sampled-clear','sampled-contact'].includes(row.solar_state)&&row.available_samples!==radials)return null;
        }
        if(!equal(f.boundaries,sectionSolarBoundaries(f.rows)))return null;
    }
    return p;
}
export function sectionSolarAt(packet,epoch){
    return packet?.state==='ready'?packet.frames.find(f=>f.epoch===epoch)??null:null;
}
export function sectionSolarPlot(packet,frame){
    if(!frame)return null;
    const points=new Map();
    for(const [i,row] of frame.rows.entries()){
        const id=packet.points[i].point_id;if(id)points.set(id,row.solar_state);
    }
    return {points,boundaries:frame.boundaries.map(pair=>pair.map(i=>packet.points[i].point_id))};
}
export function attachSectionSolarTimeline(root,models,section,bearing,timeline,signal,onChange){
    const host=root.querySelector('[data-section-shadow-results]'),toggle=root.querySelector('input[data-section-shadow-toggle]'),
        legend=root.querySelector('[data-section-shadow-legend]');
    if(!host||!toggle||!legend||!timeline||signal.aborted)return null;
    const status=host.querySelector('[data-section-shadow-status]'),table=host.querySelector('[data-section-shadow-table]'),
        tbody=host.querySelector('[data-section-shadow-rows]'),boundary=host.querySelector('[data-section-shadow-boundaries]'),
        list=boundary?.querySelector('ul'),source=host.querySelector('[data-section-shadow-source]'),
        time=legend.querySelector('[data-section-shadow-time]');
    if(!status||!table||!tbody||!boundary||!list||!source||!time)return null;
    const doc=host.ownerDocument,labels=JSON.parse(host.dataset.states);
    const fmt=new Intl.NumberFormat(root.lang||doc.documentElement.lang||'en',{maximumFractionDigits:4,useGrouping:false});
    const number=v=>v===null?'—':fmt.format(Number(v));
    const packet=sectionSolarPacket(models,section,bearing);
    // These are view-owned nodes; a new observation receives a new attachment.
    // Keep coordinate cells and the table structure stable across UTC frames.
    const fields=['solar_altitude_degrees','solar_azimuth_degrees','maximum_sampled_altitude_degrees',
        'sampled_clearance_degrees','peak_distance_m','available_samples','solar_state'];
    const setText=(node,value)=>{const text=String(value);if(node.textContent!==text)node.textContent=text;};
    let stale=false,last=null,rowCells=[],boundaryNodes=[],distances=[];
    const buildRows=()=>{
        distances=packet.points.map(p=>number(p.distance_m));
        const rows=packet.points.map((p,i)=>{
            const tr=doc.createElement('tr'),cells=Array.from({length:9},()=>doc.createElement('td'));
            cells[0].textContent=distances[i];cells[1].textContent=number(p.height_m);
            tr.append(...cells);rowCells.push(cells);return tr;
        });
        tbody.replaceChildren(...rows);
    };
    const updateRows=frame=>{
        if(!rowCells.length)buildRows();
        for(const [i,r] of frame.rows.entries()){
            const previous=last?.rows[i],cells=rowCells[i];
            for(const [j,key] of fields.entries()){
                if(previous&&previous[key]===r[key])continue;
                const value=key==='solar_state'?labels[r[key]]:key==='available_samples'?
                    r[key]+' / '+packet.distances_m.length:number(r[key]);
                // The original DOM setter renders null as empty text.
                setText(cells[j+2],value??'');
            }
        }
        if(boundaryNodes.length!==frame.boundaries.length){
            boundaryNodes=frame.boundaries.map((_,i)=>boundaryNodes[i]??doc.createElement('li'));
            list.replaceChildren(...boundaryNodes);
        }
        for(const [i,[a,b]] of frame.boundaries.entries()){
            const old=last?.boundaries[i];
            if(old?.[0]===a&&old?.[1]===b&&last.rows[a].solar_state===frame.rows[a].solar_state&&
                last.rows[b].solar_state===frame.rows[b].solar_state)continue;
            setText(boundaryNodes[i],distances[a]+' – '+distances[b]+' m · '+
                labels[frame.rows[a].solar_state]+' → '+labels[frame.rows[b].solar_state]);
        }
    };
    const clear=message=>{
        status.textContent=message;tbody.replaceChildren();list.replaceChildren();source.textContent='';
        table.hidden=true;boundary.hidden=true;legend.hidden=true;time.textContent='';last=null;
        rowCells=[];boundaryNodes=[];distances=[];
    };
    toggle.disabled=packet?.state!=='ready';
    toggle.checked=!toggle.disabled&&root.dataset.sectionShadowVisible!=='off';
    clear(packet?.state==='budget'?host.dataset.limit:host.dataset.unavailable);
    const update=()=>{
        if(signal.aborted)return null;
        if(stale){clear(host.dataset.stale);return null;}
        const epoch=models.timeline.frames[timeline.index()]?.epoch,frame=sectionSolarAt(packet,epoch);
        if(!frame){clear(packet?.state==='budget'?host.dataset.limit:host.dataset.unavailable);return null;}
        if(last?.epoch!==epoch){
            const date=new Date(epoch*1000).toISOString();
            status.textContent=date;time.textContent=date;
            source.textContent='SHA-256 · '+frame.result_sha256+' · DEM '+packet.dataset_sha256+solarCacheText(packet.cache,host.dataset);
            updateRows(frame);
            table.hidden=false;boundary.hidden=!frame.boundaries.length;last=frame;
        }
        legend.hidden=!toggle.checked;
        return toggle.checked?sectionSolarPlot(packet,frame):null;
    };
    toggle.addEventListener('change',()=>{root.dataset.sectionShadowVisible=toggle.checked?'on':'off';onChange();},{signal});
    const form=root.closest('[data-veda-observer]')?.querySelector('form[data-region-navigation-form]');
    const physical=new Set(['sky_latitude','sky_longitude','sky_height_m','sky_start','sky_hours','sky_minutes','sky_mode',
        'sky_height_mode','sky_ground_offset','sky_terrain_radius','sky_section','sky_section_solar_timeline','sky_bodies[]']);
    const invalidate=e=>{
        if(!physical.has(e.target.name)||stale)return;
        stale=true;toggle.disabled=true;clear(host.dataset.stale);onChange();
    };
    for(const event of ['input','change'])form?.addEventListener(event,invalidate,{signal});
    signal.addEventListener('abort',()=>{toggle.checked=false;toggle.disabled=true;clear(host.dataset.unavailable);},{once:true});
    return {update};
}
