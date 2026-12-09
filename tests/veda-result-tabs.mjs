// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const raw=readFileSync(new URL('../templates/admin/modules/veda/result-tabs.js',import.meta.url),'utf8');
const {attachResultTabs}=await import('data:text/javascript;base64,'+Buffer.from(raw).toString('base64'));
class Node extends EventTarget {
    constructor(dataset={}){super();this.dataset=dataset;this.hidden=true;this.tabIndex=-1;this.attrs={};this.focused=false;}
    setAttribute(k,v){this.attrs[k]=v;}
    focus(){this.focused=true;}
}
const root=new Node(),area=new Node(),bar=new Node(),keys=['layers','positions','aspects','houses','chart','samples','terrain','info'];
const tabs=keys.map(resultTab=>new Node({resultTab})),panels=keys.map(resultPanel=>new Node({resultPanel}));
root.querySelector=()=>area;area.querySelector=()=>bar;bar.querySelectorAll=()=>tabs;area.querySelectorAll=()=>panels;
const abort=new AbortController();let resized=0;
const state=attachResultTabs(root,abort.signal,()=>++resized);
const visible=()=>panels.filter(p=>!p.hidden).map(p=>p.dataset.resultPanel);
assert.deepEqual(visible(),['layers']);assert.equal(bar.hidden,false);
tabs[4].dispatchEvent(new Event('click'));assert.deepEqual(visible(),['chart']);assert.equal(resized,1);
assert.equal(tabs[4].attrs['aria-selected'],'true');assert.equal(tabs[4].tabIndex,0);
assert.equal(state.set('samples'),true);assert.deepEqual(visible(),['samples']);
assert.equal(state.set('unknown'),false);assert.equal(state.active(),'samples');
const end=new Event('keydown',{cancelable:true});Object.defineProperty(end,'key',{value:'End'});
tabs[5].dispatchEvent(end);assert.equal(end.defaultPrevented,true);assert.equal(tabs.at(-1).focused,true);assert.deepEqual(visible(),['info']);
abort.abort();assert.equal(bar.hidden,true);assert.equal(state.set('layers'),false);
const second=new AbortController(),restored=attachResultTabs(root,second.signal,()=>++resized);
assert.equal(restored.active(),'info');assert.deepEqual(visible(),['info']);
second.abort();console.log('VEDA_RESULT_TABS=PASS');
