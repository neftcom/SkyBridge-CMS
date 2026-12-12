// SPDX-License-Identifier: MIT
import {createEarthNavigation} from '../core/visualizer-cesium-camera.js';
export {earthOverviewOrientation,earthViewHeight,earthOverviewFitDistance,earthOverviewZoomHeight,earthOverviewPinchDelta,
    attachEarthOverviewZoom,earthSliderHeight,earthSliderValue,createEarthNavigation} from '../core/visualizer-cesium-camera.js';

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
    if(!Number.isInteger(segments)||segments<72||segments>144)return [];
    // Reuse the exact sampled angle pairs for every circle. Keep the
    // original multiplication order and independent mutable vertices.
    const angles=Array.from({length:segments+1},(_,i)=>{
        const angle=i*2*Math.PI/segments;
        return [Math.cos(angle),Math.sin(angle)];
    });
    const point=(ca,sa,cb,sb)=>[center[0]+radius*cb*ca,
        center[1]+radius*cb*sa,center[2]+radius*sb];
    const lines=[-60,-30,0,30,60].map(lat=>{
        const b=lat*Math.PI/180,cb=Math.cos(b),sb=Math.sin(b);
        return angles.map(([ca,sa])=>point(ca,sa,cb,sb));
    });
    for(let lon=0;lon<180;lon+=30){
        const a=lon*Math.PI/180,ca=Math.cos(a),sa=Math.sin(a);
        lines.push(angles.map(([cb,sb])=>point(ca,sa,cb,sb)));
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
            const dx2=(x-p.x)**2,dy2=(y-p.y+gap)**2;
            // Every overlap contribution is nonnegative. Preserve the
            // original summation and strict tie order for viable candidates.
            if(dx2+dy2>=score)continue;
            const box=[x-w/2,y-h,x+w/2,y];
            let overlap=0;
            for(const q of used){
                overlap+=Math.max(0,Math.min(box[2]+pad,q[2])-Math.max(box[0]-pad,q[0]))*
                    Math.max(0,Math.min(box[3]+pad,q[3])-Math.max(box[1]-pad,q[1]));
                if(overlap*10000+dx2+dy2>=score)break;
            }
            const cost=overlap*10000+dx2+dy2;
            if(cost<score){score=cost;best={box,overlap,offset:[x-p.x,y-p.y]};}
            if(score===0)break;
        }
        if(best&&(!avoidOverlap||p.id==='observer'||p.important===true||best.overlap===0)){used.push(best.box);out.set(p.id,best.offset);}
    }
    return out;
}
// A single scene-owned memo for exact view-dependent presentation work.
// Copy mutable camera/plane arrays, never round the key or cache non-finite
// state. Failed computations and invalidations cannot leave a stale hit.
export function spatialViewMemo(){
    let previous=null,result;
    return {get(key,compute){
        if(!Array.isArray(key)||!key.every(Number.isFinite)){previous=null;return compute();}
        if(previous&&key.length===previous.length&&key.every((v,i)=>Object.is(v,previous[i])))return result;
        previous=null;const next=key.slice(),value=compute();previous=next;result=value;return result;
    },invalidate(){previous=null;result=undefined;}};
}
// Use the native culling planes, including off-centre frusta. Each call
// receives an independent list; the admitted geometry belongs to this scene.
export function createCesiumFaceVisibility(C,faceBounds){
    const memo=spatialViewMemo();
    return camera=>{
        const volume=camera.frustum.computeCullingVolume(camera.positionWC,camera.directionWC,camera.upWC);
        const key=volume.planes.flatMap(p=>[p.x,p.y,p.z,p.w]);
        return memo.get(key,()=>[...faceBounds].filter(([,bounds])=>volume.computeVisibility(bounds)!==C.Intersect.OUTSIDE).map(([id])=>id)).slice();
    };
}
// Cesium's pinned 3D world-to-window projection uses the view and projection
// matrices and canvas CSS dimensions. Do not memoize non-3D or hidden views.
export function createEarthLabelUpdater(C,scene,host,labels,markers,appearance,measured,timeObjects,unified){
    const memo=spatialViewMemo();
    const layout=()=>{
        const entries=[],active=new Set(timeObjects());
        for(const [id,label] of labels){
            const important=id==='observer'||active.has(id);
            const wanted=markers.get(id)?.show&&(!appearance.point(id).timed||active.has(id));
            if(!wanted||!measured.has(id)){if(label.show)label.show=false;continue;}
            const p=C.SceneTransforms.worldToWindowCoordinates(scene,label.position);
            if(p)entries.push({id,x:p.x,y:p.y,width:measured.get(id),height:unified?(important?26:22):(important?23:19),important});
            else if(label.show)label.show=false;
        }
        entries.sort((a,b)=>(b.id==='observer')-(a.id==='observer')||Number(b.important)-Number(a.important));
        const result=earthLabelLayout(entries,host.clientWidth,host.clientHeight,true);
        for(const {id} of entries){
            const label=labels.get(id),offset=result.get(id);
            if(label.show!==!!offset)label.show=!!offset;
            if(!offset)continue;
            const [x,y]=offset,old=label.pixelOffset;
            if(old.x!==x||old.y!==y)label.pixelOffset=new C.Cartesian2(x,y);
        }
    };
    return {update(){
        if(!labels.size)return;
        const w=host.clientWidth,h=host.clientHeight,cw=scene.canvas.clientWidth,ch=scene.canvas.clientHeight;
        let key=null;
        if(scene.frameState.mode===C.SceneMode.SCENE3D&&w>0&&h>0&&cw>0&&ch>0){
            const view=scene.camera.viewMatrix,projection=scene.camera.frustum.projectionMatrix;
            key=[w,h,cw,ch];for(let i=0;i<16;i++)key.push(view[i],projection[i]);
        }
        memo.get(key,layout);
    },invalidate:memo.invalidate};
}
export function earthSurfaceVisible(eye,p,n){
    return !!(eye&&p&&n&&((eye.x-p.x)*n.x+(eye.y-p.y)*n.y+(eye.z-p.z)*n.z>0));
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
// Only notify slider and terrain controls when a rendered camera pose changes.
export function observeEarthCamera(widget,pose,changed,gesture=()=>{}){
    let last=JSON.stringify(pose());
    const render=widget.scene.postRender.addEventListener(()=>{
        const next=JSON.stringify(pose());
        if(next!==last){last=next;changed();}
    });
    const start=widget.camera.moveStart.addEventListener(()=>gesture(true));
    const end=widget.camera.moveEnd.addEventListener(()=>gesture(false));
    return ()=>{render();start();end();};
}
// Reuse one closed set of controls in the initial and calculated scenes.
export function attachEarthControls(root,adapter,signal){
    const tools=root?.querySelector('[data-earth-controls]');
    if(!tools)return ()=>{};
    const buttons=[...tools.querySelectorAll('button[data-earth-view]')],zoom=tools.querySelector('input[data-earth-zoom]'),
        zoomButtons=[...tools.querySelectorAll('button[data-earth-zoom-step]')];
    const zoomReady=!!zoom&&typeof adapter.overviewFit==='function'&&typeof adapter.zoomValue==='function'&&
        typeof adapter.setZoom==='function'&&typeof adapter.onCameraChange==='function';
    const canKeepHeight=zoomReady&&typeof adapter.zoomHeight==='function'&&typeof adapter.restoreZoomHeight==='function';
    const storedHeight=Number(root.dataset?.cameraHeight);
    let rememberHeight=canKeepHeight&&Number.isFinite(storedHeight)&&storedHeight>0;
    if(rememberHeight)adapter.restoreZoomHeight(storedHeight);
    const markZoom=()=>{rememberHeight=canKeepHeight;};
    const sync=()=>{
        for(const button of buttons){
            button.disabled=button.dataset.earthView!=='overview'&&!adapter.hasEarthObserver();
        }
        if(rememberHeight){
            const height=adapter.zoomHeight();
            if(Number.isFinite(height)&&height>0)root.dataset.cameraHeight=String(height);
        }
        const value=zoomReady?adapter.zoomValue():null;
        if(zoom){zoom.disabled=!Number.isFinite(value);if(!zoom.disabled)zoom.value=String(value);}
        for(const button of zoomButtons)button.disabled=!Number.isFinite(value)||
            (button.dataset.earthZoomStep==='1'?value>=1000:value<=0);
    };
    for(const button of buttons)button.addEventListener('click',()=>{
        if(!button.disabled){markZoom();adapter.earthView(button.dataset.earthView);sync();}
    },{signal});
    if(zoomReady){
        zoom.addEventListener('input',()=>{if(!zoom.disabled){markZoom();adapter.setZoom(Number(zoom.value));sync();}},{signal});
        for(const button of zoomButtons)button.addEventListener('click',()=>{
            const value=adapter.zoomValue(),step=Number(button.dataset.earthZoomStep);
            if(!button.disabled&&Number.isFinite(value)&&(step===1||step===-1)){
                markZoom();adapter.setZoom(Math.max(0,Math.min(1000,value+step*100)));
            }
            sync();
        },{signal});
        if(canKeepHeight){
            const field=root.querySelector('[data-observer-location-globe],[data-renderer="cesium"]');
            for(const type of ['wheel','pointerdown'])field?.addEventListener(type,markZoom,{capture:true,passive:true,signal});
        }
        const detach=adapter.onCameraChange(sync);
        signal.addEventListener('abort',detach,{once:true});
    }
    const placeToggle=root.querySelector('input[data-earth-places]'),
        skyGrid=root.querySelector('input[data-sky-grid]'),
        planet=root.querySelector('input[data-earth-globe]'),
        missingPlaces=root.querySelector('[data-earth-places-missing]');
    const relief=root.querySelector('input[data-earth-relief]');
    if(relief){
        const syncRelief=()=>{
            if(signal.aborted)return;
            relief.disabled=!adapter.terrainAvailable;
            relief.checked=!relief.disabled&&adapter.spatialLayers().terrain;
        };
        syncRelief();adapter.reliefReady?.then(syncRelief);
        relief.addEventListener('change',()=>adapter.setSpatialLayers({...adapter.spatialLayers(),terrain:relief.checked}),{signal});
    }
    const hasPlanet=planet&&typeof adapter.setEarthGlobeVisible==='function';
    const updatePlaces=()=>{
        if(!placeToggle||typeof adapter.setEarthPlacesVisible!=='function')return;
        const available=adapter.earthPlacesReady===true||adapter.earthPlacesPending===true,enabled=available&&(!hasPlanet||planet.checked);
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
        updatePlaces();adapter.earthPlacesSettled?.then(()=>{if(!signal.aborted)updatePlaces();});
        placeToggle.addEventListener('change',()=>{
            placeToggle.dataset.placeVisible=placeToggle.checked?'on':'off';updatePlaces();
        },{signal});
    }
    const missing=tools.querySelector('[data-earth-basemap-missing]');
    const diagnostic=root.querySelector('[data-earth-basemap-diagnostic]');
    const syncBasemap=()=>{
        if(signal.aborted)return;
        if(missing)missing.hidden=adapter.basemapReady||adapter.basemapStatus==='pending';
        if(diagnostic){const status=adapter.basemapStatus;const known=['map-fetch','map-integrity','map-canvas','map-texture'].includes(status);
            diagnostic.textContent=known?status:'';diagnostic.hidden=!known;}
    };
    syncBasemap();adapter.basemapSettled?.then(syncBasemap);
    sync();tools.hidden=false;
    signal.addEventListener('abort',()=>{tools.hidden=true;},{once:true});
    return sync;
}
