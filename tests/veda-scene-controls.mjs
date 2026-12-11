// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const base=new URL('../templates/admin/modules/veda/',import.meta.url);
const read=name=>readFileSync(new URL(name,base),'utf8');
const dataUrl=source=>'data:text/javascript;base64,'+Buffer.from(source).toString('base64');
const shared=new URL('../templates/admin/assets/spatial/renderer-shared.js',import.meta.url).href;
const {spatialLayerKeys,defaultSpatialLayers,localAnalysisAdapter}=await import(shared);
const {spatialPresentation,attachSpatialControls,initialSpatialPresentation}=await import(dataUrl(read('scene-controls.js').replace("'./renderer-shared.js'",JSON.stringify(shared))));
class Element extends EventTarget {
    constructor(dataset={}){super();this.dataset=dataset;this.hidden=true;this.checked=false;this.attrs={};this.host={clientWidth:320};}
    setAttribute(k,v){this.attrs[k]=v;}
    querySelector(){return this.host;}
}
const setup=(unified=false)=>{
    const root=new Element(unified?{initialView:'unified'}:{}),controls=new Element(),layout=new Element(),earth=new Element(),local=unified?null:new Element();
    const toggles=unified?[]:['earth','local'].map(spatialPanelToggle=>new Element({spatialPanelToggle}));
    const checks=spatialLayerKeys.map(spatialLayer=>new Element({spatialLayer}));
    controls.querySelectorAll=selector=>selector.includes('data-spatial-panel-toggle')?toggles:checks;
    root.querySelector=selector=>({'[data-spatial-controls]':controls,'[data-spatial-layout]':layout,
        '[data-spatial-panel="earth"]':earth,'[data-spatial-panel="local"]':local})[selector];
    const make=()=>({mask:defaultSpatialLayers(),resizes:0,rejectOnce:false,
        setSpatialLayers(value){if(this.rejectOnce){this.rejectOnce=false;return false;}this.mask={...value};return true;},
        resize(){++this.resizes;}});
    return {root,controls,layout,earth,local,toggles,checks,adapters:[make(),make()]};
};
const fixture=setup(),abort=new AbortController();
const {root,controls,layout,earth,local,toggles,checks,adapters}=fixture;
const toggle=(t,checked)=>{t.checked=checked;t.dispatchEvent(new Event('change'));};
let events=0;
root.addEventListener('veda:spatial-presentation',()=>++events);
const ui=attachSpatialControls(root,...adapters,abort.signal);
assert.deepEqual(ui.snapshot(),{mode:'both',layers:defaultSpatialLayers()});
assert.equal(controls.hidden,false);assert.equal(earth.hidden,false);assert.equal(local.hidden,false);
toggle(toggles[1],false);
assert.equal(layout.dataset.spatialLayout,'earth');assert.equal(local.hidden,true);assert.equal(earth.hidden,false);
assert.equal(toggles[0].checked,true);assert.equal(toggles[1].checked,false);assert.equal(adapters[0].resizes,1);
// Refuse hiding the last remaining canvas; restore its checkbox.
toggle(toggles[0],false);assert.equal(toggles[0].checked,true);assert.equal(ui.snapshot().mode,'earth');
const terrain=checks.find(b=>b.dataset.spatialLayer==='terrain');
terrain.checked=false;terrain.dispatchEvent(new Event('change'));
assert.equal(adapters[0].mask.terrain,false);assert.deepEqual(adapters[0].mask,adapters[1].mask);
const saved=ui.snapshot();saved.layers.bodies=false;assert.equal(ui.snapshot().layers.bodies,true);
assert.equal(spatialPresentation({mode:'unknown',layers:defaultSpatialLayers()}),null);
const before=ui.snapshot();adapters[1].rejectOnce=true;
assert.equal(ui.set({mode:'both',layers:defaultSpatialLayers()}),false);
assert.deepEqual(ui.snapshot(),before);assert.deepEqual(adapters[0].mask,before.layers);assert.deepEqual(adapters[1].mask,before.layers);
assert.equal(terrain.checked,false);assert.equal(local.hidden,true);assert.equal(events,2);
abort.abort();assert.equal(controls.hidden,true);assert.equal(ui.set({mode:'both',layers:defaultSpatialLayers()}),false);
const next=setup(),nextAbort=new AbortController();
const restored=attachSpatialControls(next.root,...next.adapters,nextAbort.signal,before);
assert.deepEqual(restored.snapshot(),before);assert.equal(next.local.hidden,true);assert.equal(next.adapters[1].mask.terrain,false);
toggle(next.toggles[1],true);toggle(next.toggles[0],false);
assert.equal(next.earth.hidden,true);assert.equal(next.local.hidden,false);
assert.equal(next.adapters[1].mask.terrain,false);
nextAbort.abort();
const initial=setup(true),initialAbort=new AbortController();
assert.equal(initialSpatialPresentation(setup().root),null);
const defaultView=attachSpatialControls(initial.root,...initial.adapters,initialAbort.signal,initialSpatialPresentation(initial.root));
assert.equal(defaultView.snapshot().mode,'unified');assert.equal(defaultView.snapshot().layers.tracks,false);
assert.equal(initial.local,null);assert.equal(initial.toggles.length,0);assert.equal(initial.earth.hidden,false);
for(const mode of ['both','earth','local'])assert.equal(defaultView.set({mode,layers:defaultSpatialLayers()}),false);
for(const key of spatialLayerKeys){
    const c=initial.checks.find(v=>v.dataset.spatialLayer===key),before=defaultView.snapshot();
    toggle(c,!before.layers[key]);
    assert.deepEqual(defaultView.snapshot(),{mode:'unified',layers:{...before.layers,[key]:!before.layers[key]}});
    assert.equal(initial.earth.hidden,false);assert.deepEqual(initial.adapters[0].mask,initial.adapters[1].mask);
}
initialAbort.abort();
const legacy=setup(true),legacyAbort=new AbortController();
const migrated=attachSpatialControls(legacy.root,...legacy.adapters,legacyAbort.signal,{mode:'local',layers:defaultSpatialLayers()});
assert.equal(migrated.snapshot().mode,'unified');assert.equal(legacy.earth.hidden,false);
legacyAbort.abort();

