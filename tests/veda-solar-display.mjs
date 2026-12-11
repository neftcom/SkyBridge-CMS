// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {solarUnit,solarDirection,globalSolarGeometry,localSolarGeometry,createCesiumSolarDisplay,createCesiumLocalSolarDisplay} from '../templates/admin/modules/veda/solar-display.js';
const eq=(a,b)=>assert.ok(a.every((v,i)=>Math.abs(v-b[i])<1e-10),a+' != '+b);
const sample={body:'sun',object_id:'p',epoch:123,distance_km:'10'};
const earth=new Map([['observer',[1000,0,0]],['p',[1000,5,0]]]);
eq(solarDirection(sample,earth,'geocentric','WGS84-ECEF-m'),[0,1,0]);
eq(solarDirection(sample,earth,'topocentric-geometric','WGS84-ECEF-m'),solarUnit([1000,10000,0]));
for(const invalid of [null,{...sample,body:'moon'},{...sample,epoch:NaN},{...sample,distance_km:null},{...sample,distance_km:' '},{...sample,object_id:'unknown'}])
    assert.equal(solarDirection(invalid,earth,'topocentric-geometric','WGS84-ECEF-m'),null);
const local=new Map([['observer',[0,0,0]],['p',[0,0,5]]]);
eq(solarDirection(sample,local,'topocentric-geometric','local-ENU-m'),[0,0,1]);
assert.equal(solarDirection(sample,local,'geocentric','local-ENU-m'),null);
assert.equal(localSolarGeometry([1,0,0],[0,0,0],100).length,0);
assert.equal(localSolarGeometry([0,0,-1],[0,0,0],100).length,0);
const rays=localSolarGeometry([0,0,1],[0,0,0],100);
assert.equal(rays.length,3);eq(rays[0][0],[0,0,92]);eq(rays[0][1],[0,0,12]);
for(const raw of [[1,0,0],[0,0,1],[0,0,-1],[2,4,8]]){
    const unit=solarUnit(raw),g=globalSolarGeometry(raw,100);
    assert.equal(g.normals.length,73);assert.deepEqual(g.normals[0],g.normals.at(-1));
    for(const v of g.normals){
        assert.ok(Math.abs(Math.hypot(...v)-1)<1e-10);
        assert.ok(Math.abs(v.reduce((sum,x,i)=>sum+x*unit[i],0))<1e-10);
    }
    assert.equal(g.segments.length,9);
    for(const [a,b] of g.segments.filter((_,i)=>i%3===0)){
        eq(solarUnit(a.map((x,i)=>x-b[i])),unit);
        assert.ok(Math.hypot(...b)>100);
    }
}
assert.equal(globalSolarGeometry([0,0,0],100),null);
class Cartesian3{constructor(...v){this.v=v;}static fromRadians(...v){return v;}}
class PolylineCollection{constructor(){this.lines=[];this.show=true;}add(v){this.lines.push(v);return v;}removeAll(){this.lines=[];}}
class DirectionalLight{constructor(v){Object.assign(this,v);}}
const C={Cartesian3,PolylineCollection,DirectionalLight,Material:{fromType:(...v)=>v},Color:{fromCssColorString:v=>v}};
const original={},collections=[],scene={light:original,globe:{show:true},primitives:{add:v=>(collections.push(v),v)},requestRender(){}};
const display=createCesiumSolarDisplay(C,scene,earth,'geocentric',100);
display.set(sample);assert.equal(scene.globe.enableLighting,true);eq(scene.light.direction.v,[0,-1,0]);
assert.equal(display.state().epoch,123);assert.equal(collections[0].lines.length,10);
earth.set('p',[1005,0,0]);display.set({...sample,epoch:456});
eq(scene.light.direction.v,[-1,0,0]);assert.equal(display.state().epoch,456);assert.equal(collections.length,1);
scene.globe.show=false;display.refresh();assert.equal(display.state().active,false);assert.equal(scene.light,original);
scene.globe.show=true;display.refresh();assert.equal(display.state().active,true);
display.set(null);assert.equal(display.state().epoch,null);assert.equal(collections[0].show,false);assert.equal(scene.globe.enableLighting,false);
const unified=createCesiumSolarDisplay(C,scene,earth,'geocentric',100,{independent:true});
unified.set(sample);scene.globe.show=false;unified.refresh();
assert.equal(unified.state().active,true);assert.equal(scene.globe.enableLighting,false);
assert.equal(collections.at(-1).show,true);
scene.globe.show=true;unified.refresh();assert.equal(scene.globe.enableLighting,true);
unified.set(null);assert.equal(unified.state().active,false);
console.log('VEDA_SOLAR_DISPLAY=PASS');

