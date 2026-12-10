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
    if(![height,delta,min,max].every(Number.isFinite)||height<=0||min<=0||max<min)return null;
    return Math.max(min,Math.min(max,height*Math.exp(-Math.max(-.8,Math.min(.8,delta/600)))));
}
export function earthOverviewPinchDelta(distance){
    const from=distance?.startPosition?.y,to=distance?.endPosition?.y;
    return Number.isFinite(from)&&Number.isFinite(to)&&from>0&&to>0?600*Math.log(to/from):null;
}
export function attachEarthOverviewZoom(C,scene,controller,enabled){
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
    return ()=>{
        if(closed)return;
        closed=true;canvas.removeEventListener('wheel',wheel);handler.destroy();
    };
}
// Exact local display frame at the already admitted observer. This is
// a coordinate transform for camera/geometry, not another sky calculation.
export function earthEnuTransform(earthOrigin,localOrigin,latitude,longitude){
    const vector=v=>Array.isArray(v)&&v.length===3&&v.every(Number.isFinite);
    if(!vector(earthOrigin)||!vector(localOrigin)||!Number.isFinite(latitude)||!Number.isFinite(longitude)||
        Math.abs(latitude)>90||Math.abs(longitude)>180)throw Error('Invalid ENU display origin');
    const p=latitude*Math.PI/180,l=longitude*Math.PI/180,cp=Math.cos(p),sp=Math.sin(p),cl=Math.cos(l),sl=Math.sin(l);
    const axes=[[-sl,cl,0],[-sp*cl,-sp*sl,cp],[cp*cl,cp*sl,sp]];
    const worldVector=v=>[0,1,2].map(i=>axes.reduce((sum,a,j)=>sum+a[i]*v[j],0));
    const localVector=v=>axes.map(a=>a.reduce((sum,x,i)=>sum+x*v[i],0));
    return {worldVector,localVector,
        worldPoint:v=>worldVector(v.map((x,i)=>x-localOrigin[i])).map((x,i)=>x+earthOrigin[i]),
        localPoint:v=>localVector(v.map((x,i)=>x-earthOrigin[i])).map((x,i)=>x+localOrigin[i])};
}
export function localCameraOrbit(position,direction,frame,targetHeight){
    if(!Number.isFinite(targetHeight))return null;
    const eye=frame.localPoint(position),ray=frame.localVector(direction);
    if(!eye.every(Number.isFinite)||!ray.every(Number.isFinite)||Math.abs(ray[2])<1e-10)return null;
    const distance=(targetHeight-eye[2])/ray[2];
    if(!Number.isFinite(distance)||distance<=0)return null;
    return {position:eye,target:eye.map((x,i)=>x+distance*ray[i])};
}
// Match physical display pixels where practical. Bound both texture
// dimensions and total drawing-buffer area on high-density tablets.
export function earthResolutionScale(width,height,ratio=1,supersample=1){
    const w=Number.isFinite(width)&&width>0?width:1,h=Number.isFinite(height)&&height>0?height:1;
    const dpr=Number.isFinite(ratio)&&ratio>0?ratio:1;
    const preferred=Number.isFinite(supersample)?Math.max(1,Math.min(1.25,supersample)):1;
    return Math.min(preferred,3/dpr,4096/(Math.max(w,h)*dpr),Math.sqrt(8*1024*1024/(w*h))/dpr);
}
// Shared visual reference grid; the caller chooses its coordinate origin.
// It represents a schematic sphere, not an additional calculation layer.
export const sphereGridStyle=Object.freeze({color:'#bdcfdc',width:1});
export function referenceSphereLines(center,radius,segments=72){
    if(!Array.isArray(center)||center.length!==3||!center.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return [];
    const point=(a,b)=>[center[0]+radius*Math.cos(b)*Math.cos(a),
        center[1]+radius*Math.cos(b)*Math.sin(a),center[2]+radius*Math.sin(b)];
    if(!Number.isInteger(segments)||segments<72||segments>144)return [];
    const circle=fn=>Array.from({length:segments+1},(_,i)=>fn(i*2*Math.PI/segments));
    const lines=[-60,-30,0,30,60].map(lat=>circle(a=>point(a,lat*Math.PI/180)));
    for(let lon=0;lon<180;lon+=30){
        const a=lon*Math.PI/180;
        lines.push(circle(b=>point(a,b)));
    }
    return lines;
}
// Common open-font stack and contrasting hue-preserving text ink. Font
// selection uses installed system fonts only; no external font request.
export const spatialFontFamily='Roboto, "Noto Sans", "DejaVu Sans", sans-serif';
export function spatialLabelInk(color){
    if(typeof color!=='string'||!/^#[0-9a-f]{6}$/i.test(color))return '#243746';
    const rgb=[1,3,5].map(i=>parseInt(color.slice(i,i+2),16));
    const peak=Math.max(...rgb),factor=peak>156?156/peak:1;
    return '#'+rgb.map(v=>Math.round(v*factor).toString(16).padStart(2,'0')).join('');
}
// Screen-space label placement is presentation only. All markers retain
// their actual projected coordinates; only the text offsets can change.
export function earthLabelLayout(items,width,height,avoidOverlap=false){
    const used=[],out=new Map(),pad=3;
    if(!Array.isArray(items)||!(width>0&&height>0))return out;
    for(const p of items){
        if(![p.x,p.y,p.width,p.height].every(Number.isFinite)||p.width<=0||p.height<=0||
            p.x<0||p.x>width||p.y<0||p.y>height)continue;
        const w=Math.min(p.width,width-2*pad),h=Math.min(p.height,height-2*pad);
        if(w<=0||h<=0)continue;
        const gap=p.id==='observer'?36:14;
        if(p.id==='observer')used.push([p.x-14,p.y-34,p.x+14,p.y+2]);
        let best=null,score=Infinity;
        for(const [dx,dy] of [[0,-gap],[0,h+14],[-w/2-12,0],[w/2+12,0],
            [0,-h-18],[0,2*h+18],[-w/2-16,-h-14],[w/2+16,-h-14],
            [-w/2-16,2*h+14],[w/2+16,2*h+14],[0,-2*h-24],[0,3*h+24]]){
            const x=Math.max(pad+w/2,Math.min(width-pad-w/2,p.x+dx));
            const y=Math.max(pad+h,Math.min(height-pad,p.y+dy));
            const box=[x-w/2,y-h,x+w/2,y];
            let overlap=0;
            for(const q of used)overlap+=Math.max(0,Math.min(box[2]+pad,q[2])-Math.max(box[0]-pad,q[0]))*
                Math.max(0,Math.min(box[3]+pad,q[3])-Math.max(box[1]-pad,q[1]));
            const cost=overlap*10000+(x-p.x)**2+(y-p.y+gap)**2;
            if(cost<score){score=cost;best={box,overlap,offset:[x-p.x,y-p.y]};}
        }
        if(best&&(!avoidOverlap||p.id==='observer'||p.important===true||best.overlap===0)){used.push(best.box);out.set(p.id,best.offset);}
    }
    return out;
}
export function earthSurfaceVisible(eye,p,n){
    return !!(eye&&p&&n&&((eye.x-p.x)*n.x+(eye.y-p.y)*n.y+(eye.z-p.z)*n.z>0));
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
    const limits=()=>[Math.max(1,scene.screenSpaceCameraController.minimumZoomDistance),scene.screenSpaceCameraController.maximumZoomDistance];
    return {
        setObserver(point){
            if(point===null){observer=null;return true;}
            if(!validObserver(point))return false;
            observer={latitude:point.latitude,longitude:point.longitude};return true;
        },
        hasObserver:()=>observer!==null,
        zoomValue:()=>earthSliderValue(camera.positionCartographic?.height,...limits()),
        setZoom(value){
            const height=earthSliderHeight(value,...limits()),geo=camera.positionCartographic;
            if(height===null||!geo||!Number.isFinite(geo.latitude)||!Number.isFinite(geo.longitude))return false;
            const destination=C.Cartesian3.fromRadians(geo.longitude,geo.latitude,height);
            const direction=C.Cartesian3.clone(camera.directionWC),up=C.Cartesian3.clone(camera.upWC);
            camera.cancelFlight();camera.setView({destination,orientation:{direction,up},endTransform:C.Matrix4.IDENTITY});
            scene.requestRender();return true;
        },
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
// A single deterministic vector silhouette. No emoji/font glyph, image
// download or external texture; feet are the exact geographic anchor.
export function observerIconCanvas(create=()=>document.createElement('canvas')){
    const canvas=create();canvas.width=56;canvas.height=72;
    const c=canvas.getContext('2d');if(!c)throw Error('Observer icon canvas unavailable');
    c.lineCap=c.lineJoin='round';
    const person=()=>{
        c.beginPath();c.moveTo(28,27);c.lineTo(28,46);c.moveTo(13,36);c.lineTo(28,28);c.lineTo(43,36);
        c.moveTo(28,46);c.lineTo(17,65);c.moveTo(28,46);c.lineTo(39,65);
    };
    person();c.lineWidth=13;c.strokeStyle='#fff';c.stroke();
    person();c.lineWidth=7;c.strokeStyle='#c2410c';c.stroke();
    c.beginPath();c.arc(28,13,9,0,2*Math.PI);c.fillStyle='#c2410c';c.fill();c.lineWidth=5;c.strokeStyle='#fff';c.stroke();
    return canvas;
}
// The sprite's transparent padding is not a selectable object. Three
// raycasts return texture UVs with v=0 at the bottom of the canvas.
export function observerIconHit(image,uv){
    if(!image||!uv||!Number.isFinite(uv.x)||!Number.isFinite(uv.y)||
        uv.x<0||uv.x>1||uv.y<0||uv.y>1||
        !Number.isInteger(image.width)||image.width<1||!Number.isInteger(image.height)||image.height<1)return false;
    const x=Math.min(image.width-1,Math.floor(uv.x*image.width)),
        y=Math.min(image.height-1,Math.floor((1-uv.y)*image.height));
    return (image.data?.[4*(y*image.width+x)+3]??0)>=32;
}
export function createObserverBillboard(C,scene,position,show=false,id){
    const billboards=scene.primitives.add(new C.BillboardCollection());
    return billboards.add({id,position,show,image:observerIconCanvas(),width:28,height:36,
        verticalOrigin:C.VerticalOrigin.BOTTOM,horizontalOrigin:C.HorizontalOrigin.CENTER,
        disableDepthTestDistance:Infinity,color:C.Color.WHITE});
}
// Geographic preview: an ellipsoid projection, not a measured altitude.
// Depth-free display avoids a clipped surface marker, but the tangent-plane
// visibility test still hides it on the far side of the WGS84 ellipsoid.
export function createLocationPreview(C,widget,marker,navigation=createEarthNavigation(C,widget)){
    const scene=widget.scene;
    let surface=null,normal=null;
    const visibility=()=>{
        const eye=widget.camera.positionWC;
        marker.show=earthSurfaceVisible(eye,surface,normal);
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
    const buttons=[...tools.querySelectorAll('button[data-earth-view]')],zoom=tools.querySelector('input[data-earth-zoom]'),
        zoomButtons=[...tools.querySelectorAll('button[data-earth-zoom-step]')];
    const zoomReady=!!zoom&&typeof adapter.overviewFit==='function'&&typeof adapter.zoomValue==='function'&&
        typeof adapter.setZoom==='function'&&typeof adapter.onCameraChange==='function';
    const sync=()=>{
        for(const button of buttons){
            button.disabled=button.dataset.earthView!=='overview'&&!adapter.hasEarthObserver();
        }
        const value=zoomReady?adapter.zoomValue():null;
        if(zoom){zoom.disabled=!Number.isFinite(value);if(!zoom.disabled)zoom.value=String(value);}
        for(const button of zoomButtons)button.disabled=!Number.isFinite(value)||
            (button.dataset.earthZoomStep==='1'?value>=1000:value<=0);
    };
    for(const button of buttons)button.addEventListener('click',()=>{
        if(!button.disabled){adapter.earthView(button.dataset.earthView);sync();}
    },{signal});
    if(zoomReady){
        zoom.addEventListener('input',()=>{if(!zoom.disabled){adapter.setZoom(Number(zoom.value));sync();}},{signal});
        for(const button of zoomButtons)button.addEventListener('click',()=>{
            const value=adapter.zoomValue(),step=Number(button.dataset.earthZoomStep);
            if(!button.disabled&&Number.isFinite(value)&&(step===1||step===-1))
                adapter.setZoom(Math.max(0,Math.min(1000,value+step*100)));
            sync();
        },{signal});
        const detach=adapter.onCameraChange(sync);
        signal.addEventListener('abort',detach,{once:true});
    }
    const placeToggle=root.querySelector('input[data-earth-places]'),
        skyGrid=root.querySelector('input[data-sky-grid]'),
        planet=root.querySelector('input[data-earth-globe]'),
        missingPlaces=root.querySelector('[data-earth-places-missing]');
    const hasPlanet=planet&&typeof adapter.setEarthGlobeVisible==='function';
    const updatePlaces=()=>{
        if(!placeToggle||typeof adapter.setEarthPlacesVisible!=='function')return;
        const available=adapter.earthPlacesReady===true,enabled=available&&(!hasPlanet||planet.checked);
        placeToggle.disabled=!enabled;
        placeToggle.checked=enabled&&placeToggle.dataset.placeVisible!=='off';
        adapter.setEarthPlacesVisible(placeToggle.checked);
        if(missingPlaces)missingPlaces.hidden=available;
    };
    if(skyGrid&&typeof adapter.setCelestialGridVisible==='function'){
        skyGrid.checked=skyGrid.dataset.skyVisible!=='off';
        adapter.setCelestialGridVisible(skyGrid.checked);
        skyGrid.addEventListener('change',()=>{
            skyGrid.dataset.skyVisible=skyGrid.checked?'on':'off';adapter.setCelestialGridVisible(skyGrid.checked);
        },{signal});
    }
    if(hasPlanet){
        planet.checked=planet.dataset.planetVisible!=='off';
        adapter.setEarthGlobeVisible(planet.checked);
        planet.addEventListener('change',()=>{
            planet.dataset.planetVisible=planet.checked?'on':'off';
            adapter.setEarthGlobeVisible(planet.checked);updatePlaces();
        },{signal});
    }
    if(placeToggle&&typeof adapter.setEarthPlacesVisible==='function'){
        updatePlaces();
        placeToggle.addEventListener('change',()=>{
            placeToggle.dataset.placeVisible=placeToggle.checked?'on':'off';updatePlaces();
        },{signal});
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
