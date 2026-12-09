// SPDX-License-Identifier: MIT
import {visualizerGroupIndex,visualizerGroupSelection,visualizerTimeFrame} from '/templates/admin/assets/core/visualizer.js';
import {regionalCameraOrbit} from '../../assets/core/terrain-region-selection.js';
import {createLocationPreview} from './renderer-location.js';
import {createCesiumZodiac,createThreeZodiac} from './zodiac-renderer.js';
import {houseGeometry} from './house-renderer.js';
// Candidate display-only adapters. No vendor discovery, fetching, ACL, domain
// math, remote imagery, persistence or application activation here.
const idPattern=/^[a-z][a-z0-9_-]{0,63}$/;
const digestPattern=/^[a-f0-9]{64}$/;
const validId=v=>typeof v==='string'&&idPattern.test(v);
const validDigest=v=>typeof v==='string'&&digestPattern.test(v);
const vector=v=>{
    if(!Array.isArray(v)||v.length!==3||!v.every(x=>typeof x==='string'&&x.trim()===x&&x!==''&&Number.isFinite(Number(x))&&Math.abs(Number(x))<=1e12)) throw new Error('Invalid visualizer vector');
    return v.map(Number);
};
function spatial(model,frame){
    if(model?.format!==1||model.frame!==frame||!validDigest(model.model_sha256)||!validDigest(model.dataset_sha256)||!Array.isArray(model.points)||model.points.length>1024||!Array.isArray(model.paths)||model.paths.length>128) throw new Error('Invalid spatial model');
    const points=new Map(),ids=new Set();let vertices=0;
    for(const p of model.points){
        if(!validId(p.id)||ids.has(p.id)) throw new Error('Invalid spatial point');
        ids.add(p.id);points.set(p.id,vector(p.position));
    }
    for(const p of model.paths){
        if(!validId(p.id)||ids.has(p.id)||!Array.isArray(p.points)||p.points.length<2||p.points.some(x=>!points.has(x))) throw new Error('Invalid spatial path');
        vertices+=p.points.length;if(vertices>4096) throw new Error('Spatial path budget');ids.add(p.id);
    }
    const camera=Object.fromEntries(['position','target','up'].map(k=>[k,vector(model.camera[k])]));
    const surface=model.surface===undefined?null:surfaceModel(model.surface,frame,ids);
    const appearance=spatialAppearance(model.appearance,points,model.paths);
    // Keep auxiliary geometry in coordinate lookup but never in picking or
    // the set of objects that can be bound to the application controller.
    for(const [id,style] of appearance.points)if(!style.marker)ids.delete(id);
    return {points,ids,camera,surface,appearance};
}
function spatialAppearance(input,points,paths){
    const pm=new Map(),lm=new Map(),pathIds=new Set(paths.map(p=>p.id));
    if(input!==undefined){
        if(!Array.isArray(input.points)||input.points.length>1024||!Array.isArray(input.paths)||input.paths.length>128)throw new Error('Invalid appearance');
        for(const p of input.points){
            if(!points.has(p.id)||pm.has(p.id)||typeof p.marker!=='boolean'||typeof p.timed!=='boolean'||
                typeof p.label!=='string'||p.label.length>128||!/^#[0-9a-f]{6}$/i.test(p.color)||
                !Number.isInteger(p.size)||p.size<2||p.size>20||(!p.marker&&(p.timed||p.label)))throw new Error('Invalid point appearance');
            pm.set(p.id,p);
        }
        for(const p of input.paths){
            if(!pathIds.has(p.id)||lm.has(p.id)||!/^#[0-9a-f]{6}$/i.test(p.color)||!Number.isInteger(p.width)||p.width<1||p.width>8)throw new Error('Invalid path appearance');
            lm.set(p.id,p);
        }
    }
    return {points:pm,point:id=>pm.get(id)??{marker:true,label:'',color:'#ffa500',size:12,timed:false},
        path:id=>lm.get(id)??{color:'#00ffff',width:3}};

}
function surfaceModel(surface,frame,ids){
    if(surface?.frame!==frame||!validDigest(surface.source_sha256)||!Array.isArray(surface.vertices)||
        surface.vertices.length>4096||!Array.isArray(surface.faces)||surface.faces.length>1024)throw new Error('Invalid terrain surface');
    const vertices=surface.vertices.map(vector),faces=[];
    for(const f of surface.faces){
        const indices=[f.a,f.b,f.c];
        if(!validId(f.id)||ids.has(f.id)||!/^#[0-9a-f]{6}$/i.test(f.color)||new Set(indices).size!==3||
            indices.some(i=>!Number.isInteger(i)||i<0||i>=vertices.length))throw new Error('Invalid terrain face');
        ids.add(f.id);faces.push({id:f.id,indices,color:f.color});
    }
    return {vertices,faces};
}
function selectionState(digest,ids,paint,timePaint=()=>{}){
    let selected=null,disposed=false,active=new Set();
    return {
        scene_sha256:digest,objectIds:()=>new Set(ids),selected:()=>selected,
        setSelection(e){
            if(disposed||e?.scene_sha256!==digest||(e.selected!==null&&!ids.has(e.selected)))return false;
            if(e.selected!==selected){paint(selected,e.selected);selected=e.selected;}
            return true;
        },
        timeObjects:()=>[...active],
        setTimeObjects(e){
            if(disposed||e?.scene_sha256!==digest||!Array.isArray(e.objects)||e.objects.length>512||
                e.objects.some(id=>!ids.has(id))||new Set(e.objects).size!==e.objects.length)return false;
            const next=new Set(e.objects);timePaint(active,next);active=next;return true;
        },
        endSelection(){disposed=true;}
    };
}
// Same selection-group index as the SVG panes. The captured observation
// revision and exact renderer digest must both match; no feedback/replay.
export function visualizerVendorController(binding,panels,onChange=()=>{}){
    if(!validDigest(binding?.observation_sha256)||!Array.isArray(panels)||panels.length<1||panels.length>4)
        throw new Error('Invalid observation binding');
    const digests=panels.map(p=>p.scene_sha256),sets=panels.map(p=>p.objectIds());
    const index=visualizerGroupIndex(binding,digests,sets);
    if(!index)throw new Error('Invalid renderer binding');
    let busy=false,closed=false;
    return {
        select(panel,event){
            if(closed||busy||event?.observation_sha256!==binding.observation_sha256||!Number.isInteger(panel)||
                !sets[panel]||event.scene_sha256!==digests[panel]||(event.selected!==null&&!sets[panel].has(event.selected)))return false;
            const targets=visualizerGroupSelection(index,digests,panel,event.scene_sha256,event.selected);
            if(!targets)return false;
            busy=true;
            try{
                if(!panels[panel].setSelection(event))return false;
                for(const {panel:i,...detail} of targets)
                    if(!panels[i].setSelection(detail))return false;
                onChange({observation_sha256:binding.observation_sha256,key:index[panel].get(event.selected)?.key??null});
                return true;
            }finally{busy=false;}
        },
        dispose(){closed=true;}
    };
}
// One timeline over the existing exact-scene frame contract. Moving the
// cursor highlights existing samples only, never calculates new positions.
export function visualizerVendorTimeline(model,panels,onChange=()=>{}){
    const digests=panels.map(p=>p.scene_sha256),sets=panels.map(p=>p.objectIds());
    if(!Array.isArray(model?.frames)||model.frames.length<1||model.frames.length>512||!visualizerTimeFrame(model,0,digests))
        throw new Error('Invalid vendor timeline');
    const reverse=panels.map(()=>new Map());let previous=null;
    for(const [i,frame] of model.frames.entries()){
        if(!Number.isSafeInteger(frame.epoch)||(previous!==null&&frame.epoch<=previous)||!Array.isArray(frame.objects))throw new Error('Invalid timeline frame');
        previous=frame.epoch;
        for(const b of frame.objects){
            if(!sets[b.panel]?.has(b.object_id)||reverse[b.panel].has(b.object_id))throw new Error('Invalid timeline member');
            reverse[b.panel].set(b.object_id,i);
        }
    }
    let index=-1,closed=false;
    const setFrame=next=>{
        if(closed)return false;
        const frame=visualizerTimeFrame(model,next,digests);if(!frame)return false;
        const groups=panels.map(()=>[]);
        for(const b of frame.objects)groups[b.panel].push(b.object_id);
        for(let i=0;i<panels.length;i++)if(!panels[i].setTimeObjects({scene_sha256:digests[i],objects:groups[i]}))return false;
        index=next;onChange({index,epoch:frame.epoch});return true;
    };
    return {setFrame,index:()=>index,selectObject(panel,event){
        if(closed||event?.scene_sha256!==digests[panel])return false;
        const i=reverse[panel]?.get(event.selected);return i===undefined?false:setFrame(i);
    },dispose(){closed=true;}};
}
// Connect only existing points from the currently active time frame.
export function visualizerActiveLinks(links,active,positions){
    if(!Array.isArray(links)||links.length>45)return null;
    const ids=new Set(active),seen=new Set(),out=[];
    for(const link of links){
        if(!link||typeof link.a!=='string'||typeof link.b!=='string')return null;
        const {a,b}=link,key=[a,b].sort().join(':');
        if(a===b||!ids.has(a)||!ids.has(b)||!positions.has(a)||!positions.has(b)||seen.has(key))return null;
        seen.add(key);out.push([positions.get(a),positions.get(b)]);
    }
    return out;
}
export function visualizerCesium(C,host,model,{locationPreview=false}={}){
    const {points,ids,camera,surface,appearance}=spatial(model,'WGS84-ECEF-m');
    if(locationPreview&&(points.size||model.paths.length||surface!==null)) throw new Error('Location-only scene must be empty');
    if(C?.VERSION!=='1.148.1'||typeof C.CesiumWidget!=='function') throw new Error('Unexpected Cesium runtime');
    // Keep Cesium's native canvas/camera but never instantiate its Knockout
    // Viewer controls. The common visualizer owns the application controls.
    const v=new C.CesiumWidget(host,{baseLayer:false,skyBox:false,skyAtmosphere:false,
        scene3DOnly:true,showRenderLoopErrors:false,shouldAnimate:false,
        terrainProvider:new C.EllipsoidTerrainProvider(),requestRenderMode:true,maximumRenderTimeChange:Infinity});
    try {
        const s=v.scene;v.clock.shouldAnimate=false;if(s.sun)s.sun.show=false;if(s.moon)s.moon.show=false;s.fog.enabled=false;
        s.globe.baseColor=C.Color.fromCssColorString('#344d62');s.globe.enableLighting=false;s.globe.depthTestAgainstTerrain=true;
        const cart=a=>new C.Cartesian3(...a), positions=new Map([...points].map(([id,a])=>[id,cart(a)]));
        const marks=s.primitives.add(new C.PointPrimitiveCollection());
        const setPreviewLocation=locationPreview?createLocationPreview(C,v,marks):null;
        const markById=new Map(),pathById=new Map(),faceColors=new Map(),labelById=new Map();
        const labels=s.primitives.add(new C.LabelCollection());
        for(const [id,p] of positions){
            const style=appearance.point(id);if(!style.marker)continue;
            markById.set(id,marks.add({id,position:p,pixelSize:style.size,color:C.Color.fromCssColorString(style.color),outlineColor:C.Color.WHITE,outlineWidth:1}));
            if(style.label)labelById.set(id,labels.add({id,position:p,text:style.label,show:!style.timed,font:'14px sans-serif',
                fillColor:C.Color.WHITE,outlineColor:C.Color.BLACK,outlineWidth:3,style:C.LabelStyle.FILL_AND_OUTLINE,
                pixelOffset:new C.Cartesian2(0,-12),verticalOrigin:C.VerticalOrigin.BOTTOM}));
        }
        const paths=s.primitives.add(new C.PolylineCollection());
        for(const p of model.paths){
            const style=appearance.path(p.id);
            pathById.set(p.id,paths.add({id:p.id,positions:p.points.map(id=>positions.get(id)),width:style.width,material:C.Material.fromType('Color',{color:C.Color.fromCssColorString(style.color)})}));
        }
        const aspectPaths=locationPreview?null:s.primitives.add(new C.PolylineCollection());
        const zodiacOrigin=points.get('observer'),zodiacEdge=points.get('grid-horizon-0');
        const zodiac=zodiacOrigin&&zodiacEdge?createCesiumZodiac(C,s,zodiacOrigin,
            Math.hypot(...zodiacEdge.map((x,i)=>x-zodiacOrigin[i]))):null;
        const houses=zodiacOrigin&&zodiacEdge?createCesiumZodiac(C,s,zodiacOrigin,
            Math.hypot(...zodiacEdge.map((x,i)=>x-zodiacOrigin[i])),houseGeometry):null;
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
        let pendingFaces=new Map();
        const paint=(id,active)=>{
            if(id===null)return;
            if(markById.has(id))markById.get(id).color=active?C.Color.YELLOW:C.Color.fromCssColorString(appearance.point(id).color);
            if(pathById.has(id))pathById.get(id).material.uniforms.color=active?C.Color.YELLOW:C.Color.fromCssColorString(appearance.path(id).color);
            if(faceColors.has(id)){
                const color=active?C.Color.YELLOW:faceColors.get(id);
                if(terrain.ready){const attr=terrain.getGeometryInstanceAttributes(id);attr.color=C.ColorGeometryInstanceAttribute.toValue(color,attr.color);}
                else pendingFaces.set(id,color);
            }
        };
        const releaseRender=s.postRender.addEventListener(()=>{
            if(!terrain?.ready||!pendingFaces.size)return;
            for(const [id,color] of pendingFaces){const attr=terrain.getGeometryInstanceAttributes(id);attr.color=C.ColorGeometryInstanceAttribute.toValue(color,attr.color);}
            pendingFaces.clear();s.requestRender();
        });
        const timePaint=(old,next)=>{
            for(const id of new Set([...old,...next])){
                const p=markById.get(id),style=appearance.point(id);
                if(p&&style.timed){p.pixelSize=next.has(id)?Math.max(style.size+5,10):style.size;
                    if(labelById.has(id))labelById.get(id).show=next.has(id);}
            }s.requestRender();
        };
        const selection=selectionState(model.model_sha256,ids,(old,next)=>{paint(old,false);paint(next,true);s.requestRender();},timePaint);
        const pos=cart(camera.position),direction=C.Cartesian3.normalize(C.Cartesian3.subtract(cart(camera.target),pos,new C.Cartesian3()),new C.Cartesian3());
        const controller=s.screenSpaceCameraController;
        let releaseReset=null,previousInputs=true;
        const applyCamera=()=>{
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
        // In the pinned 1.148.1 runtime reactToInput calls maintainInertia
        // whenever the coefficient is < 1 (even at 0). Use its exact bypass
        // sentinel: no synthetic drag survives a camera reset.
        controller.inertiaSpin=1;controller.inertiaTranslate=1;controller.inertiaZoom=1;
        const span=C.Cartesian3.distance(pos,cart(camera.target));
        controller.minimumZoomDistance=Math.max(1,span/10000);
        controller.maximumZoomDistance=Math.max(span*20,1e7);
        if(locationPreview){applyCamera();s.requestRender();}else resetCamera();
        const xyz=p=>[p.x,p.y,p.z];
        return {...selection,setAspectLinks(links){
                if(!aspectPaths)return false;
                const segments=visualizerActiveLinks(links,selection.timeObjects(),positions);if(segments===null)return false;
                aspectPaths.removeAll();for(const line of segments)aspectPaths.add({positions:line,width:2,
                    material:C.Material.fromType('Color',{color:C.Color.fromCssColorString('#c084fc')})});
                s.requestRender();return true;
            },aspectLinkCount:()=>aspectPaths?.length??0,setZodiacRing:b=>zodiac?.set(b)??(b===null),
            zodiacSectorCount:()=>zodiac?.count()??0,setHouseRing:b=>houses?.set(b)??(b===null),
            houseMarkerCount:()=>houses?.count()??0,...(locationPreview?{setPreviewLocation}:{}),cameraState(){return {model_sha256:model.model_sha256,frame:model.frame,
                position:xyz(v.camera.positionWC),direction:xyz(v.camera.directionWC),up:xyz(v.camera.upWC)};},
            resetCamera,project(id){const p=positions.get(id);if(!p||!ids.has(id))return null;const q=C.SceneTransforms.worldToWindowCoordinates(s,p);return q?[q.x,q.y]:null;},
            pick(x,y){const p=s.pick(new C.Cartesian2(x,y));return p&&ids.has(p.id)?{model_sha256:model.model_sha256,object_id:p.id}:null;},
            resize(){v.resize();s.requestRender();},dispose(){selection.endSelection();if(!v.isDestroyed()){releaseReset?.();releaseRender();v.destroy();}}};
    }catch(e){v.destroy();throw e;}
}
export function visualizerThree(T,host,model,OrbitControls){
    const {points,ids,camera,surface,appearance}=spatial(model,'local-ENU-m');
    if(T?.REVISION!=='187'||typeof OrbitControls!=='function') throw new Error('Unexpected Three/OrbitControls runtime');
    // ENU -> right-handed Y-up display coordinates; never mutate the source.
    const enu=a=>new T.Vector3(a[0],a[2],-a[1]);
    const renderer=new T.WebGLRenderer({antialias:true}),scene=new T.Scene();
    const positions=new Map([...points].map(([id,a])=>[id,enu(a)]));
    // A translucent visual sphere at the actual model's schematic radius.
    // It is neither a physical celestial distance nor a selectable object.
    let sphereMaterial=null;
    const radius=positions.get('grid-horizon-0')?.length();
    if(Number.isFinite(radius)&&radius>0) {
        sphereMaterial=new T.MeshBasicMaterial({color:0x7295b9,wireframe:true,transparent:true,opacity:.08,depthWrite:false});
        const shell=new T.Mesh(new T.SphereGeometry(radius,36,18),sphereMaterial);
        shell.raycast=()=>{};scene.add(shell);
    }
    const eye=enu(camera.position),target=enu(camera.target),distance=eye.distanceTo(target);
    const surfacePositions=surface?.vertices.map(enu)??[];
    const far=Math.max(1,distance,...[...positions.values(),...surfacePositions].map(p=>p.distanceTo(eye)))*4;
    // Camera motion is display-only. Retain the source coordinates and
    // widen the clipping budget for the bounded orbit/zoom/pan domain.
    const cam=new T.PerspectiveCamera(45,1,Math.max(0.0001,distance/100000),Math.max(far,distance*24));
    cam.position.copy(eye);cam.up.copy(enu(camera.up).normalize());cam.lookAt(target);
    const g=new T.SphereGeometry(Math.max(0.01,distance*0.012),12,8);
    const materials=new Map(),lineMaterials=new Map(),labelMaterials=new Map();
    const materialFor=(color,line=false)=>{
        const cache=line?lineMaterials:materials;
        if(!cache.has(color))cache.set(color,line?new T.LineBasicMaterial({color}):new T.MeshBasicMaterial({color}));
        return cache.get(color);
    };
    const labelMaterial=text=>{
        if(!labelMaterials.has(text)){
            const canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');
            ctx.font='24px sans-serif';canvas.width=Math.ceil(ctx.measureText(text).width)+16;canvas.height=34;
            ctx.font='24px sans-serif';ctx.fillStyle='rgba(15,23,42,0.82)';ctx.fillRect(0,0,canvas.width,canvas.height);
            ctx.fillStyle='#ffffff';ctx.textBaseline='middle';ctx.fillText(text,8,17);
            const texture=new T.CanvasTexture(canvas);texture.colorSpace=T.SRGBColorSpace;
            labelMaterials.set(text,{material:new T.SpriteMaterial({map:texture,transparent:true,depthTest:true,depthWrite:false}),aspect:canvas.width/canvas.height});
        }
        return labelMaterials.get(text);
    };
    const markById=new Map(),pathById=new Map(),labelById=new Map();
    const marked=materialFor('#ffff00'),markedPath=materialFor('#ffff00',true);
    for(const [id,p] of positions){
        const style=appearance.point(id);if(!style.marker)continue;
        const m=new T.Mesh(g,materialFor(style.color));m.position.copy(p);m.scale.setScalar(style.size/12);m.userData.id=id;scene.add(m);markById.set(id,m);
        if(style.label){
            const label=labelMaterial(style.label),sprite=new T.Sprite(label.material);
            sprite.position.copy(p);sprite.position.y+=distance*.018;
            sprite.scale.set(distance*.035*label.aspect,distance*.035,1);sprite.visible=!style.timed;
            sprite.raycast=()=>{};scene.add(sprite);labelById.set(id,sprite);
        }
    }
    for(const p of model.paths){
        const line=new T.Line(new T.BufferGeometry().setFromPoints(p.points.map(id=>positions.get(id))),materialFor(appearance.path(p.id).color,true));
        line.userData.id=p.id;scene.add(line);pathById.set(p.id,line);
    }
    const aspectLines=new T.LineSegments(new T.BufferGeometry(),materialFor('#c084fc',true));
    aspectLines.visible=false;aspectLines.raycast=()=>{};scene.add(aspectLines);
    let terrain=null,terrainMaterial=null,faceIds=[],faceIndex=new Map(),faceColors=[];
    let solarLight=null,lightCenter=null,lightExtent=0;
    if(surface?.faces.length){
        const xyz=[],rgb=[];
        surface.faces.forEach((f,i)=>{
            const vs=f.indices.map(j=>surfacePositions[j]),color=new T.Color(f.color);
            positions.set(f.id,new T.Vector3().add(vs[0]).add(vs[1]).add(vs[2]).multiplyScalar(1/3));
            faceIds.push(f.id);faceIndex.set(f.id,i);faceColors.push(color);
            for(const p of vs){xyz.push(p.x,p.y,p.z);rgb.push(color.r,color.g,color.b);}
        });
        const geometry=new T.BufferGeometry();
        geometry.setAttribute('position',new T.Float32BufferAttribute(xyz,3));
        geometry.setAttribute('color',new T.Float32BufferAttribute(rgb,3));
        geometry.computeVertexNormals();geometry.computeBoundingSphere();
        terrainMaterial=new T.MeshLambertMaterial({vertexColors:true,side:T.DoubleSide});
        terrain=new T.Mesh(geometry,terrainMaterial);scene.add(terrain);
        // Display-only shadows on this reviewed, possibly decimated mesh.
        // Astronomy remains the authority for sampled visibility/daylight.
        lightCenter=geometry.boundingSphere.center.clone();
        lightExtent=Math.max(1,geometry.boundingSphere.radius);
        renderer.shadowMap.enabled=true;renderer.shadowMap.type=T.PCFShadowMap;
        terrain.castShadow=true;terrain.receiveShadow=true;
        scene.add(new T.AmbientLight(0xffffff,.48));
        solarLight=new T.DirectionalLight(0xffedc9,0);
        solarLight.castShadow=true;solarLight.shadow.mapSize.set(1024,1024);
        const sc=solarLight.shadow.camera;
        sc.left=-lightExtent;sc.right=lightExtent;sc.top=lightExtent;sc.bottom=-lightExtent;
        sc.near=Math.max(.001,lightExtent*.01);sc.far=lightExtent*7;sc.updateProjectionMatrix();
        solarLight.shadow.bias=-.0001;solarLight.shadow.normalBias=lightExtent*.00001;
        solarLight.target.position.copy(lightCenter);scene.add(solarLight,solarLight.target);
    }
    const paint=(id,active)=>{
        if(markById.has(id))markById.get(id).material=active?marked:materialFor(appearance.point(id).color);
        if(pathById.has(id))pathById.get(id).material=active?markedPath:materialFor(appearance.path(id).color,true);
        if(faceIndex.has(id)){
            const i=faceIndex.get(id),c=active?new T.Color(0xffff00):faceColors[i],attr=terrain.geometry.getAttribute('color');
            for(let j=0;j<3;j++)attr.setXYZ(3*i+j,c.r,c.g,c.b);
            attr.needsUpdate=true;
        }
    };
    const timePaint=(old,next)=>{
        for(const id of new Set([...old,...next])){
            const m=markById.get(id),style=appearance.point(id);
            if(m&&style.timed){m.scale.setScalar((next.has(id)?Math.max(style.size+5,10):style.size)/12);
                if(labelById.has(id))labelById.get(id).visible=next.has(id);}
        }renderer.render(scene,cam);
    };
    const selection=selectionState(model.model_sha256,ids,(old,next)=>{paint(old,false);paint(next,true);renderer.render(scene,cam);},timePaint);
    host.append(renderer.domElement);
    function resize(){const w=host.clientWidth,h=host.clientHeight;cam.aspect=w/Math.max(1,h);cam.updateProjectionMatrix();renderer.setSize(w,h);renderer.render(scene,cam);}
    const render=()=>{cam.updateMatrixWorld();renderer.render(scene,cam);};
    const controls=new OrbitControls(cam,renderer.domElement);
    controls.target.copy(target);controls.cursor.copy(target);
    controls.enableDamping=false;controls.enablePan=true;controls.autoRotate=false;
    controls.minDistance=Math.max(0.001,distance/100);controls.maxDistance=distance*8;
    controls.maxTargetRadius=distance*2;controls.update();controls.saveState();
    controls.addEventListener('change',render);
    resize();const ray=new T.Raycaster();
    const zodiacOrigin=points.get('observer'),zodiacEdge=points.get('grid-horizon-0');
    const zodiac=zodiacOrigin&&zodiacEdge?createThreeZodiac(T,scene,zodiacOrigin,
        Math.hypot(...zodiacEdge.map((x,i)=>x-zodiacOrigin[i])),enu,materialFor,labelMaterial,distance,render):null;
    const houses=zodiacOrigin&&zodiacEdge?createThreeZodiac(T,scene,zodiacOrigin,
        Math.hypot(...zodiacEdge.map((x,i)=>x-zodiacOrigin[i])),enu,materialFor,labelMaterial,distance,render,houseGeometry):null;
    const inverse=p=>[p.x,-p.z,p.y];
    return {...selection,cameraState(){cam.updateMatrixWorld();return {model_sha256:model.model_sha256,frame:model.frame,
            position:inverse(cam.position),direction:inverse(cam.getWorldDirection(new T.Vector3())),up:inverse(new T.Vector3(0,1,0).applyQuaternion(cam.quaternion))};},
        setAspectLinks(links){
            const segments=visualizerActiveLinks(links,selection.timeObjects(),positions);if(segments===null)return false;
            aspectLines.geometry.dispose();aspectLines.geometry=new T.BufferGeometry().setFromPoints(segments.flat());
            aspectLines.visible=segments.length>0;render();return true;
        },
        aspectLinkCount:()=>aspectLines.geometry.getAttribute('position')?.count/2||0,
        setZodiacRing:b=>zodiac?.set(b)??(b===null),zodiacSectorCount:()=>zodiac?.count()??0,setHouseRing:b=>houses?.set(b)??(b===null),
        houseMarkerCount:()=>houses?.count()??0,
        setSolarSample(sample){
            if(!solarLight)return;
            const p=sample?.body==='sun'?positions.get(sample.object_id):null;
            const above=p&&Number.isFinite(Number(sample.altitude_degrees))&&Number(sample.altitude_degrees)>0;
            solarLight.intensity=above?1.8:0;
            if(above){
                solarLight.position.copy(lightCenter).addScaledVector(p.clone().normalize(),lightExtent*3);
                solarLight.target.updateMatrixWorld();
            }
            render();
        },
        cameraOrbit(){return {position:inverse(cam.position),target:inverse(controls.target)};},
        restoreOrbit(raw){
            const orbit=regionalCameraOrbit(raw,inverse(target),distance);if(!orbit)return false;
            cam.position.copy(enu(orbit.position));controls.target.copy(enu(orbit.target));controls.update();render();return true;
        },
        onCameraChange(callback,gesture=()=>{}){
            const start=()=>gesture(true),end=()=>gesture(false);
            controls.addEventListener('change',callback);controls.addEventListener('start',start);controls.addEventListener('end',end);
            return ()=>{controls.removeEventListener('change',callback);controls.removeEventListener('start',start);controls.removeEventListener('end',end);};
        },
        visibleSurfaceFaces(){
            if(!surface?.faces.length)return [];
            cam.updateMatrixWorld();
            const frustum=new T.Frustum().setFromProjectionMatrix(new T.Matrix4().multiplyMatrices(cam.projectionMatrix,cam.matrixWorldInverse));
            const box=new T.Box3();
            return surface.faces.filter(f=>frustum.intersectsBox(box.setFromPoints(f.indices.map(j=>surfacePositions[j])))).map(f=>f.id);
        },
        resetCamera(){controls.reset();render();},project(id){const p=positions.get(id);if(!p||!ids.has(id))return null;const q=p.clone().project(cam);return [(q.x+1)*host.clientWidth/2,(1-q.y)*host.clientHeight/2];},
        pick(x,y){ray.setFromCamera(new T.Vector2(2*x/host.clientWidth-1,1-2*y/host.clientHeight),cam);
            for(const hit of ray.intersectObjects(scene.children,false)){
                const id=hit.object===terrain?faceIds[hit.faceIndex]:hit.object.userData.id;
                if(ids.has(id))return {model_sha256:model.model_sha256,object_id:id};
            }return null;},
        resize,dispose(){selection.endSelection();zodiac?.dispose();houses?.dispose();controls.removeEventListener('change',render);controls.dispose();for(const o of scene.children)if((o.isMesh||o.isLine)&&o.geometry!==g)o.geometry.dispose();g.dispose();for(const m of [...materials.values(),...lineMaterials.values()])m.dispose();for(const v of labelMaterials.values()){v.material.map.dispose();v.material.dispose();}terrainMaterial?.dispose();sphereMaterial?.dispose();solarLight?.shadow.dispose();renderer.dispose();renderer.domElement.remove();}};
}
export function visualizerECharts(E,host,model,onSelect=()=>{},locale='EN',numberLocale='en'){
    if(E.version!=='6.1.0'||model?.format!==1||!['line','scatter'].includes(model.kind)||!validDigest(model.scene_sha256)||!validDigest(model.dataset_sha256)) throw new Error('Invalid chart model');
    const known=new Map();let total=0;
    const series=model.series.map((s,i)=>{
        if(!/^#[a-f0-9]{6}$/i.test(s.color)) throw new Error('Invalid chart color');
        total+=s.points.length;if(total>850)throw new Error('Chart budget');
        return {type:model.kind,name:s.label,connectNulls:false,showSymbol:true,itemStyle:{color:s.color},lineStyle:{color:s.color},
            data:s.points.map((p,j)=>{
                if(p.object_id===null)return [p.x===null?null:Number(p.x),null];
                if(!validId(p.object_id)||known.has(p.object_id)||p.x===null||p.y===null||!Number.isFinite(Number(p.x))||!Number.isFinite(Number(p.y)))throw new Error('Invalid chart point');
                known.set(p.object_id,[i,j]);return {id:p.object_id,value:[Number(p.x),Number(p.y)]};
            })};
    });
    const numberFormat=new Intl.NumberFormat(numberLocale,{maximumFractionDigits:6});
    const axis=b=>({type:'value',min:Number(b.min),max:Number(b.max),axisLabel:{formatter:v=>numberFormat.format(v)}});
    const chart=E.init(host,null,{renderer:'canvas',locale});
    chart.setOption({animation:false,title:{text:model.title},tooltip:{show:false},xAxis:{...axis(model.x_bounds),name:model.x_label},yAxis:axis(model.y_bounds),
        dataZoom:[{type:'inside',xAxisIndex:0}],series});
    chart.on('click',e=>{const id=e.data?.id,where=known.get(id);if(where&&where[0]===e.seriesIndex&&where[1]===e.dataIndex)onSelect({scene_sha256:model.scene_sha256,object_id:id});});
    const selection=selectionState(model.scene_sha256,new Set(known.keys()),(old,next)=>{
        for(const [id,type] of [[old,'downplay'],[next,'highlight']]){
            const where=known.get(id);if(where)chart.dispatchAction({type,seriesIndex:where[0],dataIndex:where[1]},{silent:true});
        }
    },(old,next)=>{
        const values=new Set([...next].map(id=>{const [i,j]=known.get(id);return series[i].data[j].value[0];}));
        chart.setOption({series:[{markLine:{silent:true,animation:false,symbol:'none',label:{show:false},
            lineStyle:{color:'#64748b',width:2},data:[...values].map(xAxis=>({xAxis}))}}]});
    });
    return {...selection,project(id){const where=known.get(id);if(!where)return null;return chart.convertToPixel({seriesIndex:where[0]},series[where[0]].data[where[1]].value);},
        resize(){chart.resize();},dispose(){selection.endSelection();chart.dispose();}};
}
