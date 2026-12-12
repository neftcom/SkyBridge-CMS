// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {zodiacFrameBasis,zodiacGeometry,zodiacSigns} from '../templates/admin/modules/veda/zodiac-renderer.js';
import {houseFrame,houseGeometry} from '../templates/admin/modules/veda/house-renderer.js';
import {astrologyFrames,mountAstrologyLayer} from '../templates/admin/modules/veda/astrology-layer.js';
const model=JSON.parse(execFileSync('php',[new URL('./visualizer-spatial-sky.php',import.meta.url).pathname,'--browser-model'],{encoding:'utf8'}));
const frames=astrologyFrames(model);
assert.equal(frames.length,4);
assert.deepEqual(frames.map(f=>f.aspects.map(a=>a.aspect)),[[120],[],[90],[180]]);
assert.deepEqual(frames[0].positions[0].lahiri,{longitude:'336.0000000000',sign:12});
for(const mutate of [m=>m.astrology.track_sha256='0'.repeat(64),m=>m.astrology.scene_sha256='0'.repeat(64),m=>m.astrology.frames[0].epoch++,
    m=>m.astrology.frames[0].positions[0].object_id=m.astrology.frames[1].positions[0].object_id,
    m=>m.astrology.frames[0].positions[0].body='mars',m=>m.astrology.frames[0].positions[0].lahiri.sign=13,
    m=>m.astrology.frames[0].aspects[0].a=m.astrology.frames[1].positions[0].object_id,
    m=>m.astrology.frames[0].aspects.push({...m.astrology.frames[0].aspects[0]}),
    m=>m.astrology.frames[0].positions[0].tropical.longitude='360']){
    const bad=structuredClone(model);mutate(bad);assert.throws(()=>astrologyFrames(bad));
}
console.log('VEDA_ASTROLOGY_FRAME_BINDING=PASS cases=12 (synthetic ephemeris)');
const near=(a,b)=>a.length===b.length&&a.every((x,i)=>Math.abs(x-b[i])<1e-7);
const [earth,local]=zodiacFrameBasis(frames[0],'tropical');
const ring=zodiacGeometry(earth,[10,20,30],100);
assert.equal(ring.length,12);
assert.equal(new Set(ring.map(s=>s.color)).size,4);
assert(ring.every((s,i)=>s.color===ring[i%4].color));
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
const tropicalHouse=houseFrame(frames[0],'tropical'),lahiriHouse=houseFrame(frames[0],'lahiri');
assert.equal(tropicalHouse.cusps.length,12);
assert.equal(tropicalHouse.ascendant,'350.0000000000');
assert.equal(lahiriHouse.ascendant,'326.0000000000');
const houseRing=houseGeometry({basis:earth,house:tropicalHouse},[10,20,30],100);
const siderealHouseRing=houseGeometry({basis:zodiacFrameBasis(frames[0],'lahiri')[0],house:lahiriHouse},[10,20,30],100);
assert.equal(houseRing.length,14);
assert.deepEqual(houseRing.map(s=>s.label.text),['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII','ASC','MC']);
assert(near(houseRing[11].arc[6],houseRing[0].arc[0]));
assert(near(houseRing[12].tick[1],siderealHouseRing[12].tick[1]));
assert(near(houseRing[13].label.position,siderealHouseRing[13].label.position));
assert(!near(houseRing[9].tick[0],houseRing[13].tick[0]));
assert(!near(houseRing[0].arc[0],houseGeometry({basis:zodiacFrameBasis(frames[1],'tropical')[0],house:houseFrame(frames[1],'tropical')},[10,20,30],100)[0].arc[0]));
for(const mutate of [f=>delete f.houses,f=>f.houses.epoch++,f=>f.houses.system='placidus',f=>f.houses.modes.lahiri.cusps[1]='12',f=>f.houses.modes.tropical.members[0].house=13,f=>f.houses.modes.tropical.members[0].object_id='old']){
    const bad=structuredClone(model);mutate(bad.astrology.frames[0]);
    const valid=astrologyFrames(bad)[0];
    assert.throws(()=>houseFrame(valid,'tropical'));
    assert.equal(valid.positions.length,2);
    assert.equal(zodiacFrameBasis(valid,'tropical').length,2);
}
console.log('VEDA_HOUSE_GEOMETRY=PASS cases=16 (synthetic dated houses)');
const whole=houseFrame(frames[0],'tropical','whole-sign');
assert.equal(whole.cusps[0],'330.0000000000');
assert.equal(whole.ascendant,tropicalHouse.ascendant);
assert.equal(houseFrame(frames[0],'lahiri','whole-sign').cusps[0],'300.0000000000');
const wholeRing=houseGeometry({basis:earth,house:whole},[10,20,30],100);
assert(!near(wholeRing[0].arc[0],houseRing[0].arc[0]));
assert(near(wholeRing[12].tick[1],houseRing[12].tick[1]));
assert.throws(()=>houseFrame(frames[0],'tropical','unknown'));
const badWhole=structuredClone(frames[0]);badWhole.whole_sign_houses.modes.lahiri.cusps[0]='326.0000000000';
assert.throws(()=>houseFrame(badWhole,'tropical','whole-sign'));
assert.equal(houseFrame(badWhole,'tropical').ascendant,tropicalHouse.ascendant);
console.log('VEDA_WHOLE_SIGN=PASS cases=8');
// Exercise actual control handlers with deterministic DOM/adapter doubles.
class Control extends EventTarget {
    checked=true; hidden=true; value=''; children=[];
    append(row){this.children.push(row);}
    replaceChildren(){this.children=[];}
}
const controls=new Map();const get=key=>{if(!controls.has(key))controls.set(key,new Control());return controls.get(key);};
const change=(key,value)=>{const c=get(key);Object.assign(c,value);c.dispatchEvent(new Event('change'));};
const root={querySelector:()=>({querySelector:get})};
const prevDocument=globalThis.document;globalThis.document={createElement:()=>({textContent:''})};
const controller=new AbortController();
const display=()=>({links:[],ring:null,house:null,ringCalls:0,houseCalls:0,failHouse:false,setAspectLinks(v){this.links=v;return true;},
    setZodiacRing(v){this.ringCalls++;this.ring=v;return true;},setHouseRing(v){this.houseCalls++;
        if(v!==null&&this.failHouse)return false;this.house=v;return true;}});
