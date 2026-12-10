// SPDX-License-Identifier: MIT
// Presentation of existing admitted directions, not an ephemeris or DEM solver.
// The parallel-ray approximation is used solely for directional lighting and
// schematic arrows; it never creates physical shadow evidence.
const finiteVector=v=>Array.isArray(v)&&v.length===3&&v.every(Number.isFinite);
const scale=(v,s)=>v.map(x=>x*s);
const add=(a,b)=>a.map((x,i)=>x+b[i]);
const subtract=(a,b)=>a.map((x,i)=>x-b[i]);
const cross=(a,b)=>[a[1]*b[2]-a[2]*b[1],a[2]*b[0]-a[0]*b[2],a[0]*b[1]-a[1]*b[0]];
export function solarUnit(v){
    if(!finiteVector(v))return null;
    const length=Math.hypot(...v);
    return Number.isFinite(length)&&length>0?scale(v,1/length):null;
}
export function solarDirection(sample,points,mode,frame){
    if(sample?.body!=='sun'||!Number.isSafeInteger(sample.epoch)||
        !['topocentric-geometric','geocentric'].includes(mode))return null;
    const origin=points.get('observer'),point=points.get(sample.object_id);
    if(!finiteVector(origin)||!finiteVector(point))return null;
    const direction=solarUnit(subtract(point,origin));
    if(!direction)return null;
    if(frame==='local-ENU-m')return mode==='topocentric-geometric'?direction:null;
    if(frame!=='WGS84-ECEF-m')return null;
    if(mode==='geocentric')return direction;
    // The Earth scene contains observer-centred schematic ECEF endpoints.
    // Recover the geocentric direction using the actual topocentric range,
    // never the display radius or the projected celestial shell.
    const km=sample.distance_km;
    if((typeof km!=='number'&&typeof km!=='string')||String(km).trim()==='')return null;
    const metres=Number(km)*1000;
    if(!Number.isFinite(metres)||metres<=0)return null;
    return solarUnit(add(origin,scale(direction,metres)));
}
function basis(unit){
    const u=solarUnit(cross(unit,Math.abs(unit[2])<.9?[0,0,1]:[0,1,0]));
    return [u,cross(unit,u)];
}
function arrow(start,end,unit,wing,size){
    const back=add(end,scale(unit,size));
    return [[start,end],[end,add(back,scale(wing,size*.45))],[end,add(back,scale(wing,-size*.45))]];
}
export function globalSolarGeometry(direction,radius){
    const unit=solarUnit(direction);
    if(!unit||!Number.isFinite(radius)||radius<=0)return null;
    const [u,v]=basis(unit),normals=[];
    for(let i=0;i<72;i++){
        const a=i*Math.PI/36;
        normals.push(add(scale(u,Math.cos(a)),scale(v,Math.sin(a))));
    }
    normals.push(normals[0].slice());
    const segments=[];
    for(const offset of [0,.5,-.5]){
        const lateral=scale(u,offset*radius);
        segments.push(...arrow(add(lateral,scale(unit,1.65*radius)),
            add(lateral,scale(unit,1.04*radius)),unit,v,.10*radius));
    }
    return {normals,segments};
}
export function localSolarGeometry(direction,origin,radius){
    const unit=solarUnit(direction);
    if(!unit||unit[2]<=1e-10||!finiteVector(origin)||!Number.isFinite(radius)||radius<=0)return [];
    const [u]=basis(unit);
    // Incoming arrow stops short of the observer marker; length is schematic.
    return arrow(add(origin,scale(unit,.92*radius)),add(origin,scale(unit,.12*radius)),unit,u,.10*radius);
}
export function createCesiumSolarDisplay(C,scene,points,mode,radius,{independent=false}={}){
    const originalLight=scene.light;
    let layer=null,direction=null,epoch=null,active=false;
    const refresh=()=>{
        active=!!direction&&(independent||scene.globe.show);
        scene.globe.enableLighting=active&&scene.globe.show;
        if(!active){
            scene.light=originalLight;
            if(layer)layer.show=false;
            scene.requestRender();return;
        }
        const {normals,segments}=globalSolarGeometry(direction,radius);
        scene.light=new C.DirectionalLight({direction:new C.Cartesian3(...scale(direction,-1))});
        if(!layer)layer=scene.primitives.add(new C.PolylineCollection());
        layer.removeAll();layer.show=true;
        const line=(positions,color,width)=>layer.add({id:'veda-solar-display',positions,width,
            material:C.Material.fromType('Color',{color:C.Color.fromCssColorString(color)})});
        // Normals on the WGS84 ellipsoid define the approximate geometric
        // day/night boundary. Raise it slightly for display depth precision.
        line(normals.map(n=>C.Cartesian3.fromRadians(Math.atan2(n[1],n[0]),
            Math.atan2(n[2],Math.hypot(n[0],n[1])),radius*.001)),'#efaa43',2);
        for(const segment of segments)line(segment.map(p=>new C.Cartesian3(...p)),'#efaa43',2.5);
        scene.requestRender();
    };
    return {set(sample){
        direction=solarDirection(sample,points,mode,'WGS84-ECEF-m');
        epoch=direction?sample.epoch:null;refresh();
    },refresh,state:()=>({active,epoch,direction:direction?.slice()??null,rays:active?3:0})};
}