// A coordinate frame is not a renderer. Validate the original ENU model,
// preserve its exact selection/timeline contract and delegate only camera hints.
const digest='a'.repeat(64),model={format:1,frame:'local-ENU-m',model_sha256:digest,dataset_sha256:'b'.repeat(64),
    points:[{id:'observer',position:['0','0','0']},{id:'sky-point-0-0',position:['1','0','2']},{id:'sky-point-1-0',position:['0','1','2']}],
    paths:[],camera:{position:['0','0','10'],target:['0','0','0'],up:['0','1','0']}};
const orbit={position:[0,0,10],target:[0,0,0]},pose={position:[1,2,3]};
const linked=localAnalysisAdapter(model,{visibleSurfaceFaces:()=>['face-0'],cameraOrbit:()=>orbit,cameraPose:()=>pose,
    restoreOrbit:raw=>raw===orbit,onCameraChange:()=>()=>{}});
assert.equal(linked.analysisOnly,true);assert.equal(linked.scene_sha256,digest);
assert.equal(linked.setTimeObjects({scene_sha256:digest,objects:['sky-point-0-0','sky-point-1-0']}),true);
assert.equal(linked.setSelection({scene_sha256:digest,selected:'sky-point-0-0'}),true);
assert.equal(linked.selected(),'sky-point-0-0');assert.equal(linked.setSelection({scene_sha256:'c'.repeat(64),selected:null}),false);
assert.equal(linked.setAspectLinks([{a:'sky-point-0-0',b:'sky-point-1-0'}]),true);
assert.equal(linked.setAspectLinks([{a:'sky-point-0-0',b:'observer'}]),false);
assert.deepEqual(linked.activeAspectLinks(),[{a:'sky-point-0-0',b:'sky-point-1-0'}]);
assert.equal(linked.setSpatialLayers({...defaultSpatialLayers(),bodies:false}),true);
assert.equal(linked.isSpatialObjectVisible('sky-point-0-0'),false);assert.equal(linked.isSpatialObjectVisible('observer'),true);
assert.deepEqual(linked.cameraOrbit(),orbit);assert.deepEqual(linked.cameraPose(),pose);assert.ok(linked.restoreOrbit(orbit));
linked.dispose();assert.equal(linked.setSelection({scene_sha256:digest,selected:null}),false);
console.log('VEDA_ONE_SPATIAL_RENDERER_CONTRACT=PASS');
console.log('VEDA_SHARED_SCENE_PRESENTATION=PASS');

{
const {prepareGlobeOverview}=await import('../templates/admin/assets/core/visualizer-globe-relief.js');
const host=()=>({dataset:{}});
const fixtureWidget=()=>{
    const flat={},tint={show:false};let destroyed=false,renders=0;
    return {flat,tint,scene:{globe:{terrainProvider:flat},imageryLayers:{addImageryProvider(){return tint;}},
        requestRender(){++renders;}},isDestroyed:()=>destroyed,destroy(){destroyed=true;},renders:()=>renders};
};
let finish,started=false;
const widget=fixtureWidget(),target=host(),terrain={};
const overview=prepareGlobeOverview({},widget,target,{},false,()=>{started=true;return new Promise(resolve=>finish=resolve);});
assert.equal(target.dataset.reliefSource,'pending');assert.equal(started,false);
overview.setVisible(false);
await new Promise(resolve=>setTimeout(resolve,5));assert.equal(started,true);
finish({terrain,imagery:{}});assert.equal(await overview.ready,true);
assert.equal(target.dataset.reliefSource,'overview');assert.equal(widget.scene.globe.terrainProvider,widget.flat);
assert.equal(widget.tint.show,false);overview.setVisible(true);
assert.equal(widget.scene.globe.terrainProvider,terrain);assert.equal(widget.tint.show,true);
const failedHost=host(),failed=prepareGlobeOverview({},fixtureWidget(),failedHost,{},false,async()=>{throw Error('offline');});
assert.equal(await failed.ready,false);assert.equal(failed.available(),false);assert.equal(failedHost.dataset.reliefSource,'unavailable');
const retired=fixtureWidget(),old=host();let late;
const obsolete=prepareGlobeOverview({},retired,old,{},false,()=>new Promise(resolve=>late=resolve));
await new Promise(resolve=>setTimeout(resolve,5));retired.destroy();old.dataset.reliefSource='regional';late({terrain,imagery:{}});
assert.equal(await obsolete.ready,false);assert.equal(old.dataset.reliefSource,'regional');assert.equal(retired.renders(),0);
const regionHost=host(),region=prepareGlobeOverview({},fixtureWidget(),regionHost,{},true,()=>{throw Error('Regional data must not request global relief');});
assert.equal(await region.ready,true);assert.equal(regionHost.dataset.reliefSource,'regional');
console.log('CORE_PROGRESSIVE_RELIEF=PASS pending choices, missing data, disposal, regional isolation');
}
