// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {zodiacFrameBasis,zodiacGeometry,zodiacSigns} from '../templates/admin/modules/veda/zodiac-renderer.js';
import {astrologyFrames} from '../templates/admin/modules/veda/astrology-layer.js';
const model=JSON.parse(execFileSync('php',[new URL('./visualizer-spatial-sky.php',import.meta.url).pathname,'--browser-model'],{encoding:'utf8'}));
const frames=astrologyFrames(model);
assert.equal(frames.length,4);
assert.deepEqual(frames.map(f=>f.aspects.map(a=>a.aspect)),[[120],[],[90],[180]]);
assert.deepEqual(frames[0].positions[0].lahiri,{longitude:'336.0000000000',sign:12});
for(const mutate of [m=>m.astrology.track_sha256='0'.repeat(64),m=>m.astrology.frames[0].epoch++,
    m=>m.astrology.frames[0].positions[0].object_id=m.astrology.frames[1].positions[0].object_id,
    m=>m.astrology.frames[0].positions[0].body='mars',m=>m.astrology.frames[0].positions[0].lahiri.sign=13,
    m=>m.astrology.frames[0].aspects[0].a=m.astrology.frames[1].positions[0].object_id,
    m=>m.astrology.frames[0].aspects.push({...m.astrology.frames[0].aspects[0]}),
    m=>m.astrology.frames[0].positions[0].tropical.longitude='360']){
    const bad=structuredClone(model);mutate(bad);assert.throws(()=>astrologyFrames(bad));
}
console.log('VEDA_ASTROLOGY_FRAME_BINDING=PASS cases=11 (synthetic ephemeris)');
const near=(a,b)=>a.length===b.length&&a.every((x,i)=>Math.abs(x-b[i])<1e-7);
const [earth,local]=zodiacFrameBasis(frames[0],'tropical');
const ring=zodiacGeometry(earth,[10,20,30],100);
assert.equal(ring.length,12);
assert.deepEqual(ring.map(s=>s.label.text),zodiacSigns);
assert(near(ring[0].arc[0],[98,20,30]));
assert(near(ring[11].arc[6],ring[0].arc[0]));
assert(near(ring[0].arc[6],ring[1].arc[0]));
assert(ring.every(s=>s.arc.length===7&&s.tick.length===2));
assert(!near(zodiacGeometry(zodiacFrameBasis(frames[0],'lahiri')[0],[10,20,30],100)[0].arc[0],ring[0].arc[0]));
assert(!near(zodiacGeometry(zodiacFrameBasis(frames[1],'tropical')[0],[10,20,30],100)[0].arc[0],ring[0].arc[0]));
const origin=model.earth.points.find(p=>p.id==='observer').position.map(Number);
const actualRadius=Number(model.observation.display_radius_m);
const earthPoint=zodiacGeometry(earth,origin,actualRadius)[0].arc[0];
const localPoint=zodiacGeometry(local,[0,0,0],actualRadius)[0].arc[0];
assert(Math.abs(Math.hypot(...earthPoint.map((x,i)=>x-origin[i]))-.88*actualRadius)<1e-6);
assert(Math.abs(Math.hypot(...localPoint)-.88*actualRadius)<1e-6);
for(const mutate of [f=>f.ring.epoch++,f=>f.ring.local.tropical[0]=['2','0','0'],
    f=>f.ring.earth.tropical[1]=f.ring.earth.tropical[0],f=>delete f.ring,f=>f.ring.earth.lahiri[1][0]='NaN']){
    const bad=structuredClone(frames[0]);mutate(bad);assert.throws(()=>zodiacFrameBasis(bad,'tropical'));
}
assert.throws(()=>zodiacGeometry(earth,[0,0,0],NaN));
assert.throws(()=>zodiacFrameBasis(frames[0],'invalid'));
console.log('VEDA_ZODIAC_GEOMETRY=PASS cases=17 (synthetic dated basis)');
