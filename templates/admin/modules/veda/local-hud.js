// SPDX-License-Identifier: MIT
// Local navigation overlay. Only projects existing admitted samples and the
// existing camera; never computes ephemerides, houses or new observations.
import {localHudProjection,localHudBearing,localHudLabelLayout,localHudViewport,localHudHit} from './local-hud-geometry.js';
export {localHudProjection,localHudBearing,localHudLabelLayout,localHudViewport,localHudHit} from './local-hud-geometry.js';
import {astrologyFrames} from './astrology-layer.js';
import {houseFrame} from './house-renderer.js';
import {zodiacSigns} from './zodiac-renderer.js';

const rad=Math.PI/180,turn=v=>((v%360)+360)%360;
const vector=v=>Array.isArray(v)&&v.length===3&&v.every(Number.isFinite);
const glyphs=Object.freeze({sun:'☉',moon:'☽',mercury:'☿',venus:'♀',mars:'♂',jupiter:'♃',saturn:'♄',uranus:'♅',neptune:'♆',pluto:'♇'});
const degree=(v,min,max)=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=min&&Number(v)<=max;
const cardinalAngles=[0,90,180,270];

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
function marker(row,r,tickRadius,kind,description,selected,altitudeText=null){
    const group=element('g',{class:'veda-hud-marker'+(kind==='sky'&&row.altitude<0?' veda-hud-below':'')+
        (selected===row.id?' veda-hud-selected':''),tabindex:0,role:'button','aria-label':description,
        'data-hud-object':row.id,'data-hud-ring':kind});
    group.append(element('title',{},description),line(xy(row.angle,tickRadius-4),xy(row.angle,tickRadius+4),'veda-hud-tick'));
    if(Math.abs(Math.sin((row.labelAngle-row.angle)*rad/2))>1e-6)
        group.append(line(xy(row.angle,tickRadius),xy(row.labelAngle,r),'veda-hud-leader'));
    const [x,y]=xy(row.labelAngle,r);
    const showAltitude=kind==='sky'&&altitudeText!==null;
    group.append(element('circle',{cx:x,cy:y,r:kind==='sky'?18:14,class:'veda-hud-token'}),
        element('text',{x,y:y-(showAltitude?6:0),class:'veda-hud-glyph'+(showAltitude?' veda-hud-glyph-altitude':''),'text-anchor':'middle','dominant-baseline':'central'},row.glyph+'\uFE0E'));
    if(showAltitude)group.append(element('text',{x,y:y+9,class:'veda-hud-altitude',
        'text-anchor':'middle','dominant-baseline':'central'},altitudeText));
    return group;
}

