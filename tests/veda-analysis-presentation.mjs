// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const source=readFileSync(new URL('../templates/admin/modules/veda/analysis-presentation.js',import.meta.url),'utf8');
const {analysisLayerVisible,syncAnalysisLayerToolbar,sectionDirectionsVisible,replaceObjectChildren,keyedObjectChildren}=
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


// Minimal DOM with browser-like movement and focus semantics. The full
// Chromium fixture also observes actual mutation records on the live SVG.
const ownerDocument={activeElement:null};
const host={ownerDocument,childNodes:[],get firstChild(){return this.childNodes[0]??null;},
    contains(n){return this.childNodes.includes(n);},
    insertBefore(n,b){if(n.parentNode)n.remove();const i=b===null?this.childNodes.length:this.childNodes.indexOf(b);
        assert(i>=0);this.childNodes.splice(i,0,n);n.parentNode=this;},
    replaceChildren(...nodes){for(const n of [...this.childNodes])n.remove();for(const n of nodes)this.insertBefore(n,null);},
    querySelectorAll(){return this.childNodes;}};
let creates=0;
const node=(id)=>({parentNode:null,get nextSibling(){return this.parentNode?.childNodes[this.parentNode.childNodes.indexOf(this)+1]??null;},
    getAttribute:()=>id,closest(){return this;},
    remove(){const p=this.parentNode;if(!p)return;p.childNodes.splice(p.childNodes.indexOf(this),1);this.parentNode=null;
        if(ownerDocument.activeElement===this)ownerDocument.activeElement=null;},
    focus(options){assert.deepEqual(options,{preventScroll:true});ownerDocument.activeElement=this;}});
const spec=(id,rev)=>[id,rev,()=>{creates++;return node(id);}];
const draw=keyedObjectChildren(host,'data-object'),v=Object.freeze([1,2,3]);
const frame=selected=>[spec('grid',[1]),spec('path',[v]),spec('a',[v,selected]),spec('b',[2])];
draw(frame(false));
const [grid,path,a,b]=host.childNodes;ownerDocument.activeElement=a;
for(let i=0;i<200;i++)draw(frame(false));
assert.equal(creates,4);assert.deepEqual(host.childNodes,[grid,path,a,b]);assert.equal(ownerDocument.activeElement,a);
draw(frame(true));
const changed=host.childNodes[2];
assert.equal(creates,5);assert.notEqual(changed,a);assert.equal(ownerDocument.activeElement,changed);
assert.deepEqual(host.childNodes,[grid,path,changed,b]);
draw([spec('grid',[1]),spec('path',[v]),spec('b',[2]),spec('a',[v,true])]);
assert.deepEqual(host.childNodes,[grid,path,b,changed]);assert.equal(creates,5);
draw([spec('grid',[1]),spec('path',[v]),spec('b',[2])]);
assert.equal(changed.parentNode,null);assert.notEqual(ownerDocument.activeElement,changed);
const outside=node('outside');ownerDocument.activeElement=outside;draw(frame(false));
assert.equal(ownerDocument.activeElement,outside);
const before=[...host.childNodes];
assert.throws(()=>draw([spec('dup',[1]),spec('dup',[2])]),/Invalid presentation child identity/);
assert.deepEqual(host.childNodes,before);
draw([]);assert.equal(host.childNodes.length,0);
console.log('VEDA_KEYED_PRESENTATION=PASS idle_updates=200 idle_creations=0 changed_subtrees=1');
