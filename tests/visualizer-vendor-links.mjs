// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
// Execute the real browser modules in Node without requiring a web root.
// Rewrite only their fixed absolute import, not their selection logic.
const dataUrl=source=>'data:text/javascript;base64,'+Buffer.from(source).toString('base64');
const core=readFileSync(new URL('../templates/admin/assets/core/visualizer.js',import.meta.url),'utf8');
let source=readFileSync(new URL('../templates/admin/modules/veda/renderer-adapters.js',import.meta.url),'utf8');
const browserImport="'/templates/admin/assets/core/visualizer.js'";
assert.equal(source.split(browserImport).length,2,'One fixed shared browser import');
source=source.replace(browserImport,JSON.stringify(dataUrl(core)));
const terrainImport="'../../assets/core/terrain-region-selection.js'";
assert.equal(source.split(terrainImport).length,2,'One fixed terrain helper import');
source=source.replace(terrainImport,JSON.stringify(dataUrl(readFileSync(new URL('../templates/admin/assets/core/terrain-region-selection.js',import.meta.url),'utf8'))));
const locationImport="'./renderer-location.js'";
assert.equal(source.split(locationImport).length,2,'One fixed geographic helper import');
const locationSource=readFileSync(new URL('../templates/admin/modules/veda/renderer-location.js',import.meta.url),'utf8');
source=source.replace(locationImport,JSON.stringify(dataUrl(locationSource)));
const zodiacImport="'./zodiac-renderer.js'";
assert.equal(source.split(zodiacImport).length,2,'One fixed zodiac renderer import');
const zodiacUrl=JSON.stringify(dataUrl(readFileSync(new URL('../templates/admin/modules/veda/zodiac-renderer.js',import.meta.url),'utf8')));
source=source.replace(zodiacImport,zodiacUrl);
const houseImport="'./house-renderer.js'";
assert.equal(source.split(houseImport).length,2,'One fixed house renderer import');
const houseSource=readFileSync(new URL('../templates/admin/modules/veda/house-renderer.js',import.meta.url),'utf8').replace(zodiacImport,zodiacUrl);
source=source.replace(houseImport,JSON.stringify(dataUrl(houseSource)));
const {visualizerVendorController,visualizerVendorTimeline,visualizerActiveLinks}=await import(dataUrl(source));
const linkPoints=new Map([['a',[1,0,0]],['b',[0,1,0]],['old',[0,0,1]]]);
assert.deepEqual(visualizerActiveLinks([{a:'a',b:'b'}],['a','b'],linkPoints),[[[1,0,0],[0,1,0]]]);
assert.equal(visualizerActiveLinks([{a:'a',b:'old'}],['a','b'],linkPoints),null);
assert.equal(visualizerActiveLinks([{a:'a',b:'b'},{a:'b',b:'a'}],['a','b'],linkPoints),null);
assert.equal(visualizerActiveLinks([null],['a','b'],linkPoints),null);
const {createLocationPreview}=await import(dataUrl(locationSource));
const point={show:true};let camera=null,renders=0;
class Cartesian3 {static fromDegrees(lon,lat,height){return {lon,lat,height};}}
const C={Cartesian3,Color:{WHITE:'white',fromCssColorString:s=>s},Matrix4:{IDENTITY:'identity'}};
const preview=createLocationPreview(C,{scene:{requestRender(){++renders;}},camera:{setView(v){camera=v;}}},
    {add(v){Object.assign(point,v);return point;}});
