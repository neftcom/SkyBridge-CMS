// SPDX-License-Identifier: MIT
// Draw an auxiliary circle in the authoritative dated ecliptic basis. All
// trigonometry below is tessellation of the display ring, not an ephemeris.
export const zodiacSigns=Object.freeze(['♈','♉','♊','♋','♌','♍','♎','♏','♐','♑','♒','♓']);
import chartStyle from './chart-style.json' with {type:'json'};
const colors=['fire','earth','air','water'].map(element=>chartStyle.elements[element].sky);
const unitVector=v=>{
    if(!Array.isArray(v)||v.length!==3||!v.every(x=>typeof x==='string'&&x.trim()===x&&x!==''&&Number.isFinite(Number(x))))throw Error('Zodiac vector');
    const n=v.map(Number);
    if(Math.abs(Math.hypot(...n)-1)>1e-8)throw Error('Zodiac unit vector');
    return n;
};
export function zodiacBasis(basis){
    if(!Array.isArray(basis)||basis.length!==2)throw Error('Zodiac basis');
    const [u,v]=basis.map(unitVector);
    if(Math.abs(u.reduce((sum,x,i)=>sum+x*v[i],0))>1e-8)throw Error('Zodiac orthogonality');
    return [u,v];
}
export function zodiacFrameBasis(frame,mode){
    if(!['tropical','lahiri'].includes(mode)||frame?.ring?.format!==1||frame.ring.epoch!==frame.epoch)throw Error('Zodiac epoch');
    for(const panel of ['earth','local'])for(const z of ['tropical','lahiri'])zodiacBasis(frame.ring[panel]?.[z]);
    return [frame.ring.earth[mode],frame.ring.local[mode]];
}
export function zodiacGeometry(basis,origin,radius){
    const [u,v]=zodiacBasis(basis);
    if(!Array.isArray(origin)||origin.length!==3||!origin.every(Number.isFinite)||!Number.isFinite(radius)||radius<1||radius>1e8)throw Error('Zodiac display radius');
    const point=(degree,r)=>{
        const a=degree*Math.PI/180;
        return origin.map((x,i)=>x+radius*r*(u[i]*Math.cos(a)+v[i]*Math.sin(a)));
    };
    const sectors=[];
    for(let i=0;i<12;i++){
        const start=i*30;
        sectors.push({color:colors[i%colors.length],arc:Array.from({length:7},(_,j)=>point(start+j*5,.88)),
            tick:[point(start,.83),point(start,.92)],label:{text:zodiacSigns[i],position:point(start+15,.95)}});
    }
    return sectors;
}
// Auxiliary geometry cannot enter the physical selection or timeline sets.
export function createCesiumZodiac(C,scene,origin,radius,build=zodiacGeometry,labelStyle=color=>({font:'600 16px Roboto, sans-serif',fillColor:C.Color.fromCssColorString(color),showBackground:false,style:C.LabelStyle.FILL_AND_OUTLINE,outlineColor:C.Color.WHITE,outlineWidth:2})){
    const paths=scene.primitives.add(new C.PolylineCollection()),labels=scene.primitives.add(new C.LabelCollection());
    const cart=p=>new C.Cartesian3(...p);let rows=[],active=false,viewVisible=true;
    const sync=()=>{paths.show=labels.show=active&&viewVisible;scene.requestRender();};
    return {setViewVisible(value){if(viewVisible!==value){viewVisible=value;sync();}},set(basis){
        if(basis===null){active=false;sync();return true;}
        const sectors=build(basis,origin,radius);
        if(!rows.length)rows=sectors.map(s=>({
            arc:paths.add({positions:s.arc.map(cart),width:3,material:C.Material.fromType('Color',{color:C.Color.fromCssColorString(s.color)})}),
            tick:paths.add({positions:s.tick.map(cart),width:2,material:C.Material.fromType('Color',{color:C.Color.fromCssColorString(s.color)})}),
            label:labels.add({position:cart(s.label.position),text:zodiacSigns.includes(s.label.text)?s.label.text+'\uFE0E':s.label.text,
                ...labelStyle(s.color)})}));
        else sectors.forEach((s,i)=>{rows[i].arc.positions=s.arc.map(cart);rows[i].tick.positions=s.tick.map(cart);rows[i].label.position=cart(s.label.position);});
        active=true;sync();return true;
    },count:()=>paths.show?rows.length:0};
}
export function createThreeZodiac(T,scene,origin,radius,enu,strokes,labelMaterial,distance,render,build=zodiacGeometry){
    const group=new T.Group();group.visible=false;scene.add(group);let rows=[];
    const segments=p=>p.slice(1).map((v,i)=>[enu(p[i]),enu(v)]);
    return {set(basis){
        if(basis===null){group.visible=false;render();return true;}
        const sectors=build(basis,origin,radius);
        if(!rows.length)rows=sectors.map(s=>{
            const arc=strokes.create(segments(s.arc),s.color,3),tick=strokes.create(segments(s.tick),s.color,2);
            const label=labelMaterial(s.label.text,s.color),sprite=new T.Sprite(label.material);
            sprite.position.copy(enu(s.label.position));sprite.userData.labelAspect=label.aspect;
            sprite.center.set(.5,-.4);sprite.renderOrder=89;sprite.scale.set(distance*.035*label.aspect,distance*.035,1);
            for(const o of [arc.mesh,tick.mesh,sprite]){o.raycast=()=>{};group.add(o);}
            return {arc,tick,sprite};
        });
        else sectors.forEach((s,i)=>{
            const row=rows[i];row.arc.replace(segments(s.arc));
            row.tick.replace(segments(s.tick));row.sprite.position.copy(enu(s.label.position));
        });
        group.visible=true;render();return true;
    },count:()=>group.visible?rows.length:0,dispose(){for(const r of rows){r.arc.dispose();r.tick.dispose();}scene.remove(group);rows=[];}};
}
