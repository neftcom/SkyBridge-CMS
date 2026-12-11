// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {webcrypto} from 'node:crypto';
const dir=new URL('../templates/admin/assets/position/',import.meta.url);
const js=readFileSync(new URL('earth-places.js',dir),'utf8');
const {decodeEarthPlaces,earthPlaceName,searchEarthPlaces,earthPlaceRank,createEarthPlaceLayer,loadEarthPlaces}=await import('data:text/javascript;base64,'+Buffer.from(js).toString('base64'));
const raw=new Uint8Array(readFileSync(new URL('earth-places.json',dir)));
const places=await decodeEarthPlaces(raw,webcrypto);
assert.equal(places.length,243);
const m=searchEarthPlaces(places,'Москва','ru')[0];
assert.equal(earthPlaceName(m,'ru'),'Москва');
assert.equal(earthPlaceName(m,'de'),'Moskau');
assert.equal(earthPlaceName(m,'be'),m.names.source);
assert.equal(searchEarthPlaces(places,'Moskva','en')[0].id,m.id);
assert.equal(searchEarthPlaces(places,'Moscow','en')[0].id,m.id);
assert.equal(m.latitude,'55.754110');
assert.equal(m.longitude,'37.613577');
assert.equal(searchEarthPlaces(places,'x','en').length,0);
assert.equal(searchEarthPlaces(places,'not a real city 12345','en').length,0);
const bad=raw.slice();bad[10]^=1;await assert.rejects(()=>decodeEarthPlaces(bad,webcrypto));
assert.deepEqual([earthPlaceRank(3e7),earthPlaceRank(3e6),earthPlaceRank(1e6),earthPlaceRank(2e4)],[0,1,3,8]);
class V{constructor(x=0,y=0,z=0){Object.assign(this,{x,y,z});}
    static fromDegrees(lon,lat){const a=lon*Math.PI/180,b=lat*Math.PI/180;return new V(Math.cos(a)*Math.cos(b),Math.sin(a)*Math.cos(b),Math.sin(b));}}
class Collection{add(v){return v;}}
const C={Cartesian3:V,Cartesian2:V,PointPrimitiveCollection:Collection,LabelCollection:Collection,
    Color:{WHITE:'white',BLACK:'black',fromCssColorString:x=>x},LabelStyle:{FILL_AND_OUTLINE:1},VerticalOrigin:{BOTTOM:1}};
let update;
const scene={primitives:{add:v=>v},globe:{ellipsoid:{geodeticSurfaceNormal:p=>p}},camera:{positionWC:new V(5,0,0),positionCartographic:{height:3e7}},
    preUpdate:{addEventListener:fn=>{update=fn;}},requestRender(){}};
const layer=createEarthPlaceLayer(C,scene,places,'ru');
assert.equal(layer.count(),243);assert.equal(layer.visibleCount(),0);
layer.setVisible(true);assert.ok(layer.visibleCount()>0&&layer.visibleCount()<=27);
const overview=layer.visibleCount();scene.camera.positionCartographic.height=20000;update();assert.ok(layer.visibleCount()>overview);
layer.setVisible(false);assert.equal(layer.visibleCount(),0);layer.setVisible(true);assert.ok(layer.visibleCount()>0);
assert.equal(createEarthPlaceLayer(C,scene,null,'en'),null);
console.log('VEDA_EARTH_PLACE_SEARCH_LAYER=PASS');

const originalFetch=globalThis.fetch,requests=[];
try{
    // An HTTP refusal must not be retried or cached forever.
    globalThis.fetch=async (url,options)=>{requests.push([url,options.cache]);return new Response('not found',{status:404});};
    assert.equal(await loadEarthPlaces(),null);
    assert.deepEqual(requests.map(r=>r[1]),['no-cache']);
    requests.length=0;
    globalThis.fetch=async (url,options)=>{
        requests.push([url,options.cache]);
        assert.equal(options.credentials,'same-origin');assert.equal(options.redirect,'error');
        return new Response(bad);
    };
    assert.equal(await loadEarthPlaces(),null);
    assert.deepEqual(requests.map(r=>r[1]),['no-cache','reload']);
    requests.length=0;
    globalThis.fetch=async (url,options)=>{
        requests.push([url,options.cache]);
        return new Response(options.cache==='reload'?raw:bad);
    };
    const first=loadEarthPlaces(),second=loadEarthPlaces();assert.equal(first,second);
    const fresh=await first;assert.equal(fresh.length,243);
    assert.deepEqual(requests.map(r=>r[1]),['no-cache','reload']);
    assert.equal(await loadEarthPlaces(),fresh);assert.equal(requests.length,2);
}finally{globalThis.fetch=originalFetch;}
console.log('VEDA_CITY_CATALOGUE_CACHE_RECOVERY=PASS');