export function mountLocalHud(root,models,adapter,timeline,select,signal){
    const box=root.querySelector('[data-local-hud]'),toggle=root.querySelector('[data-local-hud-toggle]');
    if(!box||!toggle||!timeline||typeof adapter.cameraPose!=='function'||typeof adapter.onCameraChange!=='function')return;
    const svg=box.querySelector('svg'),vertical=root.querySelector('[data-local-hud-vertical]'),
        detail=root.querySelector('[data-local-hud-selection]'),field=box.parentElement,
        host=field?.querySelector('[data-renderer="cesium"]'),controls=field?.querySelector('[data-earth-controls]'),
        credit=field?.querySelector('[data-earth-info]');
    const cardinals=box.dataset.cardinals.split('|');
    const origin=models.earth.points.find(p=>p.id==='observer')?.position?.map(Number);
    const observer=models.observation?.observer,allowed=adapter.objectIds();
    if(!svg||!vertical||!detail||!host||cardinals.length!==4||cardinals.some(x=>!x)||!vector(origin)||
        typeof adapter.project!=='function'||typeof adapter.timeObjects!=='function')return;
    const permitted=root.hasAttribute('data-astrology-layer');
    let astro=null;
    if(permitted)try{astro=astrologyFrames(models);}catch{}
    const checked=selector=>root.querySelector(selector)?.checked===true;
    const format=new Intl.NumberFormat(document.documentElement.lang||'en',{maximumFractionDigits:1,useGrouping:false});
    const angle=n=>format.format(n)+'°';
    const signed=n=>(n>0?'+':'')+angle(n);
    let pending=0;
    const hide=()=>{box.hidden=true;svg.replaceChildren();vertical.textContent='';vertical.hidden=true;detail.textContent='';detail.hidden=true;};
    function viewport(){
        if(adapter.observerVisible?.()===false||adapter.earthGlobeVisible?.()===false)return null;
        const point=adapter.project('observer');
        if(!Array.isArray(point)||point.length!==2||!point.every(Number.isFinite))return null;
        const bounds=field.getBoundingClientRect(),map=host.getBoundingClientRect();
        const obstacles=[controls,credit].filter(n=>n&&!n.hidden).map(n=>n.getBoundingClientRect())
            .filter(r=>r.width>0&&r.height>0).map(r=>({left:r.left-bounds.left,top:r.top-bounds.top,
                right:r.right-bounds.left,bottom:r.bottom-bounds.top}));
        return localHudViewport(bounds.width,bounds.height,
            [point[0]+map.left-bounds.left,point[1]+map.top-bounds.top],obstacles);
    }
    function draw(){
        pending=0;
        if(signal.aborted||!toggle.checked||models.observation.mode!=='topocentric-geometric'||
            (root.dataset.activeView&&root.dataset.activeView!=='sphere')){hide();return;}
        try{
            const projection=localHudProjection(adapter.cameraPose(),observer,origin);
            const view=projection?viewport():null;
            if(!view){hide();return;}
            const bounds=field.getBoundingClientRect();
            const index=timeline.index(),{rows}=localHudSamples(models,index,new Set(adapter.timeObjects()));
            const bodies=adapter.spatialLayers().bodies;
            const selected=adapter.selected();
            const focus=svg.contains(document.activeElement)?[document.activeElement.dataset.hudObject,document.activeElement.dataset.hudRing]:null;
            const nodes=[ring(210,'veda-hud-sky-band'),ring(188,'veda-hud-edge'),ring(232,'veda-hud-edge')];
            for(let i=0;i<cardinals.length;i++){
                const a=localHudBearing(projection,cardinalAngles[i]);
                nodes.push(line(xy(a,185),xy(a,196),'veda-hud-cardinal-tick'),label(a,173,cardinals[i],'veda-hud-cardinal'));
            }
            const describe=row=>row.name+' · '+box.dataset.azimuth+' '+(row.azimuth===null?'—':angle(row.azimuth))+' · '+box.dataset.altitude+' '+signed(row.altitude);
            const chosen=rows.find(r=>r.id===selected);
            let selectedText=bodies&&chosen?describe(chosen):'';
            if(bodies)for(const row of localHudLabelLayout(rows.filter(r=>r.azimuth!==null).map(r=>({...r,angle:localHudBearing(projection,r.azimuth)})))){
                nodes.push(marker(row,211,190,'sky',describe(row),selected,view.compact?null:signed(row.altitude)));
            }
            const noAzimuth=bodies?rows.filter(r=>r.azimuth===null):[];
            const verticalText=noAzimuth.map(r=>r.glyph+'\uFE0E '+r.name+' '+signed(r.altitude)).join(' · ');
            if(vertical.textContent!==verticalText)vertical.textContent=verticalText;
            vertical.hidden=!noAzimuth.length;
            // Do not expose a horoscope for a model whose thematic grant
            // was withheld. Visibility of the physical ring is independent.
            if(permitted&&astro&&checked('[data-astrology-toggle]')&&checked('[data-zodiac-toggle]')){
                const mode=root.querySelector('[data-astrology-zodiac]')?.value==='tropical'?'tropical':'lahiri';
                const system=root.querySelector('[data-house-system]')?.value??'equal';
                let chart=null;
                try{chart=localHudAstrology(astro[index],rows,mode,system,checked('[data-house-toggle]'));}catch{}
                if(chart){
                    nodes.push(ring(269,'veda-hud-zodiac-band'),ring(234,'veda-hud-edge'),ring(304,'veda-hud-edge'));
                    for(const s of chart.signs)nodes.push(line(xy(s.start,276),xy(s.start,294),'veda-hud-zodiac-tick'),
                        label(s.angle,285,s.glyph+'\uFE0E','veda-hud-sign'));
                    for(const row of localHudLabelLayout(chart.points)){
                        nodes.push(marker(row,256,238,'zodiac',row.name+' · λ '+angle(row.longitude),selected));
                        if(row.id===selected)selectedText=(selectedText||row.name)+' · λ '+angle(row.longitude);
                    }
                    if(chart.house){
                        for(const [i,c] of chart.house.cusps.entries()){
                            const a=localHudLongitude(Number(c),chart.anchor);
                            nodes.push(line(xy(a,294),xy(a,304),'veda-hud-house-tick'),
                                label(localHudLongitude(Number(c)+15,chart.anchor),299,String(i+1),'veda-hud-house'));
                        }
                        for(const [name,value] of [['ASC',chart.house.ascendant],['MC',chart.house.midheaven]]){
                            const a=localHudLongitude(Number(value),chart.anchor);
                            nodes.push(line(xy(a,294),xy(a,305),'veda-hud-axis'),label(a,312,name,'veda-hud-axis-label'));
                        }
                    }
                    nodes.unshift(element('title',{},'λ · '+(mode==='tropical'?box.dataset.tropical:box.dataset.lahiri)));
                }
            }
            const group=element('g',{transform:'translate('+view.x+' '+view.y+') scale('+view.scale+') translate(-300 -300)'});
            group.append(...nodes);
            svg.setAttribute('viewBox','0 0 '+bounds.width+' '+bounds.height);
            svg.replaceChildren(group);box.hidden=false;
            if(detail.textContent!==selectedText)detail.textContent=selectedText;
            detail.hidden=!selectedText;
            if(focus)for(const node of svg.querySelectorAll('[data-hud-object]'))
                if(node.dataset.hudObject===focus[0]&&node.dataset.hudRing===focus[1]){node.focus({preventScroll:true});break;}
        }catch{hide();}
    }
    function schedule(){if(!pending&&!signal.aborted)pending=requestAnimationFrame(draw);}
    function activateNode(node){
        if(!node||!svg.contains(node)||box.hidden||!allowed.has(node.dataset.hudObject)||
            !adapter.timeObjects().includes(node.dataset.hudObject))return false;
        timeline.stop();select(node.dataset.hudObject);return true;
    }
    function activate(event){
        const node=event.target.closest?.('[data-hud-object]');
        if(event.type==='keydown'){
            if(event.key!=='Enter'&&event.key!==' ')return;
            if(activateNode(node))event.preventDefault();
        }else activateNode(node);
    }
    function pick(x,y){
        if(signal.aborted||box.hidden)return false;
        for(const node of [...svg.querySelectorAll('[data-hud-object]')].reverse()){
            const token=node.querySelector('.veda-hud-token');
            if(token&&localHudHit(x,y,token.getBoundingClientRect())&&activateNode(node))return true;
        }
        return false;
    }
    svg.addEventListener('click',activate,{signal});svg.addEventListener('keydown',activate,{signal});
    for(const name of ['veda:timeline','veda:selection','veda:spatial-presentation','veda:astrology-presentation','veda:analysis-view'])
        root.addEventListener(name,schedule,{signal});
    toggle.addEventListener('change',schedule,{signal});
    root.querySelector('[data-earth-globe]')?.addEventListener('change',schedule,{signal});
    const resize=new ResizeObserver(schedule);resize.observe(field);if(controls)resize.observe(controls);if(credit)resize.observe(credit);
    const detach=adapter.onCameraChange(schedule);
    signal.addEventListener('abort',()=>{detach();resize.disconnect();if(pending)cancelAnimationFrame(pending);hide();},{once:true});
    draw();return pick;
}
