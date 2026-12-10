// SPDX-License-Identifier: MIT
// Local navigation overlay. Only projects existing admitted samples and the
// existing camera; never computes ephemerides, houses or new observations.
import {earthEnuTransform} from './renderer-location.js';
import {astrologyFrames} from './astrology-layer.js';
import {houseFrame} from './house-renderer.js';
import {zodiacSigns} from './zodiac-renderer.js';

const rad=Math.PI/180,turn=v=>((v%360)+360)%360;
const vector=v=>Array.isArray(v)&&v.length===3&&v.every(Number.isFinite);
const dot=(a,b)=>a.reduce((s,x,i)=>s+x*b[i],0);
const cross=(a,b)=>[a[1]*b[2]-a[2]*b[1],a[2]*b[0]-a[0]*b[2],a[0]*b[1]-a[1]*b[0]];
const unit=v=>{const n=Math.hypot(...v);return n>1e-10?v.map(x=>x/n):null;};
const glyphs=Object.freeze({sun:'☉',moon:'☽',mercury:'☿',venus:'♀',mars:'♂',jupiter:'♃',saturn:'♄',uranus:'♅',neptune:'♆',pluto:'♇'});
const degree=(v,min,max)=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=min&&Number(v)<=max;
const cardinalAngles=[0,90,180,270];

// Perspective derivative at the admitted observer, in the same WGS84 ENU
// frame as the sky sample. A screen circle normalizes projected directions,
// not physical distances. Do not invent a bearing for an edge-on view.
export function localHudProjection(pose,observer,origin){
    if(!pose?.regional||!vector(origin)||!vector(pose.position)||!vector(pose.direction)||!vector(pose.up)||
        !degree(observer?.latitude,-90,90)||!degree(observer?.longitude,-180,180))return null;
    const frame=earthEnuTransform(origin,[0,0,0],Number(observer.latitude),Number(observer.longitude));
    const d=unit(frame.localVector(pose.direction)),u=unit(frame.localVector(pose.up));
    if(!d||!u||Math.abs(dot(d,u))>1e-6||d[2]>-.35)return null;
    const r=unit(cross(d,u)),eye=frame.localPoint(pose.position),v=eye.map(x=>-x);
    const depth=dot(v,d);
    if(!r||eye[2]<=0||depth<=0)return null;
    const x=dot(v,r)/depth,y=dot(v,u)/depth;
    // Do not display a map-bound compass if the observer is behind the
    // camera, the view is nearly edge-on, or the projection degenerates.
    if(!Number.isFinite(x)||!Number.isFinite(y)||Math.abs(x)>1.5||Math.abs(y)>1.5)return null;
    const project=a=>[dot(a,r)-x*dot(a,d),-dot(a,u)+y*dot(a,d)];
    const east=project([1,0,0]),north=project([0,1,0]);
    const scale=Math.hypot(...east)*Math.hypot(...north);
    if(scale<.15||east[0]*north[1]-east[1]*north[0]>-.25*scale)return null;
    return {east,north};
}
export function localHudBearing(projection,azimuth){
    if(!projection||!Number.isFinite(azimuth)||azimuth<0||azimuth>=360)return null;
    const a=azimuth*rad,e=Math.sin(a),n=Math.cos(a);
    const x=e*projection.east[0]+n*projection.north[0],y=e*projection.east[1]+n*projection.north[1];
    return Math.hypot(x,y)>1e-10?turn(Math.atan2(x,-y)/rad):null;
}

