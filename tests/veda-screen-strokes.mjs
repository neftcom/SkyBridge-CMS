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
assert.equal(line.mesh.geometry.getAttribute('position').count,4);
assert.deepEqual([...line.mesh.geometry.index.array],[0,1,2,2,1,3]);
assert.equal(line.mesh.geometry.getAttribute('strokeCorner').count,4);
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
    const g=test.mesh.geometry,position=g.getAttribute('position'),end=g.getAttribute('strokeEnd'),corner=g.getAttribute('strokeCorner'),index=g.index;
    let freed=0;g.addEventListener('dispose',()=>++freed);
    let sample;
    for(let i=0;i<1000;i++){
        sample=[[v(-i/13,-0,i/17),v(i/19,1,3)],[v(2,2,2),v(2,2,2)]];
        test.replace(sample);
        assert.equal(test.mesh.geometry,g);assert.equal(g.getAttribute('position'),position);
        assert.equal(g.getAttribute('strokeEnd'),end);assert.equal(g.getAttribute('strokeCorner'),corner);assert.equal(g.index,index);
        const [a,b]=sample[0];
        assert.deepEqual([...position.array],Array.from({length:4},()=>[a.x,a.y,a.z].map(Math.fround)).flat());
        assert.deepEqual([...end.array],Array.from({length:4},()=>[b.x,b.y,b.z].map(Math.fround)).flat());
        assert.equal(test.count(),2);
    }
    assert.equal(freed,0);assert.equal(corner.version,0);assert.equal(index.version,0);
    const versions=[position.version,end.version];test.replace(sample);
    assert.deepEqual([position.version,end.version],versions);
    test.replace([[v(0,0,0),v(1,1,1)],[v(1,1,1),v(2,2,2)]]);
    assert.equal(freed,1);assert.notEqual(test.mesh.geometry,g);assert.equal(test.mesh.geometry.getAttribute('position').count,8);
    test.dispose();
}
console.log('CORE_STROKE_BUFFER_REUSE=PASS 1000 same-topology updates, exact Float32 attributes, identical updates, topology disposal');

// Expand the indexed stream back to the original six vertices per segment.
// This compares every shader attribute in original triangle order, including
// signed zero, degenerate segments, float rounding and changing topology.
{
    const test=strokes.create([],'#fff',2),oldCorners=[0,-1,0,1,1,-1,1,-1,0,1,1,1];
    let vertices=0;
    for(let i=0;i<256;i++){
        const segments=Array.from({length:i%49},(_,j)=>{
            const a=v(j/7,-0,(i-j)*1e-8),b=j%7===0?a.clone():v(j+1e-12,i/13,-j/19);
            return [a,b];
        });
        test.replace(segments);
        const g=test.mesh.geometry,expected={position:[],strokeEnd:[],strokeCorner:[]};
        for(const [a,b] of segments){
            if(a.equals(b))continue;
            for(let k=0;k<6;k++){
                expected.position.push(...a.toArray().map(Math.fround));
                expected.strokeEnd.push(...b.toArray().map(Math.fround));
            }
            expected.strokeCorner.push(...oldCorners);
        }
        for(const [name,values] of Object.entries(expected)){
            const attr=g.getAttribute(name),expanded=[];
            for(const index of g.index.array)for(let k=0;k<attr.itemSize;k++)expanded.push(attr.array[index*attr.itemSize+k]);
            assert.deepEqual(expanded,values);
        }
        vertices+=g.index.count;
    }
    for(const n of [0,1,792,4096,16383,16384]){
        test.replace(Array.from({length:n},(_,i)=>[v(i,0,0),v(i,1,0)]));
        const g=test.mesh.geometry,attrBytes=Object.values(g.attributes).reduce((sum,a)=>sum+a.array.byteLength,0);
        const totalBytes=attrBytes+g.index.array.byteLength;
        assert.equal(g.getAttribute('position').count,n*4);assert.equal(g.index.count,n*6);
        assert.equal(g.index.array.constructor,n<16384?Uint16Array:Uint32Array);
        assert.equal(totalBytes,n*(n<16384?140:152));
        if(n)assert.equal(g.index.array.at(-1),n*4-1);
        if(n===792||n===4096)console.log('VEDA_STROKE_BYTES='+JSON.stringify({segments:n,before:n*192,after:totalBytes,
            dynamic_before:n*144,dynamic_after:n*96}));
    }
    test.dispose();console.log('VEDA_INDEXED_STROKE_PARITY=PASS cases=256 vertices='+vertices+' index-boundary=16384');
}

// Optional before/after CPU benchmark; pass a copy of the old renderer.
// This measures Three.js buffer updates, not GPU rendering or frame rate.
if(process.argv.includes('--benchmark')){
    const {pathToFileURL}=await import('node:url');
    const {resolve}=await import('node:path');
    const reference=process.argv[process.argv.indexOf('--benchmark')+1];
    assert.ok(reference,'--benchmark PATH_TO_OLD_RENDERER');
    const {createThreeStrokes:oldCreate}=await import(pathToFileURL(resolve(reference)).href);
    const median=a=>a.sort((x,y)=>x-y)[Math.floor(a.length/2)];
    for(const n of [792,4096]){
        const frames=Array.from({length:8},(_,k)=>Array.from({length:n},(_,i)=>[
            v(i/17,k/31,0),v((i+1)/17,k/31,(i%7)/19)]));
        const before=oldCreate(T,camera).create(frames[0],'#fff',2),after=strokes.create(frames[0],'#fff',2);
        const run=line=>{const start=performance.now();for(let i=0;i<240;i++)line.replace(frames[i%8]);return performance.now()-start;};
        run(before);run(after);const a=[],b=[];
        for(let i=0;i<7;i++){
            if(i%2){b.push(run(after));a.push(run(before));}else{a.push(run(before));b.push(run(after));}
        }
        const x=median(a),y=median(b);
        console.log('VEDA_INDEXED_STROKE_BENCHMARK='+JSON.stringify({segments:n,updates:240,repetitions:7,node:process.version,
            before_ms:x,after_ms:y,reduction_percent:100*(1-y/x)}));
        before.dispose();after.dispose();
    }
}