const panels=[display(),display()];
try {
    get('[data-astrology-zodiac]').value='tropical';get('[data-house-system]').value='equal';
    const update=mountAstrologyLayer(root,model,panels,new Map(),'en',controller.signal);
    update(0);assert(panels.every(p=>p.links.length===1&&p.ring&&p.house));
    assert(panels.every(p=>p.ringCalls===1&&p.houseCalls===1));
    for(let i=0;i<200;i++)update(0);
    assert(panels.every(p=>p.ringCalls===1&&p.houseCalls===1));
    change('[data-aspect-toggle]',{checked:false});
    change('[data-aspect-toggle]',{checked:true});
    assert(panels.every(p=>p.ringCalls===1&&p.houseCalls===1));
    change('[data-astrology-zodiac]',{value:'lahiri'});
    assert(panels.every(p=>p.ringCalls===2&&p.houseCalls===2));
    change('[data-astrology-zodiac]',{value:'tropical'});
    assert(panels.every(p=>p.ringCalls===3&&p.houseCalls===3));
    panels[1].failHouse=true;
    change('[data-house-system]',{value:'whole-sign'});
    assert(panels.every(p=>p.house===null));
    assert.equal(get('[data-house-status]').hidden,false);
    panels[1].failHouse=false;update(0);
    assert(panels.every(p=>p.house&&p.ringCalls===3));
    change('[data-house-system]',{value:'equal'});
    console.log('VEDA_RING_PRESENTATION_REUSE=PASS unchanged_frames=200 independent_controls_and_retry');
    change('[data-zodiac-toggle]',{checked:false});assert(panels.every(p=>p.ring===null&&p.house));
    change('[data-aspect-toggle]',{checked:false});assert(panels.every(p=>p.links.length===0&&p.house));
    assert.equal(get('[data-astrology-aspects]').children.length,1);
    change('[data-house-system]',{value:'whole-sign'});assert(panels.every(p=>p.house.house.cusps[0]==='330.0000000000'));
    update(1);assert(panels.every(p=>p.ring===null&&p.house&&p.links.length===0));
    change('[data-house-toggle]',{checked:false});assert(panels.every(p=>p.house===null));
    change('[data-zodiac-toggle]',{checked:true});assert(panels.every(p=>p.ring&&p.house===null));
    change('[data-astrology-toggle]',{checked:false});assert(panels.every(p=>!p.ring&&!p.house&&!p.links.length));
    assert.equal(get('[data-astrology-positions]').children.length,2);
    assert.equal(get('[data-house-positions]').children.length,4);
    change('[data-astrology-toggle]',{checked:true});assert(panels.every(p=>p.ring&&!p.house&&!p.links.length));
} finally {controller.abort();globalThis.document=prevDocument;}
console.log('VEDA_LAYER_CONTROLS=PASS cases=10 (DOM and renderer doubles)');
