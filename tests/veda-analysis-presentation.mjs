// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const source=readFileSync(new URL('../templates/admin/modules/veda/analysis-presentation.js',import.meta.url),'utf8');
const {analysisLayerVisible,syncAnalysisLayerToolbar,sectionDirectionsVisible,replaceObjectChildren}=
    await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
const controls=['cities','astrology','bodies','tracks','horizon','equator','ecliptic','terrain','zodiac','aspects','houses','plane-rays','section-rays'];
const expected=(view,ready,mode)=>controls.filter(k=>analysisLayerVisible(view,k,ready,mode));
assert.deepEqual(expected('sphere',true,'both'),controls.slice(0,11));
assert.deepEqual(expected('sphere',true,'earth'),controls.slice(0,11));
assert.deepEqual(expected('sphere',true,'local'),controls.slice(1,11));
for(const view of ['horizontal','meridian','vertical','custom']){
    assert.deepEqual(expected(view,true,'local'),['astrology','bodies','tracks','horizon','equator','ecliptic','aspects','plane-rays']);
}
assert.deepEqual(expected('ground',true,'both'),['terrain']);
assert.equal(analysisLayerVisible('ground','contours'),true);
assert.equal(analysisLayerVisible('sphere','contours'),false);
assert.equal(analysisLayerVisible('sphere','panels',true,'local'),true);
assert.equal(analysisLayerVisible('sphere','planet',true,'earth'),true);
assert.equal(analysisLayerVisible('sphere','planet',true,'local'),false);
assert.equal(analysisLayerVisible('sphere','panels',true,'unified'),false);
assert.equal(analysisLayerVisible('sphere','planet',true,'unified'),true);
assert.equal(analysisLayerVisible('sphere','sky-grid',true,'unified'),true);
assert.equal(analysisLayerVisible('sphere','local-hud',true,'unified'),true);
assert.equal(analysisLayerVisible('horizontal','local-hud',true,'unified'),false);
assert.equal(analysisLayerVisible('horizontal','sky-grid',true,'unified'),false);
assert.equal(analysisLayerVisible('horizontal','panels',true,'both'),false);
assert.equal(analysisLayerVisible('gradients','gradient-arrows'),true);
assert.equal(analysisLayerVisible('gradients','terrain'),false);
assert.equal(analysisLayerVisible('ground','gradient-arrows'),false);
assert.equal(analysisLayerVisible('sphere','gradient-arrows'),false);
assert.equal(analysisLayerVisible('custom','contours'),false);
assert.deepEqual(expected('terrain',true,'both'),['bodies','section-rays']);
assert.deepEqual(expected('terrain',false,'both'),[]);
assert.equal(analysisLayerVisible('sphere','unknown'),false);
assert.equal(analysisLayerVisible('unknown','bodies'),false);
for(const bodies of [true,false])for(const rays of [true,false]){
    assert.equal(sectionDirectionsVisible({bodies},rays),bodies&&rays);
}
assert.equal(sectionDirectionsVisible(null,true),false);
assert.equal(sectionDirectionsVisible({bodies:'true'},true),false);
const makeLabel=(key,attr=null)=>{
    const input={dataset:attr?{}:{spatialLayer:key},checked:true,hasAttribute:k=>k===attr};
    return {key,input,hidden:false,querySelector:()=>input};
};
const labels=[makeLabel('cities','data-earth-places'),makeLabel('bodies'),makeLabel('terrain'),
    makeLabel('plane-rays','data-plane-rays'),makeLabel('section-rays','data-section-ray-toggle')];
const toolbar={hidden:false,querySelectorAll:()=>labels};
const visible=()=>labels.filter(l=>!l.hidden).map(l=>l.key);
labels[1].input.checked=false;
syncAnalysisLayerToolbar(toolbar,'terrain',true,'both');
assert.deepEqual(visible(),['bodies','section-rays']);assert.equal(toolbar.hidden,false);
syncAnalysisLayerToolbar(toolbar,'terrain',false,'both');
assert.deepEqual(visible(),[]);assert.equal(toolbar.hidden,true);
syncAnalysisLayerToolbar(toolbar,'custom',false,'local');
assert.deepEqual(visible(),['bodies','plane-rays']);assert.equal(toolbar.hidden,false);
syncAnalysisLayerToolbar(toolbar,'sphere',true,'local');
assert.deepEqual(visible(),['bodies','terrain']);
syncAnalysisLayerToolbar(toolbar,'sphere',true,'both');
assert.deepEqual(visible(),['cities','bodies','terrain']);assert.equal(labels[1].input.checked,false);
const doc={activeElement:null};
const object=(id)=>({getAttribute:()=>id,closest(){return this;},focus(options){assert.deepEqual(options,{preventScroll:true});doc.activeElement=this;}});
const first=object('one'),other=object('two');
const container={ownerDocument:doc,nodes:[first,other],contains(node){return this.nodes.includes(node);},
    replaceChildren(...nodes){if(this.contains(doc.activeElement))doc.activeElement=null;this.nodes=nodes;},querySelectorAll(){return this.nodes;}};
doc.activeElement=first;
const fresh=object('one');replaceObjectChildren(container,[other,fresh],'data-plane-object');
assert.equal(doc.activeElement,fresh);
replaceObjectChildren(container,[other],'data-plane-object');assert.equal(doc.activeElement,null);
const external=object('two');doc.activeElement=external;
replaceObjectChildren(container,[object('two')],'data-plane-object');assert.equal(doc.activeElement,external);
console.log('VEDA_CONTEXTUAL_PRESENTATION=PASS sphere, four planes, section, missing section, masks, focus');