import {nativeSolarPacket,solarFrameAt,solarCellColor} from '../templates/admin/modules/veda/terrain-solar.js';
import {nativeSolarFaceBinding,nativeSolarSurfaceColors} from '../templates/admin/modules/veda/terrain-solar-surface.js';
{
const h='a'.repeat(64),v={column_start:0,column_end:2,row_start:0,row_end:1},engine={provider:'fixture'};
const metricCells=[{row:0,column:0,center:{latitude:'0',longitude:'0'},state:'ok'},{row:0,column:1,center:{latitude:'0',longitude:'0.001'},state:'nodata'}];
const cell={shadow_state:'sampled-clear',sampled_direct_factor:'0.5',incidence_cosine:'0.5',unoccluded_projected_factor:'0.5',
    solar_altitude_degrees:'45',solar_azimuth_degrees:'90',sampled_clearance_degrees:'10',available_radial_samples:2};
const missing={shadow_state:'unknown',sampled_direct_factor:null,incidence_cosine:null,unoccluded_projected_factor:null,
    solar_altitude_degrees:null,solar_azimuth_degrees:null,sampled_clearance_degrees:null,available_radial_samples:0};
const epochs=[1000,1300,1599],frames=epochs.map(epoch=>({epoch,result_sha256:h,cells:[cell,missing]}));
const packet={format:1,mode:'both',state:'ready',plan_sha256:h,dataset_sha256:h,source_sha256:h,observation_sha256:h,
    track_sha256:h,engine,viewport:v,total_cells:2,epochs,start_utc:1000,end_utc_exclusive:1600,step_seconds:300,
    distances_m:['25','50'],frames,duration:{result_sha256:h,bins:2,cells:[
        {sampled_lit_bin_seconds:300,sampled_dark_bin_seconds:300,unknown_bin_seconds:0,sampled_lit_fraction:'0.5'},
        {sampled_lit_bin_seconds:0,sampled_dark_bin_seconds:0,unknown_bin_seconds:600,sampled_lit_fraction:null}]}};
const models={observation:{terrain_surface:{source_sha256:h,dataset_sha256:h},track_sha256:h,engine},binding:{observation_sha256:h},
    earth:{surface:{source_sha256:h}},local:{surface:{source_sha256:h}},timeline:{frames:epochs.map(epoch=>({epoch}))},
    native_terrain_metrics:{plan_sha256:h,source_sha256:h,dataset_sha256:h,viewport:v,total_cells:2,result_sha256:h,cells:metricCells},
    native_terrain_solar:packet};
assert.equal(nativeSolarPacket(models),packet);
assert.equal(solarFrameAt(packet,1300),frames[1]);assert.equal(solarFrameAt(packet,1301),null);
assert.notEqual(solarCellColor(null,'unknown'),solarCellColor('0','sampled-obstructed'));
assert.notEqual(solarCellColor(null,'unknown'),solarCellColor(null,'sampled-contact'));
for(const mutate of [m=>m.native_terrain_solar.observation_sha256='b'.repeat(64),m=>m.native_terrain_solar.frames[0].epoch=1001,
    m=>m.native_terrain_solar.frames[0].cells[1].sampled_direct_factor='0',
    m=>m.native_terrain_solar.duration.cells[1].sampled_lit_fraction='0',m=>m.native_terrain_solar.frames.pop(),
    m=>m.native_terrain_solar.viewport={...v,column_end:3},m=>m.native_terrain_solar.frames[0]=null,
    m=>m.native_terrain_solar.frames[0].cells[0]=null]){
    const bad=structuredClone(models);mutate(bad);assert.equal(nativeSolarPacket(bad),null);
}
const unavailable=structuredClone(models);
Object.assign(unavailable.native_terrain_solar,{state:'budget',frames:[],duration:null,distances_m:[]});
assert.equal(nativeSolarPacket(unavailable).state,'budget');assert.equal(solarFrameAt(unavailable.native_terrain_solar,1000),null);
console.log('VEDA_NATIVE_SOLAR_MAP=PASS exact epochs, cell/source receipts, known/unknown, duration coverage, budget');
// A 3x2 native lattice: cell 0 is represented by its two triangles,
// cell 1 is nodata and has no face. ECEF and ENU preserve the same indices.
const surfaceModel=structuredClone(models);
const nativeFaces=[{id:'face-0',a:0,b:1,c:3},{id:'face-1',a:0,b:3,c:2}];
const surface={source_sha256:h,vertices:Array.from({length:4},()=>['0','0','0']),faces:nativeFaces};
surfaceModel.earth.surface=structuredClone(surface);surfaceModel.local.surface=structuredClone(surface);
Object.assign(surfaceModel.observation.terrain_surface,{stride:1,faces:2});
surfaceModel.native_terrain_solar.surface_binding={format:1,source_sha256:h,columns:3,rows:2,node_indices:[0,1,3,4],cell_indices:[0,0]};
const sb=nativeSolarFaceBinding(surfaceModel);
assert.ok(sb);assert.deepEqual([...sb.faces],[['face-0',0],['face-1',0]]);
assert.deepEqual(sb.cells.get(0),['face-0','face-1']);assert.equal(sb.cells.has(1),false);
assert.deepEqual([...nativeSolarSurfaceColors(sb,1000,'frames')],[['face-0','#d7b85c'],['face-1','#d7b85c']]);
assert.equal(nativeSolarSurfaceColors(sb,1001,'frames'),null);
assert.deepEqual([...nativeSolarSurfaceColors(sb,1001,'duration')],[['face-0','#d7b85c'],['face-1','#d7b85c']]);
for(const mutation of [
    m=>m.observation.terrain_surface.stride=2,
    m=>m.native_terrain_solar.surface_binding.source_sha256='b'.repeat(64),
    m=>m.native_terrain_solar.surface_binding.cell_indices[0]=1,
    m=>m.native_terrain_solar.surface_binding.node_indices[3]=5,
    m=>m.native_terrain_solar.surface_binding.node_indices[3]=3,
    m=>m.earth.surface.faces[1].b=1,
    m=>m.native_terrain_metrics.cells[0].state='nodata',
    m=>{m.local.surface.faces.pop();m.earth.surface.faces.pop();m.native_terrain_solar.surface_binding.cell_indices.pop();m.observation.terrain_surface.faces=1;}
]){
    const bad=structuredClone(surfaceModel);mutation(bad);assert.equal(nativeSolarFaceBinding(bad),null);
}
const shadow=structuredClone(surfaceModel);
Object.assign(shadow.native_terrain_solar.frames[0].cells[0],{shadow_state:'sampled-obstructed',sampled_direct_factor:'0'});
const shadowBinding=nativeSolarFaceBinding(shadow);
assert.equal(nativeSolarSurfaceColors(shadowBinding,1000,'frames').get('face-0'),'#465c91');
console.log('VEDA_SOLAR_SURFACE=PASS exact native face pairs, ECEF/ENU identity, gap and coarse refusal');

}

