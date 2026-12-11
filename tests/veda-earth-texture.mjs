// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {webcrypto} from 'node:crypto';
import {EARTH_VECTOR_URL,earthLandPaths,renderEarthTexture,loadEarthBasemap} from '../templates/admin/modules/veda/earth-basemap.js';

const bytes=new Uint8Array(readFileSync(new URL('../templates/admin/assets/position/earth-land.svg',import.meta.url)));
const paths=await earthLandPaths(bytes,webcrypto);
assert.equal(paths.length,127);
const changed=bytes.slice();changed[0]^=1;
await assert.rejects(earthLandPaths(changed,webcrypto));
await assert.rejects(earthLandPaths(bytes.subarray(1),webcrypto));
await assert.rejects(earthLandPaths(bytes,{}));
const fills=[],colors=new Set();let vertices=0,strokes=0;
const ctx={
    fillRect(){colors.add(this.fillStyle);},setTransform(...v){assert.deepEqual(v,[2048/360000,0,0,1024/180000,0,0]);},
    beginPath(){},moveTo(x,y){assert.ok(x>=0&&x<=360000&&y>=0&&y<=180000);++vertices;},
    lineTo(x,y){assert.ok(x>=0&&x<=360000&&y>=0&&y<=180000);++vertices;},
    closePath(){},fill(rule){fills.push(rule);colors.add(this.fillStyle);},stroke(){++strokes;}
};
const makeCanvas=()=>({width:0,height:0,getContext(type,options){assert.equal(type,'2d');assert.equal(options.alpha,false);return ctx;},
    toDataURL(type){assert.equal(type,'image/png');return 'data:image/png;base64,fixture';}});
const canvas=renderEarthTexture(paths,makeCanvas);
assert.deepEqual([canvas.width,canvas.height],[2048,1024]);
assert.equal(fills.length,127);assert.ok(fills.every(x=>x==='evenodd'));assert.equal(strokes,129);
assert.ok(vertices>5100);assert.deepEqual([...colors],['#719eb4','#a5b88a']);
const invalid=paths.slice();invalid[0]='M0 0L999999 0Z';
assert.throws(()=>renderEarthTexture(invalid,makeCanvas));
const requests=[],providerCalls=[];
const fetcher=async(url,options)=>{
    requests.push(url);assert.equal(url,EARTH_VECTOR_URL);assert.equal(options.credentials,'same-origin');assert.equal(options.redirect,'error');
    assert.equal(options.cache,'no-cache');
    return new Response(bytes);
};
const provider={tileWidth:2048,tileHeight:1024};
const C={Credit:class {constructor(text,show){this.text=text;this.show=show;}},
    SingleTileImageryProvider:{async fromUrl(url,options){providerCalls.push(url);assert.equal(url,'data:image/png;base64,fixture');
        assert.equal(options.credit.text,'Natural Earth · 1:110m');assert.equal(options.credit.show,true);return provider;}}};
const load=(args={},runtime=C)=>loadEarthBasemap(runtime,{fetcher,makeCanvas,cryptography:webcrypto,...args});
assert.deepEqual(await load(),{provider,status:'ready'});
assert.deepEqual(await load({fetcher:async()=>new Response(null,{status:404})}),{provider:null,status:'map-fetch'});
assert.deepEqual(await load({fetcher:async()=>new Response(changed)}),{provider:null,status:'map-integrity'});
assert.deepEqual(await load({fetcher:async()=>new Response(bytes.subarray(1))}),{provider:null,status:'map-fetch'});
assert.deepEqual(await load({makeCanvas:()=>({getContext:()=>null})}),{provider:null,status:'map-canvas'});
assert.deepEqual(await load({}, {...C,SingleTileImageryProvider:{async fromUrl(){throw Error('private detail');}}}),{provider:null,status:'map-texture'});
assert.deepEqual(await load({}, {...C,SingleTileImageryProvider:{async fromUrl(){return {tileWidth:1,tileHeight:1};}}}),{provider:null,status:'map-texture'});
assert.equal(providerCalls.length,1);assert.ok(requests.every(x=>x===EARTH_VECTOR_URL));
console.log('VEDA_EARTH_TEXTURE=PASS: verified vector, canvas and closed failure stages');