// Labels may move along the circle to prevent conjunctions from hiding
// bodies. The true tick stays at its exact angle and a leader connects it.
export function localHudLabelLayout(rows,gap=15){
    if(!Array.isArray(rows)||rows.length>10||!Number.isFinite(gap)||gap<=0||rows.length*gap>360||
        rows.some(r=>!r||!Number.isFinite(r.angle)||r.angle<0||r.angle>=360))throw Error('HUD label angles');
    if(!rows.length)return [];
    const sorted=rows.map((r,i)=>({...r,order:i})).sort((a,b)=>a.angle-b.angle||a.order-b.order);
    let cut=0,max=-1;
    for(let i=0;i<sorted.length;i++){
        const next=(i+1)%sorted.length,delta=sorted[next].angle+(next===0?360:0)-sorted[i].angle;
        if(delta>max){max=delta;cut=next;}
    }
    const a=[...sorted.slice(cut),...sorted.slice(0,cut)].map((r,i)=>({...r,raw:r.angle+(i>=sorted.length-cut?360:0)}));
    const placed=a.map(r=>r.raw);
    for(let i=1;i<placed.length;i++)placed[i]=Math.max(placed[i],placed[i-1]+gap);
    for(let i=placed.length-1;i>0;i--)placed[i]=Math.min(placed[i],i===placed.length-1?placed[0]+360-gap:placed[i+1]-gap);
    const shift=a.reduce((s,r,i)=>s+r.raw-placed[i],0)/a.length;
    return a.map(({order,raw,...r},i)=>({...r,labelAngle:turn(placed[i]+shift)}));
}

export function localHudSamples(models,index,allowed){
    const epoch=models?.timeline?.frames?.[index]?.epoch;
    if(!Number.isSafeInteger(epoch)||!(allowed instanceof Set)||!Array.isArray(models.samples)||!Array.isArray(models.legend))
        throw Error('HUD sample identity');
    const names=new Map(models.legend.map(v=>[v.id,v.label])),seen=new Set(),ids=new Set(),rows=[];
    for(const s of models.samples){
        if(s.epoch!==epoch)continue;
        if(!Object.hasOwn(glyphs,s.body)||!allowed.has(s.object_id)||seen.has(s.body)||ids.has(s.object_id)||
            typeof names.get(s.body)!=='string'||!degree(s.altitude_degrees,-90,90)||
            (s.azimuth_degrees!==null&&(!degree(s.azimuth_degrees,0,360)||Number(s.azimuth_degrees)===360)))
            throw Error('HUD sample coverage');
        seen.add(s.body);ids.add(s.object_id);
        rows.push({id:s.object_id,body:s.body,name:names.get(s.body),glyph:glyphs[s.body],
            altitude:Number(s.altitude_degrees),azimuth:s.azimuth_degrees===null?null:Number(s.azimuth_degrees)});
    }
    if(!rows.length||rows.length>10)throw Error('HUD sample count');
    return {epoch,rows};
}

// The outer ring is an independent ecliptic chart, never a geographic
// bearing. ASC is at the left when the selected house data is available;
// otherwise the independent zero-longitude reference remains at the left.
export function localHudLongitude(longitude,anchor=0){
    if(!Number.isFinite(longitude)||!Number.isFinite(anchor))throw Error('HUD longitude');
    return turn(270-longitude+anchor);
}
export function localHudAstrology(frame,rows,mode,system,showHouses){
    if(!frame||!['tropical','lahiri'].includes(mode))return null;
    let house=null;
    try{if(showHouses)house=houseFrame(frame,mode,system);}catch{}
    const anchor=house?Number(house.ascendant):0,names=new Map(rows.map(r=>[r.id,r]));
    const points=frame.positions.map(p=>{
        const row=names.get(p.object_id);
        if(!row||row.body!==p.body||!degree(p[mode]?.longitude,0,360)||Number(p[mode].longitude)===360)throw Error('HUD zodiac member');
        const longitude=Number(p[mode].longitude);
        return {...row,longitude,angle:localHudLongitude(longitude,anchor)};
    });
    if(points.length!==rows.length)throw Error('HUD zodiac coverage');
    return {anchor,points,house,signs:zodiacSigns.map((glyph,i)=>({glyph,angle:localHudLongitude(i*30+15,anchor),
        start:localHudLongitude(i*30,anchor)}))};
}