await import('./veda-solar-windows.mjs');

// Independent scenes own their lines. Repeated epochs, visibility toggles,
// direction changes, night and disabled states cannot grow the collection.
{
    let allocations=0,renders=0;
    class Collection extends PolylineCollection{add(v){++allocations;return super.add(v);}}
    const runtime={...C,PolylineCollection:Collection};
    const groups=[],originalLight={},s={light:originalLight,globe:{show:true,enableLighting:false},
        primitives:{add:v=>(groups.push(v),v)},requestRender(){++renders;}};
    const p=new Map([['observer',[0,0,0]],['a',[1,0,0]],['b',[0,1,0]]]);
    const global=createCesiumSolarDisplay(runtime,s,p,'geocentric',100);
    const a={...sample,object_id:'a'},b={...sample,object_id:'b'};
    global.set(a);assert.equal(allocations,10);const first=groups[0].lines.slice(),materials=first.map(l=>l.material),light=s.light;
    const before=renders;global.set({...a,epoch:sample.epoch+1});
    assert.equal(renders,before);assert.equal(s.light,light);assert.equal(global.state().epoch,sample.epoch+1);
    for(let i=0;i<1000;i++){
        const next=i%2===0?b:a;global.set({...next,epoch:200+i});
        const unit=next===a?[1,0,0]:[0,1,0],g=globalSolarGeometry(unit,100);
        eq(s.light.direction.v,unit.map(v=>-v));
        assert.deepEqual(groups[0].lines[0].positions,g.normals.map(n=>Cartesian3.fromRadians(Math.atan2(n[1],n[0]),Math.atan2(n[2],Math.hypot(n[0],n[1])),.1)));
        assert.deepEqual(groups[0].lines.slice(1).map(l=>l.positions.map(p=>p.v)),g.segments);
        assert.ok(first.every((l,j)=>l===groups[0].lines[j]&&l.material===materials[j]));
    }
    assert.equal(allocations,10);assert.equal(groups.length,1);
    s.globe.show=false;global.refresh();assert.equal(groups[0].show,false);assert.equal(s.light,originalLight);
    global.set(b);assert.equal(allocations,10);s.globe.show=true;global.refresh();eq(s.light.direction.v,[0,-1,0]);
    assert.equal(groups[0].show,true);global.set(null);assert.equal(groups[0].show,false);
    const local=createCesiumLocalSolarDisplay(runtime,s,[0,0,0],100,v=>v);
    assert.equal(local.set(null),false);assert.equal(local.set([0,0,1]),true);assert.equal(local.count(),1);
    const rays=groups[1].lines.slice();assert.equal(allocations,13);
    assert.equal(local.set([0,0,1]),false);
    for(let i=0;i<1000;i++){
        const unit=i%3===0?[0,0,-1]:i%3===1?[0,0,1]:[0,1,1];
        local.set(unit);const geometry=localSolarGeometry(unit,[0,0,0],100);
        assert.equal(local.count(),geometry.length/3);
        assert.equal(groups[1].show,geometry.length>0);
        if(geometry.length)assert.deepEqual(groups[1].lines.map(l=>l.positions),geometry);
        assert.ok(rays.every((l,j)=>l===groups[1].lines[j]));
    }
    assert.equal(local.set(null),true);assert.equal(local.count(),0);assert.equal(groups[1].show,false);
    assert.equal(allocations,13);
    // New widget must never receive the old scene's polylines.
    const independent=createCesiumSolarDisplay(runtime,s,p,'geocentric',100,{independent:true});
    independent.set(a);assert.equal(allocations,23);assert.notEqual(groups[2].lines[0],first[0]);
    s.globe.show=false;independent.refresh();assert.equal(independent.state().active,true);assert.equal(s.globe.enableLighting,false);
    independent.set(null);
}
console.log('CORE_SOLAR_RESOURCE_REUSE=PASS 1000 global and 1000 local updates, exact positions, epochs, night, isolation');