// A stale successful response is retried once; HTTP refusal and network
// failure do not silently become additional requests or alternate sources.
const reloads=[];
const retry=async body=>{
    reloads.length=0;let signal;
    const result=await load({fetcher:async(url,options)=>{
        assert.equal(url,EARTH_VECTOR_URL);assert.equal(options.redirect,'error');assert.equal(options.credentials,'same-origin');
        if(signal)assert.equal(options.signal,signal,'One shared timeout');else signal=options.signal;
        reloads.push(options.cache);
        return new Response(options.cache==='reload'?bytes:body);
    }});
    assert.deepEqual(reloads,['no-cache','reload']);assert.deepEqual(result,{provider,status:'ready'});
};
await retry(changed);await retry(bytes.subarray(1));await retry(new Uint8Array(bytes.length+1));
assert.equal(providerCalls.length,4);
for(const [factory,status,attempts] of [
    [()=>new Response(null,{status:404}),'map-fetch',1],
    [()=>{throw Error('network');},'map-fetch',1],
    [()=>new Response(changed),'map-integrity',2],
    [()=>new Response(bytes.subarray(1)),'map-fetch',2]
]){
    reloads.length=0;
    const result=await load({fetcher:async(url,options)=>{reloads.push(options.cache);return factory();}});
    assert.deepEqual(result,{provider:null,status});
    assert.deepEqual(reloads,['no-cache','reload'].slice(0,attempts));
}
assert.equal(providerCalls.length,4,'Invalid bytes cannot create an imagery provider');
console.log('VEDA_EARTH_BASEMAP_CACHE_RECOVERY=PASS');

// Two concurrent mounts and a subsequent recalculation derive one verified
// texture, while a failed fetch is retried and providers remain independent.
let downloads=0,canvases=0,created=0;
globalThis.fetch=async()=>{++downloads;return downloads===1?new Response(null,{status:503}):new Response(bytes);};
globalThis.document={createElement(tag){assert.equal(tag,'canvas');++canvases;return makeCanvas();}};
const runtime={...C,SingleTileImageryProvider:{async fromUrl(){++created;return {...provider};}}};
assert.deepEqual(await loadEarthBasemap(runtime),{provider:null,status:'map-fetch'});
const pair=await Promise.all([loadEarthBasemap(runtime),loadEarthBasemap(runtime)]);
const third=await loadEarthBasemap(runtime);
assert.ok(pair.every(x=>x.status==='ready')&&third.status==='ready');
assert.notEqual(pair[0].provider,pair[1].provider);assert.notEqual(pair[1].provider,third.provider);
assert.deepEqual([downloads,canvases,created],[2,1,3]);
console.log('CORE_EARTH_TEXTURE_REUSE=PASS one verified texture, retry, three independent providers');

// A slow or broken map must not block geometry. Even when relief arrives
// first, add base imagery at index zero. Ignore a late reply after disposal.
const {prepareEarthBasemap}=await import('../templates/admin/assets/position/earth-basemap.js');
{
    const layers=['relief'];let destroyed=false,renders=0,resolve,started=false;
    const host={dataset:{}},widget={isDestroyed:()=>destroyed,scene:{imageryLayers:{
        addImageryProvider(p,index){layers.splice(index,0,p);}},requestRender(){++renders;}}};
    const map=prepareEarthBasemap(C,widget,host,()=>{started=true;return new Promise(r=>resolve=r);});
    assert.equal(map.status,'pending');assert.equal(started,false);
    await new Promise(r=>setTimeout(r,5));assert.equal(started,true);assert.equal(renders,0);
    resolve({provider,status:'ready'});assert.equal(await map.settled,true);
    assert.deepEqual(layers,[provider,'relief']);assert.equal(map.status,'ready');assert.equal(renders,1);
    const failed=prepareEarthBasemap(C,widget,host,async()=>({provider:null,status:'map-integrity'}));
    assert.equal(await failed.settled,false);assert.equal(host.dataset.basemap,'unavailable');
    assert.equal(host.dataset.basemapStatus,'map-integrity');assert.equal(renders,1);
    const retired=prepareEarthBasemap(C,widget,host,()=>new Promise(r=>resolve=r));
    await new Promise(r=>setTimeout(r,5));destroyed=true;host.dataset.basemap='new-scene';
    resolve({provider,status:'ready'});assert.equal(await retired.settled,false);
    assert.equal(host.dataset.basemap,'new-scene');assert.equal(renders,1);assert.equal(layers.length,2);
    let loads=0;const obsolete=prepareEarthBasemap(C,widget,{dataset:{}},async()=>{++loads;return {provider,status:'ready'};});
    assert.equal(await obsolete.settled,false);assert.equal(loads,0);
}
console.log('CORE_PROGRESSIVE_MAP=PASS slow map, base/relief ordering, integrity failure, disposed scene');
