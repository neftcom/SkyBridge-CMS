// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const regionalSource=await readFile(new URL('../templates/admin/assets/core/terrain-region-selection.js',import.meta.url));
const {regionalEvidenceRow,regionalCellEvidenceRow,regionalViewportTransform,regionalSolarTimeIndex}=await import('data:text/javascript;base64,'+regionalSource.toString('base64'));
assert.equal(regionalEvidenceRow('station-0',10),'1');
assert.equal(regionalEvidenceRow('station-9',10),'10');
assert.equal(regionalEvidenceRow('station-10',10),'');
assert.equal(regionalEvidenceRow('station-01',10),'');
assert.equal(regionalEvidenceRow('face-0',10),'');
assert.equal(regionalEvidenceRow(null,10),'');
console.log('CORE_VISUALIZER_REGIONAL_EVIDENCE_ROW=PASS');

assert.equal(regionalCellEvidenceRow('cell-0',256),'1');
assert.equal(regionalCellEvidenceRow('cell-255',256),'256');
assert.equal(regionalCellEvidenceRow('cell-256',256),'');
assert.equal(regionalCellEvidenceRow('cell-00',256),'');
assert.equal(regionalCellEvidenceRow('station-0',256),'');
assert.equal(regionalCellEvidenceRow('face-0',256),'');
assert.equal(regionalCellEvidenceRow(null,256),'');
console.log('CORE_VISUALIZER_REGIONAL_CELL_EVIDENCE_ROW=PASS');

const full={column_start:0,column_end:8,row_start:0,row_end:4};
const zoom=regionalViewportTransform(full,8,4,0.5);
assert.deepEqual(zoom,{column_start:2,column_end:6,row_start:1,row_end:3});
assert.deepEqual(regionalViewportTransform(zoom,8,4,1,100,-100),{column_start:4,column_end:8,row_start:0,row_end:2});
assert.deepEqual(regionalViewportTransform(full,8,4,0.5,0,0,1,1),{column_start:4,column_end:8,row_start:2,row_end:4});
assert.deepEqual(regionalViewportTransform(zoom,8,4,100),full);
assert.deepEqual(regionalViewportTransform({column_start:0,column_end:1,row_start:0,row_end:1},1,1,0.8),{column_start:0,column_end:1,row_start:0,row_end:1});
assert.equal(regionalViewportTransform(full,8,4,NaN),null);
assert.equal(regionalViewportTransform(full,7,4),null);
assert.equal(regionalViewportTransform(full,8,4,1,0,0,2,0),null);
console.log('CORE_VISUALIZER_REGIONAL_GESTURE_VIEWPORT=PASS');

assert.equal(regionalSolarTimeIndex('0',96),0);
assert.equal(regionalSolarTimeIndex('95',96),95);
for(const value of ['96','01','-1','1.0','',null]) assert.equal(regionalSolarTimeIndex(value,96),null);
assert.equal(regionalSolarTimeIndex('0',97),null);
console.log('CORE_VISUALIZER_REGIONAL_SOLAR_TIMELINE=PASS');
