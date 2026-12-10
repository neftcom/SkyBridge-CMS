// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {earthEnuTransform} from '../templates/admin/modules/veda/renderer-location.js';
import {astrologyFrames} from '../templates/admin/modules/veda/astrology-layer.js';
import {localHudProjection,localHudBearing,localHudLabelLayout,localHudViewport,localHudHit,localHudSamples,localHudLongitude,localHudAstrology}
    from '../templates/admin/modules/veda/local-hud.js';

const near=(a,b)=>assert.ok(Math.abs((a-b+540)%360-180)<1e-7,[a,b]);
const origin=[6378137,0,0],observer={latitude:'0',longitude:'0'};
const frame=earthEnuTransform(origin,[0,0,0],0,0);
const pose=(position,direction,up,regional=true)=>({position:frame.worldPoint(position),
    direction:frame.worldVector(direction),up:frame.worldVector(up),regional});
const project=(p)=>localHudProjection(p,observer,origin);
const overhead=pose([0,0,20000],[0,0,-1],[0,1,0]);
let p=project(overhead);
assert.ok(p);
for(const az of [0,45,90,135,180,225,270,315,359])near(localHudBearing(p,az),az);
p=project(pose([0,0,20000],[0,0,-1],[1,0,0]));
near(localHudBearing(p,0),270);near(localHudBearing(p,90),0);
near(localHudBearing(p,180),90);near(localHudBearing(p,270),180);
p=project(pose([0,-600,800],[0,.6,-.8],[0,.8,.6]));
assert.ok(p);near(localHudBearing(p,0),0);near(localHudBearing(p,90),90);
near(localHudBearing(p,45),Math.atan2(1,.8)*180/Math.PI);
assert.ok(project(pose([200,-600,800],[0,.6,-.8],[0,.8,.6])));
assert.ok(project({...overhead,regional:false}),'Slider/pinch close-up is independent of preset');
assert.ok(project(pose([0,0,500000],[0,0,-1],[0,1,0],false)));
assert.equal(project(pose([0,0,20000000],[0,0,-1],[0,1,0])),null);
assert.equal(project(pose([0,0,20000000],[0,0,-1],[0,1,0],false)),null);
const token={left:10,top:20,width:40,height:40};
assert.ok(localHudHit(30,40,token));
assert.ok(localHudHit(50,40,token));
assert.equal(localHudHit(10,20,token),false);
assert.equal(localHudHit(51,40,token),false);
assert.equal(localHudHit(30,40,{...token,width:0}),false);
assert.equal(project(pose([0,0,20],[0,1,0],[0,0,1])),null);
assert.equal(project(pose([0,0,-20],[0,0,-1],[0,1,0])),null);
assert.equal(project({...overhead,up:overhead.direction}),null);
assert.equal(localHudProjection(overhead,{latitude:'bad',longitude:'0'},origin),null);
assert.equal(localHudBearing(p,360),null);
assert.equal(localHudBearing(null,0),null);
for(const [lat,lon] of [[90,179.5],[-90,-179.5],[53,179.999]]){
    const t=earthEnuTransform(origin,[0,0,0],lat,lon);
    const q=localHudProjection({regional:true,position:t.worldPoint([0,0,1000]),
        direction:t.worldVector([0,0,-1]),up:t.worldVector([0,1,0])},
        {latitude:String(lat),longitude:String(lon)},origin);
    assert.ok(q);near(localHudBearing(q,0),0);near(localHudBearing(q,90),90);
}
for(const angles of [[359,0,1,1],[0,0,0,0,0,0,0,0,0,0],[0,36,72,108,144,180,216,252,288,324],[90]]){
    const input=angles.map((angle,id)=>({angle,id}));
    const output=localHudLabelLayout(input);
    assert.deepEqual(output.map(({id,angle})=>[id,angle]).sort((a,b)=>a[0]-b[0]),input.map(r=>[r.id,r.angle]));
    assert.deepEqual(input,angles.map((angle,id)=>({angle,id})));
    const sorted=output.map(x=>x.labelAngle).sort((a,b)=>a-b);
    for(let i=0;i<sorted.length;i++)assert.ok(sorted[(i+1)%sorted.length]+(i===sorted.length-1?360:0)-sorted[i]>=15-1e-7);
}
assert.throws(()=>localHudLabelLayout([{angle:NaN}]));
assert.throws(()=>localHudLabelLayout(Array.from({length:11},()=>({angle:0}))));

