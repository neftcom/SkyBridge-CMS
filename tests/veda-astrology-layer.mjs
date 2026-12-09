// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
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
