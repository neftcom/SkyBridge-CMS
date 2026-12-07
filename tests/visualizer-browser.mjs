// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const source=await readFile(new URL('../templates/admin/assets/core/visualizer.js',import.meta.url));
const {visualizerBox,visualizerEntry,visualizerLinkedSelection,visualizerTimeFrame,visualizerGroupIndex,visualizerGroupSelection}=await import('data:text/javascript;base64,'+source.toString('base64'));
let box=visualizerBox([0,0,640,360],640,360,'zoom-in');
assert.equal(box[2],512);assert.equal(box[3],288);
for(let i=0;i<100;i++) box=visualizerBox(box,640,360,'right');
assert.equal(box[0],128);
for(let i=0;i<100;i++) box=visualizerBox(box,640,360,'zoom-in');
assert.ok(box[2]>=1&&box[3]>=1);
assert.ok(box[0]>=0&&box[1]>=0&&box[0]+box[2]<=640+1e-8&&box[1]+box[3]<=360+1e-8);
assert.deepEqual(visualizerBox(box,640,360,'reset'),[0,0,640,360]);
for(let i=0;i<100;i++) box=visualizerBox(box,640,360,'zoom-out');
assert.deepEqual(box,[0,0,640,360]);
console.log('CORE_VISUALIZER_BROWSER_BOX=PASS');

const digest='a'.repeat(64),e=visualizerEntry(digest,[90.123456789,90,9.876543211,10],100,100,['a'],'dot');
assert.equal(e.view.width,'9.87654321');
assert.ok(Number(e.view.x)+Number(e.view.width)<=100);
assert.equal(e.view.selection_scene_sha256,digest);
assert.equal(visualizerEntry(digest,[0,0,100,100],100,100,[],null).view.width,'100');
console.log('CORE_VISUALIZER_BROWSER_ENTRY=PASS');

const binding={source_sha256:'a'.repeat(64),target_sha256:'b'.repeat(64),links:[{key:'one',source_id:'dot-1',target_id:'point-a'}]};
assert.deepEqual(visualizerLinkedSelection(binding,'source',binding.source_sha256,'dot-1'),{scene_sha256:binding.target_sha256,selected:'point-a'});
assert.deepEqual(visualizerLinkedSelection(binding,'target',binding.target_sha256,'point-a'),{scene_sha256:binding.source_sha256,selected:'dot-1'});
assert.equal(visualizerLinkedSelection(binding,'target',binding.source_sha256,'point-a'),undefined);
assert.equal(visualizerLinkedSelection(binding,'source',binding.source_sha256,'unknown').selected,null);
assert.equal(visualizerLinkedSelection(binding,'source',binding.source_sha256,null).selected,null);
console.log('CORE_VISUALIZER_BROWSER_LINKS=PASS');

const timeline={format:1,scene_sha256:[binding.source_sha256,binding.target_sha256],
    frames:[{epoch:100,objects:[{panel:0,object_id:'dot-1'}]},{epoch:200,objects:[]}]};
assert.equal(visualizerTimeFrame(timeline,0,timeline.scene_sha256).epoch,100);
assert.deepEqual(visualizerTimeFrame(timeline,1,timeline.scene_sha256).objects,[]);
assert.equal(visualizerTimeFrame(timeline,2,timeline.scene_sha256),null);
assert.equal(visualizerTimeFrame(timeline,0,[binding.target_sha256,binding.source_sha256]),null);
console.log('CORE_VISUALIZER_BROWSER_TIME=PASS');

const digests=['a','b','c'].map(s=>s.repeat(64));
const groups={format:1,scene_sha256:digests,groups:[
    {key:'station-0',members:[{panel:0,object_id:'a'},{panel:1,object_id:'b'},{panel:2,object_id:'c'}]},
    {key:'face-0',members:[{panel:0,object_id:'f'},{panel:1,object_id:'g'}]}
]};
const sets=[new Set(['a','f']),new Set(['b','g']),new Set(['c'])];
const index=visualizerGroupIndex(groups,digests,sets);
assert.ok(index);
for(let i=0;i<3;i++) {
    const targets=visualizerGroupSelection(index,digests,i,digests[i],['a','b','c'][i]);
    assert.deepEqual(targets.map(x=>x.selected),['a','b','c'].filter((_,j)=>i!==j));
}
assert.deepEqual(visualizerGroupSelection(index,digests,0,digests[0],'f').map(x=>x.selected),['g',null]);
assert.deepEqual(visualizerGroupSelection(index,digests,1,digests[1],null).map(x=>x.selected),[null,null]);
assert.equal(visualizerGroupSelection(index,digests,1,digests[0],'b'),null);
assert.equal(visualizerGroupIndex(groups,[digests[0],digests[2],digests[1]],sets),null);
assert.equal(visualizerGroupIndex({...groups,groups:[...groups.groups,groups.groups[0]]},digests,sets),null);
assert.equal(visualizerGroupIndex(groups,digests,[sets[0],new Set(['g']),sets[2]]),null);
console.log('CORE_VISUALIZER_BROWSER_SELECTION_GROUP=PASS');
