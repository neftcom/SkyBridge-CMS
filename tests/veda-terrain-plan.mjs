// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync,readdirSync} from 'node:fs';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
const dir=new URL('../templates/admin/modules/veda/',import.meta.url);
const read=name=>readFileSync(new URL(name,dir),'utf8'),url=s=>'data:text/javascript;base64,'+Buffer.from(s).toString('base64');
const manifest=JSON.parse(read('../../../../modules/veda/module.json'));
const declared=new Set(manifest.template_files);
// Explicit directory traversal does not depend on version-specific Dirent.path or parentPath.
function* members(directory,prefix=''){
    for(const entry of readdirSync(directory,{withFileTypes:true})){
        const name=prefix+entry.name;
        if(entry.isDirectory())yield* members(join(directory,entry.name),name+'/');
        else if(entry.isFile())yield name;
        else assert.fail('Unexpected Veda package entry: '+name);
    }
}
for(const name of members(fileURLToPath(dir))){
    const path='templates/admin/modules/veda/'+name;
    assert(declared.has(path),'Missing Veda package member: '+path);
}
const core=url(read('../../assets/core/visualizer.js'));
const shared=url(read('renderer-shared.js').replace("'/templates/admin/assets/core/visualizer.js'",JSON.stringify(core)));
const contours=url(read('terrain-contours.js'));
const {terrainContourLines,contourInterval}=await import(contours);
const {terrainPlanGeometry,terrainPlanFrame,terrainPlanColor}=await import(url(read('terrain-plan.js').replace("'./renderer-shared.js'",JSON.stringify(shared)).replace("'./terrain-contours.js'",JSON.stringify(contours))));
const hash='a'.repeat(64),point=(id,position)=>({id,position:position.map(String)});
const vertices=[[10,20,5],[110,20,15],[10,120,25],[210,120,-5],[310,120,10],[210,220,35],[10,20,30],[10,20,50]];
const faces=[{id:'face-0',a:0,b:1,c:2,color:'#668b63'},{id:'face-1',a:3,b:4,c:5,color:'#668b63'},
    {id:'face-2',a:0,b:6,c:7,color:'#668b63'}];
const local={format:1,frame:'local-ENU-m',model_sha256:hash,dataset_sha256:hash,
    camera:{position:['100','200','300'],target:['0','0','0'],up:['0','0','1']},points:[point('observer',[10,20,5])],paths:[],
    surface:{frame:'local-ENU-m',source_sha256:hash,vertices:vertices.map(p=>p.map(String)),faces}};
const model={observation:{terrain_surface:{faces:3,source_sha256:hash,dataset_sha256:hash}},local,
    earth:{surface:{source_sha256:hash,faces:structuredClone(faces)}}};
const saved=structuredClone(model),g=terrainPlanGeometry(model);
assert.equal(g.faces.size,2);assert.equal(g.omitted,1);assert.equal(g.samples.length,6);
assert.deepEqual(g.faces.get('face-0').points,[[0,0,0],[100,0,10],[0,100,20]]);
assert.equal(g.faces.get('face-0').meanU,10);assert.equal(g.minU,-10);assert.equal(g.maxU,30);
assert.deepEqual(model,saved);
const f=terrainPlanFrame(g.samples),o=f.project([0,0]),e=f.project([100,0]),n=f.project([0,100]);
assert(Math.abs(e[0]-o[0]-(o[1]-n[1]))<1e-10);
assert.equal(o[0],n[0]);assert.equal(o[1],e[1]);
for(const p of [[0,0],...g.samples]){const [x,y]=f.project(p);assert(x>60&&x<580&&y>48&&y<424);}
assert.equal(terrainPlanColor(-10,-10,30),'#d9ece7');assert.equal(terrainPlanColor(30,-10,30),'#805c49');
assert.equal(terrainPlanColor(5,5,5),'#73aa86');assert.equal(terrainPlanColor(NaN,0,1),null);
assert.equal(terrainPlanFrame([]),null);assert.equal(terrainPlanGeometry({}),null);
for(const mutate of [m=>m.earth.surface.source_sha256='b'.repeat(64),m=>m.local.surface.source_sha256='b'.repeat(64),
    m=>m.observation.terrain_surface.faces=2,m=>m.earth.surface.faces[0].b=2,m=>m.local.surface.vertices[1][0]='NaN',
    m=>m.local.points=[],m=>m.observation.terrain_surface.dataset_sha256='bad']){
    const bad=structuredClone(model);mutate(bad);assert.equal(terrainPlanGeometry(bad),null);
}
const distant=terrainPlanFrame([[1000,2000,3],[1200,2400,4]]);const [x,y]=distant.project([0,0]);assert(x>60&&x<580&&y>48&&y<424);
console.log('VEDA_TERRAIN_PLAN=PASS receipts, gaps, degenerate faces, equal metres, relative coordinates, colour bands');

