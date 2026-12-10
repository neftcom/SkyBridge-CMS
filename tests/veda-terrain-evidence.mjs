// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {terrainEvidenceChoices,evidenceRows,terrainEvidenceCellIndex} from '../templates/admin/modules/veda/terrain-evidence.js';
assert.deepEqual(evidenceRows('3, 1,2',3),[1,2,3]);
for(const raw of ['', '0','01','1,1','1,4','1-3','1.0','1e0','1,','-1','1<script>'])assert.equal(evidenceRows(raw,3),null);
assert.equal(evidenceRows(Array.from({length:33},(_,i)=>i+1).join(','),256),null);
const h='a'.repeat(64),obs='b'.repeat(64),common={plan_sha256:h,dataset_sha256:h,observation_sha256:obs},epochs=[1000,1300];
const cells=[{row:2,column:5},{row:2,column:6}],metric={...common,result_sha256:h,cells};
const solar={...common,state:'ready',frames:epochs.map(epoch=>({epoch,result_sha256:h,cells:[{},{}]})),duration:{result_sha256:h,cells:[{},{}]}};
const section={...common,state:'ready',points:[{},{}],frames:epochs.map(epoch=>({epoch,result_sha256:h,rows:[{},{}]}))};
const choice=(kind,epoch)=>({...common,kind,epoch,count:2,result_sha256:h,selection_sha256:h});
const choices=[choice('metrics',null),choice('solar-frame',1000),choice('solar-duration',null),choice('section',1300)];
const model={binding:{observation_sha256:obs},timeline:{frames:epochs.map(epoch=>({epoch}))},
    native_terrain_metrics:metric,native_terrain_solar:solar,section_solar_timeline:section,
    terrain_evidence:{format:1,observation_sha256:obs,choices}};
assert.deepEqual(terrainEvidenceChoices(model),choices);
assert.equal(terrainEvidenceCellIndex(metric,'2/6'),2);assert.equal(terrainEvidenceCellIndex(metric,'2/7'),null);
assert.equal(terrainEvidenceCellIndex(metric,'02/6'),null);
for(const mutate of [m=>m.terrain_evidence.choices.push(m.terrain_evidence.choices[0]),
    m=>m.terrain_evidence.choices[1].epoch=1001,m=>m.terrain_evidence.choices[1].epoch=null,
    m=>m.terrain_evidence.choices[0].count=3,m=>m.terrain_evidence.choices[0].result_sha256=obs,
    m=>m.terrain_evidence.choices[1].dataset_sha256=obs,m=>m.terrain_evidence.observation_sha256=h,
    m=>m.native_terrain_solar.state='budget',m=>m.section_solar_timeline.frames[1].rows.pop(),
    m=>m.terrain_evidence.choices[0].kind='all',m=>m.terrain_evidence.choices[0].selection_sha256='bad']){
    const bad=structuredClone(model);mutate(bad);assert.deepEqual(terrainEvidenceChoices(bad),[]);
}
console.log('VEDA_TERRAIN_EVIDENCE_SELECTION=PASS exact displayed sources, rows and time; no arbitrary inputs');
