// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {solarWindowRectangles,solarWindowPlan,solarWindowReceipts,solarCacheStats,solarCacheText} from '../templates/admin/modules/veda/terrain-solar-windows.js';
import {nativeSolarPacket} from '../templates/admin/modules/veda/terrain-solar.js';
const view=(x,y,w,h)=>({column_start:x,column_end:x+w,row_start:y,row_end:y+h});
const indices=v=>{const out=[];for(let r=v.row_start;r<v.row_end;r++)for(let c=v.column_start;c<v.column_end;c++)out.push(r+'/'+c);return out;};
for(const v of [view(0,0,16,16),view(1,3,7,5),view(100,2,256,1),view(2,100,1,256)])
    for(let limit=1;limit<=16;limit++){
        const ws=solarWindowRectangles(v,limit),cells=ws.flatMap(indices);
        assert(ws.every(w=>indices(w).length>0&&indices(w).length<=limit));
        assert.equal(new Set(cells).size,cells.length);
        assert.deepEqual(cells.sort(),indices(v).sort());
    }
assert.equal(solarWindowRectangles(view(0,0,257,1),16),null);
const h='a'.repeat(64),engine={provider:'fixture'},epochs=[1000,4600,8199];
const base={format:2,mode:'both',state:'ready',viewport:view(0,0,16,16),total_cells:256,start_utc:1000,end_utc_exclusive:8200,
    step_seconds:3600,epochs,distances_m:['25','50','100','150','200','500','1000','1500']};
const plan=solarWindowPlan(base);
assert.equal(plan.potential_cell_times,1280);assert.equal(plan.potential_radial_samples,10240);
assert.equal(plan.frame_windows.length,16);assert.equal(plan.duration_windows.length,16);assert.equal(plan.api_calls,64);
const small={...base,mode:'duration',viewport:view(0,0,4,4),total_cells:16,end_utc_exclusive:87400,step_seconds:900};
assert.equal(solarWindowPlan(small).duration_windows.length,8);
assert.equal(solarWindowPlan({...small,step_seconds:600}),null);
for(const p of [{...base,total_cells:257,viewport:view(0,0,257,1)},{...base,epochs:Array.from({length:20},(_,i)=>i)},
    {...base,distances_m:['50','25']},{...base,viewport:view(0,0,15,16)}])assert.equal(solarWindowPlan(p),null);
const v=view(1,2,7,5),cells=indices(v).map(key=>{const [r,c]=key.split('/').map(Number);return {row:r,column:c,
    center:{latitude:String(r/1000),longitude:String(c/1000)},state:(r+c)%5===0?'nodata':'ok'};});
const p={...base,viewport:v,total_cells:cells.length,plan_sha256:h,dataset_sha256:h,source_sha256:h,observation_sha256:h,track_sha256:h,engine};
p.window_plan=solarWindowPlan(p);
const clear={shadow_state:'sampled-clear',sampled_direct_factor:'0.5',incidence_cosine:'0.5',unoccluded_projected_factor:'0.5',
    solar_altitude_degrees:'45',solar_azimuth_degrees:'90',sampled_clearance_degrees:'10',available_radial_samples:8};
const unknown={shadow_state:'unknown',sampled_direct_factor:null,incidence_cosine:null,unoccluded_projected_factor:null,
    solar_altitude_degrees:null,solar_azimuth_degrees:null,sampled_clearance_degrees:null,available_radial_samples:0};
p.frames=epochs.map(epoch=>({epoch,result_sha256:h,window_sha256:p.window_plan.frame_windows.map(()=>h),
    cells:cells.map(c=>c.state==='ok'?{...clear}:{...unknown})}));
p.duration={result_sha256:h,bins:2,window_sha256:p.window_plan.duration_windows.map(()=>h),cells:cells.map(c=>c.state==='ok'?
    {sampled_lit_bin_seconds:3600,sampled_dark_bin_seconds:3600,unknown_bin_seconds:0,sampled_lit_fraction:'0.5'}:
    {sampled_lit_bin_seconds:0,sampled_dark_bin_seconds:0,unknown_bin_seconds:7200,sampled_lit_fraction:null})};
const model={native_terrain_solar:p,native_terrain_metrics:{plan_sha256:h,source_sha256:h,dataset_sha256:h,viewport:v,
    total_cells:cells.length,cells,result_sha256:h},earth:{surface:{source_sha256:h}},local:{surface:{source_sha256:h}},
    observation:{terrain_surface:{source_sha256:h,dataset_sha256:h},track_sha256:h,engine},
    binding:{observation_sha256:h},timeline:{frames:epochs.map(epoch=>({epoch}))}};
assert.equal(solarWindowReceipts(p),p.window_plan);assert.equal(nativeSolarPacket(model),p);
assert(p.total_cells>16&&p.window_plan.frame_windows.length>1);
p.cache={hits:p.window_plan.api_calls,computed:0,stored:0};assert.equal(nativeSolarPacket(model),p);
assert.equal(solarCacheStats(p.cache,p.window_plan.api_calls),p.cache);
assert(solarCacheText(p.cache,{cacheReuse:'Reuse',cacheComputed:'Compute'}).includes('Reuse: '+p.cache.hits));
for(const bad of [{hits:-1,computed:p.window_plan.api_calls+1,stored:0},{hits:p.window_plan.api_calls,computed:0,stored:1},{...p.cache,extra:true}]){
    p.cache=bad;assert.equal(nativeSolarPacket(model),null);
}
delete p.cache;
for(const mutate of [
    p=>p.window_plan.frame_windows.pop(),
    p=>p.window_plan.frame_windows[1]=p.window_plan.frame_windows[0],
    p=>p.window_plan.frame_windows.reverse(),
    p=>p.window_plan.duration_windows[0].column_end++,
    p=>p.window_plan.potential_cell_times--,
    p=>p.window_plan.api_calls--,
    p=>p.frames[0].window_sha256.pop(),
    p=>p.frames[1].window_sha256[0]='invalid',
    p=>p.duration.window_sha256.push(h),
    p=>p.frames[0].cells.pop(),
    p=>p.duration.cells.pop()
]){
    const bad=structuredClone(model);mutate(bad.native_terrain_solar);assert.equal(nativeSolarPacket(bad),null);
}
const budget=structuredClone(model);
Object.assign(budget.native_terrain_solar,{state:'budget',frames:[],duration:null,distances_m:[],window_plan:null});
assert.equal(nativeSolarPacket(budget).state,'budget');
budget.native_terrain_solar.window_plan=p.window_plan;assert.equal(nativeSolarPacket(budget),null);
console.log('VEDA_SOLAR_WINDOWS=PASS deterministic exact partition, enlarged packets, per-window receipts and closed failures');
