// SPDX-License-Identifier: MIT
// Camera presets are presentation only. Heights are relative to the WGS84
// ellipsoid, never an observer altitude, terrain measurement or data request.
const validObserver=p=>p&&Number.isFinite(p.latitude)&&Number.isFinite(p.longitude)&&
    Math.abs(p.latitude)<=90&&Math.abs(p.longitude)<=180;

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

export function earthViewHeight(frustum,radius,mode,outerRadius=radius,fraction=.91){
    if(!Number.isFinite(radius)||radius<=0)return null;
    if(mode==='region')return 500000;
    if(mode==='local')return 20000;
    if(mode!=='overview'||!Number.isFinite(outerRadius)||outerRadius<radius)return null;
    const fit=earthOverviewFitDistance(frustum,outerRadius,fraction);
    return fit===null?null:Math.min(90000000,Math.max(1000,fit-radius));
}
// Exact initial/reset fit of a centred bounding sphere. It is not a
// minimum distance for subsequent native camera gestures.
export function earthOverviewFitDistance(frustum,radius,fraction=.91){
    const v=frustum?.fovy,a=frustum?.aspectRatio;
    if(!Number.isFinite(radius)||radius<=0||!Number.isFinite(fraction)||fraction<=0||fraction>=1)return null;
    const half=Number.isFinite(v)&&v>0&&v<Math.PI&&Number.isFinite(a)&&a>0?
        Math.atan(Math.tan(v/2)*Math.min(1,a)):.3;
    return radius/Math.sin(Math.atan(Math.tan(half)*fraction));
}
// Zoom above the real ellipsoid rather than picking a schematic sky line.
// Positive deltas approach Earth; logarithmic pinch deltas use the same path.
export function earthOverviewZoomHeight(height,delta,min,max){
    if(![height,delta,min].every(Number.isFinite)||(!Number.isFinite(max)&&max!==Infinity)||height<=0||min<=0||max<min)return null;
    const next=Math.max(min,Math.min(max,height*Math.exp(-Math.max(-.8,Math.min(.8,delta/600)))));
    return Number.isFinite(next)?next:null;
}
export function earthOverviewPinchDelta(distance){
    const from=distance?.startPosition?.y,to=distance?.endPosition?.y;
    return Number.isFinite(from)&&Number.isFinite(to)&&from>0&&to>0?600*Math.log(to/from):null;
}
export function attachEarthOverviewZoom(C,scene,controller,enabled,exclusive=false){
    const canvas=scene.canvas,camera=scene.camera,ellipsoid=scene.globe.ellipsoid;
    let closed=false;
    const active=()=>!closed&&enabled()&&controller.enableInputs;
    const zoom=delta=>{
        if(!active()||!Number.isFinite(delta)||delta===0)return;
        const eye=camera.positionWC,length=C.Cartesian3.magnitude(eye);
        if(!Number.isFinite(length)||length<=0)return;
        const ground=ellipsoid.scaleToGeocentricSurface(eye,new C.Cartesian3());
        if(!ground)return;
        const radius=C.Cartesian3.magnitude(ground),height=length-radius;
        const next=earthOverviewZoomHeight(height,delta,Math.max(1,controller.minimumZoomDistance),controller.maximumZoomDistance);
        if(next===null||next===height)return;
        const destination=C.Cartesian3.multiplyByScalar(eye,(radius+next)/length,new C.Cartesian3());
        const direction=C.Cartesian3.clone(camera.directionWC),up=C.Cartesian3.clone(camera.upWC);
        camera.cancelFlight();
        camera.setView({destination,orientation:{direction,up},endTransform:C.Matrix4.IDENTITY});
        scene.requestRender();
    };
    const handler=new C.ScreenSpaceEventHandler(canvas);
    handler.setInputAction(m=>zoom(earthOverviewPinchDelta(m.distance)),C.ScreenSpaceEventType.PINCH_MOVE);
    const wheel=e=>{
        if(!active())return;
        if(!Number.isFinite(e.deltaY))return;
        e.preventDefault();
        const scale=e.deltaMode===1?40:e.deltaMode===2?Math.max(1,canvas.clientHeight):1;
        zoom(-e.deltaY*scale);
    };
    canvas.addEventListener('wheel',wheel,{passive:false});
    // A single owner handles wheel and pinch. Leave other bindings intact
    // and return the original controller configuration when detaching.
    const originalBindings=new Map();
    if(exclusive){
        const nativeZoomEvent=event=>{
            const type=event?.eventType??event;
            return type===C.CameraEventType.PINCH||type===C.CameraEventType.WHEEL;
        };
        for(const key of ['rotateEventTypes','translateEventTypes','tiltEventTypes','lookEventTypes','zoomEventTypes']){
            const original=controller[key];
            const events=Array.isArray(original)?original:original==null?[]:[original];
            if(events.some(nativeZoomEvent)){
                originalBindings.set(key,original);
                controller[key]=events.filter(event=>!nativeZoomEvent(event));
            }
        }
    }
    return ()=>{
        if(closed)return;
        closed=true;canvas.removeEventListener('wheel',wheel);handler.destroy();
        for(const [key,original] of originalBindings)controller[key]=original;
    };
}
// Logarithmic slider values are dimensionless and reversible. A manual
// camera gesture never has to pass through the slider's quantization.
export function earthSliderHeight(value,min,max){
    if(![value,min,max].every(Number.isFinite)||value<0||value>1000||min<=0||max<=min)return null;
    if(value===0)return max;
    if(value===1000)return min;
    return max*Math.pow(min/max,value/1000);
}
export function earthSliderValue(height,min,max){
    if(![height,min,max].every(Number.isFinite)||height<=0||min<=0||max<=min)return null;
    return Math.max(0,Math.min(1000,Math.round(1000*Math.log(height/max)/Math.log(min/max))));
}
export function createEarthNavigation(C,widget,outerRadius=widget.scene.globe.ellipsoid.maximumRadius,fraction=.91){
    let observer=null;
    const scene=widget.scene,camera=widget.camera;
    const limits=()=>{
        const controller=scene.screenSpaceCameraController;
        const minimum=Math.max(1,controller.minimumZoomDistance);
        // Cesium defaults to unbounded zoom. Use the fitted overview as the far
        // slider endpoint in that case, keeping wheel and pinch unrestricted.
        const maximum=controller.maximumZoomDistance===Infinity?
            earthViewHeight(camera.frustum,scene.globe.ellipsoid.maximumRadius,'overview',outerRadius,fraction):controller.maximumZoomDistance;
        return [minimum,maximum];
    };
    const setHeight=height=>{
        const geo=camera.positionCartographic;
        if(!Number.isFinite(height)||height<=0||!geo||!Number.isFinite(geo.latitude)||!Number.isFinite(geo.longitude))return false;
        const destination=C.Cartesian3.fromRadians(geo.longitude,geo.latitude,height);
        const direction=C.Cartesian3.clone(camera.directionWC),up=C.Cartesian3.clone(camera.upWC);
        camera.cancelFlight();camera.setView({destination,orientation:{direction,up},endTransform:C.Matrix4.IDENTITY});
        scene.requestRender();return true;
    };
    return {
        setObserver(point){
            if(point===null){observer=null;return true;}
            if(!validObserver(point))return false;
            observer={latitude:point.latitude,longitude:point.longitude};return true;
        },
        hasObserver:()=>observer!==null,
        zoomValue:()=>earthSliderValue(camera.positionCartographic?.height,...limits()),
        zoomHeight:()=>camera.positionCartographic?.height,
        restoreZoomHeight(height){
            if(!Number.isFinite(height)||height<=0)return false;
            const [min,max]=limits();
            return setHeight(Math.max(min,Math.min(max,height)));
        },
        setZoom:value=>setHeight(earthSliderHeight(value,...limits())),
        navigate(mode,animate=true){
            if(!observer&&mode!=='overview')return false;
            const height=earthViewHeight(widget.camera.frustum,widget.scene.globe.ellipsoid.maximumRadius,mode,outerRadius,fraction);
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
