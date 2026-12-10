// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {gradientBand,gradientArrow,gradientGeometry} from '../templates/admin/modules/veda/terrain-gradient-map.js';
const near=(a,b)=>a.every((v,i)=>Math.abs(v-b[i])<1e-10);
assert.deepEqual([0,.001,4.999,5,14.999,15,29.999,30,44.999,45,90].map(gradientBand),[0,1,1,2,2,3,3,4,4,5,5]);
for(const v of [-1,91,NaN,Infinity,'10',null])assert.equal(gradientBand(v),null);
for(const [angle,direction] of [[0,[0,-10]],[90,[10,0]],[180,[0,10]],[270,[-10,0]]])assert(near(gradientArrow(angle)[1],direction));
for(const v of [-1,360,NaN,Infinity,'90',null])assert.equal(gradientArrow(v),null);
const source='a'.repeat(64),dataset='b'.repeat(64),result='c'.repeat(64),plan='d'.repeat(64);
const cell=(row,column,slope,aspect)=>({row,column,state:slope===null?'nodata':'ok',center:{latitude:String(row/100),longitude:column===6?'179.999':'-179.999'},center_height_m:slope===null?null:'100',slope_degrees:slope,aspect_degrees:aspect});
const m={format:1,plan_sha256:plan,dataset_sha256:dataset,source_sha256:source,result_sha256:result,
    viewport:{row_start:3,row_end:5,column_start:6,column_end:8},total_cells:4,available_cells:3,flat_cells:1,state:'partial',
    cells:[cell(3,6,'5','90'),cell(3,7,null,null),cell(4,6,'0',null),cell(4,7,'60','270')]};
const model={native_terrain_metrics:m,observation:{terrain_surface:{source_sha256:source,dataset_sha256:dataset}},local:{surface:{source_sha256:source}},earth:{surface:{source_sha256:source}}};
const original=structuredClone(model),g=gradientGeometry(model);
assert.equal(g.cells.length,4);assert(g.cells[0].y>g.cells[2].y);assert(g.cells[0].x<g.cells[1].x);
assert.equal(g.cells[0].band,2);assert.equal(g.cells[1].band,null);assert.equal(g.cells[1].arrow,null);
assert.equal(g.cells[2].band,0);assert.equal(g.cells[2].arrow,null);assert.equal(g.cells[3].band,5);
assert.deepEqual(model,original);
for(const change of [m=>m.native_terrain_metrics.cells[0].aspect_degrees='360',m=>m.earth.surface.source_sha256='e'.repeat(64),
    m=>m.native_terrain_metrics.cells[0].column=8,m=>m.native_terrain_metrics.cells[1].slope_degrees='0']){
    const bad=structuredClone(model);change(bad);assert.equal(gradientGeometry(bad),null);
}
const zoom=structuredClone(model);Object.assign(zoom.native_terrain_metrics,{viewport:{row_start:0,row_end:17,column_start:0,column_end:17},total_cells:289,available_cells:0,flat_cells:0,state:'zoom-required',result_sha256:null,cells:[]});
assert.equal(gradientGeometry(zoom),null);
assert.equal(gradientGeometry({}),null);
console.log('VEDA_NATIVE_GRADIENT_MAP=PASS bands, cardinal arrows, north-up indices, antimeridian, missing/flat, receipts, budget');
