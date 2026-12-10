// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
// Exact UTC section states, including gaps and contact. Geometry is
// independent of the sampled shadow states and must never be replaced.
import {sectionSolarPacket,sectionSolarAt,sectionSolarPlot,sectionSolarBoundaries,sectionSolarColor} from '../templates/admin/modules/veda/section-solar-timeline.js';
const secDigest='a'.repeat(64),engine={provider:'fixture'},epochs=[1000,1300,1599];
const sectionGeometry={samples:new Map([['section-point-0',[-100,-10,0]],['section-point-1',[-50,-8,0]],
    ['section-point-3',[50,8,0]],['section-point-4',[100,10,0]],['section-point-6',[120,12,0]]])};
const points=['-100','-50','0','50','100','110','120'].map((distance_m,i)=>{
    const point_id=sectionGeometry.samples.has('section-point-'+i)?'section-point-'+i:null;
    return {point_id,distance_m,latitude:'0',longitude:'0',height_m:point_id?'10':null,state:point_id?'ok':'nodata'};
});
const stateSets=[
    ['sampled-clear','sampled-obstructed','unknown','sampled-clear','sampled-contact','unknown','unknown'],
    ['unknown','sampled-clear','unknown','sampled-obstructed','sampled-clear','unknown','sampled-clear'],
    ['unknown','unknown','unknown','unknown','unknown','unknown','unknown']];
const row=solar_state=>solar_state==='unknown'?{solar_state,solar_altitude_degrees:null,solar_azimuth_degrees:null,
    maximum_sampled_altitude_degrees:null,sampled_clearance_degrees:null,peak_distance_m:null,available_samples:0}:
    {solar_state,solar_altitude_degrees:'45',solar_azimuth_degrees:'90',maximum_sampled_altitude_degrees:'0',
        sampled_clearance_degrees:solar_state==='sampled-clear'?'45':solar_state==='sampled-contact'?'0':'-45',
        peak_distance_m:'100',available_samples:2};
const frames=epochs.map((epoch,i)=>{const rows=stateSets[i].map(row);return {epoch,result_sha256:secDigest,rows,boundaries:sectionSolarBoundaries(rows)};});
const packet={format:1,plan_sha256:secDigest,dataset_sha256:secDigest,terrain_sha256:secDigest,
    section_sha256:secDigest,track_sha256:secDigest,observation_sha256:secDigest,engine,bearing:90,epochs,points,
    state:'ready',distances_m:['25','100'],frames};
const models={observation:{mode:'topocentric-geometric',terrain_sha256:secDigest,section_sha256:secDigest,track_sha256:secDigest,
    terrain_surface:{dataset_sha256:secDigest},engine},binding:{observation_sha256:secDigest},
    timeline:{frames:epochs.map(epoch=>({epoch}))},section_solar_timeline:packet};
assert.equal(sectionSolarPacket(models,sectionGeometry,90),packet);
packet.cache={hits:1,computed:1,stored:1};assert.equal(sectionSolarPacket(models,sectionGeometry,90),packet);
packet.cache.hits=2;assert.equal(sectionSolarPacket(models,sectionGeometry,90),null);delete packet.cache;
assert.equal(sectionSolarAt(packet,1001),null);
assert.equal(sectionSolarAt(packet,1300),frames[1]);
assert.deepEqual(frames[0].boundaries,[[0,1]]);
assert.deepEqual(frames[1].boundaries,[[3,4]]);
assert.deepEqual(frames[2].boundaries,[]);
const plot=sectionSolarPlot(packet,frames[0]);
assert.equal(plot.points.size,5);assert.equal(plot.points.has('section-point-2'),false);
assert.deepEqual(plot.boundaries,[['section-point-0','section-point-1']]);
assert.notEqual(sectionSolarColor('unknown'),sectionSolarColor('sampled-obstructed'));
assert.notEqual(sectionSolarColor('sampled-contact'),sectionSolarColor('unknown'));
assert.equal(sectionSolarPacket(models,sectionGeometry,95),null);
for(const mutate of [
    m=>m.section_solar_timeline.section_sha256='b'.repeat(64),
    m=>m.section_solar_timeline.track_sha256='b'.repeat(64),
    m=>m.section_solar_timeline.dataset_sha256='b'.repeat(64),
    m=>m.section_solar_timeline.observation_sha256='b'.repeat(64),
    m=>m.section_solar_timeline.frames[0].epoch=1001,
    m=>m.section_solar_timeline.frames[0].rows[2]=row('sampled-clear'),
    m=>m.section_solar_timeline.frames[0].rows[0].available_samples=1,
    m=>m.section_solar_timeline.frames[0].boundaries.push([1,3]),
    m=>m.section_solar_timeline.points[2].point_id='section-point-2',
    m=>m.section_solar_timeline.points.pop(),
    m=>m.section_solar_timeline.frames.pop(),
    m=>m.section_solar_timeline.distances_m.reverse()
]){
    const bad=structuredClone(models);mutate(bad);assert.equal(sectionSolarPacket(bad,sectionGeometry,90),null);
}
const unavailable=structuredClone(models);
Object.assign(unavailable.section_solar_timeline,{state:'budget',frames:[],distances_m:[]});
assert.equal(sectionSolarPacket(unavailable,sectionGeometry,90).state,'budget');
assert.equal(sectionSolarAt(unavailable.section_solar_timeline,1000),null);
assert.equal(sectionSolarPlot(packet,null),null);
console.log('VEDA_SECTION_SOLAR_PACKET=PASS exact epochs, identity, station gaps, contact, brackets and budget');