const ns='http://www.w3.org/2000/svg';
function element(name,attributes={},text=null){
    const node=document.createElementNS(ns,name);
    for(const [k,v] of Object.entries(attributes))node.setAttribute(k,String(v));
    if(text!==null)node.textContent=text;
    return node;
}
const xy=(angle,r)=>[300+r*Math.sin(angle*rad),300-r*Math.cos(angle*rad)];
function line(a,b,cls){return element('line',{x1:a[0],y1:a[1],x2:b[0],y2:b[1],class:cls});}
function ring(r,cls){return element('circle',{cx:300,cy:300,r,class:cls});}
function label(angle,r,text,cls){
    const [x,y]=xy(angle,r);
    return element('text',{x,y,class:cls,'text-anchor':'middle','dominant-baseline':'central'},text);
}
function marker(row,r,tickRadius,kind,description,selected){
    const group=element('g',{class:'veda-hud-marker'+(kind==='sky'&&row.altitude<0?' veda-hud-below':'')+
        (selected===row.id?' veda-hud-selected':''),tabindex:0,role:'button','aria-label':description,
        'data-hud-object':row.id,'data-hud-ring':kind});
    group.append(element('title',{},description),line(xy(row.angle,tickRadius-4),xy(row.angle,tickRadius+4),'veda-hud-tick'));
    if(Math.abs(Math.sin((row.labelAngle-row.angle)*rad/2))>1e-6)
        group.append(line(xy(row.angle,tickRadius),xy(row.labelAngle,r),'veda-hud-leader'));
    const [x,y]=xy(row.labelAngle,r);
    group.append(element('circle',{cx:x,cy:y,r:15,class:'veda-hud-token'}),label(row.labelAngle,r,row.glyph+'\uFE0E','veda-hud-glyph'));
    return group;
}

