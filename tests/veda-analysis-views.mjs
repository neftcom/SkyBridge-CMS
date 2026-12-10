// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const dir=new URL('../templates/admin/modules/veda/',import.meta.url);
const read=name=>readFileSync(new URL(name,dir),'utf8'),url=s=>'data:text/javascript;base64,'+Buffer.from(s).toString('base64');
const core=url(read('../../assets/core/visualizer.js'));
const shared=url(read('renderer-shared.js').replace("'/templates/admin/assets/core/visualizer.js'",JSON.stringify(core)));
const source=read('analysis-views.js').replace("'./renderer-shared.js'",JSON.stringify(shared)).replace("'./renderer-location.js'",JSON.stringify(new URL('renderer-location.js',dir).href))
    .replace("'./analysis-presentation.js'",JSON.stringify(url(read('analysis-presentation.js'))));
const {projectAnalysisVector,analysisAxes,validPlaneAzimuth}=await import(url(source));
const p=[3,-4,12],o=[0,0,0],r=13;
assert.deepEqual(projectAnalysisVector(p,o,r,'horizontal'),[3/r,-4/r,12/r]);
assert.deepEqual(projectAnalysisVector(p,o,r,'meridian'),[-4/r,12/r,3/r]);
assert.deepEqual(projectAnalysisVector(p,o,r,'vertical'),[3/r,12/r,-4/r]);
assert.deepEqual(projectAnalysisVector([4,-2,15],[1,2,3],13,'horizontal'),[3/r,-4/r,12/r]);
assert.deepEqual(projectAnalysisVector(o,o,13,'horizontal'),[0,0,0]);
assert.deepEqual(Object.keys(analysisAxes),['horizontal','meridian','vertical','custom']);
for(const args of [[[20,0,0],o,13,'horizontal'],[p,o,0,'horizontal'],[p,o,13,'unknown'],
    [[Infinity,0,0],o,13,'horizontal'],[p,[0,0],13,'horizontal']])assert.equal(projectAnalysisVector(...args),null);
assert.deepEqual(p,[3,-4,12]);assert.deepEqual(o,[0,0,0]);
console.log('VEDA_ANALYSIS_PLANES=PASS');

// A rotated vertical plane preserves the complete unit-vector length. At
// 90 degrees its signed normal points south; at 0 it points east.
const near=(a,b)=>a.every((x,i)=>Math.abs(x-b[i])<1e-12);
assert(near(projectAnalysisVector(p,o,r,'custom',0),[-4/r,12/r,3/r]));
assert(near(projectAnalysisVector(p,o,r,'custom',90),[3/r,12/r,4/r]));
assert(near(projectAnalysisVector(p,o,r,'custom',180),[4/r,12/r,-3/r]));
for(let az=0;az<360;az++){
    const v=projectAnalysisVector(p,o,r,'custom',az);
    assert(Math.abs(Math.hypot(...v)-1)<1e-12);
    assert(near(projectAnalysisVector(p,o,r,'custom',(az+180)%360),[-v[0],v[1],-v[2]]));
}
for(const bad of [-1,360,NaN,Infinity,'90',90.5]){assert.equal(validPlaneAzimuth(bad),false);assert.equal(projectAnalysisVector(p,o,r,'custom',bad),null);}
console.log('VEDA_ROTATABLE_ANALYSIS_PLANE=PASS angles=360');

await import('./veda-analysis-presentation.mjs');

await import('./veda-terrain-plan.mjs');

await import('./veda-screen-strokes.mjs');

await import('./veda-native-metrics.mjs');

await import('./veda-native-gradient-map.mjs');
