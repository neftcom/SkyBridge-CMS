// SPDX-License-Identifier: MIT
import {spatial,selectionState,visualizerActiveLinks,defaultSpatialLayers,spatialLayerMask,spatialObjectVisible,terrainColorMap,terrainPaletteChanges} from './renderer-shared.js';
import {regionalCameraOrbit} from '../../assets/core/terrain-region-selection.js';
import {createThreeZodiac} from './zodiac-renderer.js';
import {houseGeometry} from './house-renderer.js';
import {observerIconCanvas,observerIconHit,earthLabelLayout,earthResolutionScale,spatialFontFamily,spatialLabelInk,referenceSphereLines,sphereGridStyle} from './renderer-location.js';
import {createThreeStrokes,polylineSegments,spatialStrokeWidth,aspectStrokeWidth} from './renderer-strokes.js';
import {solarDirection,localSolarGeometry} from './solar-display.js';
export function visualizerThree(T,host,model,OrbitControls,observerLabel='Observer'){
    const {points,ids,camera,surface,appearance,layerOf}=spatial(model,'local-ENU-m');
    if(T?.REVISION!=='187'||typeof OrbitControls!=='function') throw new Error('Unexpected Three/OrbitControls runtime');
    // ENU -> right-handed Y-up display coordinates; never mutate the source.
    const enu=a=>new T.Vector3(a[0],a[2],-a[1]);
    const renderer=new T.WebGLRenderer({antialias:true,alpha:true}),scene=new T.Scene();
    renderer.setClearColor(0x000000,0);
    const positions=new Map([...points].map(([id,a])=>[id,enu(a)]));
    // A shared reference grid at the actual model's schematic radius.
    // It is neither a physical celestial distance nor a selectable object.
    const sphereOrigin=points.get('observer'),sphereEdge=points.get('grid-horizon-0');
    const radius=sphereOrigin&&sphereEdge?Math.hypot(...sphereEdge.map((v,i)=>v-sphereOrigin[i])):0;
    const eye=enu(camera.position),target=enu(camera.target),distance=eye.distanceTo(target);
    const surfacePositions=surface?.vertices.map(enu)??[];
    const far=Math.max(1,distance,...[...positions.values(),...surfacePositions].map(p=>p.distanceTo(eye)))*4;
    // Camera motion is display-only. Retain the source coordinates and
    // widen the clipping budget for the bounded orbit/zoom/pan domain.
    const cam=new T.PerspectiveCamera(45,1,Math.max(0.0001,distance/100000),Math.max(far,distance*24));
    cam.position.copy(eye);cam.up.copy(enu(camera.up).normalize());cam.lookAt(target);
    const g=new T.SphereGeometry(Math.max(0.01,distance*0.012),12,8);
    const strokes=createThreeStrokes(T,cam),materials=new Map(),labelMaterials=new Map();
    const grid=referenceSphereLines(sphereOrigin,radius);
    const shell=grid.length?strokes.create(grid.flatMap(line=>polylineSegments(line.map(enu))),sphereGridStyle.color,sphereGridStyle.width):null;
    if(shell)scene.add(shell.mesh);
    const materialFor=color=>{
        if(!materials.has(color))materials.set(color,new T.MeshBasicMaterial({color}));
        return materials.get(color);
    };
    const labelMaterial=(text,color='#243746')=>{
        const ink=spatialLabelInk(color),key=text+'\0'+ink;
        if(!labelMaterials.has(key)){
            const canvas=document.createElement('canvas'),ctx=canvas.getContext('2d'),font='600 48px '+spatialFontFamily;
            ctx.font=font;const metrics=ctx.measureText(text);
            const left=Math.max(0,metrics.actualBoundingBoxLeft??0),right=Math.max(metrics.width,metrics.actualBoundingBoxRight??0);
            canvas.width=Math.ceil(left+right)+24;canvas.height=84;
            ctx.font=font;ctx.textBaseline='alphabetic';ctx.lineJoin='round';ctx.lineWidth=7;
            ctx.strokeStyle='#fff';ctx.fillStyle=ink;
            const x=12+left,y=42+((metrics.actualBoundingBoxAscent??38)-(metrics.actualBoundingBoxDescent??10))/2;
            ctx.strokeText(text,x,y);ctx.fillText(text,x,y);
            const texture=new T.CanvasTexture(canvas);texture.colorSpace=T.SRGBColorSpace;
            labelMaterials.set(key,{material:new T.SpriteMaterial({map:texture,transparent:true,depthTest:false,depthWrite:false,sizeAttenuation:false}),aspect:canvas.width/canvas.height});
        }
        return labelMaterials.get(key);
    };
    const markById=new Map(),pathById=new Map(),labelById=new Map();
    const marked=materialFor('#ffff00');
    let observerMaterial=null,observerTexture=null,observerPixels=null;
    for(const [id,p] of positions){
        const style=appearance.point(id);if(id!=='observer'&&!style.marker)continue;
        let m;
        if(id==='observer'){
            const icon=observerIconCanvas();
            observerPixels=icon.getContext('2d').getImageData(0,0,icon.width,icon.height);
            observerTexture=new T.CanvasTexture(icon);observerTexture.colorSpace=T.SRGBColorSpace;
            observerMaterial=new T.SpriteMaterial({map:observerTexture,transparent:true,depthTest:false,depthWrite:false,sizeAttenuation:false});
            m=new T.Sprite(observerMaterial);m.center.set(.5,0);m.scale.set(.034,.044,1);m.renderOrder=100;
        }else {m=new T.Mesh(g,materialFor(style.color));m.scale.setScalar(style.size/12);}
        m.position.copy(p);m.userData.id=id;scene.add(m);markById.set(id,m);
        const text=id==='observer'?'':style.label;
        if(text){
            const label=labelMaterial(text,id==='observer'?'#9a3412':style.color),sprite=new T.Sprite(label.material);
            sprite.position.copy(p);sprite.userData.labelAspect=label.aspect;sprite.userData.labelId=id;
            sprite.center.set(.5,-.4);sprite.renderOrder=id==='observer'?101:90;sprite.visible=!style.timed;
            sprite.raycast=()=>{};scene.add(sprite);labelById.set(id,sprite);
        }
    }
    for(const p of model.paths){
        const style=appearance.path(p.id),line=strokes.create(polylineSegments(p.points.map(id=>positions.get(id))),style.color,spatialStrokeWidth(style.width));
        scene.add(line.mesh);pathById.set(p.id,line);
    }
    let activeLinks=[];
    const aspectLines=strokes.create([],'#c084fc',aspectStrokeWidth);
    aspectLines.mesh.visible=false;scene.add(aspectLines.mesh);
    let terrain=null,terrainMaterial=null,analysisMaterial=null,analysisColors=null,faceIds=[],faceIndex=new Map(),faceColors=[];
    let solarLight=null,ambientLight=null,lightCenter=null,lightExtent=0;
    const solarRay=radius>0?strokes.create([],'#efaa43',2.5):null;
    if(solarRay){solarRay.mesh.visible=false;scene.add(solarRay.mesh);}
    let solarState={active:false,epoch:null,direction:null,rays:0,shadows:false};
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
        ambientLight=new T.AmbientLight(0xffffff,1);scene.add(ambientLight);
        solarLight=new T.DirectionalLight(0xffedc9,0);
        solarLight.castShadow=true;solarLight.shadow.mapSize.set(1024,1024);
        const sc=solarLight.shadow.camera;
        sc.left=-lightExtent;sc.right=lightExtent;sc.top=lightExtent;sc.bottom=-lightExtent;
        sc.near=Math.max(.001,lightExtent*.01);sc.far=lightExtent*7;sc.updateProjectionMatrix();
        solarLight.shadow.bias=-.0001;solarLight.shadow.normalBias=lightExtent*.00001;
        solarLight.target.position.copy(lightCenter);scene.add(solarLight,solarLight.target);
    }
    const paint=(id,active)=>{
        if(id==='observer'&&observerMaterial)observerMaterial.color.set(active?'#ffe075':'#ffffff');
        else if(markById.has(id))markById.get(id).material=active?marked:materialFor(appearance.point(id).color);
        if(pathById.has(id)){const style=appearance.path(id);pathById.get(id).style(active?'#ffff00':style.color,spatialStrokeWidth(style.width,active));}
        if(faceIndex.has(id)){
            const i=faceIndex.get(id),c=active?new T.Color(0xffff00):analysisColors?new T.Color(analysisColors.get(id)):faceColors[i],attr=terrain.geometry.getAttribute('color');
            for(let j=0;j<3;j++)attr.setXYZ(3*i+j,c.r,c.g,c.b);
            attr.needsUpdate=true;
        }
    };
    let layerMask=defaultSpatialLayers(),labelEpoch=new Set();
    const refreshVisibility=active=>{
        labelEpoch=active;
        for(const [id,m] of markById){
            m.visible=spatialObjectVisible(id,layerMask,active,layerOf);
            if(labelById.has(id))labelById.get(id).visible=m.visible&&(!appearance.point(id).timed||active.has(id));
        }
        for(const [id,p] of pathById)p.mesh.visible=spatialObjectVisible(id,layerMask,active,layerOf);
        if(terrain)terrain.visible=layerMask.terrain;
        if(shell)shell.mesh.visible=layerMask.horizon;
    };
    const timePaint=(old,next)=>{
        for(const id of new Set([...old,...next])){
            const m=markById.get(id),style=appearance.point(id);
            if(m&&style.timed)m.scale.setScalar((next.has(id)?Math.max(style.size+5,10):style.size)/12);
        }
        refreshVisibility(next);render();
    };
    const selection=selectionState(model.model_sha256,ids,(old,next)=>{paint(old,false);paint(next,true);render();},timePaint);
    const isSpatialObjectVisible=id=>ids.has(id)&&(
        markById.has(id)?markById.get(id).visible:
        pathById.has(id)?pathById.get(id).mesh.visible:
        faceIndex.has(id)?terrain.visible:false);
    const setSpatialLayers=value=>{
        const next=spatialLayerMask(value);if(!next)return false;
        layerMask=next;refreshVisibility(new Set(selection.timeObjects()));render();return true;
    };
    host.append(renderer.domElement);
    function resize(){const w=host.clientWidth,h=host.clientHeight;cam.aspect=w/Math.max(1,h);cam.updateProjectionMatrix();
        const dpr=globalThis.devicePixelRatio||1;renderer.setPixelRatio(dpr*earthResolutionScale(w,h,dpr));renderer.setSize(w,h);strokes.resize(w,h);render();}
    const render=()=>{
        cam.updateMatrixWorld();
        const w=host.clientWidth,h=host.clientHeight;
        if(w<=0||h<=0)return;
        const unit=2*Math.tan(cam.fov*Math.PI/360)/h,marker=markById.get('observer');
        if(marker)marker.scale.set(28*unit,36*unit,1);
        const entries=[],sprites=new Map();
        const active=labelEpoch;
        // Restore intended point visibility before layout; hiding text never hides its marker.
        for(const [id,sprite] of labelById){
            const style=appearance.point(id);
            sprite.visible=markById.get(id)?.visible===true&&(!style.timed||active.has(id));
        }
        scene.traverse(sprite=>{
            const aspect=sprite.userData?.labelAspect;if(!aspect)return;
            const id=sprite.userData.labelId??sprite.uuid,important=id==='observer'||active.has(id);
            if(labelById.has(id)&&!sprite.visible)return;
            for(let parent=sprite.parent;parent;parent=parent.parent)if(!parent.visible)return;
            sprite.visible=true;
            const pixels=Math.min(important?28:22,Math.max(1,(w-8)/aspect)),width=pixels*aspect;
            sprite.scale.set(width*unit,pixels*unit,1);
            const q=sprite.getWorldPosition(new T.Vector3()).project(cam);
            if(q.z< -1||q.z>1||Math.abs(q.x)>1||Math.abs(q.y)>1){
                sprite.visible=false;return;
            }
            entries.push({id,x:(q.x+1)*w/2,y:(1-q.y)*h/2,width,height:pixels,important});
            sprites.set(id,sprite);
        });
        entries.sort((a,b)=>(b.id==='observer')-(a.id==='observer')||Number(b.important)-Number(a.important));
        const layout=earthLabelLayout(entries,w,h,true);
        for(const item of entries){
            const sprite=sprites.get(item.id),offset=layout.get(item.id);
            sprite.visible=!!offset;
            if(offset)sprite.center.set(.5-offset[0]/item.width,offset[1]/item.height);
        }
        renderer.render(scene,cam);
    };
    const controls=new OrbitControls(cam,renderer.domElement);
    controls.target.copy(target);controls.cursor.copy(target);
    controls.enableDamping=false;controls.enablePan=true;controls.autoRotate=false;
    controls.minDistance=Math.max(0.001,distance/100);controls.maxDistance=distance*8;
    controls.maxTargetRadius=distance*2;controls.update();controls.saveState();
    controls.addEventListener('change',render);
    resize();const ray=new T.Raycaster();
    const zodiacOrigin=points.get('observer'),zodiacEdge=points.get('grid-horizon-0');
    const zodiac=zodiacOrigin&&zodiacEdge?createThreeZodiac(T,scene,zodiacOrigin,
        Math.hypot(...zodiacEdge.map((x,i)=>x-zodiacOrigin[i])),enu,strokes,labelMaterial,distance,render):null;
    const houses=zodiacOrigin&&zodiacEdge?createThreeZodiac(T,scene,zodiacOrigin,
        Math.hypot(...zodiacEdge.map((x,i)=>x-zodiacOrigin[i])),enu,strokes,labelMaterial,distance,render,houseGeometry):null;
    const inverse=p=>[p.x,-p.z,p.y];
    return {...selection,setSpatialLayers,spatialLayers:()=>({...layerMask}),isSpatialObjectVisible,cameraState(){cam.updateMatrixWorld();return {model_sha256:model.model_sha256,frame:model.frame,
            position:inverse(cam.position),direction:inverse(cam.getWorldDirection(new T.Vector3())),up:inverse(new T.Vector3(0,1,0).applyQuaternion(cam.quaternion))};},
        setAspectLinks(links){
            const segments=visualizerActiveLinks(links,selection.timeObjects(),positions);if(segments===null)return false;
            activeLinks=links.map(({a,b})=>({a,b}));
            aspectLines.replace(segments);aspectLines.mesh.visible=segments.length>0;render();return true;
        },
        aspectLinkCount:()=>aspectLines.count(),pathStrokeWidth:id=>pathById.get(id)?.width()??null,
         observerVisible:()=>markById.get('observer')?.visible===true,
        activeAspectLinks:()=>activeLinks.map(({a,b})=>({a,b})),
        setZodiacRing:b=>zodiac?.set(b)??(b===null),zodiacSectorCount:()=>zodiac?.count()??0,setHouseRing:b=>houses?.set(b)??(b===null),
        houseMarkerCount:()=>houses?.count()??0,
        setSolarSample(sample,mode,enabled){
            const unit=enabled===true?solarDirection(sample,points,mode,'local-ENU-m'):null;
            const above=!!unit&&unit[2]>1e-10;
            const segments=unit?localSolarGeometry(unit,sphereOrigin,radius):[];
            if(solarRay){
                solarRay.replace(segments.map(line=>line.map(enu)));
                solarRay.mesh.visible=segments.length>0;
            }
            if(solarLight){
                ambientLight.intensity=unit ? .48 : 1;
                solarLight.intensity=above?1.8:0;
                if(above){
                    solarLight.position.copy(lightCenter).addScaledVector(enu(unit),lightExtent*3);
                    solarLight.target.updateMatrixWorld();
                }
            }
            solarState={active:!!unit,epoch:unit?sample.epoch:null,direction:unit,rays:segments.length?1:0,shadows:!!solarLight&&above};
            render();
        },solarState:()=>({...solarState,shadows:solarState.shadows&&!analysisColors,direction:solarState.direction?.slice()??null}),
        setTerrainColors(value){
            const next=terrainColorMap(value,faceIds);if(next===false)return false;
            const changed=terrainPaletteChanges(analysisColors,next,faceIds),materialChanged=!!next!==!!analysisColors;
            analysisColors=next;
            if(terrain){
                // Do not multiply analytical colours by a second GPU lighting model.
                if(materialChanged){
                    if(next&&!analysisMaterial)analysisMaterial=new T.MeshBasicMaterial({vertexColors:true,side:T.DoubleSide,toneMapped:false});
                    terrain.material=next?analysisMaterial:terrainMaterial;
                    terrain.castShadow=terrain.receiveShadow=!next;
                }
                for(const id of changed)paint(id,id===selection.selected());
                if(changed.length||materialChanged)render();
            }
            return true;
        },terrainColor:id=>analysisColors?.get(id)??null,
        terrainPaintColor(id){
            if(!faceIndex.has(id))return null;
            const i=3*faceIndex.get(id),a=terrain.geometry.getAttribute('color');
            return '#'+new T.Color(a.getX(i),a.getY(i),a.getZ(i)).getHexString();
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
            if(!layerMask.terrain||!surface?.faces.length)return [];
            cam.updateMatrixWorld();
            const frustum=new T.Frustum().setFromProjectionMatrix(new T.Matrix4().multiplyMatrices(cam.projectionMatrix,cam.matrixWorldInverse));
            const box=new T.Box3();
            return surface.faces.filter(f=>frustum.intersectsBox(box.setFromPoints(f.indices.map(j=>surfacePositions[j])))).map(f=>f.id);
        },
        resetCamera(){controls.reset();render();},project(id){const p=positions.get(id);if(!p||!isSpatialObjectVisible(id))return null;const q=p.clone().project(cam);return [(q.x+1)*host.clientWidth/2,(1-q.y)*host.clientHeight/2];},
        pick(x,y){ray.setFromCamera(new T.Vector2(2*x/host.clientWidth-1,1-2*y/host.clientHeight),cam);
            const hits=ray.intersectObjects(scene.children,false),observer=markById.get('observer');
            // The observer is a depth-free overlay. Give only its visible
            // silhouette precedence, never the entire rectangular sprite.
            if(observer?.visible&&hits.some(h=>h.object===observer&&observerIconHit(observerPixels,h.uv)))
                return {model_sha256:model.model_sha256,object_id:'observer'};
            let picked=null,best=Infinity;
            for(const hit of hits){
                if(hit.object===observer)continue;
                const id=hit.object===terrain?faceIds[hit.faceIndex]:hit.object.userData.id;
                if(hit.object.visible&&isSpatialObjectVisible(id)){picked=id;best=hit.distance;break;}
            }
            for(const [id,line] of pathById){
                const d=line.hit(x,y,ray.ray);if(d<best){picked=id;best=d;}
            }
            return picked===null?null:{model_sha256:model.model_sha256,object_id:picked};},
        resize,dispose(){selection.endSelection();zodiac?.dispose();houses?.dispose();controls.removeEventListener('change',render);controls.dispose();for(const line of pathById.values())line.dispose();aspectLines.dispose();solarRay?.dispose();shell?.dispose();for(const o of scene.children)if((o.isMesh||o.isLine)&&o.geometry!==g)o.geometry.dispose();g.dispose();for(const m of materials.values())m.dispose();for(const v of labelMaterials.values()){v.material.map.dispose();v.material.dispose();}observerTexture?.dispose();observerMaterial?.dispose();terrainMaterial?.dispose();analysisMaterial?.dispose();solarLight?.shadow.dispose();renderer.dispose();renderer.domElement.remove();}};
}
