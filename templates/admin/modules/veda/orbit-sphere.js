// SPDX-License-Identifier: MIT
import {earthDisplayShells,earthSkyProjection} from './renderer-location.js';
import {EARTH_VECTOR_URL,earthLandPaths,earthVectorBytes} from '../../assets/position/earth-basemap.js';

const rad=Math.PI/180, earthRadius=6378137, shell=earthDisplayShells(1).body;
const unit=(lon,lat,r=1)=>[r*Math.cos(lat)*Math.cos(lon),r*Math.cos(lat)*Math.sin(lon),r*Math.sin(lat)];
const clamp=(n,lo,hi)=>Math.max(lo,Math.min(hi,n));
function node(tag,attrs,parent){
    const el=document.createElementNS('http://www.w3.org/2000/svg',tag);
    for(const [key,value] of Object.entries(attrs))el.setAttribute(key,value);
    parent.append(el);
    return el;
}
function grid(radius,step){
    const paths=[];
    for(let lon=0;lon<360;lon+=step)
        paths.push(Array.from({length:61},(_,i)=>unit(lon*rad,(-90+i*3)*rad,radius)));
    for(let lat=-60;lat<=60;lat+=30)
        paths.push(Array.from({length:121},(_,i)=>unit(i*3*rad,lat*rad,radius)));
    return paths;
}
const earthGrid=grid(1,30),skyGrid=grid(shell,45);

function framesFor(model){
    if(!model.earth)return [model.sky.map(b=>({label:b.label,position:b.vector.map(n=>n*shell)}))];
    const points=new Map(model.earth.points.map(p=>[p.id,p.position.map(Number)]));
    const display=earthSkyProjection(points,earthRadius,model.observation.mode);
    const styles=new Map(model.earth.appearance.points.map(p=>[p.id,p]));
    return model.timeline.frames.map(frame=>frame.objects.filter(o=>o.panel===0).map(o=>{
        const position=display.get(o.object_id),style=styles.get(o.object_id);
        return {position:position.map(n=>n/earthRadius),color:style.color,label:style.label};
    }));
}
export function sphereFailure(error){
    const text=String(error?.message??error);
    if(/webgl|graphics context/i.test(text))return 'webgl-context';
    if(/renderer script|cesium runtime/i.test(text))return 'vendor-runtime';
    return 'renderer-startup';
}

