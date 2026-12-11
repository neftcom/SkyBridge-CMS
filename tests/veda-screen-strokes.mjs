// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import * as T from '../vendor/threejs/library/build/three.module.js';
import {createThreeStrokes,polylineSegments,spatialStrokeWidth,aspectStrokeWidth,strokeClipRange} from '../templates/admin/modules/veda/renderer-strokes.js';
import {createThreeZodiac} from '../templates/admin/modules/veda/zodiac-renderer.js';
const v=(x,y,z)=>new T.Vector3(x,y,z),viewport=new T.Vector2(400,300),camera=new T.PerspectiveCamera(45,4/3,.1,100);
const ray=new T.Raycaster(),strokes=createThreeStrokes(T,camera);
camera.position.set(0,0,10);camera.lookAt(0,0,0);camera.updateMatrixWorld();strokes.resize(...viewport);
const hit=(line,x,y)=>{ray.setFromCamera(new T.Vector2(2*x/viewport.x-1,1-2*y/viewport.y),camera);return line.hit(x,y,ray.ray);};
const near=(a,b)=>Math.abs(a-b)<1e-8;
const points=[v(-2,0,0),v(2,0,0)],original=points.map(p=>p.toArray());
const line=strokes.create(polylineSegments(points),'#ff0000',4);
assert.equal(T.REVISION,'187');assert.equal(line.width(),4);assert.equal(line.count(),1);
assert.equal(line.mesh.geometry.getAttribute('position').count,6);
assert.equal(line.mesh.geometry.getAttribute('strokeCorner').count,6);
assert.equal(line.mesh.material.depthTest,true);assert.equal(line.mesh.material.depthWrite,false);
assert(near(hit(line,200,150),10));assert(Number.isFinite(hit(line,200,153)));assert.equal(hit(line,200,155),Infinity);
line.style('#ffff00',spatialStrokeWidth(4,true));assert.equal(line.width(),5.5);assert(Number.isFinite(hit(line,200,154)));
assert.equal(spatialStrokeWidth(1),1.5);assert.equal(aspectStrokeWidth,2.5);
camera.position.z=20;camera.updateMatrixWorld();assert(near(hit(line,200,150),20));
viewport.set(250,220);strokes.resize(...viewport);camera.aspect=250/220;camera.updateProjectionMatrix();
assert(near(hit(line,125,110),20));line.mesh.visible=false;assert.equal(hit(line,125,110),Infinity);line.mesh.visible=true;
const prior=line.mesh.geometry;let freed=0;prior.addEventListener('dispose',()=>freed++);
line.replace([[v(-1,0,21),v(1,0,0)]]);assert.equal(freed,0);assert.equal(line.mesh.geometry,prior);assert(Number.isFinite(hit(line,125,110)));
line.replace([[v(-1,0,21),v(1,0,22)]]);assert.equal(hit(line,125,110),Infinity);
line.replace([[v(-2,0,-200),v(2,0,-200)]]);assert.equal(hit(line,125,110),Infinity);
line.replace([[v(-1e7,0,0),v(1e7,0,0)]]);assert(near(hit(line,125,110),20));
line.replace([[v(1,0,0),v(1,0,0)]]);assert.equal(freed,1);assert.equal(line.mesh.geometry.getAttribute('position').count,0);assert.equal(hit(line,125,110),Infinity);
line.replace([[v(0,0,0),v(0,0,5)]]);assert(near(hit(line,125,110),15));
assert.deepEqual(points.map(p=>p.toArray()),original);
const clip=(a,b)=>strokeClipRange(new T.Vector4(...a),new T.Vector4(...b),viewport,4);
assert.deepEqual(clip([0,0,0,1],[.5,.5,0,1]),[0,1]);
assert.equal(clip([3,0,0,1],[4,0,0,1]),null);
assert.equal(clip([0,0,2,1],[0,0,3,1]),null);
const range=clip([-4,0,0,1],[4,0,0,1]);assert(range[0]>0&&range[1]<1&&near(range[0]+range[1],1));
let materialDisposed=0;line.mesh.material.addEventListener('dispose',()=>materialDisposed++);line.dispose();assert.equal(materialDisposed,1);
const scene=new T.Scene(),label=new T.SpriteMaterial(),basis=[['1','0','0'],['0','1','0']];
const zodiac=createThreeZodiac(T,scene,[0,0,0],100,p=>v(...p),strokes,()=>({material:label,aspect:1}),100,()=>{});
assert(zodiac.set(basis));assert.equal(zodiac.count(),12);assert(zodiac.set([['0','1','0'],['-1','0','0']]));assert.equal(zodiac.count(),12);
assert(zodiac.set(null));assert.equal(zodiac.count(),0);zodiac.dispose();label.dispose();assert.equal(scene.children.length,0);
console.log('VEDA_SCREEN_STROKES=PASS exact coordinates, clipping, projected picking, widths, ring lifecycle');

// Actual pinned Three.js buffers: changing coordinates within the same
// topology never reallocates GPU attribute objects. Preserve degenerate
// segment filtering, exact Float32 transport and full-precision picking.
{
    const test=strokes.create([[v(0,0,0),v(1,2,3)],[v(1,2,3),v(1,2,3)]],'#ffffff',2);
    const g=test.mesh.geometry,position=g.getAttribute('position'),end=g.getAttribute('strokeEnd'),corner=g.getAttribute('strokeCorner');
    let freed=0;g.addEventListener('dispose',()=>++freed);
    let sample;
    for(let i=0;i<1000;i++){
        sample=[[v(-i/13,-0,i/17),v(i/19,1,3)],[v(2,2,2),v(2,2,2)]];
        test.replace(sample);
        assert.equal(test.mesh.geometry,g);assert.equal(g.getAttribute('position'),position);
        assert.equal(g.getAttribute('strokeEnd'),end);assert.equal(g.getAttribute('strokeCorner'),corner);
        const [a,b]=sample[0];
        assert.deepEqual([...position.array],Array.from({length:6},()=>[a.x,a.y,a.z].map(Math.fround)).flat());
        assert.deepEqual([...end.array],Array.from({length:6},()=>[b.x,b.y,b.z].map(Math.fround)).flat());
        assert.equal(test.count(),2);
    }
    assert.equal(freed,0);assert.equal(corner.version,0);
    const versions=[position.version,end.version];test.replace(sample);
    assert.deepEqual([position.version,end.version],versions);
    test.replace([[v(0,0,0),v(1,1,1)],[v(1,1,1),v(2,2,2)]]);
    assert.equal(freed,1);assert.notEqual(test.mesh.geometry,g);assert.equal(test.mesh.geometry.getAttribute('position').count,12);
    test.dispose();
}
console.log('CORE_STROKE_BUFFER_REUSE=PASS 1000 same-topology updates, exact Float32 attributes, identical updates, topology disposal');
