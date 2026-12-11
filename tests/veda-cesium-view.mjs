// SPDX-License-Identifier: MIT
// Native math only: pinned original Cesium bundle, no network or renderer grant.
import {readFileSync} from 'node:fs';import {runInThisContext} from 'node:vm';import assert from 'node:assert/strict';
runInThisContext(readFileSync(new URL('../vendor/cesiumjs/library/Build/Cesium/Cesium.js',import.meta.url),'utf8'));
const C=globalThis.Cesium;assert.equal(C.VERSION,'1.148.1');
const {createEarthLabelUpdater,createCesiumFaceVisibility,earthLabelLayout}=await import('../templates/admin/assets/spatial/renderer-location.js');
const camera={positionWC:new C.Cartesian3(0,0,1800),directionWC:new C.Cartesian3(0,0,-1),upWC:new C.Cartesian3(0,1,0),frustum:new C.PerspectiveFrustum({fov:Math.PI/3,aspectRatio:4/3,near:1,far:1e6})};
const view=()=>camera.viewMatrix=C.Matrix4.computeView(camera.positionWC,camera.directionWC,camera.upWC,C.Cartesian3.cross(camera.directionWC,camera.upWC,new C.Cartesian3()),new C.Matrix4());view();
const faces=new Map();for(let y=0;y<25;y++)for(let x=0;x<20;x++){
    const a=new C.Cartesian3(50*x-500,50*y-625,10),b=new C.Cartesian3(a.x+50,a.y,12),c=new C.Cartesian3(a.x,a.y+50,14),d=new C.Cartesian3(a.x+50,a.y+50,16);
    for(const vertices of [[a,b,c],[b,d,c]])faces.set('face-'+faces.size,C.BoundingSphere.fromPoints(vertices));
}
const query=createCesiumFaceVisibility(C,faces);let calls=0;
const original=C.CullingVolume.prototype.computeVisibility;
C.CullingVolume.prototype.computeVisibility=function(v){++calls;return original.call(this,v);};
const expected=()=>{const v=camera.frustum.computeCullingVolume(camera.positionWC,camera.directionWC,camera.upWC);return [...faces].filter(([,b])=>original.call(v,b)!==C.Intersect.OUTSIDE).map(([id])=>id);};
try{
 const initial=query(camera);assert.equal(calls,1000);assert.deepEqual(initial,expected());calls=0;
 for(let i=0;i<1000;i++)assert.deepEqual(query(camera),initial);assert.equal(calls,0);query(camera).length=0;assert.deepEqual(query(camera),initial);
 camera.positionWC.z=600;const moved=query(camera);assert.equal(calls,1000);assert.deepEqual(moved,expected());assert.notDeepEqual(moved,initial);
 camera.frustum.aspectRatio=.8;assert.deepEqual(query(camera),expected());assert.equal(calls,2000);
 camera.frustum.xOffset=.25;assert.deepEqual(query(camera),expected());assert.equal(calls,3000);
}finally{C.CullingVolume.prototype.computeVisibility=original;}
console.log('CESIUM_NATIVE_CULLING=PASS 1000 faces, 1000 idle queries, 0 idle tests, exact camera/frustum/offset results');
const canvas={clientWidth:640,clientHeight:420},host={...canvas},scene={frameState:{mode:C.SceneMode.SCENE3D},camera,canvas};
camera.positionWC.z=20000;camera.frustum.xOffset=0;camera.frustum.aspectRatio=640/420;view();
let projections=0,active=[];const entries=Array.from({length:64},(_,i)=>['label-'+i,{position:new C.Cartesian3(500*(i%8-3.5),500*(Math.floor(i/8)-3.5),0),show:true,pixelOffset:new C.Cartesian2()}]);
const labels=new Map(entries),markers=new Map(entries.map(([id])=>[id,{show:true}])),measured=new Map(entries.map(([id])=>[id,60]));
const appearance={point:()=>({timed:false})};
const runtime={SceneMode:C.SceneMode,Cartesian2:C.Cartesian2,SceneTransforms:{worldToWindowCoordinates(...args){++projections;return C.SceneTransforms.worldToWindowCoordinates(...args);}}};
const updater=createEarthLabelUpdater(runtime,scene,host,labels,markers,appearance,measured,()=>active,true);
const verify=()=>{const points=entries.filter(([id])=>markers.get(id).show).map(([id,label])=>{const p=C.SceneTransforms.worldToWindowCoordinates(scene,label.position);return {id,x:p.x,y:p.y,width:60,height:active.includes(id)?26:22,important:active.includes(id)};});points.sort((a,b)=>Number(b.important)-Number(a.important));const result=earthLabelLayout(points,host.clientWidth,host.clientHeight,true);for(const [id,label] of entries){const v=result.get(id);assert.equal(label.show,!!v,id);if(v)assert.deepEqual([label.pixelOffset.x,label.pixelOffset.y],v,id);}};
updater.update();verify();assert.equal(projections,64);projections=0;
for(let i=0;i<1000;i++)updater.update();assert.equal(projections,0);verify();
active=['label-3'];updater.invalidate();updater.update();verify();assert.equal(projections,64);
camera.positionWC.x=250;view();updater.update();verify();assert.equal(projections,128);
host.clientWidth=canvas.clientWidth=400;updater.update();verify();assert.equal(projections,192);
markers.get('label-3').show=false;updater.invalidate();updater.update();verify();assert.equal(projections,255);
console.log('CESIUM_NATIVE_LABELS=PASS 64 labels, 1000 idle updates, 0 projections, exact offsets and visibility');
