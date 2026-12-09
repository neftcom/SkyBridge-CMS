// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const base=new URL('../templates/admin/modules/veda/',import.meta.url);
const read=name=>readFileSync(new URL(name,base),'utf8');
const dataUrl=source=>'data:text/javascript;base64,'+Buffer.from(source).toString('base64');
const core=dataUrl(read('../../assets/core/visualizer.js'));
const shared=dataUrl(read('renderer-shared.js').replace("'/templates/admin/assets/core/visualizer.js'",JSON.stringify(core)));
const {spatialLayerKeys,defaultSpatialLayers}=await import(shared);
const {spatialPresentation,attachSpatialControls,initialSpatialPresentation}=await import(dataUrl(read('scene-controls.js').replace("'./renderer-shared.js'",JSON.stringify(shared))));
class Element extends EventTarget {
    constructor(dataset={}){super();this.dataset=dataset;this.hidden=true;this.checked=false;this.attrs={};this.host={clientWidth:320};}
    setAttribute(k,v){this.attrs[k]=v;}
    querySelector(){return this.host;}
}
const setup=()=>{
    const root=new Element(),controls=new Element(),layout=new Element(),earth=new Element(),local=new Element();
    const buttons=['both','earth','local'].map(spatialView=>new Element({spatialView}));
    const checks=spatialLayerKeys.map(spatialLayer=>new Element({spatialLayer}));
    controls.querySelectorAll=selector=>selector.startsWith('button')?buttons:checks;
    root.querySelector=selector=>({'[data-spatial-controls]':controls,'[data-spatial-layout]':layout,
        '[data-spatial-panel="earth"]':earth,'[data-spatial-panel="local"]':local})[selector];
    const make=()=>({mask:defaultSpatialLayers(),resizes:0,rejectOnce:false,
        setSpatialLayers(value){if(this.rejectOnce){this.rejectOnce=false;return false;}this.mask={...value};return true;},
        resize(){++this.resizes;}});
    return {root,controls,layout,earth,local,buttons,checks,adapters:[make(),make()]};
};
const fixture=setup(),abort=new AbortController();
const {root,controls,layout,earth,local,buttons,checks,adapters}=fixture;
let events=0;
root.addEventListener('veda:spatial-presentation',()=>++events);
const ui=attachSpatialControls(root,...adapters,abort.signal);
assert.deepEqual(ui.snapshot(),{mode:'both',layers:defaultSpatialLayers()});
assert.equal(controls.hidden,false);assert.equal(earth.hidden,false);assert.equal(local.hidden,false);
buttons[1].dispatchEvent(new Event('click'));
assert.equal(layout.dataset.spatialLayout,'earth');assert.equal(local.hidden,true);assert.equal(earth.hidden,false);
assert.equal(buttons[1].attrs['aria-pressed'],'true');assert.equal(adapters[0].resizes,1);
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
next.buttons[2].dispatchEvent(new Event('click'));
assert.equal(next.earth.hidden,true);assert.equal(next.local.hidden,false);
assert.equal(next.adapters[1].mask.terrain,false);
nextAbort.abort();
const initial=setup(),initialAbort=new AbortController();
assert.equal(initialSpatialPresentation(initial.root),null);
initial.root.dataset.initialView='earth';
const defaultView=attachSpatialControls(initial.root,...initial.adapters,initialAbort.signal,initialSpatialPresentation(initial.root));
assert.equal(defaultView.snapshot().mode,'earth');assert.equal(defaultView.snapshot().layers.tracks,false);
assert.equal(initial.local.hidden,true);assert.equal(initial.earth.hidden,false);
initial.buttons[0].dispatchEvent(new Event('click'));assert.equal(initial.local.hidden,false);
initialAbort.abort();
console.log('VEDA_SHARED_SCENE_PRESENTATION=PASS');