// The diagram is centered at the actual observer, even off centre.
assert.deepEqual(localHudViewport(1000,800,[500,400]),{x:500,y:400,radius:392,scale:392/320,compact:false});
assert.deepEqual(localHudViewport(900,600,[270,240]),{x:270,y:240,radius:232,scale:232/320,compact:false});
const obstructed=localHudViewport(700,600,[350,300],[{left:450,top:400,right:690,bottom:590}]);
assert.ok(Math.abs(obstructed.radius-(Math.hypot(100,100)-8))<1e-8);
assert.equal(obstructed.compact,true);
assert.equal(localHudViewport(500,500,[250,250],[{left:200,top:200,right:300,bottom:300}]),null);
assert.equal(localHudViewport(900,600,[10,300]),null);
assert.equal(localHudViewport(900,600,[910,300]),null);
assert.equal(localHudViewport(0,600,[0,300]),null);
assert.equal(localHudViewport(900,600,[450,300],[{left:10,top:0,right:0,bottom:100}]),null);
assert.equal(localHudViewport(400,800,[200,400]).compact,true);
assert.equal(localHudViewport(144,144,[72,72]),null);
const ids=new Set(['sun-0','moon-0','sun-1','moon-1']);
const digest='a'.repeat(64);
const models={observation:{track_sha256:digest},legend:[{id:'sun',label:'Sun'},{id:'moon',label:'Moon'}],
    timeline:{frames:[{epoch:100},{epoch:200}]},
    samples:[{epoch:100,object_id:'sun-0',body:'sun',altitude_degrees:'20',azimuth_degrees:'90'},
        {epoch:100,object_id:'moon-0',body:'moon',altitude_degrees:'-10',azimuth_degrees:'270'},
        {epoch:200,object_id:'sun-1',body:'sun',altitude_degrees:'90',azimuth_degrees:null},
        {epoch:200,object_id:'moon-1',body:'moon',altitude_degrees:'-90',azimuth_degrees:null}]};
const position=(s,longitude,sign)=>({object_id:s.object_id,body:s.body,
    tropical:{longitude:String(longitude),sign},lahiri:{longitude:String((longitude+336)%360),sign:Math.floor(((longitude+336)%360)/30)+1}});
const makeFrame=epoch=>{
    const rows=models.samples.filter(s=>s.epoch===epoch);
    return {epoch,positions:[position(rows[0],30,2),position(rows[1],120,5)],aspects:[]};
};
models.astrology={format:1,track_sha256:digest,profile:'major',coordinate_frame:'geocentric-ecliptic-longitude',
    frames:[makeFrame(100),makeFrame(200)]};
const f=astrologyFrames(models);
const first=localHudSamples(models,0,ids),second=localHudSamples(models,1,ids);
assert.equal(first.epoch,100);assert.deepEqual(first.rows.map(r=>r.altitude),[20,-10]);
assert.deepEqual(second.rows.map(r=>r.azimuth),[null,null]);
assert.throws(()=>localHudSamples(models,0,new Set(['sun-0'])));
assert.throws(()=>localHudSamples(models,2,ids));
for(const mutate of [m=>m.samples.push({...m.samples[0]}),m=>m.samples[0].azimuth_degrees='360',
    m=>m.samples[0].altitude_degrees='91',m=>m.samples[0].body='unknown',m=>m.samples[0].object_id='unadmitted']){
    const bad=structuredClone(models);mutate(bad);assert.throws(()=>localHudSamples(bad,0,ids));
}
near(localHudLongitude(0),270);near(localHudLongitude(90),180);near(localHudLongitude(350,350),270);
const chart=localHudAstrology(f[0],first.rows,'tropical','equal',true);
assert.equal(chart.house,null);assert.equal(chart.signs.length,12);assert.deepEqual(chart.points.map(r=>r.longitude),[30,120]);
const modes={};
for(const mode of ['tropical','lahiri']){
    const asc=mode==='tropical'?30:6;
    modes[mode]={ascendant:String(asc),midheaven:'120',cusps:Array.from({length:12},(_,i)=>String((asc+30*i)%360)),
        members:f[0].positions.map((p,i)=>({object_id:p.object_id,house:i?4:1}))};
}
f[0].houses={format:1,epoch:100,system:'equal',modes};
const houses=localHudAstrology(f[0],first.rows,'tropical','equal',true);
assert.equal(houses.anchor,30);near(houses.points[0].angle,270);
assert.equal(houses.house.cusps.length,12);
assert.equal(localHudAstrology(f[0],first.rows,'lahiri','equal',false).anchor,0);
assert.throws(()=>localHudAstrology(f[1],first.rows,'tropical','equal',true));
assert.equal(localHudAstrology(null,first.rows,'tropical','equal',true),null);
console.log('VEDA_LOCAL_HUD=PASS: map bearings, poles, camera rotation, label collisions, exact frames, separate zodiac and houses');
