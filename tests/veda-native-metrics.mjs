// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {nativeTerrainMetrics,attachNativeTerrainMetrics} from '../templates/admin/modules/veda/terrain-metrics.js';
const plan='a'.repeat(64),dataset='b'.repeat(64),source='c'.repeat(64),result='d'.repeat(64);
const cell=(column,state,slope,aspect)=>({row:0,column,state,center:{latitude:'0.001',longitude:column?'0.002':'0.001'},
    center_height_m:state==='ok'?'125':null,slope_degrees:slope,aspect_degrees:aspect});
const model={observation:{terrain_surface:{dataset_sha256:dataset,source_sha256:source}},local:{surface:{source_sha256:source}},
    earth:{surface:{source_sha256:source}},native_terrain_metrics:{format:1,plan_sha256:plan,dataset_sha256:dataset,source_sha256:source,
        viewport:{column_start:0,column_end:3,row_start:0,row_end:1},total_cells:3,available_cells:2,flat_cells:1,state:'partial',
        result_sha256:result,cells:[cell(0,'ok','12.5','220'),cell(1,'ok','0',null),cell(2,'nodata',null,null)]}};
const saved=structuredClone(model);assert.deepEqual(nativeTerrainMetrics(model),model.native_terrain_metrics);
for(const change of [m=>m.native_terrain_metrics.source_sha256='e'.repeat(64),m=>m.earth.surface.source_sha256='e'.repeat(64),
    m=>m.native_terrain_metrics.cells[0].column=1,m=>m.native_terrain_metrics.cells[2].slope_degrees='0',
    m=>m.native_terrain_metrics.cells[1].aspect_degrees='360',m=>m.native_terrain_metrics.available_cells=3,
    m=>m.native_terrain_metrics.cells[0].center.latitude='NaN',m=>m.native_terrain_metrics.cells[0].aspect_degrees=null]){
    const bad=structuredClone(model);change(bad);assert.equal(nativeTerrainMetrics(bad),null);
}
const zoom=structuredClone(model);Object.assign(zoom.native_terrain_metrics,{viewport:{column_start:0,column_end:17,row_start:0,row_end:17},
    total_cells:289,available_cells:0,flat_cells:0,state:'zoom-required',result_sha256:null,cells:[]});
assert.equal(nativeTerrainMetrics(zoom).state,'zoom-required');
const doc={documentElement:{lang:'en'},createElement:()=>({children:[],textContent:'',append(n){this.children.push(n);}})};
const rows={ownerDocument:doc,children:[],replaceChildren(...nodes){this.children=nodes;}},table={hidden:true},status={},label={};
const targets={'[data-native-metrics-rows]':rows,'[data-native-metrics-table]':table,'[data-native-metrics-status]':status,'[data-native-metrics-source]':label};
const host={dataset:{unknown:'unknown',limit:'zoom',flat:'flat'},querySelector:k=>targets[k]},root={lang:'en',ownerDocument:doc,querySelector:()=>host};
attachNativeTerrainMetrics(root,model);assert.equal(table.hidden,false);assert.equal(rows.children.length,3);assert.equal(status.textContent,'2 / 3');
assert.equal(rows.children[0].children[5].textContent,'220');assert.equal(rows.children[1].children[6].textContent,'flat');
assert.equal(rows.children[2].children[4].textContent,'—');assert.equal(rows.children[2].children[6].textContent,'unknown');
attachNativeTerrainMetrics(root,zoom);assert.equal(table.hidden,true);assert.equal(rows.children.length,0);assert.equal(status.textContent,'zoom');
attachNativeTerrainMetrics(root,model);attachNativeTerrainMetrics(root,{});assert.equal(rows.children.length,0);assert.equal(table.hidden,true);assert.equal(label.textContent,'');
assert.deepEqual(model,saved);
console.log('VEDA_NATIVE_METRIC_TABLE=PASS values, receipt, partial, flat, zoom and stale removal');