assert.equal(point.show,false,'No fabricated observer position');
assert.equal(preview({latitude:52,longitude:6}),true);
assert.deepEqual(point.position,{lon:6,lat:52,height:0});
assert.deepEqual(camera.destination,{lon:6,lat:52,height:14000000});
assert.equal(preview({latitude:91,longitude:0}),false);
assert.equal(preview(null),true);assert.equal(point.show,false);assert.equal(renders,2);
console.log('VISUALIZER_LOCATION_PREVIEW=PASS');
const digests=['a','b','c'].map(x=>x.repeat(64)),observation='d'.repeat(64);
const binding={format:1,scene_sha256:digests,observation_sha256:observation,groups:[
    {key:'sample',members:[{panel:0,object_id:'a'},{panel:1,object_id:'b'},{panel:2,object_id:'c'}]},
    {key:'face',members:[{panel:0,object_id:'face-0'},{panel:1,object_id:'face-1'}]}
]};
let calls=0,changes=[],controller;
const panel=(i,objects)=>{
    let selected=null;
    return {scene_sha256:digests[i],objectIds:()=>new Set(objects),selected:()=>selected,
        setSelection(e){
            assert.equal(e.scene_sha256,digests[i]);assert.ok(e.selected===null||objects.includes(e.selected));
            selected=e.selected;++calls;
            // An adapter that attempts to echo its selection cannot recurse.
            assert.equal(controller.select(i,{observation_sha256:observation,scene_sha256:digests[i],selected}),false);
            return true;
        }};
};
const panels=[panel(0,['a','face-0','unlinked']),panel(1,['b','face-1']),panel(2,['c'])];
const select=(i,id,obs=observation,digest=digests[i])=>controller.select(i,{observation_sha256:obs,scene_sha256:digest,selected:id});
controller=visualizerVendorController(binding,panels,event=>changes.push(event));
const selected=()=>panels.map(p=>p.selected());
assert.equal(select(2,'c'),true);assert.deepEqual(selected(),['a','b','c']);
assert.equal(calls,3);assert.equal(changes.length,1);assert.deepEqual(changes[0],{observation_sha256:observation,key:'sample'});
assert.equal(select(0,'face-0'),true);assert.deepEqual(selected(),['face-0','face-1',null]);assert.equal(changes[1].key,'face');
assert.equal(select(1,'face-1','0'.repeat(64)),false);
assert.equal(select(1,'face-1',observation,'0'.repeat(64)),false);
assert.equal(select(2,'unknown'),false);
assert.equal(select(4,'a'),false);
assert.deepEqual(selected(),['face-0','face-1',null]);assert.equal(calls,6);
assert.equal(select(0,'unlinked'),true);assert.deepEqual(selected(),['unlinked',null,null]);assert.equal(changes[2].key,null);
assert.equal(select(0,null),true);assert.deepEqual(selected(),[null,null,null]);assert.equal(changes.length,4);
controller.dispose();assert.equal(select(2,'c'),false);assert.equal(calls,12);
assert.throws(()=>visualizerVendorController({...binding,scene_sha256:[digests[1],digests[0],digests[2]]},panels));
assert.throws(()=>visualizerVendorController({...binding,groups:[...binding.groups,binding.groups[0]]},panels));
assert.throws(()=>visualizerVendorController({...binding,observation_sha256:'bad'},panels));
console.log('VISUALIZER_VENDOR_LINKS=PASS');

const times=[[],[],[]];
for(let i=0;i<3;i++)panels[i].setTimeObjects=e=>{
    assert.equal(e.scene_sha256,digests[i]);assert.ok(e.objects.every(id=>panels[i].objectIds().has(id)));
    times[i]=e.objects;return true;
};
const timeline={format:1,scene_sha256:digests,frames:[
    {epoch:100,objects:[{panel:0,object_id:'a'},{panel:1,object_id:'b'},{panel:2,object_id:'c'}]},
    {epoch:200,objects:[{panel:0,object_id:'face-0'},{panel:1,object_id:'face-1'}]},
    {epoch:300,objects:[]}
]};
let ticks=[];const tc=visualizerVendorTimeline(timeline,panels,e=>ticks.push(e));
assert.equal(tc.setFrame(0),true);assert.deepEqual(times,[['a'],['b'],['c']]);
assert.equal(tc.selectObject(1,{scene_sha256:digests[1],selected:'face-1'}),true);
assert.equal(tc.index(),1);assert.deepEqual(times,[['face-0'],['face-1'],[]]);
assert.equal(tc.selectObject(1,{scene_sha256:digests[0],selected:'b'}),false);
assert.equal(tc.setFrame(3),false);assert.equal(tc.setFrame(2),true);assert.deepEqual(times,[[],[],[]]);
assert.deepEqual(ticks.map(t=>t.epoch),[100,200,300]);tc.dispose();assert.equal(tc.setFrame(0),false);
assert.throws(()=>visualizerVendorTimeline({...timeline,frames:[...timeline.frames,{epoch:400,objects:[{panel:0,object_id:'a'}]}]},panels));
console.log('VISUALIZER_VENDOR_TIMELINE=PASS');
