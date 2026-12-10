// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {solarUnit,solarDirection,globalSolarGeometry,localSolarGeometry,createCesiumSolarDisplay} from '../templates/admin/modules/veda/solar-display.js';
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
class PolylineCollection{constructor(){this.lines=[];this.show=true;}add(v){this.lines.push(v);}removeAll(){this.lines=[];}}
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
console.log('VEDA_SOLAR_DISPLAY=PASS');
