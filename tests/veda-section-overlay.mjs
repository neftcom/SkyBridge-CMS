// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const dir=new URL('../templates/admin/modules/veda/',import.meta.url);
const read=name=>readFileSync(new URL(name,dir),'utf8'),url=s=>'data:text/javascript;base64,'+Buffer.from(s).toString('base64');
const core=url(read('../../assets/core/visualizer.js')),location=new URL('renderer-location.js',dir).href;
const shared=url(read('renderer-shared.js').replace("'/templates/admin/assets/core/visualizer.js'",JSON.stringify(core)));
const presentation=url(read('analysis-presentation.js'));
const analysis=url(read('analysis-views.js').replace("'./renderer-shared.js'",JSON.stringify(shared)).replace("'./renderer-location.js'",JSON.stringify(location))
    .replace("'./analysis-presentation.js'",JSON.stringify(presentation)));
const source=read('section-overlay.js').replace("'./renderer-shared.js'",JSON.stringify(shared))
    .replace("'./analysis-views.js'",JSON.stringify(analysis)).replace("'./renderer-location.js'",JSON.stringify(location))
    .replace("'./analysis-presentation.js'",JSON.stringify(presentation))
    .replace("'./section-solar-timeline.js'",JSON.stringify(url(read('section-solar-timeline.js').replace(
        "'./terrain-solar-windows.js'",JSON.stringify(url(read('terrain-solar-windows.js')))))));
const {metricSectionProjection,metricSectionGeometry,metricSectionExtent,clipSectionDirection}=await import(url(source));
const near=(a,b)=>a.every((x,i)=>Math.abs(x-b[i])<1e-8);
assert(near(metricSectionProjection([110,220,35],[10,20,5],0),[200,30,100]));
assert(near(metricSectionProjection([110,220,35],[10,20,5],90),[100,30,-200]));
assert.equal(metricSectionProjection([1,2,3],[0,0,0],360),null);
const digest='a'.repeat(64),point=(id,position)=>({id,position:position.map(String)});
const model={observation:{section_sha256:digest},local:{format:1,frame:'local-ENU-m',model_sha256:digest,dataset_sha256:digest,
    camera:{position:['100','200','300'],target:['0','0','0'],up:['0','0','1']},
    points:[point('observer',[0,0,0]),point('section-point-0',[-100,0,-12]),point('section-point-1',[-50,0,-10]),
        point('section-point-3',[50,0,8]),point('section-point-4',[100,0,20]),point('section-point-6',[120,0,25])],
    paths:[{id:'terrain-section-0',points:['section-point-0','section-point-1']},
        {id:'terrain-section-1',points:['section-point-3','section-point-4']}]}};
const saved=structuredClone(model),section=metricSectionGeometry(model,digest,90);
assert.equal(section.samples.size,5);assert.equal(section.paths.length,2);
assert.deepEqual(section.paths[0].points,[[-100,-12,0],[-50,-10,0]]);
assert.deepEqual(section.samples.get('section-point-6'),[120,25,0]);
assert.deepEqual(model,saved);
assert.equal(metricSectionGeometry(model,'b'.repeat(64),90),null);
assert.equal(metricSectionGeometry(model,digest,91),null);
const gap=structuredClone(model);gap.local.paths[0].points=['section-point-0','section-point-3'];
assert.equal(metricSectionGeometry(gap,digest,90),null);
const duplicate=structuredClone(model);duplicate.local.paths[1].points=['section-point-0','section-point-1'];
assert.equal(metricSectionGeometry(duplicate,digest,90),null);
const missing=structuredClone(model);missing.local.points=missing.local.points.slice(0,1);missing.local.paths=[];
assert.equal(metricSectionGeometry(missing,digest,90),null);
const ext=metricSectionExtent(section.samples);
assert(ext.x>120&&ext.y>25);
assert(Math.abs(255/ext.x-170/ext.y)<1e-12);
assert(near(clipSectionDirection([1,0,0],ext),[ext.x,0]));
assert(near(clipSectionDirection([0,1,0],ext),[0,ext.y]));
assert(near(clipSectionDirection([-1,0,0],ext),[-ext.x,0]));
assert(near(clipSectionDirection([0,-1,0],ext),[0,-ext.y]));
assert.equal(clipSectionDirection([0,0,1],ext),null);
assert.equal(clipSectionDirection([2,0,0],ext),null);
const ray=clipSectionDirection([.4,.8,Math.sqrt(.2)],ext);
assert(Math.abs(ray[1]/ray[0]-2)<1e-10);
assert(ray[0]<=ext.x&&ray[1]<=ext.y+1e-10);
console.log('VEDA_METRIC_SECTION_OVERLAY=PASS gaps, exact receipt, scale and clipped directions');

await import('./veda-section-solar-timeline.mjs');
