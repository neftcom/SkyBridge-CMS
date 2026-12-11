// SPDX-License-Identifier: MIT
// Browser permission supplies device coordinates; explicit catalogue choices are local. No geocoder request,
// local storage, IP inference or automatic form submission.
export function observerDeviceLocation(coords) {
    if(!coords||typeof coords.latitude!=='number'||typeof coords.longitude!=='number'||
        !Number.isFinite(coords.latitude)||!Number.isFinite(coords.longitude)||
        Math.abs(coords.latitude)>90||Math.abs(coords.longitude)>180) return null;
    const h=coords.altitude;
    return {latitude:coords.latitude.toFixed(8),longitude:coords.longitude.toFixed(8),
        height:typeof h==='number'&&Number.isFinite(h)&&h>=-10000&&h<=100000?h.toFixed(2):null,
        accuracy:typeof coords.accuracy==='number'&&Number.isFinite(coords.accuracy)&&coords.accuracy>=0?Math.round(coords.accuracy):null};
}
export function attachObserverHeightMode(form){
    const mode=form.elements.namedItem('sky_height_mode'),height=form.elements.namedItem('sky_height_m');
    if(!mode||!height)return;
    const hint=form.querySelector('[data-observer-ellipsoid-help]');
    const sync=()=>{
        height.required=mode.value==='absolute';height.disabled=!height.required;
        if(hint)hint.hidden=mode.value!=='ellipsoid';
    };
    const section=form.elements.namedItem('sky_section_solar_timeline');
    const solar=form.elements.namedItem('sky_terrain_solar');
    const useGround=()=>{
        if(mode.value==='ellipsoid'&&(section?.checked||(solar&&solar.value!=='off'))){
            mode.value='terrain';
            mode.dispatchEvent(new Event('change',{bubbles:true}));
        }
    };
    section?.addEventListener('change',useGround);
    solar?.addEventListener('change',useGround);
    mode.addEventListener('change',()=>{
        if(mode.value==='ellipsoid'){
            if(section)section.checked=false;
            if(solar)solar.value='off';
        }
        sync();
    });
    sync();
}
export function attachObserverLocation(form,geo,secure=true,onLocation=()=>{}) {
    const lat=form.elements.namedItem('sky_latitude'),lon=form.elements.namedItem('sky_longitude'),
        height=form.elements.namedItem('sky_height_m'),button=form.querySelector('[data-location-request]'),
        status=form.querySelector('[data-location-status]');
    if(!lat||!lon||!height||!button||!status) return;
    let generation=0;
    const say=key=>{
        status.textContent=form.dataset[key]||'';
        const stageStatus=form.closest?.('.veda-observer-layout')?.querySelector('[data-observer-progress]');
        if(stageStatus){stageStatus.hidden=false;stageStatus.textContent=status.textContent;}
        if(['locationDenied','locationUnavailable','locationNoHeight'].includes(key)){
            const settings=form.closest?.('[data-veda-observer-settings]');if(settings)settings.open=true;
        }
    };
    const request=()=>{
        if(!form.isConnected&&form.isConnected!==undefined)return;
        if(!secure||!geo||typeof geo.getCurrentPosition!=='function'){say('locationUnavailable');return;}
        const id=++generation;button.disabled=true;say('locationPending');
        const finish=()=>{if(id!==generation)return false;button.disabled=false;return true;};
        try {
            geo.getCurrentPosition(position=>{
                if(!finish())return;
                const p=observerDeviceLocation(position.coords);
                if(p===null){say('locationUnavailable');return;}
                lat.value=p.latitude;lon.value=p.longitude;
                // Do not retain another location's altitude or invent a zero.
                height.value=p.height??'';
                say(p.height===null&&height.required?'locationNoHeight':'locationReady');
                if(p.accuracy!==null)status.textContent+=' · ± '+p.accuracy+' m';
                onLocation('device');
            },error=>{
                if(finish())say(error?.code===1?'locationDenied':'locationUnavailable');
            },{enableHighAccuracy:true,maximumAge:0,timeout:15000});
        } catch(e){if(finish())say('locationUnavailable');}
    };
    for(const input of [lat,lon,height])input.addEventListener('input',()=>{
        ++generation;button.disabled=false;status.textContent='';onLocation('manual');
    });
    button.addEventListener('click',request);
    if(form.dataset.autoLocation==='1'&&!lat.value&&!lon.value) request();
    return point=>{
        if(!point||!observerLocationPoint(point.latitude,point.longitude))return false;
        ++generation;button.disabled=false;
        lat.value=point.latitude;lon.value=point.longitude;height.value='';
        status.textContent='';if(height.required)say('locationNoHeight');
        onLocation('catalogue');return true;
    };
}
// Both the coordinate grid and the admitted globe show the same input.
// A blank value never becomes a fictitious (0,0) observer.
export function observerLocationPoint(lat,lon){
    const decimal=/^-?(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,8})?$/;
    if(typeof lat!=='string'||typeof lon!=='string'||!decimal.test(lat)||!decimal.test(lon))return null;
    const latitude=Number(lat),longitude=Number(lon);
    if(Math.abs(latitude)>90||Math.abs(longitude)>180)return null;
    return {latitude,longitude,x:24+(longitude+180)*672/360,y:24+(90-latitude)*312/180};
}
// The SVG is a separate fallback surface, not an overlay on WebGL.
export function setObserverGlobeReady(view,ready){
    const grid=view.querySelector('[data-observer-coordinate-grid]');
    const marker=view.querySelector('[data-observer-coordinate-marker]');
    if(ready){
        view.dataset.globeReady='1';
        grid?.setAttribute('aria-hidden','true');
        marker?.setAttribute('visibility','hidden');
    }else{
        delete view.dataset.globeReady;
        grid?.removeAttribute('aria-hidden');
    }
}
function attachObserverView(form){
    const stage=form.closest('.veda-observer-layout')?.querySelector('[data-observer-stage]');
    const view=stage?.querySelector('[data-observer-location-view]');
    const progress=stage?.querySelector('[data-observer-progress]');
    const message=text=>{if(progress){progress.hidden=false;progress.textContent=text||'';}};
    form.addEventListener('invalid',e=>{for(let d=e.target.closest?.('details');d;d=d.parentElement?.closest('details'))d.open=true;},true);
    form.addEventListener('submit',()=>message(form.dataset.calculating));
    if(!view){
        const physical=new Set(['sky_latitude','sky_longitude','sky_height_m','sky_start','sky_hours','sky_minutes',
            'sky_mode','sky_height_mode','sky_ground_offset','sky_terrain_radius','sky_terrain_solar','sky_bodies[]','sky_section','sky_section_solar_timeline']);
        const stale=()=>{if(stage)message(form.dataset.stale);};
        form.addEventListener('input',e=>{if(physical.has(e.target.name))stale();});
        return stale;
    }
    const lat=form.elements.namedItem('sky_latitude'),lon=form.elements.namedItem('sky_longitude'),
        marker=view.querySelector('[data-observer-coordinate-marker]'),value=view.querySelector('[data-observer-coordinate-value]'),
        caption=view.querySelector('[data-observer-location-caption]'),host=view.querySelector('[data-observer-location-globe]'),
        model=view.querySelector('template[data-observer-location-model]'),status=view.querySelector('[data-observer-globe-status]');
    let globe=null,closed=false,lastPoint=undefined;
    const credit=view.querySelector('[data-earth-credit]');
    const refresh=()=>{
        const point=observerLocationPoint(lat.value,lon.value);
        if(point){marker.setAttribute('transform','translate('+point.x+' '+point.y+')');
            marker.setAttribute('visibility',globe?'hidden':'visible');value.textContent=lat.value+'°, '+lon.value+'°';}
        else {marker.setAttribute('visibility','hidden');value.textContent=view.dataset.locationEmpty;}
        const key=point?point.latitude+','+point.longitude:null;
        if(globe&&key!==lastPoint){globe.setPreviewLocation(point);lastPoint=key;}
    };
    refresh();
    if(host&&model){
        host.hidden=false;
        import('./observer-globe.js').then(({mountObserverGlobe})=>mountObserverGlobe(host,JSON.parse(model.content.textContent),credit??undefined)).then(adapter=>{
            if(closed||!view.isConnected){adapter.dispose();return;}
            globe=adapter;lastPoint=undefined;refresh();host.dataset.ready='1';setObserverGlobeReady(view,true);caption.textContent=view.dataset.globeCaption;
        }).catch(async error=>{
            if(closed||!view.isConnected)return;
            if(!view.querySelector('[data-opening-sphere] title'))delete view.dataset.openingSky;
            globe?.dispose();globe=null;host.hidden=true;delete host.dataset.ready;
            setObserverGlobeReady(view,false);refresh();
            caption.textContent=view.hasAttribute('data-opening-sky')?view.dataset.globeCaption:view.dataset.gridCaption;
            if(status){status.hidden=false;status.textContent=view.dataset.rendererFailure;}
            try{
                const {mountOrbitSphere,sphereFailure}=await import('./orbit-sphere.js');
                if(closed||!view.isConnected)return;
                globe=mountOrbitSphere(view,host,JSON.parse(model.content.textContent),view.dataset.globeCaption);
                host.hidden=false;host.dataset.ready='1';setObserverGlobeReady(view,true);
                view.dataset.rendererState='orbit';view.dataset.rendererError=sphereFailure(error);
                lastPoint=undefined;refresh();caption.textContent=view.dataset.globeCaption;
                if(status)status.textContent=view.dataset.orbit;
            }catch{globe?.dispose();globe=null;}
        });
        const dispose=()=>{closed=true;globe?.dispose();globe=null;window.removeEventListener('pagehide',hide);};
        const hide=event=>{if(!event.persisted)dispose();};
        view.addEventListener('veda:dispose',dispose,{once:true});
        window.addEventListener('pagehide',hide);
    }
    return refresh;
}
function bindObserver(form){
    attachObserverHeightMode(form);
    const clockMode=form.querySelector('[data-veda-clock-mode]'),clockZone=form.querySelector('[data-veda-clock-zone]');
    if(clockMode&&clockZone){
        const syncClockZone=()=>{const label=clockZone.closest('label');if(label)label.hidden=clockMode.value!=='observer';};
        clockMode.addEventListener('change',syncClockZone);syncClockZone();
    }
    const refresh=attachObserverView(form);
    const stage=form.closest('.veda-observer-layout')?.querySelector('[data-observer-stage]');
    stage?.querySelector('[data-observer-position]')?.addEventListener('click',()=>{
        form.querySelector('[data-location-request]')?.click();
    });
    let auto=form.dataset.autoObservation==='1';
    const choose=attachObserverLocation(form,navigator.geolocation,window.isSecureContext,reason=>{
        refresh?.();
        if(!form.isConnected||!['device','catalogue'].includes(reason)||(!auto&&form.dataset.canCalculate!=='1'))return;
        if(form.reportValidity()){auto=false;form.requestSubmit();}
    });
    if(choose&&form.querySelector('[data-place-search]'))
        import('./place-search.js').then(m=>m.attachPlaceSearch(form,choose)).catch(()=>{});
}

if(typeof document!=='undefined'){
    const start=()=>{
        document.addEventListener('veda:form-loaded',event=>bindObserver(event.target));
        for(const form of document.querySelectorAll('form[data-veda-location]'))bindObserver(form);
    };
    if(document.querySelector('[data-veda-inline-observation]')){
        const buildQuery=new URL(import.meta.url).search;
        import('./observation-page.js'+buildQuery).then(m=>m.attachObservationPage(document)).then(start,start);
    }else start();
}
