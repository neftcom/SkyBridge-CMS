// SPDX-License-Identifier: MIT
// Validate only the transport partition and its provenance. No physical
// solar calculation or new source selection is performed in the browser.
const digest=v=>typeof v==='string'&&/^[a-f0-9]{64}$/.test(v);
const keys=['column_start','column_end','row_start','row_end'];
const decimal=v=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=1&&Number(v)<=500000;
export function solarWindowRectangles(view,limit){
    if(!view||!keys.every(k=>Number.isSafeInteger(view[k])&&view[k]>=0&&view[k]<=1023)||
        view.column_end<=view.column_start||view.row_end<=view.row_start||
        (view.column_end-view.column_start)*(view.row_end-view.row_start)>256||
        !Number.isSafeInteger(limit)||limit<1||limit>16)return null;
    const w=Math.floor(Math.sqrt(limit)),h=Math.floor(limit/w),out=[];
    for(let r=view.row_start;r<view.row_end;){
        const e=Math.min(view.row_end,(Math.floor(r/h)+1)*h);
        for(let c=view.column_start;c<view.column_end;){
            const z=Math.min(view.column_end,(Math.floor(c/w)+1)*w);
            out.push({column_start:c,column_end:z,row_start:r,row_end:e});c=z;
        }
        r=e;
    }
    return out;
}
export function solarWindowPlan(packet){
    const p=packet,v=p?.viewport,n=p?.total_cells;
    if(!p||!v||!Number.isSafeInteger(n)||n<1||n>256||
        !['frames','duration','both'].includes(p.mode)||!Array.isArray(p.epochs)||!p.epochs.length||p.epochs.length>512||
        !Number.isSafeInteger(p.start_utc)||!Number.isSafeInteger(p.end_utc_exclusive)||
        p.end_utc_exclusive<=p.start_utc||p.end_utc_exclusive-p.start_utc>86400||
        !Number.isSafeInteger(p.step_seconds)||p.step_seconds<60||p.step_seconds>3600||
        !keys.every(k=>Number.isSafeInteger(v[k])&&v[k]>=0&&v[k]<=1023)||
        v.column_end<=v.column_start||v.row_end<=v.row_start||
        (v.column_end-v.column_start)*(v.row_end-v.row_start)!==n||
        !Array.isArray(p.distances_m)||!p.distances_m.length||p.distances_m.length>128||
        p.distances_m.some((d,i)=>!decimal(d)||(i>0&&Number(d)<=Number(p.distances_m[i-1]))))return null;
    const bins=Math.ceil((p.end_utc_exclusive-p.start_utc)/p.step_seconds),
        frames=p.mode==='duration'?0:p.epochs.length,period=p.mode==='frames'?0:bins,radials=p.distances_m.length,
        work=(frames+period)*n,samples=work*radials;
    if(period>96||work>2048||samples>65536)return null;
    const il=Math.min(16,Math.floor(2048/radials)),
        dl=period?Math.min(16,Math.floor(256/period),Math.floor(8192/(period*radials))):0;
    if(il<1||(period&&dl<1))return null;
    const instant=frames?solarWindowRectangles(v,il):[],duration=period?solarWindowRectangles(v,dl):[];
    if(!instant||!duration)return null;
    const calls=instant.length*frames+duration.length;
    if(calls<1||calls>192)return null;
    return {format:1,algorithm:'native-solar-aligned-window-v1',frame_windows:instant,duration_windows:duration,
        potential_cell_times:work,potential_radial_samples:samples,api_calls:calls};
}
export function solarWindowReceipts(packet){
    if(packet?.format!==2)return null;
    const expected=solarWindowPlan(packet),plan=packet.window_plan;
    if(!expected||JSON.stringify(expected)!==JSON.stringify(plan)||
        !Array.isArray(packet.frames)||packet.frames.length!==(packet.mode==='duration'?0:packet.epochs.length)||
        (packet.mode==='frames'?packet.duration!==null:!packet.duration))return null;
    const matches=(result,windows)=>Array.isArray(result?.window_sha256)&&result.window_sha256.length===windows.length&&
        result.window_sha256.every(digest)&&digest(result.result_sha256);
    if(packet.frames.some(f=>!matches(f,plan.frame_windows))||
        (packet.duration!==null&&!matches(packet.duration,plan.duration_windows)))return null;
    if(packet.cache!==undefined&&!solarCacheStats(packet.cache,plan.api_calls))return null;
    return plan;
}

export function solarCacheStats(stats,total){
    if(!stats||Object.keys(stats).sort().join(',')!=='computed,hits,stored'||
        !Number.isSafeInteger(total)||total<0||
        !['hits','computed','stored'].every(k=>Number.isSafeInteger(stats[k])&&stats[k]>=0)||
        stats.hits+stats.computed!==total||stats.stored>stats.computed)return null;
    return stats;
}
export function solarCacheText(stats,labels){
    return stats&&labels.cacheReuse&&labels.cacheComputed?
        ' · '+labels.cacheReuse+': '+stats.hits+' / '+(stats.hits+stats.computed)+' · '+labels.cacheComputed+': '+stats.computed:'';
}
