// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const dir=new URL('../templates/admin/modules/veda/',import.meta.url);
const read=name=>readFileSync(new URL(name,dir),'utf8'),url=s=>'data:text/javascript;base64,'+Buffer.from(s).toString('base64');
const core=url(read('../../assets/core/visualizer.js'));
const shared=url(read('renderer-shared.js').replace("'/templates/admin/assets/core/visualizer.js'",JSON.stringify(core)));
const source=read('analysis-views.js').replace("'./renderer-shared.js'",JSON.stringify(shared)).replace("'./renderer-location.js'",JSON.stringify(url(read('renderer-location.js'))));
const {projectAnalysisVector,analysisAxes}=await import(url(source));
const p=[3,-4,12],o=[0,0,0],r=13;
assert.deepEqual(projectAnalysisVector(p,o,r,'horizontal'),[3/r,-4/r,12/r]);
assert.deepEqual(projectAnalysisVector(p,o,r,'meridian'),[-4/r,12/r,3/r]);
assert.deepEqual(projectAnalysisVector(p,o,r,'vertical'),[3/r,12/r,-4/r]);
assert.deepEqual(projectAnalysisVector([4,-2,15],[1,2,3],13,'horizontal'),[3/r,-4/r,12/r]);
assert.deepEqual(projectAnalysisVector(o,o,13,'horizontal'),[0,0,0]);
assert.deepEqual(Object.keys(analysisAxes),['horizontal','meridian','vertical']);
for(const args of [[[20,0,0],o,13,'horizontal'],[p,o,0,'horizontal'],[p,o,13,'unknown'],
    [[Infinity,0,0],o,13,'horizontal'],[p,[0,0],13,'horizontal']])assert.equal(projectAnalysisVector(...args),null);
assert.deepEqual(p,[3,-4,12]);assert.deepEqual(o,[0,0,0]);
console.log('VEDA_ANALYSIS_PLANES=PASS');
