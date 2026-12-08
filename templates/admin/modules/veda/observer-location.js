// SPDX-License-Identifier: MIT
// Browser permission is the only location source. No network request,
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
export function attachObserverLocation(form,geo,secure=true) {
    const lat=form.elements.namedItem('sky_latitude'),lon=form.elements.namedItem('sky_longitude'),
        height=form.elements.namedItem('sky_height_m'),button=form.querySelector('[data-location-request]'),
        status=form.querySelector('[data-location-status]');
    if(!lat||!lon||!height||!button||!status) return;
    let generation=0;
    const say=key=>{status.textContent=form.dataset[key]||'';};
    const request=()=>{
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
            },error=>{
                if(finish())say(error?.code===1?'locationDenied':'locationUnavailable');
            },{enableHighAccuracy:true,maximumAge:0,timeout:15000});
        } catch(e){if(finish())say('locationUnavailable');}
    };
    for(const input of [lat,lon,height])input.addEventListener('input',()=>{
        ++generation;button.disabled=false;status.textContent='';
    });
    button.addEventListener('click',request);
    if(form.dataset.autoLocation==='1'&&!lat.value&&!lon.value) request();
}
if(typeof document!=='undefined')
    for(const form of document.querySelectorAll('form[data-veda-location]'))
        attachObserverLocation(form,navigator.geolocation,window.isSecureContext);