const cuts=terrainContourLines(g);
assert.equal(cuts.step,5);
assert.equal(cuts.levels.find(l=>l.height===10).paths.length,2); // separate observed islands
for(const l of cuts.levels)for(const chain of l.paths)for(const [e,n] of chain){
    assert(Number.isFinite(e)&&Number.isFinite(n));
    assert(e<=100||e>=200); // never bridge the gap
}
const vertices2=[[0,0,0],[100,0,20],[100,100,20],[0,100,0]];
const face=indices=>({indices,points:indices.map(i=>vertices2[i])});
const adjacent={minU:0,maxU:20,faces:new Map([['a',face([0,1,2])],['b',face([0,2,3])]])};
const connected=terrainContourLines(adjacent).levels.find(l=>l.height===10);
assert.equal(connected.paths.length,1);assert.equal(connected.paths[0].length,3);
for(const p of connected.paths[0])assert.equal(p[0],50);
const exactVertices=[[0,0,0],[100,0,10],[100,100,10],[0,100,20]];
const exactFace=indices=>({indices,points:indices.map(i=>exactVertices[i])});
const exact={minU:0,maxU:20,faces:new Map([['a',exactFace([0,1,2])],['b',exactFace([1,3,2])]])};
assert.equal(terrainContourLines(exact).levels.find(l=>l.height===10).paths.length,1); // shared edge only once
assert.deepEqual(terrainContourLines({...adjacent,minU:10,maxU:10}),{step:null,levels:[]});
assert.equal(contourInterval(0,0),null);assert.equal(contourInterval(0,Infinity),null);
assert.equal(terrainPlanFrame(g.samples,{zoom:6,e:0,n:0}),null);
const zoom=terrainPlanFrame(g.samples,{zoom:2,e:25,n:-15});
assert(Math.abs(zoom.scale/f.scale-2.25)<1e-10);
assert(Math.abs(zoom.project([100,0])[0]-zoom.project([0,0])[0]-(zoom.project([0,0])[1]-zoom.project([0,100])[1]))<1e-10);
assert.deepEqual(model,saved);
console.log('VEDA_CONTOURS_ZOOM=PASS disconnected paths, joined edges, plateau, equal scale, unchanged model');

const {terrainPaletteChanges}=await import(shared);
const ids=['face-0','face-1','face-2'],a=new Map(ids.map(id=>[id,'#668b63'])),b=new Map(a);
b.set('face-1','#465c91');
assert.deepEqual(terrainPaletteChanges(null,a,ids),ids);
assert.deepEqual(terrainPaletteChanges(a,b,ids),['face-1']);
assert.deepEqual(terrainPaletteChanges(a,new Map(a),ids),[]);
assert.deepEqual(terrainPaletteChanges(b,null,ids),ids);
await import('./veda-terrain-detail.mjs');
console.log('VEDA_TERRAIN_DIFFERENTIAL_PALETTE=PASS only changed face colours');
