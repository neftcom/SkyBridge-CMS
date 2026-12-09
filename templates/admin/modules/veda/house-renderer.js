// SPDX-License-Identifier: MIT
// The server supplies the house partition and angles. Only display geometry
// is constructed here, in the same dated basis as the chosen zodiac.
import {zodiacBasis} from './zodiac-renderer.js';
const degrees=s=>typeof s==='string'&&/^[0-9]+(?:\.[0-9]+)?$/.test(s)&&Number(s)>=0&&Number(s)<360;
const numerals=['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'];
export function houseFrame(frame,mode,system='equal'){
    if(!['equal','whole-sign'].includes(system))throw Error('House system');
    const h=system==='equal'?frame?.houses:frame?.whole_sign_houses;
    if(!['tropical','lahiri'].includes(mode)||h?.format!==1||h.epoch!==frame.epoch||h.system!==system)throw Error('House identity');
    const ids=new Set(frame.positions.map(p=>p.object_id));
    for(const z of ['tropical','lahiri']){
        const row=h.modes?.[z];
        if(!row||!degrees(row.ascendant)||!degrees(row.midheaven)||!Array.isArray(row.cusps)||row.cusps.length!==12||
            !row.cusps.every(degrees)||!Array.isArray(row.members)||row.members.length!==ids.size)throw Error('House coverage');
        const start=system==='equal'?Number(row.ascendant):Math.floor(Number(row.ascendant)/30)*30;
        if(Number(row.cusps[0])!==start)throw Error('House origin');
        const seen=new Set();
        for(const m of row.members){
            if(!ids.has(m.object_id)||seen.has(m.object_id)||!Number.isInteger(m.house)||m.house<1||m.house>12)throw Error('House member');
            seen.add(m.object_id);
        }
        if(row.cusps.some((c,i)=>Math.abs((Number(row.cusps[(i+1)%12])-Number(c)+360)%360-30)>1e-7))throw Error('House order');
    }
    return h.modes[mode];
}
export function houseGeometry(input,origin,radius){
    const [u,v]=zodiacBasis(input.basis),row=input.house;
    if(!Array.isArray(origin)||origin.length!==3||!origin.every(Number.isFinite)||!Number.isFinite(radius)||radius<1||radius>1e8)throw Error('House display radius');
    const point=(degree,r)=>{const a=degree*Math.PI/180;return origin.map((x,i)=>x+radius*r*(u[i]*Math.cos(a)+v[i]*Math.sin(a)));};
    const color='#53c7bf';
    const sectors=row.cusps.map((c,i)=>{const a=Number(c);return {color,arc:Array.from({length:7},(_,j)=>point(a+5*j,.67)),
        tick:[point(a,.61),point(a,.73)],label:{text:numerals[i],position:point(a+15,.75)}};});
    for(const [text,angle] of [['ASC',row.ascendant],['MC',row.midheaven]]){
        const a=Number(angle);sectors.push({color:'#e4e6f4',arc:[point(a-1,.60),point(a+1,.60)],
            tick:[point(a,.48),point(a,.79)],label:{text,position:point(a,.55)}});
    }
    return sectors;
}
