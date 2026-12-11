// SPDX-License-Identifier: MIT
import {spatial,selectionState,visualizerActiveLinks,defaultSpatialLayers,spatialLayerMask,spatialObjectVisible,terrainColorMap,terrainPaletteChanges} from './renderer-shared.js';
import {createLocationPreview,earthDisplayShells,earthSkyProjection,earthEnuTransform,localCameraOrbit,earthResolutionScale,earthSurfaceVisible,earthLabelLayout,createObserverBillboard,spatialFontFamily,spatialLabelInk,referenceSphereLines,sphereGridStyle} from './renderer-location.js';
import {createEarthNavigation,earthOverviewFitDistance,attachEarthOverviewZoom} from '../core/visualizer-cesium-camera.js';
import {createCesiumZodiac} from '../astrology/zodiac-renderer.js';
import {houseGeometry} from '../astrology/house-renderer.js';
import {spatialStrokeWidth,aspectStrokeWidth} from './renderer-strokes.js';
import {loadEarthBasemap} from '../position/earth-basemap.js';
import {loadEarthPlaces,createEarthPlaceLayer} from '../position/earth-places.js';
import {createCesiumSolarDisplay,solarDirection,localSolarGeometry} from '../astronomy/solar-display.js';
import {loadGlobeRelief,attachGlobeRelief} from '../core/visualizer-globe-relief.js';
import {regionalCameraOrbit} from '../core/terrain-region-selection.js';
export async function visualizerCesium(C,host,model,{locationPreview=false,openingSky=[],creditContainer,reliefOverview=null,observationMode=null,observerLabel='Observer',localModel=null,observerCoordinates=null}={}){
    const {points,ids,camera,surface,appearance,layerOf}=spatial(model,'WGS84-ECEF-m');
    const unified=localModel!==null,local=unified?spatial(localModel,'local-ENU-m'):null;
    if(unified&&(locationPreview||!points.has('observer')||!local.points.has('observer')||!observerCoordinates))throw Error('Invalid unified observation');
    if(locationPreview&&(points.size||model.paths.length||surface!==null)) throw new Error('Location-only scene must be empty');
    if(C?.VERSION!=='1.148.1'||typeof C.CesiumWidget!=='function') throw new Error('Unexpected Cesium runtime');
    // Keep Cesium's native canvas/camera but never instantiate its Knockout
    // Viewer controls. The common visualizer owns the application controls.
    // Fixed local map only: no ion account, remote imagery, token or URL from a model.
    const [{provider,status:basemapStatus},places,overview]=await Promise.all([loadEarthBasemap(C),loadEarthPlaces(),
        surface?.faces.length?null:loadGlobeRelief(C,reliefOverview)]);
    C.CreditDisplay.cesiumCredit=new C.Credit('CesiumJS',true);
    const v=new C.CesiumWidget(host,{baseLayer:provider?new C.ImageryLayer(provider):false,
        creditContainer,contextOptions:{webgl:{alpha:true,antialias:true}},skyBox:false,skyAtmosphere:false,
        scene3DOnly:true,showRenderLoopErrors:false,shouldAnimate:false,
        useBrowserRecommendedResolution:false,
        terrainProvider:new C.EllipsoidTerrainProvider(),requestRenderMode:true,maximumRenderTimeChange:Infinity});
    let releaseZoom=()=>{};
    try {
        const s=v.scene;v.clock.shouldAnimate=false;if(s.sun)s.sun.show=false;if(s.moon)s.moon.show=false;s.fog.enabled=false;
        s.backgroundColor=C.Color.TRANSPARENT;
        // Prefer native multisampling where the pinned runtime supports it.
        if('msaaSamples' in s)s.msaaSamples=4;
        s.globe.baseColor=C.Color.fromCssColorString('#719eb4');s.globe.enableLighting=false;s.globe.depthTestAgainstTerrain=true;
        host.dataset.basemap=provider?'ready':'unavailable';host.dataset.basemapStatus=basemapStatus;
        const showOverview=attachGlobeRelief(C,s,overview);
        host.dataset.reliefSource=surface?.faces.length?'regional':overview?'overview':'unavailable';
        if(creditContainer)creditContainer.hidden=false;
        const placeLayer=createEarthPlaceLayer(C,s,places,document.documentElement.lang||'en');
        // Only the global presentation projects directions outwards.
        // The source coordinates, terrain, linked identities and local ENU
        // renderer retain the original physical model without modification.
        const earthRadius=s.globe.ellipsoid.maximumRadius;
        const globalSky=!locationPreview&&observationMode!==null&&points.has('observer')&&points.has('grid-horizon-0');
        if(unified&&!globalSky)throw Error('Missing unified celestial geometry');
        const solarDisplay=globalSky?createCesiumSolarDisplay(C,s,points,observationMode,earthRadius,{independent:unified}):null;
        const enu=unified?earthEnuTransform(points.get('observer'),local.points.get('observer'),
            Number(observerCoordinates.latitude),Number(observerCoordinates.longitude)):null;
        const localRadius=unified?Math.hypot(...local.points.get('grid-horizon-0').map((x,i)=>x-local.points.get('observer')[i])):0;
        const shells=earthDisplayShells(earthRadius);
        const displayPoints=globalSky?earthSkyProjection(points,earthRadius,observationMode):points;
        const cart=a=>new C.Cartesian3(...a), positions=new Map([...displayPoints].map(([id,a])=>[id,cart(a)]));
        const marks=s.primitives.add(new C.PointPrimitiveCollection());
        const fitRadius=(globalSky||locationPreview)?shells.zodiac*(unified ? .95 : 1):earthRadius,fitFraction=unified ? .96 : .91;
        const earthNavigation=createEarthNavigation(C,v,fitRadius,fitFraction);
        if(!locationPreview&&positions.has('observer')){
            const observer=C.Cartographic.fromCartesian(positions.get('observer'));
            if(observer)earthNavigation.setObserver({latitude:C.Math.toDegrees(observer.latitude),longitude:C.Math.toDegrees(observer.longitude)});
        }
        const previewMarker=locationPreview?createObserverBillboard(C,s,new C.Cartesian3()):null;
        const setPreviewLocation=locationPreview?createLocationPreview(C,v,previewMarker,earthNavigation):null;
        const markById=new Map(),pathById=new Map(),faceColors=new Map(),labelById=new Map();
        let observerSurface=null,observerNormal=null,closeup=false;
        const observerPoint=positions.get('observer');
        if(observerPoint){
            const geo=C.Cartographic.fromCartesian(observerPoint);
            if(geo){
                observerSurface=C.Cartesian3.fromRadians(geo.longitude,geo.latitude,0);
                observerNormal=s.globe.ellipsoid.geodeticSurfaceNormal(observerSurface,new C.Cartesian3());
            }
        }
        const labelColors={showBackground:false,outlineColor:C.Color.WHITE,outlineWidth:2,
            horizontalOrigin:C.HorizontalOrigin.CENTER,style:C.LabelStyle.FILL_AND_OUTLINE};
        const labelFont=(style,own)=>'600 '+(unified?(own||style.timed?20:16):(own||style.timed?16:13))+'px '+spatialFontFamily;
        const measured=new Map(),measure=document.createElement('canvas').getContext('2d');
        if(measure)measure.font='600 16px '+spatialFontFamily;
        const labels=s.primitives.add(new C.LabelCollection());
        for(const [id,p] of positions){
            const style=appearance.point(id);if(id!=='observer'&&!style.marker)continue;
            const own=id==='observer'&&observerSurface!==null,position=own?observerSurface:p;
            markById.set(id,own?createObserverBillboard(C,s,position,true,id):marks.add({id,position,pixelSize:style.size,
                color:C.Color.fromCssColorString(style.color),outlineColor:C.Color.WHITE,outlineWidth:1}));
            const text=id==='observer'?'':style.label;
            if(text)labelById.set(id,labels.add({id,position,text,show:!style.timed,
                font:labelFont(style,own),...labelColors,
                fillColor:C.Color.fromCssColorString(own?'#9a3412':spatialLabelInk(style.color)),
                pixelOffset:new C.Cartesian2(0,own?-17:-12),verticalOrigin:C.VerticalOrigin.BOTTOM,
                ...(own?{disableDepthTestDistance:Infinity,fillColor:C.Color.fromCssColorString('#9a3412')}:{})}));
            if(text){const font=labelFont(style,own);
                if(measure)measure.font=font;
                measured.set(id,(measure?.measureText(text).width??text.length*9)+8);
            }
        }
        const paths=s.primitives.add(new C.PolylineCollection());
        for(const p of model.paths){
            const style=appearance.path(p.id);
            pathById.set(p.id,paths.add({id:p.id,positions:p.points.map(id=>positions.get(id)),width:spatialStrokeWidth(style.width),material:C.Material.fromType('Color',{color:C.Color.fromCssColorString(style.color)})}));
        }
        // A neutral display grid on the same Earth-centred body sphere.
        // This is tessellation only, not a second astronomy calculation.
        const skyShell=(globalSky||locationPreview)?s.primitives.add(new C.PolylineCollection()):null;
        let skyGridVisible=true;
        if(skyShell)for(const line of referenceSphereLines([0,0,0],shells.body,unified?144:72))
            skyShell.add({positions:line.map(cart),width:unified?Math.max(1.5,sphereGridStyle.width):sphereGridStyle.width,material:C.Material.fromType('Color',{
                color:C.Color.fromCssColorString(sphereGridStyle.color)})});
        if(locationPreview)for(const body of openingSky){
            const position=cart(body.vector.map(v=>v*shells.body));
            marks.add({position,pixelSize:7,color:C.Color.ORANGE});
            labels.add({position,text:body.label,font:'15px '+spatialFontFamily,fillColor:C.Color.BLACK,...labelColors,pixelOffset:new C.Cartesian2(0,-12)});
        }
        const aspectPaths=locationPreview?null:s.primitives.add(new C.PolylineCollection());
        const observerOrigin=points.get('observer'),zodiacEdge=points.get('grid-horizon-0');
        const zodiacOrigin=globalSky?[0,0,0]:observerOrigin;
        const zodiacRadius=globalSky?shells.zodiac:(observerOrigin&&zodiacEdge?
            Math.hypot(...zodiacEdge.map((x,i)=>x-observerOrigin[i])):null);
        const labelStyle=color=>({...labelColors,font:(unified?'600 18px ':'600 16px ')+spatialFontFamily,fillColor:C.Color.fromCssColorString(spatialLabelInk(color))});
        const zodiac=zodiacRadius?createCesiumZodiac(C,s,zodiacOrigin,zodiacRadius,undefined,labelStyle):null;
        const houses=zodiacRadius?createCesiumZodiac(C,s,zodiacOrigin,zodiacRadius,houseGeometry,labelStyle):null;
        let terrain=null,flatAppearance=null,litAppearance=null;
        const faceBounds=new Map(),localRays=unified?s.primitives.add(new C.PolylineCollection()):null;
        let localSun=null;
        if(surface?.faces.length){
            const instances=surface.faces.map(f=>{
                const vertices=f.indices.map(i=>cart(surface.vertices[i]));
                const values=new Float64Array(vertices.flatMap(p=>[p.x,p.y,p.z]));
                faceColors.set(f.id,C.Color.fromCssColorString(f.color));
                positions.set(f.id,new C.Cartesian3((values[0]+values[3]+values[6])/3,(values[1]+values[4]+values[7])/3,(values[2]+values[5]+values[8])/3));
                const bounds=C.BoundingSphere.fromPoints(vertices);faceBounds.set(f.id,bounds);
                const attributes={position:new C.GeometryAttribute({componentDatatype:C.ComponentDatatype.DOUBLE,componentsPerAttribute:3,values})};
                if(unified){
                    const a=C.Cartesian3.subtract(vertices[1],vertices[0],new C.Cartesian3()),b=C.Cartesian3.subtract(vertices[2],vertices[0],new C.Cartesian3());
                    const normal=C.Cartesian3.cross(a,b,new C.Cartesian3());
                    if(C.Cartesian3.magnitudeSquared(normal)<1e-16)s.globe.ellipsoid.geodeticSurfaceNormal(bounds.center,normal);
                    else C.Cartesian3.normalize(normal,normal);
                    if(C.Cartesian3.dot(normal,bounds.center)<0)C.Cartesian3.negate(normal,normal);
                    attributes.normal=new C.GeometryAttribute({componentDatatype:C.ComponentDatatype.FLOAT,componentsPerAttribute:3,
                        values:new Float32Array(Array.from({length:3},()=>[normal.x,normal.y,normal.z]).flat())});
                }
                return new C.GeometryInstance({id:f.id,geometry:new C.Geometry({
                    attributes,indices:new Uint16Array([0,1,2]),primitiveType:C.PrimitiveType.TRIANGLES,boundingSphere:bounds
                }),attributes:{color:C.ColorGeometryInstanceAttribute.fromColor(faceColors.get(f.id))}});
            });
            flatAppearance=new C.PerInstanceColorAppearance({flat:true,translucent:false,closed:false});
            if(unified)litAppearance=new C.PerInstanceColorAppearance({flat:false,faceForward:false,translucent:false,closed:false});
            terrain=s.primitives.add(new C.Primitive({geometryInstances:instances,asynchronous:false,appearance:flatAppearance}));
        }
        let pendingFaces=new Map(),analysisColors=null;
        const syncTerrainLight=()=>{
            if(!unified||!terrain)return;
            const lit=!!localSun&&!analysisColors,shadow=lit&&localSun[2]>1e-10;
            terrain.appearance=lit?litAppearance:flatAppearance;
            terrain.shadows=shadow?C.ShadowMode.ENABLED:C.ShadowMode.DISABLED;
            s.shadowMap.enabled=shadow;
        };
        const setSolarSample=sample=>{
            solarDisplay?.set(sample);
            if(!unified)return;
            localSun=solarDirection(sample,local.points,observationMode,'local-ENU-m');
            localRays.removeAll();
            if(localSun)for(const segment of localSolarGeometry(localSun,local.points.get('observer'),localRadius))
                localRays.add({id:'solar-display',positions:segment.map(p=>cart(enu.worldPoint(p))),width:2.5,
                    material:C.Material.fromType('Color',{color:C.Color.fromCssColorString('#efaa43')})});
            syncTerrainLight();s.requestRender();
        };
        const paint=(id,active)=>{
            if(id===null)return;
            if(markById.has(id))markById.get(id).color=active?C.Color.YELLOW:C.Color.fromCssColorString(id==='observer'&&observerSurface?'#ffffff':appearance.point(id).color);
            if(pathById.has(id)){const line=pathById.get(id),style=appearance.path(id);line.material.uniforms.color=active?C.Color.YELLOW:C.Color.fromCssColorString(style.color);line.width=spatialStrokeWidth(style.width,active);}
            if(faceColors.has(id)){
                const color=active?C.Color.YELLOW:analysisColors?C.Color.fromCssColorString(analysisColors.get(id)):faceColors.get(id);
                if(terrain.ready){const attr=terrain.getGeometryInstanceAttributes(id);attr.color=C.ColorGeometryInstanceAttribute.toValue(color,attr.color);}
                else pendingFaces.set(id,color);
            }
        };
        const releaseRender=s.postRender.addEventListener(()=>{
            if(!terrain?.ready||!pendingFaces.size)return;
            for(const [id,color] of pendingFaces){const attr=terrain.getGeometryInstanceAttributes(id);attr.color=C.ColorGeometryInstanceAttribute.toValue(color,attr.color);}
            pendingFaces.clear();s.requestRender();
        });
        function syncObserver(){
            if(!observerSurface||!markById.has('observer'))return;
            const show=!s.globe.show||earthSurfaceVisible(v.camera.positionWC,observerSurface,observerNormal);
            markById.get('observer').show=show;
            if(labelById.has('observer'))labelById.get('observer').show=show;
        }
        function layoutLabels(){
            const entries=[],active=new Set(selection.timeObjects());
            for(const [id,label] of labelById){
                const important=id==='observer'||active.has(id);
                const wanted=markById.get(id)?.show&&(!appearance.point(id).timed||active.has(id));
                if(!wanted||!measured.has(id)){if(label.show)label.show=false;continue;}
                const p=C.SceneTransforms.worldToWindowCoordinates(s,label.position);
                if(p)entries.push({id,x:p.x,y:p.y,width:measured.get(id),height:unified?(important?26:22):(important?23:19),important});
                else if(label.show)label.show=false;
            }
            entries.sort((a,b)=>(b.id==='observer')-(a.id==='observer')||Number(b.important)-Number(a.important));
            const layout=earthLabelLayout(entries,host.clientWidth,host.clientHeight,true);
            for(const {id} of entries){
                const label=labelById.get(id),offset=layout.get(id);
                if(label.show!==!!offset)label.show=!!offset;
                if(!offset)continue;
                const [x,y]=offset,old=label.pixelOffset;
                if(old.x!==x||old.y!==y)label.pixelOffset=new C.Cartesian2(x,y);
            }
        }
        let layerMask=defaultSpatialLayers();
        const skyAllowed=()=>unified||!closeup;
        const syncGrid=()=>{if(skyShell)skyShell.show=skyAllowed()&&(unified?skyGridVisible:layerMask.horizon);};
        const refreshVisibility=active=>{
            for(const [id,p] of markById){
                const layer=layerOf(id);
                p.show=spatialObjectVisible(id,layerMask,active,layerOf)&&(skyAllowed()||layer===null||layer==='terrain');
                if(labelById.has(id))labelById.get(id).show=p.show&&(!appearance.point(id).timed||active.has(id));
            }
            for(const [id,p] of pathById){
                const layer=layerOf(id);
                p.show=spatialObjectVisible(id,layerMask,active,layerOf)&&(skyAllowed()||layer===null||layer==='terrain');
            }
            if(terrain)terrain.show=layerMask.terrain;
            syncGrid();
            if(aspectPaths)aspectPaths.show=skyAllowed();
            zodiac?.setViewVisible(skyAllowed());houses?.setViewVisible(skyAllowed());
            syncObserver();
        };
        const timePaint=(old,next)=>{
            for(const id of new Set([...old,...next])){
                const p=markById.get(id),style=appearance.point(id);
                if(p&&style.timed)p.pixelSize=next.has(id)?Math.max(style.size+5,10):style.size;
            }
            refreshVisibility(next);s.requestRender();
        };
        const selection=selectionState(model.model_sha256,ids,(old,next)=>{paint(old,false);paint(next,true);s.requestRender();},timePaint);
        const isSpatialObjectVisible=id=>ids.has(id)&&(
            markById.has(id)?markById.get(id).show:
            pathById.has(id)?pathById.get(id).show:
            faceColors.has(id)?terrain.show:false);
        const setSpatialLayers=value=>{
            const next=spatialLayerMask(value);if(!next)return false;
            if(layerMask.terrain!==next.terrain)showOverview(next.terrain);
            layerMask=next;refreshVisibility(new Set(selection.timeObjects()));s.requestRender();return true;
        };
        const pos=cart(camera.position),direction=C.Cartesian3.normalize(C.Cartesian3.subtract(cart(camera.target),pos,new C.Cartesian3()),new C.Cartesian3());
        const controller=s.screenSpaceCameraController;
        let releaseReset=null,previousInputs=true;
        const setSkyView=mode=>{
            if(!globalSky)return;
            closeup=mode!=='overview';
            controller.enableTilt=controller.enableLook=controller.enableTranslate=closeup;
            // Keep the native geographic zoom in regional modes only.
            controller.enableZoom=closeup&&!unified;
            refreshVisibility(new Set(selection.timeObjects()));
        };
        let placesRequested=false;
        const setEarthPlacesVisible=value=>{placesRequested=value===true;return placeLayer?.setVisible(s.globe.show&&placesRequested)??false;};
        const setEarthGlobeVisible=value=>{
            if(typeof value!=='boolean')return false;
            s.globe.show=value;s.globe.depthTestAgainstTerrain=value;solarDisplay?.refresh();
            placeLayer?.setVisible(value&&placesRequested);syncObserver();s.requestRender();return true;
        };
        // Fit is an explicit reset/preset, never a per-frame camera clamp.
        // Overview gestures may crop the schematic outer sphere.
        const releaseOverview=s.preUpdate.addEventListener(()=>{syncObserver();layoutLabels();});
        const resize=()=>{
            const scale=earthResolutionScale(host.clientWidth,host.clientHeight,globalThis.devicePixelRatio,unified?1.25:1);
            if(v.resolutionScale!==scale)v.resolutionScale=scale;
            v.resize();s.requestRender();
        };
        const applyCamera=()=>{
            if(locationPreview||globalSky){resize();setSkyView('overview');earthNavigation.navigate('overview',false);return;}
            v.camera.cancelFlight();
            v.camera.setView({destination:pos,orientation:{direction,up:cart(camera.up)},endTransform:C.Matrix4.IDENTITY});
        };
        const resetCamera=()=>{
            // Cesium consumes queued mouse input on the next scene update.
            // Keep the native controller disabled until that update has run.
            if(releaseReset===null)previousInputs=controller.enableInputs;
            else releaseReset();
            controller.enableInputs=false;
            applyCamera();
            releaseReset=s.postRender.addEventListener(()=>{
                releaseReset();releaseReset=null;
                try {applyCamera();}
                finally {controller.enableInputs=previousInputs;s.requestRender();}
            });
            s.requestRender();
        };
        const cancelReset=()=>{
            if(releaseReset!==null){releaseReset();releaseReset=null;controller.enableInputs=previousInputs;}
        };
        const earthView=(mode,animate=true)=>{
            cancelReset();resize();
            const ok=earthNavigation.navigate(mode,globalSky?false:animate);
            if(ok)setSkyView(mode);
            return ok;
        };
        // In the pinned 1.148.1 runtime reactToInput calls maintainInertia
        // whenever the coefficient is < 1 (even at 0). Use its exact bypass
        // sentinel: no synthetic drag survives a camera reset.
        controller.inertiaSpin=1;controller.inertiaTranslate=1;controller.inertiaZoom=1;
        const span=C.Cartesian3.distance(pos,cart(camera.target));
        controller.minimumZoomDistance=locationPreview?50:Math.min(50,Math.max(1,span/10000));
        controller.maximumZoomDistance=Math.max(span*20,globalSky?shells.zodiac*12:0,1e7);
        // Keep one zoom owner in the unified field at every scale. Native
        // pinch tilt must not run concurrently with custom pinch zoom.
        if(globalSky)releaseZoom=attachEarthOverviewZoom(C,s,controller,()=>unified||!closeup,unified);
        if(locationPreview){applyCamera();s.requestRender();}else resetCamera();
        const xyz=p=>[p.x,p.y,p.z];
        const cameraPose=()=>({position:xyz(v.camera.positionWC),direction:xyz(v.camera.directionWC),up:xyz(v.camera.upWC),regional:closeup});
        const poseVector=p=>Array.isArray(p)&&p.length===3&&p.every(Number.isFinite);
        const restoreCameraPose=raw=>{
            if(!unified||!raw||!poseVector(raw.position)||!poseVector(raw.direction)||!poseVector(raw.up)||typeof raw.regional!=='boolean')return false;
            const p=cart(raw.position),d=cart(raw.direction),u=cart(raw.up),height=C.Cartographic.fromCartesian(p)?.height;
            if(!Number.isFinite(height)||height<0||height>controller.maximumZoomDistance||Math.abs(C.Cartesian3.magnitude(d)-1)>1e-6||
                Math.abs(C.Cartesian3.magnitude(u)-1)>1e-6||Math.abs(C.Cartesian3.dot(d,u))>1e-6)return false;
            cancelReset();setSkyView(raw.regional?'local':'overview');v.camera.cancelFlight();
            v.camera.setView({destination:p,orientation:{direction:d,up:u},endTransform:C.Matrix4.IDENTITY});s.requestRender();return true;
        };
        const localSpan=unified?Math.hypot(...local.camera.position.map((x,i)=>x-local.camera.target[i])):0;
        const validOrbit=raw=>unified?regionalCameraOrbit(raw,local.camera.target,localSpan):null;
        const cameraOrbit=()=>unified?validOrbit(localCameraOrbit(xyz(v.camera.positionWC),xyz(v.camera.directionWC),enu,local.camera.target[2])):null;
        const restoreOrbit=raw=>{
            const orbit=validOrbit(raw);if(!orbit)return false;
            const p=cart(enu.worldPoint(orbit.position)),target=cart(enu.worldPoint(orbit.target));
            const direction=C.Cartesian3.normalize(C.Cartesian3.subtract(target,p,new C.Cartesian3()),new C.Cartesian3());
            let up=cart(enu.worldVector([0,0,1])),right=C.Cartesian3.cross(direction,up,new C.Cartesian3());
            if(C.Cartesian3.magnitudeSquared(right)<1e-10)right=C.Cartesian3.cross(direction,cart(enu.worldVector([0,1,0])),right);
            C.Cartesian3.normalize(right,right);up=C.Cartesian3.normalize(C.Cartesian3.cross(right,direction,up),up);
            return restoreCameraPose({position:xyz(p),direction:xyz(direction),up:xyz(up),regional:true});
        };
        const visibleSurfaceFaces=()=>{
            if(!layerMask.terrain||!surface?.faces.length)return [];
            const cam=v.camera,volume=cam.frustum.computeCullingVolume(cam.positionWC,cam.directionWC,cam.upWC);
            return [...faceBounds].filter(([,bounds])=>volume.computeVisibility(bounds)!==C.Intersect.OUTSIDE).map(([id])=>id);
        };
        const onCameraChange=(callback,gesture=()=>{})=>{
            let last=JSON.stringify(cameraPose());
            const render=s.postRender.addEventListener(()=>{const next=JSON.stringify(cameraPose());if(next!==last){last=next;callback();}});
            const start=v.camera.moveStart.addEventListener(()=>gesture(true)),end=v.camera.moveEnd.addEventListener(()=>gesture(false));
            return ()=>{render();start();end();};
        };
        return {...selection,terrainAvailable:host.dataset.reliefSource!=='unavailable',basemapReady:provider!==null,basemapStatus,earthView,hasEarthObserver:earthNavigation.hasObserver,
            earthPlacesReady:placeLayer!==null,earthPlaceCount:()=>placeLayer?.count()??0,
            earthPlaceVisibleCount:()=>placeLayer?.visibleCount()??0,
            setEarthPlacesVisible,setEarthGlobeVisible,earthGlobeVisible:()=>s.globe.show,
            setSolarSample,solarState:()=>solarDisplay?.state()??null,
            setCelestialGridVisible(value){if(typeof value!=='boolean'||!skyShell)return false;skyGridVisible=value;syncGrid();s.requestRender();return true;},
            ...(unified||locationPreview?{onCameraChange,zoomValue:earthNavigation.zoomValue,
                setZoom(value){cancelReset();return earthNavigation.setZoom(value);}}:{}),
            ...(unified?{cameraPose,restoreCameraPose,cameraOrbit,restoreOrbit,visibleSurfaceFaces,
                localSolarRayCount:()=>localRays.length/3,terrainShadowDisplay:()=>!!terrain&&s.shadowMap.enabled}:{}),
            celestialShellVisible:()=>!!skyShell?.show,observerVisible:()=>!!(previewMarker??markById.get('observer'))?.show,
            observerIcon:()=>!!(previewMarker??markById.get('observer'))?.image,
            overviewFit:()=>globalSky&&!closeup,
            overviewMinimumDistance:()=>earthOverviewFitDistance(v.camera.frustum,fitRadius,fitFraction),
            setSpatialLayers,spatialLayers:()=>({...layerMask}),isSpatialObjectVisible,
            setTerrainColors(value){
                const next=terrainColorMap(value,faceColors.keys());if(next===false)return false;
                const changed=terrainPaletteChanges(analysisColors,next,faceColors.keys()),lightChanged=!!analysisColors!==!!next;analysisColors=next;
                if(lightChanged)syncTerrainLight();
                for(const id of changed)paint(id,id===selection.selected());
                if(changed.length||lightChanged)s.requestRender();return true;
            },terrainColor:id=>analysisColors?.get(id)??null,
            terrainPaintColor(id){
                if(!terrain?.ready||!faceColors.has(id))return null;
                const rgba=terrain.getGeometryInstanceAttributes(id).color;
                return '#'+Array.from(rgba.slice(0,3),v=>v.toString(16).padStart(2,'0')).join('');
            },
            setAspectLinks(links){
                if(!aspectPaths)return false;
                const segments=visualizerActiveLinks(links,selection.timeObjects(),positions);if(segments===null)return false;
                aspectPaths.removeAll();for(const line of segments)aspectPaths.add({positions:line,width:aspectStrokeWidth,
                    material:C.Material.fromType('Color',{color:C.Color.fromCssColorString('#c084fc')})});
                s.requestRender();return true;
            },aspectLinkCount:()=>aspectPaths?.length??0,pathStrokeWidth:id=>pathById.get(id)?.width??null,setZodiacRing:b=>zodiac?.set(b)??(b===null),
            zodiacSectorCount:()=>zodiac?.count()??0,setHouseRing:b=>houses?.set(b)??(b===null),
            houseMarkerCount:()=>houses?.count()??0,...(locationPreview?{setPreviewLocation}:{}),cameraState(){return {model_sha256:model.model_sha256,frame:model.frame,
                position:xyz(v.camera.positionWC),direction:xyz(v.camera.directionWC),up:xyz(v.camera.upWC)};},
            resetCamera,project(id){const p=id==='observer'&&observerSurface?observerSurface:positions.get(id);if(!p||!isSpatialObjectVisible(id))return null;const q=C.SceneTransforms.worldToWindowCoordinates(s,p);return q?[q.x,q.y]:null;},
            pick(x,y){const pixel=new C.Cartesian2(x,y);let p=s.pick(pixel);
                if(p?.id==='solar-display')p=s.drillPick(pixel).find(hit=>hit.id!=='solar-display');
                return p&&isSpatialObjectVisible(p.id)?{model_sha256:model.model_sha256,object_id:p.id}:null;},
            resize,dispose(){selection.endSelection();releaseZoom();if(!v.isDestroyed()){releaseReset?.();releaseRender();releaseOverview();v.destroy();}if(creditContainer)creditContainer.hidden=true;delete host.dataset.basemap;delete host.dataset.basemapStatus;}};
    }catch(e){releaseZoom();v.destroy();if(creditContainer)creditContainer.hidden=true;delete host.dataset.basemap;delete host.dataset.basemapStatus;throw e;}
}