export function mountLocalHud(root,models,adapter,timeline,select,signal){
    const box=root.querySelector('[data-local-hud]'),toggle=root.querySelector('[data-local-hud-toggle]');
    if(!box||!toggle||!timeline||typeof adapter.cameraPose!=='function'||typeof adapter.onCameraChange!=='function')return;
    const svg=box.querySelector('svg'),vertical=box.querySelector('[data-local-hud-vertical]');
    const cardinals=box.dataset.cardinals.split('|');
    const origin=models.earth.points.find(p=>p.id==='observer')?.position?.map(Number);
    const observer=models.observation?.observer,allowed=adapter.objectIds();
    if(!svg||!vertical||cardinals.length!==4||cardinals.some(x=>!x)||!vector(origin))return;
    const permitted=root.hasAttribute('data-astrology-layer');
    let astro=null;
    if(permitted)try{astro=astrologyFrames(models);}catch{}
    const checked=selector=>root.querySelector(selector)?.checked===true;
    const format=new Intl.NumberFormat(document.documentElement.lang||'en',{maximumFractionDigits:1,useGrouping:false});
    const angle=n=>format.format(n)+'°';
    const signed=n=>(n>0?'+':'')+angle(n);
    let pending=0;
    const hide=()=>{box.hidden=true;svg.replaceChildren();vertical.textContent='';vertical.hidden=true;};
    function draw(){
        pending=0;
        if(signal.aborted||!toggle.checked||models.observation.mode!=='topocentric-geometric'||
            (root.dataset.activeView&&root.dataset.activeView!=='sphere')){hide();return;}
        try{
            const projection=localHudProjection(adapter.cameraPose(),observer,origin);
            if(!projection){hide();return;}
            const index=timeline.index(),{rows}=localHudSamples(models,index,allowed);
            const bodies=adapter.spatialLayers().bodies;
            const selected=adapter.selected();
            const focus=svg.contains(document.activeElement)?[document.activeElement.dataset.hudObject,document.activeElement.dataset.hudRing]:null;
            const nodes=[ring(219,'veda-hud-sky-band'),ring(196,'veda-hud-edge'),ring(242,'veda-hud-edge')];
            for(let i=0;i<cardinals.length;i++){
                const a=localHudBearing(projection,cardinalAngles[i]);
                nodes.push(line(xy(a,193),xy(a,204),'veda-hud-cardinal-tick'),label(a,181,cardinals[i],'veda-hud-cardinal'));
            }
            if(bodies)for(const row of localHudLabelLayout(rows.filter(r=>r.azimuth!==null).map(r=>({...r,angle:localHudBearing(projection,r.azimuth)})))){
                const description=row.name+' · '+box.dataset.azimuth+' '+angle(row.azimuth)+' · '+box.dataset.altitude+' '+signed(row.altitude);
                nodes.push(marker(row,226,204,'sky',description,selected));
            }
            const noAzimuth=bodies?rows.filter(r=>r.azimuth===null):[];
            vertical.textContent=noAzimuth.map(r=>r.glyph+'\uFE0E '+r.name+' '+signed(r.altitude)).join(' · ');
            vertical.hidden=!noAzimuth.length;
            // Do not expose a horoscope for a model whose thematic grant
            // was withheld. Visibility of the physical ring is independent.
            if(permitted&&astro&&checked('[data-astrology-toggle]')&&checked('[data-zodiac-toggle]')){
                const mode=root.querySelector('[data-astrology-zodiac]')?.value==='tropical'?'tropical':'lahiri';
                const system=root.querySelector('[data-house-system]')?.value??'equal';
                let chart=null;
                try{chart=localHudAstrology(astro[index],rows,mode,system,checked('[data-house-toggle]'));}catch{}
                if(chart){
                    nodes.push(ring(267,'veda-hud-zodiac-band'),ring(243,'veda-hud-edge'),ring(291,'veda-hud-edge'));
                    for(const s of chart.signs)nodes.push(line(xy(s.start,277),xy(s.start,291),'veda-hud-zodiac-tick'),
                        label(s.angle,282,s.glyph+'\uFE0E','veda-hud-sign'));
                    for(const row of localHudLabelLayout(chart.points)){
                        nodes.push(marker(row,258,245,'zodiac',row.name+' · λ '+angle(row.longitude),selected));
                    }
                    if(chart.house){
                        for(const [i,c] of chart.house.cusps.entries()){
                            const a=localHudLongitude(Number(c),chart.anchor);
                            nodes.push(line(xy(a,240),xy(a,247),'veda-hud-house-tick'),
                                label(localHudLongitude(Number(c)+15,chart.anchor),237,String(i+1),'veda-hud-house'));
                        }
                        for(const [name,value] of [['ASC',chart.house.ascendant],['MC',chart.house.midheaven]]){
                            const a=localHudLongitude(Number(value),chart.anchor);
                            nodes.push(line(xy(a,274),xy(a,292),'veda-hud-axis'),label(a,298,name,'veda-hud-axis-label'));
                        }
                    }
                    nodes.push(label(180,172,'λ · '+(mode==='tropical'?box.dataset.tropical:box.dataset.lahiri),'veda-hud-caption'));
                }
            }
            svg.replaceChildren(...nodes);box.hidden=false;
            if(focus)for(const node of svg.querySelectorAll('[data-hud-object]'))
                if(node.dataset.hudObject===focus[0]&&node.dataset.hudRing===focus[1]){node.focus({preventScroll:true});break;}
        }catch{hide();}
    }
    function schedule(){if(!pending&&!signal.aborted)pending=requestAnimationFrame(draw);}
    function activate(event){
        const node=event.target.closest?.('[data-hud-object]');
        if(!node||!svg.contains(node)||box.hidden||!allowed.has(node.dataset.hudObject))return;
        if(event.type==='keydown'){
            if(event.key!=='Enter'&&event.key!==' ')return;
            event.preventDefault();
        }
        timeline.stop();select(node.dataset.hudObject);
    }
    svg.addEventListener('click',activate,{signal});svg.addEventListener('keydown',activate,{signal});
    for(const name of ['veda:timeline','veda:selection','veda:spatial-presentation','veda:astrology-presentation','veda:analysis-view'])
        root.addEventListener(name,schedule,{signal});
    toggle.addEventListener('change',schedule,{signal});
    const detach=adapter.onCameraChange(schedule);
    signal.addEventListener('abort',()=>{detach();if(pending)cancelAnimationFrame(pending);hide();},{once:true});
    draw();
}
