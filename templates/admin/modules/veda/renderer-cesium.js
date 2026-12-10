// SPDX-License-Identifier: MIT
import {spatial,selectionState,visualizerActiveLinks,defaultSpatialLayers,spatialLayerMask,spatialObjectVisible,spatialLayer,terrainColorMap,terrainPaletteChanges} from './renderer-shared.js';
import {createLocationPreview,createEarthNavigation,earthDisplayShells,earthSkyProjection,earthOverviewConstraint,earthOverviewOrientation,earthOverviewFitDistance,earthResolutionScale,earthSurfaceVisible,earthLabelLayout,createObserverBillboard,spatialFontFamily,spatialLabelInk,referenceSphereLines,sphereGridStyle} from './renderer-location.js';
import {createCesiumZodiac} from './zodiac-renderer.js';
import {houseGeometry} from './house-renderer.js';
import {spatialStrokeWidth,aspectStrokeWidth} from './renderer-strokes.js';
import {loadEarthBasemap} from './earth-basemap.js';
import {loadEarthPlaces,createEarthPlaceLayer} from './earth-places.js';
import {createCesiumSolarDisplay} from './solar-display.js';
export async function visualizerCesium(C,host,model,{locationPreview=false,creditContainer,observationMode=null,observerLabel='Observer'}={}){
    const {points,ids,camera,surface,appearance}=spatial(model,'WGS84-ECEF-m');
    if(locationPreview&&(points.size||model.paths.length||surface!==null)) throw new Error('Location-only scene must be empty');
    if(C?.VERSION!=='1.148.1'||typeof C.CesiumWidget!=='function') throw new Error('Unexpected Cesium runtime');
    // Keep Cesium's native canvas/camera but never instantiate its Knockout
    // Viewer controls. The common visualizer owns the application controls.
    // Fixed local map only: no ion account, remote imagery, token or URL from a model.
    const [{provider,status:basemapStatus},places]=await Promise.all([loadEarthBasemap(C),loadEarthPlaces()]);
    C.CreditDisplay.cesiumCredit=new C.Credit('CesiumJS',true);
    const v=new C.CesiumWidget(host,{baseLayer:provider?new C.ImageryLayer(provider):false,
        creditContainer,contextOptions:{webgl:{alpha:true}},skyBox:false,skyAtmosphere:false,
        scene3DOnly:true,showRenderLoopErrors:false,shouldAnimate:false,
        useBrowserRecommendedResolution:false,
        terrainProvider:new C.EllipsoidTerrainProvider(),requestRenderMode:true,maximumRenderTimeChange:Infinity});
    try {
        const s=v.scene;v.clock.shouldAnimate=false;if(s.sun)s.sun.show=false;if(s.moon)s.moon.show=false;s.fog.enabled=false;
        s.backgroundColor=C.Color.TRANSPARENT;
        s.globe.baseColor=C.Color.fromCssColorString('#719eb4');s.globe.enableLighting=false;s.globe.depthTestAgainstTerrain=true;
        host.dataset.basemap=provider?'ready':'unavailable';host.dataset.basemapStatus=basemapStatus;
        if(creditContainer)creditContainer.hidden=false;
        const placeLayer=createEarthPlaceLayer(C,s,places,document.documentElement.lang||'en');
        // Only the global presentation projects directions outwards.
        // The source coordinates, terrain, linked identities and local ENU
        // renderer retain the original physical model without modification.
        const earthRadius=s.globe.ellipsoid.maximumRadius;
        const globalSky=!locationPreview&&observationMode!==null&&points.has('observer')&&points.has('grid-horizon-0');
        const solarDisplay=globalSky?createCesiumSolarDisplay(C,s,points,observationMode,earthRadius):null;
        const shells=earthDisplayShells(earthRadius);
        const displayPoints=globalSky?earthSkyProjection(points,earthRadius,observationMode):points;
        const cart=a=>new C.Cartesian3(...a), positions=new Map([...displayPoints].map(([id,a])=>[id,cart(a)]));
        const marks=s.primitives.add(new C.PointPrimitiveCollection());
        const earthNavigation=createEarthNavigation(C,v,globalSky?shells.zodiac:earthRadius);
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
        const measured=new Map(),measure=document.createElement('canvas').getContext('2d');
        if(measure)measure.font='600 16px '+spatialFontFamily;
        const labels=s.primitives.add(new C.LabelCollection());
        for(const [id,p] of positions){
            const style=appearance.point(id);if(id!=='observer'&&!style.marker)continue;
            const own=id==='observer'&&observerSurface!==null,position=own?observerSurface:p;
            markById.set(id,own?createObserverBillboard(C,s,position,true,id):marks.add({id,position,pixelSize:style.size,
                color:C.Color.fromCssColorString(style.color),outlineColor:C.Color.WHITE,outlineWidth:1}));
            const text=own?observerLabel:style.label;
            if(text)labelById.set(id,labels.add({id,position,text,show:!style.timed,
                font:(own||style.timed?'600 16px ':'600 13px ')+spatialFontFamily,...labelColors,
                fillColor:C.Color.fromCssColorString(own?'#9a3412':spatialLabelInk(style.color)),
                pixelOffset:new C.Cartesian2(0,own?-17:-12),verticalOrigin:C.VerticalOrigin.BOTTOM,
                ...(own?{disableDepthTestDistance:Infinity,fillColor:C.Color.fromCssColorString('#9a3412')}:{})}));
            if(text){const font=(own||style.timed?'600 16px ':'600 13px ')+spatialFontFamily;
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
        const skyShell=globalSky?s.primitives.add(new C.PolylineCollection()):null;
        if(skyShell)for(const line of referenceSphereLines([0,0,0],shells.body))
            skyShell.add({positions:line.map(cart),width:sphereGridStyle.width,material:C.Material.fromType('Color',{
                color:C.Color.fromCssColorString(sphereGridStyle.color)})});
        const aspectPaths=locationPreview?null:s.primitives.add(new C.PolylineCollection());
        const observerOrigin=points.get('observer'),zodiacEdge=points.get('grid-horizon-0');
        const zodiacOrigin=globalSky?[0,0,0]:observerOrigin;
        const zodiacRadius=globalSky?shells.zodiac:(observerOrigin&&zodiacEdge?
            Math.hypot(...zodiacEdge.map((x,i)=>x-observerOrigin[i])):null);
        const labelStyle=color=>({...labelColors,font:'600 16px '+spatialFontFamily,fillColor:C.Color.fromCssColorString(spatialLabelInk(color))});
        const zodiac=zodiacRadius?createCesiumZodiac(C,s,zodiacOrigin,zodiacRadius,undefined,labelStyle):null;
        const houses=zodiacRadius?createCesiumZodiac(C,s,zodiacOrigin,zodiacRadius,houseGeometry,labelStyle):null;
        let terrain=null;
        if(surface?.faces.length){
            const instances=surface.faces.map(f=>{
                const vertices=f.indices.map(i=>cart(surface.vertices[i]));
                const values=new Float64Array(vertices.flatMap(p=>[p.x,p.y,p.z]));
                faceColors.set(f.id,C.Color.fromCssColorString(f.color));
                positions.set(f.id,new C.Cartesian3((values[0]+values[3]+values[6])/3,(values[1]+values[4]+values[7])/3,(values[2]+values[5]+values[8])/3));
                return new C.GeometryInstance({id:f.id,geometry:new C.Geometry({
                    attributes:{position:new C.GeometryAttribute({componentDatatype:C.ComponentDatatype.DOUBLE,componentsPerAttribute:3,values})},
                    indices:new Uint16Array([0,1,2]),primitiveType:C.PrimitiveType.TRIANGLES,boundingSphere:C.BoundingSphere.fromPoints(vertices)
                }),attributes:{color:C.ColorGeometryInstanceAttribute.fromColor(faceColors.get(f.id))}});
            });
            terrain=s.primitives.add(new C.Primitive({geometryInstances:instances,asynchronous:false,
                appearance:new C.PerInstanceColorAppearance({flat:true,translucent:false,closed:false})}));
        }
        let pendingFaces=new Map(),analysisColors=null;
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
                if(p)entries.push({id,x:p.x,y:p.y,width:measured.get(id),height:important?23:19,important});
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
        const refreshVisibility=active=>{
            for(const [id,p] of markById){
                const layer=spatialLayer(id);
                p.show=spatialObjectVisible(id,layerMask,active)&&(!closeup||layer===null||layer==='terrain');
                if(labelById.has(id))labelById.get(id).show=p.show&&(!appearance.point(id).timed||active.has(id));
            }
            for(const [id,p] of pathById){
                const layer=spatialLayer(id);
                p.show=spatialObjectVisible(id,layerMask,active)&&(!closeup||layer===null||layer==='terrain');
            }
            if(terrain)terrain.show=layerMask.terrain;
            if(skyShell)skyShell.show=layerMask.horizon&&!closeup;
            if(aspectPaths)aspectPaths.show=!closeup;
            zodiac?.setViewVisible(!closeup);houses?.setViewVisible(!closeup);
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
            layerMask=next;refreshVisibility(new Set(selection.timeObjects()));s.requestRender();return true;
        };
        const pos=cart(camera.position),direction=C.Cartesian3.normalize(C.Cartesian3.subtract(cart(camera.target),pos,new C.Cartesian3()),new C.Cartesian3());
        const controller=s.screenSpaceCameraController;
        let releaseReset=null,previousInputs=true;
        const setSkyView=mode=>{
            if(!globalSky)return;
            closeup=mode!=='overview';
            controller.enableTilt=controller.enableLook=controller.enableTranslate=closeup;
            refreshVisibility(new Set(selection.timeObjects()));
        };
        let placesRequested=false;
        const setEarthPlacesVisible=value=>{placesRequested=value===true;return placeLayer?.setVisible(s.globe.show&&placesRequested)??false;};
        const setEarthGlobeVisible=value=>{
            if(typeof value!=='boolean')return false;
            s.globe.show=value;s.globe.depthTestAgainstTerrain=value;solarDisplay?.refresh();
            placeLayer?.setVisible(value&&placesRequested);syncObserver();s.requestRender();return true;
        };
        const releaseOverview=s.preUpdate.addEventListener(()=>{
            if(globalSky&&!closeup){
                const p=v.camera.positionWC,d=v.camera.directionWC;
                const fit=earthOverviewConstraint([p.x,p.y,p.z],[d.x,d.y,d.z],v.camera.frustum,shells.zodiac);
                if(fit){
                    const destination=cart(fit),longitude=Math.atan2(fit[1],fit[0])*180/Math.PI;
                    const o=earthOverviewOrientation(destination,longitude);
                    v.camera.setView({destination,orientation:{direction:cart(o.direction),up:cart(o.up)},endTransform:C.Matrix4.IDENTITY});
                }
            }
            syncObserver();layoutLabels();
        });
        const resize=()=>{
            const scale=earthResolutionScale(host.clientWidth,host.clientHeight,globalThis.devicePixelRatio);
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
        const earthView=(mode,animate=true)=>{
            if(releaseReset!==null){releaseReset();releaseReset=null;controller.enableInputs=previousInputs;}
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
        if(locationPreview){applyCamera();s.requestRender();}else resetCamera();
        const xyz=p=>[p.x,p.y,p.z];
        return {...selection,basemapReady:provider!==null,basemapStatus,earthView,hasEarthObserver:earthNavigation.hasObserver,
            earthPlacesReady:placeLayer!==null,earthPlaceCount:()=>placeLayer?.count()??0,
            earthPlaceVisibleCount:()=>placeLayer?.visibleCount()??0,
            setEarthPlacesVisible,setEarthGlobeVisible,earthGlobeVisible:()=>s.globe.show,
            setSolarSample:sample=>solarDisplay?.set(sample),solarState:()=>solarDisplay?.state()??null,
            celestialShellVisible:()=>!!skyShell?.show,observerVisible:()=>!!(previewMarker??markById.get('observer'))?.show,
            observerIcon:()=>!!(previewMarker??markById.get('observer'))?.image,
            overviewFit:()=>globalSky&&!closeup,
            overviewMinimumDistance:()=>earthOverviewFitDistance(v.camera.frustum,shells.zodiac),
            setSpatialLayers,spatialLayers:()=>({...layerMask}),isSpatialObjectVisible,
            setTerrainColors(value){
                const next=terrainColorMap(value,faceColors.keys());if(next===false)return false;
                const changed=terrainPaletteChanges(analysisColors,next,faceColors.keys());analysisColors=next;
                for(const id of changed)paint(id,id===selection.selected());
                if(changed.length)s.requestRender();return true;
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
                if(p?.id==='veda-solar-display')p=s.drillPick(pixel).find(hit=>hit.id!=='veda-solar-display');
                return p&&isSpatialObjectVisible(p.id)?{model_sha256:model.model_sha256,object_id:p.id}:null;},
            resize,dispose(){selection.endSelection();if(!v.isDestroyed()){releaseReset?.();releaseRender();releaseOverview();v.destroy();}if(creditContainer)creditContainer.hidden=true;delete host.dataset.basemap;delete host.dataset.basemapStatus;}};
    }catch(e){v.destroy();if(creditContainer)creditContainer.hidden=true;delete host.dataset.basemap;delete host.dataset.basemapStatus;throw e;}
}
