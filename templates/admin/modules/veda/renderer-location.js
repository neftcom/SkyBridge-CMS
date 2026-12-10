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
// Exact perspective fit of a centred bounding sphere, leaving room for
// screen-space labels. The minimum applies only to the whole-sky overview.
export function earthOverviewFitDistance(frustum,radius,fraction=.86){
    const v=frustum?.fovy,a=frustum?.aspectRatio;
    if(!Number.isFinite(radius)||radius<=0||!Number.isFinite(fraction)||fraction<=0||fraction>=1)return null;
    const half=Number.isFinite(v)&&v>0&&v<Math.PI&&Number.isFinite(a)&&a>0?
        Math.atan(Math.tan(v/2)*Math.min(1,a)):.3;
    return radius/Math.sin(Math.atan(Math.tan(half)*fraction));
}
export function earthOverviewConstraint(position,direction,frustum,radius){
    const min=earthOverviewFitDistance(frustum,radius);
    if(min===null||!Array.isArray(position)||!Array.isArray(direction)||position.length!==3||direction.length!==3||
        !position.every(Number.isFinite)||!direction.every(Number.isFinite))return null;
    const distance=Math.hypot(...position);if(!(distance>0))return null;
    const inward=-position.reduce((sum,x,i)=>sum+x*direction[i],0)/distance;
    if(distance>=min-1&&inward>1-1e-8)return null;
    return position.map(x=>x*Math.max(1,min/distance));
}
// Render at device pixel density where practical, with a bounded 2D
// drawing buffer on tablets. Never enlarge a CSS canvas beyond its pane.
export function earthResolutionScale(width,height,ratio=1){
    const side=Math.max(1,width||1,height||1),dpr=Number.isFinite(ratio)&&ratio>0?ratio:1;
    return Math.min(1,2/dpr,2048/(side*dpr));
}
// Shared visual reference grid; the caller chooses its coordinate origin.
// It represents a schematic sphere, not an additional calculation layer.
export const sphereGridStyle=Object.freeze({color:'#bdcfdc',width:1});
export function referenceSphereLines(center,radius){
    if(!Array.isArray(center)||center.length!==3||!center.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return [];
    const point=(a,b)=>[center[0]+radius*Math.cos(b)*Math.cos(a),
        center[1]+radius*Math.cos(b)*Math.sin(a),center[2]+radius*Math.sin(b)];
    const circle=fn=>Array.from({length:73},(_,i)=>fn(i*Math.PI/36));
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
    const buttons=[...tools.querySelectorAll('button[data-earth-view]')];
    const sync=()=>{
        for(const button of buttons)button.disabled=button.dataset.earthView!=='overview'&&!adapter.hasEarthObserver();
    };
    for(const button of buttons)button.addEventListener('click',()=>{
        if(!button.disabled)adapter.earthView(button.dataset.earthView);
    },{signal});
    const placeToggle=root.querySelector('input[data-earth-places]'),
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
