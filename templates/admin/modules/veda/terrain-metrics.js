// SPDX-License-Identifier: MIT
// Native cell results are already calculated by Position; no gradient math.
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const decimal=(v,min,max)=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=min&&Number(v)<=max;
export function nativeTerrainMetrics(models){
    const m=models?.native_terrain_metrics,s=models?.observation?.terrain_surface;
    if(m?.format!==1||!digest(m.plan_sha256)||!digest(m.dataset_sha256)||!digest(m.source_sha256)||
        s?.dataset_sha256!==m.dataset_sha256||s?.source_sha256!==m.source_sha256||
        models.local?.surface?.source_sha256!==m.source_sha256||models.earth?.surface?.source_sha256!==m.source_sha256)return null;
    const v=m.viewport;
    if(!v||!['column_start','column_end','row_start','row_end'].every(k=>Number.isSafeInteger(v[k])&&v[k]>=0&&v[k]<=1023)||
        v.column_end<=v.column_start||v.row_end<=v.row_start||!Array.isArray(m.cells))return null;
    const count=(v.column_end-v.column_start)*(v.row_end-v.row_start);
    if(count!==m.total_cells)return null;
    if(m.result_sha256===null)return m.cells.length===0&&m.available_cells===0&&m.flat_cells===0&&
        m.state===(count>256?'zoom-required':'unavailable')?m:null;
    if(count>256||!digest(m.result_sha256)||m.cells.length!==count)return null;
    let i=0,available=0,flat=0;
    for(let row=v.row_start;row<v.row_end;row++)for(let col=v.column_start;col<v.column_end;col++){
        const c=m.cells[i++];
        if(c?.row!==row||c.column!==col||!decimal(c.center?.latitude,-90,90)||!decimal(c.center?.longitude,-180,180))return null;
        if(c.state==='ok'){
            if(!decimal(c.center_height_m,-10000,12000)||!decimal(c.slope_degrees,0,90)||
                (c.aspect_degrees===null?Number(c.slope_degrees)!==0:!decimal(c.aspect_degrees,0,360)||Number(c.aspect_degrees)===360))return null;
            available++;if(c.aspect_degrees===null)flat++;
        }else if(!['nodata','unavailable-window'].includes(c.state)||c.center_height_m!==null||c.slope_degrees!==null||c.aspect_degrees!==null)return null;
    }
    const state=available===0?'unavailable':available===count?'complete':'partial';
    return m.state===state&&m.available_cells===available&&m.flat_cells===flat?m:null;
}
export function attachNativeTerrainMetrics(root,models){
    const host=root.querySelector('[data-native-terrain-metrics]');if(!host)return;
    const rows=host.querySelector('[data-native-metrics-rows]'),table=host.querySelector('[data-native-metrics-table]'),
        status=host.querySelector('[data-native-metrics-status]'),source=host.querySelector('[data-native-metrics-source]');
    if(!rows||!table||!status||!source)return;
    rows.replaceChildren();table.hidden=true;source.textContent='';status.textContent=host.dataset.unknown;
    const m=nativeTerrainMetrics(models);if(!m)return;
    if(m.state==='zoom-required'){status.textContent=host.dataset.limit;return;}
    if(m.result_sha256===null)return;
    status.textContent=m.available_cells+' / '+m.total_cells;
    source.textContent='SHA-256 · '+m.result_sha256;
    const locale=root.lang||root.ownerDocument.documentElement.lang||'en',format=new Intl.NumberFormat(locale,{maximumSignificantDigits:9,useGrouping:false});
    const fmt=v=>v===null?'—':format.format(Number(v));
    const doc=rows.ownerDocument,nodes=m.cells.map(c=>{
        const tr=doc.createElement('tr');
        for(const v of [c.row+'/'+c.column,fmt(c.center.latitude),fmt(c.center.longitude),fmt(c.center_height_m),
            fmt(c.slope_degrees),fmt(c.aspect_degrees),c.state!=='ok'?host.dataset.unknown:c.aspect_degrees===null?host.dataset.flat:'✓']){
            const td=doc.createElement('td');td.textContent=v;tr.append(td);
        }
        return tr;
    });
    rows.replaceChildren(...nodes);table.hidden=false;
}
