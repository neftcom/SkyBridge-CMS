// SPDX-License-Identifier: MIT
// Camera presets are presentation only. Heights are relative to the WGS84
// ellipsoid, never an observer altitude, terrain measurement or data request.
const validObserver=p=>p&&Number.isFinite(p.latitude)&&Number.isFinite(p.longitude)&&
    Math.abs(p.latitude)<=90&&Math.abs(p.longitude)<=180;

// Display shells, expressed relative to the verified WGS84 Earth radius.
export function earthDisplayShells(radius){
    if(!Number.isFinite(radius)||radius<=0)throw Error('Invalid ellipsoid radius');
    return {body:radius*1.65,zodiac:radius*2.35};
}
// For a topocentric direction preserve the ray from the actual observer.
// Geocentric body directions and physical reference circles originate at
// Earth's centre. All radii are display-only; no ephemeris is calculated.
export function earthSkyProjection(points,radius,mode){
    const observer=points.get('observer'),shell=earthDisplayShells(radius).body;
    if(!Array.isArray(observer)||!observer.every(Number.isFinite)||Math.hypot(...observer)>=shell||
        !['geocentric','topocentric-geometric'].includes(mode))throw Error('Invalid Earth projection');
    const out=new Map(points);
    for(const [id,p] of points){
        const body=/^sky-point-[0-9]+-[0-9]+$/.test(id),reference=/^reference-(equator|ecliptic)-[0-9]+$/.test(id);
        const horizon=/^(?:grid-(?:horizon|meridian|east-west)-[0-9]+|cardinal-[0-9]+|terrain-horizon-[0-9]+-[0-9]+)$/.test(id);
        if(!body&&!reference&&!horizon)continue;
        const d=p.map((v,i)=>v-observer[i]),length=Math.hypot(...d);
        if(!(length>0))throw Error('Invalid sky direction');
        const u=d.map(v=>v/length),origin=reference||(body&&mode==='geocentric')?[0,0,0]:observer;
        const dot=origin.reduce((sum,v,i)=>sum+v*u[i],0);
        const t=-dot+Math.sqrt(dot*dot+shell*shell-origin.reduce((sum,v)=>sum+v*v,0));
        out.set(id,origin.map((v,i)=>v+t*u[i]));
    }
    return out;
}
// Look at the actual centre, rather than the ellipsoid's local normal.
// North remains upwards (including a well-defined tangent at the poles).
export function earthOverviewOrientation(destination,longitude){
    const v=[destination.x,destination.y,destination.z],length=Math.hypot(...v);
    if(!(length>0)||!Number.isFinite(longitude))throw Error('Invalid overview camera');
    const n=v.map(x=>x/length),a=longitude*Math.PI/180,east=[-Math.sin(a),Math.cos(a),0];
    const u=[-n[2]*east[1],n[2]*east[0],n[0]*east[1]-n[1]*east[0]],size=Math.hypot(...u);
    if(!(size>1e-8))throw Error('Invalid overview up');
    return {direction:n.map(x=>-x),up:u.map(x=>x/size)};
}

