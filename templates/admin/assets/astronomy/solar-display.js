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
// Direction equality is exact; epoch identity is retained separately.
export const sameSolarDirection=(a,b)=>a===b||!!(a&&b&&a.every((v,i)=>v===b[i]));
// Each scene owns a bounded pool of presentation lines. Updating a frame
// changes only positions; hiding a layer does not discard its materials.
function cesiumSolarLines(C,scene){
    let layer=null;const lines=[];
    return {set(segments){
        if(!segments.length){if(layer)layer.show=false;return;}
        if(!layer)layer=scene.primitives.add(new C.PolylineCollection());
        for(const [i,{positions,width}] of segments.entries()){
            if(lines[i]){lines[i].positions=positions;lines[i].show=true;}
            else lines[i]=layer.add({id:'solar-display',positions,width,
                material:C.Material.fromType('Color',{color:C.Color.fromCssColorString('#efaa43')})});
        }
        for(let i=segments.length;i<lines.length;i++)lines[i].show=false;
        layer.show=true;
    },show(value){if(layer)layer.show=value;}};
}
export function createCesiumLocalSolarDisplay(C,scene,origin,radius,transform){
    const lines=cesiumSolarLines(C,scene);let direction=null,count=0;
    return {set(next){
        if(sameSolarDirection(direction,next))return false;
        const segments=next?localSolarGeometry(next,origin,radius):[];
        lines.set(segments.map(segment=>({positions:segment.map(transform),width:2.5})));
        direction=next;count=segments.length/3;return true;
    },count:()=>count};
}
export function createCesiumSolarDisplay(C,scene,points,mode,radius,{independent=false}={}){
    const originalLight=scene.light;
    const lines=cesiumSolarLines(C,scene);
    let direction=null,epoch=null,active=false,painted=null,light=null;
    const refresh=()=>{
        const nextActive=!!direction&&(independent||scene.globe.show),lighting=nextActive&&scene.globe.show;
        let changed=active!==nextActive||scene.globe.enableLighting!==lighting;
        active=nextActive;scene.globe.enableLighting=lighting;
        if(!active)lines.show(false);
        else if(!sameSolarDirection(painted,direction)){
            const {normals,segments}=globalSolarGeometry(direction,radius);
            light=new C.DirectionalLight({direction:new C.Cartesian3(...scale(direction,-1))});
            // Approximate geometric day/night boundary, raised slightly for depth precision.
            const boundary=normals.map(n=>C.Cartesian3.fromRadians(Math.atan2(n[1],n[0]),
                Math.atan2(n[2],Math.hypot(n[0],n[1])),radius*.001));
            lines.set([{positions:boundary,width:2},...segments.map(segment=>({positions:segment.map(p=>new C.Cartesian3(...p)),width:2.5}))]);
            painted=direction;changed=true;
        }else lines.show(true);
        const wanted=active?light:originalLight;
        if(scene.light!==wanted){scene.light=wanted;changed=true;}
        if(changed)scene.requestRender();
    };
    return {set(sample){
        direction=solarDirection(sample,points,mode,'WGS84-ECEF-m');
        epoch=direction?sample.epoch:null;refresh();
    },refresh,state:()=>({active,epoch,direction:direction?.slice()??null,rays:active?3:0})};
}
