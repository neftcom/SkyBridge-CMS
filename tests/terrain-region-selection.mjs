// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const regionalSource=await readFile(new URL('../templates/admin/assets/core/terrain-region-selection.js',import.meta.url));
const {regionalEvidenceRow,regionalCellEvidenceRow,regionalViewportTransform,regionalSolarTimeIndex,regionalVisibleViewport,regionalCameraOrbit,regionalCameraViewport}=await import('data:text/javascript;base64,'+regionalSource.toString('base64'));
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

// Visible faces carry native node ids, not display pixel coordinates.
const faces=[[0,4,5],[5,4,9],[10,14,15]];
assert.deepEqual(regionalVisibleViewport(faces,['face-1'],4,4),{column_start:0,column_end:1,row_start:1,row_end:2});
assert.deepEqual(regionalVisibleViewport(faces,['face-0','face-2'],4,4),{column_start:0,column_end:3,row_start:0,row_end:3});
for(const ids of [[],['face-3'],['face-01'],['face-0','face-0'],[0]]) assert.equal(regionalVisibleViewport(faces,ids,4,4),null);
assert.equal(regionalVisibleViewport([[0,4,16]],['face-0'],4,4),null);
assert.equal(regionalVisibleViewport([[0,0,1]],['face-0'],4,4),null);
assert.equal(regionalVisibleViewport([[0,4,8]],['face-0'],4,4),null);
assert.equal(regionalVisibleViewport(faces,['face-0'],1025,4),null);
console.log('CORE_VISUALIZER_CAMERA_VISIBLE_VIEWPORT=PASS');

const orbit={position:[0,0,10],target:[0,0,0]};
assert.deepEqual(regionalCameraOrbit(orbit,[0,0,0],10),orbit);
assert.notEqual(regionalCameraOrbit(orbit,[0,0,0],10).position,orbit.position);
for(const bad of [null,{position:[0,0,0],target:[0,0,0]}, {position:[0,0,81],target:[0,0,0]},
    {position:[0,0,35],target:[0,0,25]},{position:['0',0,10],target:[0,0,0]}, {position:[0,0,Infinity],target:[0,0,0]}])
    assert.equal(regionalCameraOrbit(bad,[0,0,0],10),null);
console.log('CORE_VISUALIZER_CAMERA_ORBIT=PASS');

// Native neighbour prefetch stays within the reviewed full lattice.
const cellView=(x0,x1,y0,y1)=>({column_start:x0,column_end:x1,row_start:y0,row_end:y1});
const current=cellView(10,30,10,30),inside=cellView(12,28,12,28);
assert.deepEqual(regionalCameraViewport(current,inside,51,51,orbit,orbit),current);
assert.deepEqual(regionalCameraViewport(current,cellView(16,24,16,24),51,51,orbit,orbit),cellView(15,25,15,25));
assert.deepEqual(regionalCameraViewport(current,cellView(26,30,12,28),51,51,orbit,orbit),cellView(25,31,10,30));
const distant={position:[0,0,20],target:[0,0,0]};
assert.deepEqual(regionalCameraViewport(current,inside,51,51,orbit,distant),cellView(0,40,0,40));
assert.deepEqual(regionalCameraViewport(current,null,51,51,orbit,distant),cellView(0,50,0,50));
assert.deepEqual(regionalCameraViewport(current,null,51,51,orbit,{position:[1,0,10],target:[1,0,0]}),cellView(0,50,0,50));
assert.equal(regionalCameraViewport(current,null,51,51,orbit,orbit),null);
assert.deepEqual(regionalCameraViewport(cellView(0,4,0,4),cellView(0,4,0,4),5,5,orbit,distant),cellView(0,4,0,4));
for(const bad of [null,cellView(-1,5,0,5),cellView(0,51,0,5),cellView(5,5,0,5)])
    assert.equal(regionalCameraViewport(bad,inside,51,51,orbit,orbit),null);
assert.equal(regionalCameraViewport(current,inside,51,51,orbit,{position:[0,0,0],target:[0,0,0]}),null);
assert.equal(regionalCameraViewport(current,inside,1025,51,orbit,orbit),null);
console.log('CORE_VISUALIZER_CAMERA_NEIGHBOURS=PASS');
