// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {terrainDetailPacket,terrainDetailFits,terrainDetailCandidate,terrainDetailCameraCandidate,terrainDetailNavigate} from '../templates/admin/modules/veda/terrain-detail.js';
import {prepareRegionalFaceViewport,regionalVisibleViewport} from '../templates/admin/assets/core/terrain-region-selection.js';
import {viewportResponse,viewportFaceBounds,prepareViewportFaceBounds} from '../templates/admin/modules/veda/viewport-transport.js';
const h='a'.repeat(64),v=(x,y,w,z)=>({column_start:x,column_end:x+w,row_start:y,row_end:y+z});
const count=v=>(v.column_end-v.column_start)*(v.row_end-v.row_start);
const contained=(a,b)=>a.column_start>=b.column_start&&a.column_end<=b.column_end&&a.row_start>=b.row_start&&a.row_end<=b.row_end;
const q={mode:'both',start_utc:1000,end_utc_exclusive:8200,step_seconds:3600,epochs:[1000,4600,8199],distances_m:['25','50']};
const packet={format:1,plan_sha256:h,dataset_sha256:h,source_sha256:h,observation_sha256:h,region:{columns:33,rows:33},
    viewport:v(0,0,32,32),total_cells:1024,stride:2,represented_cells:1024,omitted_cells:0,faces:512,solar:q};
const source={source_sha256:h,dataset_sha256:h,stride:2,represented_cells:1024,omitted_cells:0,faces:512};
const model={terrain_detail:packet,observation:{terrain_surface:source},binding:{observation_sha256:h},
    native_terrain_metrics:{plan_sha256:h,dataset_sha256:h,source_sha256:h,total_cells:1024,viewport:packet.viewport},
    native_terrain_solar:{...q,plan_sha256:h,dataset_sha256:h,source_sha256:h,observation_sha256:h,viewport:packet.viewport,state:'budget'},
    local:{surface:{source_sha256:h}},earth:{surface:{source_sha256:h}},timeline:{frames:q.epochs.map(epoch=>({epoch}))}};
assert.equal(terrainDetailPacket(model),packet);
for(const mutate of [
    m=>m.terrain_detail.plan_sha256='b'.repeat(64),m=>m.terrain_detail.source_sha256='b'.repeat(64),
    m=>m.terrain_detail.dataset_sha256='b'.repeat(64),m=>m.terrain_detail.observation_sha256='b'.repeat(64),
    m=>m.terrain_detail.stride=1,m=>m.terrain_detail.represented_cells--,m=>m.terrain_detail.region.columns=2,
    m=>m.terrain_detail.viewport.column_end=31,m=>m.terrain_detail.total_cells=1023,
    m=>m.terrain_detail.solar.epochs=[1000],m=>m.terrain_detail.solar.distances_m=['50','25'],
    m=>m.native_terrain_solar.source_sha256='f'.repeat(64),m=>m.terrain_detail.solar=null
]){const bad=structuredClone(model);mutate(bad);assert.equal(terrainDetailPacket(bad),null);}
assert.equal(terrainDetailFits(packet,packet.viewport),false);
assert.deepEqual(terrainDetailCandidate(packet),v(8,8,16,16));
assert.deepEqual(terrainDetailCandidate(packet,null,{column:0,row:0}),v(0,0,16,16));
assert.deepEqual(terrainDetailCandidate(packet,v(4,4,8,8)),v(4,4,8,8));
for(const [w,z] of [[1,1023],[1023,1],[32,32],[17,19],[256,2],[9,9]]){
    const viewport=v(0,0,w,z),p={...packet,region:{columns:w+1,rows:z+1},viewport,total_cells:w*z};
    const detail=terrainDetailCandidate(p);assert(detail&&terrainDetailFits(p,detail)&&contained(detail,viewport));
}
const long={...packet,solar:{...q,mode:'duration',end_utc_exclusive:87400,step_seconds:900}};
assert(count(terrainDetailCandidate(long))<256);
assert.equal(terrainDetailCandidate({...long,solar:{...long.solar,step_seconds:60}}),null);
const before={position:[0,0,100],target:[0,0,0]},inward={position:[0,0,40],target:[0,0,0]},outward={position:[0,0,180],target:[0,0,0]};
const proposal=v(3,3,26,26);
assert(terrainDetailFits(packet,terrainDetailCameraCandidate(packet,proposal,before,inward)));
assert.deepEqual(terrainDetailCameraCandidate(packet,proposal,before,outward),proposal);
assert.deepEqual(terrainDetailCameraCandidate(packet,proposal,before,before),proposal);
assert.deepEqual(terrainDetailCameraCandidate(packet,packet.viewport,before,inward),packet.viewport);
assert.deepEqual(terrainDetailNavigate(packet,'reset'),packet.viewport);
assert.deepEqual(terrainDetailNavigate(packet,'zoom-in'),v(3,3,25,25));
assert.deepEqual(terrainDetailNavigate({...packet,viewport:v(8,8,16,16)},'right'),v(11,8,16,16));
assert.equal(terrainDetailNavigate(packet,'invalid'),null);
// Exact viewport transport retains the current detail receipt, not a
// previous camera mesh. No malformed or mismatched descriptor admitted.
const small=v(0,0,1,1),surf={source_sha256:h,dataset_sha256:h,stride:1,represented_cells:1,omitted_cells:0,faces:2};
const detail={...packet,region:{columns:2,rows:2},viewport:small,total_cells:1,stride:1,represented_cells:1,faces:2};
const faces=[[0,1,3],[0,2,3]],panel={surface:{source_sha256:h,faces:[{id:'face-0'},{id:'face-1'}]}};
const raw={format:1,plan:h,physical:h,source:h,viewport:small,faces,detail:[1,1,1,1,1],
    model:{binding:{observation_sha256:h},observation:{terrain_surface:surf},local:panel,earth:panel,terrain_detail:detail}};