export function earthViewHeight(frustum,radius,mode,outerRadius=radius){
    if(!Number.isFinite(radius)||radius<=0)return null;
    if(mode==='region')return 500000;
    if(mode==='local')return 20000;
    if(mode!=='overview'||!Number.isFinite(outerRadius)||outerRadius<radius)return null;
    const vertical=frustum?.fovy,aspect=frustum?.aspectRatio;
    const angle=Number.isFinite(vertical)&&vertical>0&&vertical<Math.PI&&Number.isFinite(aspect)&&aspect>0?
        Math.min(vertical,2*Math.atan(Math.tan(vertical/2)*aspect)):0.6;
    return Math.min(90000000,Math.max(18000000,outerRadius/Math.sin(Math.max(.04,angle*.42))-radius));
}
export function createEarthNavigation(C,widget,outerRadius=widget.scene.globe.ellipsoid.maximumRadius){
    let observer=null;
    return {
        setObserver(point){
            if(point===null){observer=null;return true;}
            if(!validObserver(point))return false;
            observer={latitude:point.latitude,longitude:point.longitude};return true;
        },
        hasObserver:()=>observer!==null,
        navigate(mode,animate=true){
            if(!observer&&mode!=='overview')return false;
            const height=earthViewHeight(widget.camera.frustum,widget.scene.globe.ellipsoid.maximumRadius,mode,outerRadius);
            if(height===null)return false;
            // A neutral camera may face (0,0) without inventing an observer there.
            const {longitude,latitude}=observer??{longitude:0,latitude:0};
            const destination=C.Cartesian3.fromDegrees(longitude,latitude,height);
            let orientation={heading:0,pitch:-Math.PI/2,roll:0};
            if(mode==='overview'){
                const o=earthOverviewOrientation(destination,longitude);
                orientation={direction:new C.Cartesian3(...o.direction),up:new C.Cartesian3(...o.up)};
            }
            const view={destination,orientation,endTransform:C.Matrix4.IDENTITY};
            widget.camera.cancelFlight();
            const reduced=globalThis.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches===true;
            if(animate&&!reduced)widget.camera.flyTo({...view,duration:.85});
            else widget.camera.setView(view);
            widget.scene.requestRender();return true;
        }
    };
}
// Geographic preview: an ellipsoid projection, not a measured altitude.
// Depth-free display avoids a clipped surface marker, but the tangent-plane
// visibility test still hides it on the far side of the WGS84 ellipsoid.
export function createLocationPreview(C,widget,marks,navigation=createEarthNavigation(C,widget)){
    const scene=widget.scene;
    const marker=marks.add({position:new C.Cartesian3(),show:false,pixelSize:15,
        color:C.Color.fromCssColorString('#eab308'),outlineColor:C.Color.WHITE,outlineWidth:3,
        disableDepthTestDistance:Infinity});
    let surface=null,normal=null;
    const visibility=()=>{
        const eye=widget.camera.positionWC;
        marker.show=!!(surface&&normal&&eye&&
            (eye.x-surface.x)*normal.x+(eye.y-surface.y)*normal.y+(eye.z-surface.z)*normal.z>0);
    };
    scene.preUpdate.addEventListener(visibility);
    return point=>{
        if(!navigation.setObserver(point))return false;
        if(point===null){surface=normal=null;marker.show=false;widget.camera.cancelFlight();scene.requestRender();return true;}
        surface=C.Cartesian3.fromDegrees(point.longitude,point.latitude,0);
        normal=scene.globe.ellipsoid.geodeticSurfaceNormal(surface,new C.Cartesian3());
        marker.position=surface;
        navigation.navigate('overview',false);visibility();return true;
    };
}
// Reuse one closed set of controls in the initial and calculated scenes.
export function attachEarthControls(root,adapter,signal){
    const tools=root?.querySelector('[data-earth-controls]');
    if(!tools)return ()=>{};
    const buttons=[...tools.querySelectorAll('button[data-earth-view]')];
    const sync=()=>{
        for(const button of buttons)button.disabled=button.dataset.earthView!=='overview'&&!adapter.hasEarthObserver();
    };
    for(const button of buttons)button.addEventListener('click',()=>{
        if(!button.disabled)adapter.earthView(button.dataset.earthView);
    },{signal});
    const placeToggle=tools.querySelector('input[data-earth-places]');
    if(placeToggle&&typeof adapter.setEarthPlacesVisible==='function'){
        placeToggle.disabled=!adapter.earthPlacesReady;
        placeToggle.checked=adapter.earthPlacesReady;
        placeToggle.addEventListener('change',()=>adapter.setEarthPlacesVisible(placeToggle.checked),{signal});
    }
    const missing=tools.querySelector('[data-earth-basemap-missing]');
    if(missing)missing.hidden=adapter.basemapReady;
    const diagnostic=root.querySelector('[data-earth-basemap-diagnostic]');
    if(diagnostic){const status=adapter.basemapStatus;const known=['map-fetch','map-integrity','map-canvas','map-texture'].includes(status);
        diagnostic.textContent=known?status:'';diagnostic.hidden=!known;}
    sync();tools.hidden=false;
    signal.addEventListener('abort',()=>{tools.hidden=true;},{once:true});
    return sync;
}
