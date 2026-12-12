// SPDX-License-Identifier: MIT
// Validate the thematic payload against the exact physical sample identities.
// This display layer never computes astrology or new spatial coordinates.
import {attachChartOptions} from './analysis-presentation.js';
import {zodiacSigns as signs,zodiacFrameBasis} from './zodiac-renderer.js';
import {houseFrame} from './house-renderer.js';
const numeric=(s,max)=>typeof s==='string'&&/^[0-9]+(?:\.[0-9]+)?$/.test(s)&&Number(s)>=0&&Number(s)<max;
export function astrologyFrames(models){
    const layer=models.astrology,frames=models.timeline.frames;
    if(layer?.format!==1||layer.track_sha256!==models.observation.track_sha256||
        (Object.hasOwn(layer,'scene_sha256')&&layer.scene_sha256!==models.earth?.model_sha256)||
        layer.profile!=='major'||layer.coordinate_frame!=='geocentric-ecliptic-longitude'||
        !Array.isArray(layer.frames)||layer.frames.length!==frames.length)throw Error('Invalid astrology layer');
    const byEpoch=new Map();
    for(const s of models.samples){if(!byEpoch.has(s.epoch))byEpoch.set(s.epoch,new Map());byEpoch.get(s.epoch).set(s.object_id,s.body);}
    return layer.frames.map((f,i)=>{
        const members=byEpoch.get(f.epoch),ids=new Set(),pairs=new Set();
        if(f.epoch!==frames[i].epoch||!members||!Array.isArray(f.positions)||f.positions.length!==members.size||
            !Array.isArray(f.aspects)||f.aspects.length>45)throw Error('Invalid astrology epoch');
        for(const p of f.positions){
            if(!members.has(p.object_id)||members.get(p.object_id)!==p.body||ids.has(p.object_id))throw Error('Invalid astrology body');
            ids.add(p.object_id);
            for(const z of [p.tropical,p.lahiri])if(!numeric(z?.longitude,360)||!Number.isInteger(z.sign)||z.sign<1||z.sign>12)throw Error('Invalid zodiac');
        }
        for(const a of f.aspects){
            const key=[a.a,a.b].sort().join(':');
            if(!ids.has(a.a)||!ids.has(a.b)||a.a===a.b||pairs.has(key)||![0,60,90,120,180].includes(a.aspect)||!numeric(a.orb,9))throw Error('Invalid aspect');
            pairs.add(key);
        }
        return f;
    });
}
export function mountAstrologyLayer(root,models,panels,names,locale,signal,selectObject){
    const section=root.matches?.('[data-astrology-layer]')?root:root.querySelector('[data-astrology-layer]');
    if(!section)return ()=>{};
    const toggle=section.querySelector('[data-astrology-toggle]'),mode=section.querySelector('[data-astrology-zodiac]'),
        output=section.querySelector('[data-astrology-positions]'),aspects=section.querySelector('[data-astrology-aspects]'),
        status=section.querySelector('[data-astrology-status]'),ringStatus=section.querySelector('[data-zodiac-status]'),
        aspectToggle=section.querySelector('[data-aspect-toggle]'),ringToggle=section.querySelector('[data-zodiac-toggle]'),
        houseToggle=section.querySelector('[data-house-toggle]'),houseSystem=section.querySelector('[data-house-system]'),houseStatus=section.querySelector('[data-house-status]'),
        houseOutput=section.querySelector('[data-house-positions]');
    const signLabels=JSON.parse(section.dataset?.zodiacLabels ?? 'null') ?? signs;
    const spatial=panels.slice(0,2);
    const clear=()=>{for(const panel of spatial)try{panel.setAspectLinks?.([]);}catch{}};
    // The exact validated bases and house data determine the display rings.
    // Unrelated presentation changes must not hide/rebuild these resources.
    // Store only the last successful state of each ring in this workspace.
    const ringState=new Map();
    const hideRing=method=>{
        if(ringState.has(method)&&ringState.get(method)===null)return;
        ringState.delete(method);
        let ok=true;
        for(const panel of spatial)try{if(panel[method]?.(null)===false)ok=false;}catch{ok=false;}
        if(ok)ringState.set(method,null);
    };
    const showRing=(method,bases,house=null)=>{
        const key=JSON.stringify([bases,house]);
        if(ringState.get(method)===key)return;
        ringState.delete(method);
        if(!spatial.every((panel,i)=>panel.analysisOnly||panel[method]?.(house===null?bases[i]:{basis:bases[i],house})===true))
            throw Error('Ring display rejected');
        ringState.set(method,key);
    };
    const clearRing=()=>hideRing('setZodiacRing');
    const clearHouses=()=>{hideRing('setHouseRing');houseOutput?.replaceChildren();};
    let frames;
    try{frames=astrologyFrames(models);}catch{clear();clearRing();clearHouses();output.replaceChildren();aspects.replaceChildren();status.hidden=false;toggle.disabled=mode.disabled=true;for(const control of [aspectToggle,ringToggle,houseToggle,houseSystem])if(control)control.disabled=true;return ()=>{};}
    toggle.disabled=mode.disabled=false;status.hidden=true;
    attachChartOptions(root,mode,houseSystem,signal);
    const formatter=new Intl.NumberFormat(locale,{maximumFractionDigits:3,useGrouping:false});
    const syncSelection=()=>{
        const selected=spatial[0]?.selected?.();
        for(const button of output.querySelectorAll('button[data-astro-object]')){
            const pressed=String(button.dataset.astroObject===selected);
            if(button.getAttribute('aria-pressed')!==pressed)button.setAttribute('aria-pressed',pressed);
        }
    };
    if(selectObject){
        output.addEventListener('click',event=>{
            const button=event.target.closest('button[data-astro-object]');
            if(button&&output.contains(button))selectObject(button.dataset.astroObject);
        },{signal});
        root.addEventListener('veda:selection',syncSelection,{signal});
    }
    let index=0;
    function draw(){
        if(signal.aborted)return;
        const frame=frames[index],active=toggle.checked,zodiac=mode.value==='tropical'?'tropical':'lahiri';
        const focusBody=selectObject&&output.contains(document.activeElement)?document.activeElement?.dataset.astroBody:null;
        output.replaceChildren();aspects.replaceChildren();
        // Visibility controls only affect geometry, not computed results.
        const labels=new Map();
        for(const p of frame.positions){
            const label=names.get(p.body)??p.body,z=p[zodiac];labels.set(p.object_id,label);
            const li=document.createElement('li');
            const title=label+' · '+signLabels[z.sign-1]+' · λ '+formatter.format(Number(z.longitude))+'°';
            if(selectObject){
                const button=document.createElement('button');button.type='button';button.textContent=title;
                button.dataset.astroObject=p.object_id;button.dataset.astroBody=p.body;
                li.append(button);output.append(li);
                if(focusBody===p.body)button.focus({preventScroll:true});
            }else{li.textContent=title;output.append(li);}
        }
        if(selectObject)syncSelection();
        for(const a of frame.aspects){
            const li=document.createElement('li');li.textContent=labels.get(a.a)+' — '+labels.get(a.b)+' · '+a.aspect+'° (Δ '+formatter.format(Number(a.orb))+'°)';aspects.append(li);
        }
        try{
            if(!active||aspectToggle?.checked===false)clear();
            else if(!spatial.every(panel=>panel.setAspectLinks?.(frame.aspects)===true))throw Error('Aspect display rejected');
            status.hidden=true;
        }catch{clear();status.hidden=false;}
        let bases=null;
        try{
            bases=zodiacFrameBasis(frame,zodiac);
            if(!active||ringToggle?.checked===false)clearRing();
            else showRing('setZodiacRing',bases);
            if(ringStatus)ringStatus.hidden=true;
        }catch{clearRing();if(ringStatus)ringStatus.hidden=ringToggle?.checked===false;}
        houseOutput?.replaceChildren();
        if(houseToggle)try{
            const house=houseFrame(frame,zodiac,houseSystem?.value??'equal');
            for(const [label,value] of [['ASC',house.ascendant],['MC',house.midheaven],...house.members.map(m=>[labels.get(m.object_id),m.house])]){
                const li=document.createElement('li');li.textContent=label+' · '+(typeof value==='number'?'H '+value:formatter.format(Number(value))+'°');houseOutput.append(li);
            }
            if(active&&houseToggle.checked){
                if(!bases)throw Error('House display rejected');
                showRing('setHouseRing',bases,house);
            }else hideRing('setHouseRing');
            houseStatus.hidden=true;
        }catch{hideRing('setHouseRing');houseStatus.hidden=false;}
        else {hideRing('setHouseRing');if(houseStatus)houseStatus.hidden=true;}
        root.dispatchEvent?.(new Event('veda:astrology-presentation'));
    }
    toggle.addEventListener('change',draw,{signal});mode.addEventListener('change',draw,{signal});houseToggle?.addEventListener('change',draw,{signal});houseSystem?.addEventListener('change',draw,{signal});
    for(const control of [aspectToggle,ringToggle])control?.addEventListener('change',draw,{signal});
    return next=>{index=next;draw();};
}