assert.equal(viewportResponse(raw,h,h,detail.region,small),raw);
for(const change of [p=>p.stride=2,p=>p.total_cells=2,p=>p.faces=1,p=>p.region.columns=3,p=>p.source_sha256='b'.repeat(64),
    p=>p.observation_sha256='f'.repeat(64),p=>p.viewport.column_end=2]){
    const bad=structuredClone(raw);change(bad.model.terrain_detail);assert.equal(viewportResponse(bad,h,h,detail.region,small),null);
}
console.log('VEDA_TERRAIN_DETAIL=PASS exact source, budget-aware inward refinement, wide/tall grids, navigation and stale viewport refusal');

const coarseView=v(1,1,1,1),region={columns:5,rows:5},coarse=[[0,2,12],[0,12,10]];
assert.deepEqual(viewportFaceBounds(coarse,region,coarseView,2),v(0,0,2,2));
assert.equal(viewportFaceBounds(coarse,region,coarseView,1),null);
assert.equal(viewportFaceBounds(coarse,region,v(2,2,1,1),2),null);
assert.equal(viewportFaceBounds([[0,2,12]],region,coarseView,2),null);
assert.equal(viewportFaceBounds([[0,1,12],[0,12,10]],region,coarseView,2),null);
assert.equal(viewportFaceBounds([...coarse,...coarse],region,coarseView,2),null);
const wideCoarse=[[0,3,18],[0,18,15]];
assert.equal(viewportFaceBounds(wideCoarse,region,coarseView,2),null);
const coarseRaw=structuredClone(raw);coarseRaw.viewport=coarseView;coarseRaw.faces=coarse;
coarseRaw.detail=[2,1,1,1,1];coarseRaw.model.observation.terrain_surface.stride=2;
Object.assign(coarseRaw.model.terrain_detail,{region,viewport:coarseView,stride:2});
assert.equal(viewportResponse(coarseRaw,h,h,region,coarseView),coarseRaw);
console.log('VEDA_COARSE_VIEWPORT_BOUNDARY=PASS complete intersecting stride patches, strict fine viewport');

await import('./veda-terrain-evidence.mjs');

// A prepared index owns its admitted lattice; changes of selection and
// camera do not re-read any vertex indices from the original mesh.
{
    const columns=21,rows=26,native=[];
    for(let y=0;y<25;y++)for(let x=0;x<20;x++){
        const a=y*columns+x,b=a+1,c=a+columns,d=c+1;
        native.push([a,b,d],[a,d,c]);
    }
    let reads=0;
    const observed=native.map(f=>new Proxy(f,{get(target,key,receiver){
        if(typeof key==='string'&&/^[012]$/.test(key))++reads;
        return Reflect.get(target,key,receiver);
    }}));
    const reference=ids=>{
        if(!ids.length)return null;
        const vertices=ids.flatMap(id=>native[Number(id.slice(5))]),xs=vertices.map(n=>n%columns),ys=vertices.map(n=>Math.floor(n/columns));
        return {column_start:Math.min(...xs),column_end:Math.max(...xs),row_start:Math.min(...ys),row_end:Math.max(...ys)};
    };
    const index=prepareRegionalFaceViewport(observed,columns,rows);
    assert.equal(typeof index,'function');assert.equal(reads,6000);reads=0;
    const all=native.map((_,i)=>'face-'+i),half=all.slice(200,700),last=reference(half);
    for(let i=0;i<1000;i++){
        const id=[all[i]];
        assert.deepEqual(index(id),reference(id));
        assert.deepEqual(index(half.slice()),last);
    }
    assert.equal(reads,0);
    for(let i=0;i<1000;i+=7){
        const ids=all.slice(i,Math.min(i+13,1000));
        assert.deepEqual(index(ids),reference(ids));
        assert.deepEqual(index(ids.slice().reverse()),reference(ids));
    }
    const ids=half.slice(),result=index(ids);result.column_end=0;ids[0]='face-999';
    assert.deepEqual(index(half),last);assert.deepEqual(index(ids),reference(ids));
    for(const bad of [[],['face-1000'],['face-01'],['face-1','face-1'],['face-0',null],Array(2)])assert.equal(index(bad),null);
    assert.deepEqual(index(half),last);
    const full=reference(all);
    const admitted=prepareViewportFaceBounds(native,{columns,rows},full,1);
    assert.deepEqual(admitted.bounds,full);assert.deepEqual(admitted.visible(half),last);
    const original=index(['face-0']);native[0][0]=columns*rows;
    assert.deepEqual(index(['face-0']),original);
    assert.equal(prepareRegionalFaceViewport(native,columns,rows),null);
    assert.equal(regionalVisibleViewport(native,['face-1'],columns,rows),null);
    for(const malformed of [[],Array(1),[[0,0,1]],[[0,1,NaN]],[[0,1,columns*rows]],[[0,1,3.5]],[[0,1,,]]])
        assert.equal(prepareRegionalFaceViewport(malformed,columns,rows),null);
    // Two individually degenerate lattice bounds can still produce a
    // non-degenerate conservative union, as in the stateless contract.
    const vertical=prepareRegionalFaceViewport([[0,4,8],[1,5,9]],4,4);
    assert.equal(vertical(['face-0']),null);
    assert.deepEqual(vertical(['face-0','face-1']),v(0,0,1,2));
    console.log('VEDA_PREPARED_NATIVE_FACE_VIEW=PASS 1000 faces, 2000 repeated queries, zero native vertex reads, changed subsets, immutable snapshot and refusal');
}
