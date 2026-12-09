// SPDX-License-Identifier: MIT
// Draw an auxiliary circle in the authoritative dated ecliptic basis. All
// trigonometry below is tessellation of the display ring, not an ephemeris.
export const zodiacSigns=Object.freeze(['♈','♉','♊','♋','♌','♍','♎','♏','♐','♑','♒','♓']);
const colors=['#f1bd61','#b58b44'];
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
        sectors.push({color:colors[i%2],arc:Array.from({length:7},(_,j)=>point(start+j*5,.88)),
            tick:[point(start,.83),point(start,.92)],label:{text:zodiacSigns[i],position:point(start+15,.95)}});
    }
    return sectors;
}
// Auxiliary geometry cannot enter the physical selection or timeline sets.
export function createCesiumZodiac(C,scene,origin,radius,build=zodiacGeometry){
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
                font:'600 19px sans-serif',fillColor:C.Color.fromCssColorString('#29343c'),
                style:C.LabelStyle.FILL,showBackground:true,backgroundColor:C.Color.WHITE.withAlpha(.90),
                backgroundPadding:new C.Cartesian2(3,2)})}));
        else sectors.forEach((s,i)=>{rows[i].arc.positions=s.arc.map(cart);rows[i].tick.positions=s.tick.map(cart);rows[i].label.position=cart(s.label.position);});
        active=true;sync();return true;
    },count:()=>paths.show?rows.length:0};
}
export function createThreeZodiac(T,scene,origin,radius,enu,materialFor,labelMaterial,distance,render,build=zodiacGeometry){
    const group=new T.Group();group.visible=false;scene.add(group);let rows=[];
    const geometry=p=>new T.BufferGeometry().setFromPoints(p.map(enu));
    return {set(basis){
        if(basis===null){group.visible=false;render();return true;}
        const sectors=build(basis,origin,radius);
        if(!rows.length)rows=sectors.map(s=>{
            const arc=new T.Line(geometry(s.arc),materialFor(s.color,true)),tick=new T.Line(geometry(s.tick),materialFor(s.color,true));
            const label=labelMaterial(s.label.text),sprite=new T.Sprite(label.material);
            sprite.position.copy(enu(s.label.position));sprite.scale.set(distance*.035*label.aspect,distance*.035,1);
            for(const o of [arc,tick,sprite]){o.raycast=()=>{};group.add(o);}
            return {arc,tick,sprite};
        });
        else sectors.forEach((s,i)=>{
            const row=rows[i];row.arc.geometry.dispose();row.arc.geometry=geometry(s.arc);
            row.tick.geometry.dispose();row.tick.geometry=geometry(s.tick);row.sprite.position.copy(enu(s.label.position));
        });
        group.visible=true;render();return true;
    },count:()=>group.visible?rows.length:0,dispose(){for(const r of rows){r.arc.geometry.dispose();r.tick.geometry.dispose();}scene.remove(group);rows=[];}};
}