// Orthographic projection of the admitted Earth-fixed scene. The observer
// and sky directions come from the same model as the native renderer.
export function mountOrbitSphere(root,host,model,label){
    const frames=framesFor(model),abort=new AbortController(),{signal}=abort;
    const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
    svg.setAttribute('viewBox','-220 -160 440 320');svg.setAttribute('aria-label',label);
    svg.setAttribute('role','img');svg.setAttribute('tabindex','0');svg.dataset.orbitSphere='';
    const ring=node('circle',{fill:'none',stroke:'#9baebc','stroke-width':0.65},svg);
    const gridPath=(color,width)=>node('path',{fill:'none',stroke:color,'stroke-width':width},svg);
    const sky=gridPath('#afbbca',0.45);
    const globe=node('circle',{fill:'#719eb4',stroke:'#466e81','stroke-width':0.8},svg);
    const lines=gridPath('#547888',0.45),land=gridPath('#e4e6bc',0.95);
    node('title',{},land).textContent='Natural Earth · 1:110m';
    const dots=node('g',{},svg),here=node('circle',{'data-orbit-observer':'',r:3.3,fill:'#c2410c',stroke:'#fff','stroke-width':1},svg);
    const controls=root.querySelector('.veda-camera-overlay'),slider=controls.querySelector('[data-earth-zoom]');
    const initial=model.observation?.observer;
    let observer=initial?{latitude:Number(initial.latitude),longitude:Number(initial.longitude)}:null;
    let yaw=(observer?.longitude??0)*rad,pitch=(observer?.latitude??20)*rad,zoom=300;
    if(root.dataset.orbitZoom)zoom=clamp(Number(root.dataset.orbitZoom),0,1000);
    if(root.dataset.orbitYaw&&root.dataset.orbitPitch){
        yaw=Number(root.dataset.orbitYaw);pitch=Number(root.dataset.orbitPitch);
    }
    const input=root.querySelector('[data-time-index]'),clock=root.querySelector('[data-time-label]');
    let coast=[],frameId=0,previousView=null,previousCoast=null,previousIndex=null;
    function draw(){
        frameId=0;
        const cy=Math.cos(yaw),sy=Math.sin(yaw),cp=Math.cos(pitch),sp=Math.sin(pitch);
        const scale=82*Math.exp((zoom-300)/540);
        function project([x,y,z]){
            const forward=x*cy+y*sy;
            return [(y*cy-x*sy)*scale,(forward*sp-z*cp)*scale,forward*cp+z*sp];
        }
        function paths(rows,visible){
            let path='';
            for(const row of rows){
                let pen=false;
                for(const vector of row){
                    const [x,y,z]=project(vector);
                    if(!visible(x,y,z)){pen=false;continue;}
                    path+=(pen?'L':'M')+x.toFixed(2)+' '+y.toFixed(2);pen=true;
                }
            }
            return path;
        }
        // A time-only update moves celestial bodies, not Earth-fixed
        // reference geometry. Keep exact camera values (no rounding), and
        // invalidate the coastline independently when its verified data arrives.
        const viewChanged=!previousView||!Object.is(yaw,previousView[0])||
            !Object.is(pitch,previousView[1])||!Object.is(zoom,previousView[2]);
        if(viewChanged){
            ring.setAttribute('r',scale*shell);globe.setAttribute('r',scale);
            sky.setAttribute('d',paths(skyGrid,()=>true));
            lines.setAttribute('d',paths(earthGrid,(_x,_y,z)=>z>=0));
        }
        if(viewChanged||coast!==previousCoast){
            land.setAttribute('d',paths(coast,(_x,_y,z)=>z>=0));
            previousCoast=coast;
        }
        const index=Number(input?.value??0);
        if(viewChanged||!Object.is(index,previousIndex)){
            dots.replaceChildren();
            const bodies=frames[index]??[];
            for(const body of bodies){
                const [x,y,z]=project(body.position);
                if(z<0&&Math.hypot(x,y)<scale)continue;
                const dot=node('circle',{cx:x,cy:y,r:3,fill:body.color||'#97712b',stroke:'#fff','stroke-width':0.7},dots);
                node('title',{},dot).textContent=body.label;
                node('text',{x:x+4,y:y-3,'font-size':7,fill:'currentColor'},dots).textContent=body.label;
            }
            previousIndex=index;
        }
        if(viewChanged)previousView=[yaw,pitch,zoom];
        const p=observer?project(unit(observer.longitude*rad,observer.latitude*rad)):null;
        here.setAttribute('visibility',p&&p[2]>=0?'visible':'hidden');
        if(p){here.setAttribute('cx',p[0]);here.setAttribute('cy',p[1]);}
        slider.value=String(zoom);
        for(const b of controls.querySelectorAll('[data-earth-zoom-step]'))
            b.disabled=Number(b.dataset.earthZoomStep)>0?zoom===1000:zoom===0;
        for(const b of controls.querySelectorAll('[data-earth-view]'))
            b.disabled=b.dataset.earthView!=='overview'&&!observer;
    }
    function schedule(){if(!frameId&&!signal.aborted)frameId=requestAnimationFrame(draw);}
    function move(dx,dy){
        yaw=(yaw-dx)%(2*Math.PI);pitch=clamp(pitch+dy,-Math.PI/2,Math.PI/2);
        root.dataset.orbitYaw=String(yaw);root.dataset.orbitPitch=String(pitch);schedule();
    }
    function magnify(value){zoom=clamp(Math.round(value),0,1000);root.dataset.orbitZoom=String(zoom);schedule();}
    controls.hidden=false;slider.disabled=false;
    slider.addEventListener('input',()=>magnify(Number(slider.value)),{signal});
    for(const b of controls.querySelectorAll('[data-earth-zoom-step]'))
        b.addEventListener('click',()=>magnify(zoom+100*Number(b.dataset.earthZoomStep)),{signal});
    for(const b of controls.querySelectorAll('[data-earth-view]'))b.addEventListener('click',()=>{
        const local=b.dataset.earthView!=='overview'&&observer;
        yaw=local?observer.longitude*rad:0;pitch=local?observer.latitude*rad:20*rad;
        move(0,0);magnify(local?500:300);
    },{signal});
    const fingers=new Map();
    function gesture(){
        const [a,b]=fingers.values();
        if(!a)return null;
        return b?[(a[0]+b[0])/2,(a[1]+b[1])/2,Math.hypot(a[0]-b[0],a[1]-b[1])]:[...a,0];
    }
    svg.addEventListener('pointerdown',e=>{
        if(e.button!==0||fingers.size>=2)return;
        svg.setPointerCapture(e.pointerId);fingers.set(e.pointerId,[e.clientX,e.clientY]);
    },{signal});
    svg.addEventListener('pointermove',e=>{
        if(!fingers.has(e.pointerId))return;
        const a=gesture();fingers.set(e.pointerId,[e.clientX,e.clientY]);const b=gesture();
        const factor=3/Math.max(100,svg.clientHeight);
        move((b[0]-a[0])*factor,(b[1]-a[1])*factor);
        if(a[2]>1&&b[2]>1)magnify(zoom+540*Math.log(b[2]/a[2]));
    },{signal});
    for(const type of ['pointerup','pointercancel','lostpointercapture'])
        svg.addEventListener(type,e=>fingers.delete(e.pointerId),{signal});
    svg.addEventListener('wheel',e=>{e.preventDefault();magnify(zoom-0.7*e.deltaY);},{signal,passive:false});
    svg.addEventListener('keydown',e=>{
        const delta={ArrowLeft:[-.12,0],ArrowRight:[.12,0],ArrowUp:[0,.12],ArrowDown:[0,-.12]}[e.key];
        if(delta){e.preventDefault();move(...delta);}
    },{signal});
    const clockObserver=new MutationObserver(schedule);
    if(clock)clockObserver.observe(clock,{childList:true,characterData:true,subtree:true});
    host.replaceChildren(svg);
    draw();
    fetch(EARTH_VECTOR_URL,{signal,credentials:'same-origin',redirect:'error'}).then(async response=>{
        if(!response.ok||!response.body)return;
        const paths=await earthLandPaths(await earthVectorBytes(response));
        if(signal.aborted)return;
        coast=paths.map(path=>Array.from(path.matchAll(/[ML](\d+) (\d+)/g),
            m=>unit((Number(m[1])/1000-180)*rad,(90-Number(m[2])/1000)*rad)));
        schedule();
    }).catch(()=>{});
    return {setPreviewLocation(p){observer=p;schedule();},dispose(){
        abort.abort();clockObserver.disconnect();cancelAnimationFrame(frameId);svg.remove();
    }};
}
