// SPDX-License-Identifier: MIT
import {visualizerGroupIndex,visualizerGroupSelection,visualizerTimeFrame} from '/templates/admin/assets/core/visualizer.js';
// Candidate display-only adapters. No vendor discovery, fetching, ACL, domain
// math, remote imagery, persistence or application activation here.
const idPattern=/^[a-z][a-z0-9_-]{0,63}$/;
const digestPattern=/^[a-f0-9]{64}$/;
export const validId=v=>typeof v==='string'&&idPattern.test(v);
export const validDigest=v=>typeof v==='string'&&digestPattern.test(v);
const vector=v=>{
    if(!Array.isArray(v)||v.length!==3||!v.every(x=>typeof x==='string'&&x.trim()===x&&x!==''&&Number.isFinite(Number(x))&&Math.abs(Number(x))<=1e12)) throw new Error('Invalid visualizer vector');
    return v.map(Number);
};
export function spatial(model,frame){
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
// A complete presentation palette, or null to restore the admitted colours.
// Reject partial/foreign maps atomically; this is never a physical result.
export function terrainColorMap(value,ids){
    if(value===null)return null;
    const expected=new Set(ids);
    if(!(value instanceof Map)||!expected.size||value.size!==expected.size)return false;
    for(const [id,color] of value)if(!expected.has(id)||typeof color!=='string'||!/^#[0-9a-f]{6}$/.test(color))return false;
    return new Map(value);
}
// Both inputs are already validated full palettes, or null for base
// colours. Selection highlighting stays an independent presentation layer.
export function terrainPaletteChanges(previous,next,ids){
    if(previous===next)return [];
    return [...ids].filter(id=>(previous?.get(id)??null)!==(next?.get(id)??null));
}
export function selectionState(digest,ids,paint,timePaint=()=>{}){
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

// Closed presentation-layer contract for the existing observer model IDs.
// The mask never changes a physical sample, model digest, selection group,
// time frame or calculation input. Unknown auxiliary IDs remain visible.
export const spatialLayerKeys=Object.freeze(['bodies','tracks','horizon','equator','ecliptic','terrain']);
export function defaultSpatialLayers(){return Object.fromEntries(spatialLayerKeys.map(k=>[k,true]));}
export function spatialLayerMask(value){
    if(!value||typeof value!=='object'||Array.isArray(value)||Object.keys(value).length!==spatialLayerKeys.length||
        !spatialLayerKeys.every(k=>Object.hasOwn(value,k)&&typeof value[k]==='boolean'))return null;
    return Object.fromEntries(spatialLayerKeys.map(k=>[k,value[k]]));
}
export function spatialLayer(id){
    if(typeof id!=='string')return null;
    if(/^sky-point-[0-9]+-[0-9]+$/.test(id))return 'bodies';
    if(/^sky-track-[0-9]+$/.test(id))return 'tracks';
    if(/^(?:grid-(?:horizon|meridian|east-west)(?:-[0-9]+)?|cardinal-[0-9]+)$/.test(id))return 'horizon';
    if(/^reference-equator(?:-[0-9]+)?$/.test(id))return 'equator';
    if(/^reference-ecliptic(?:-[0-9]+)?$/.test(id))return 'ecliptic';
    if(/^(?:terrain-horizon-(?:run-[0-9]+|[0-9]+-[0-9]+)|terrain-section-[0-9]+|section-point-[0-9]+|face-[0-9]+)$/.test(id))return 'terrain';
    return null;
}
export function spatialObjectVisible(id,mask,active){
    const layer=spatialLayer(id);
    return layer===null|| (layer==='bodies'?mask.bodies&&(mask.tracks||active.has(id)):mask[layer]);
}

// Preserve the exact ENU selection/timeline identities for numerical
// projections, terrain and linked evidence without another WebGL renderer.
// Only the Earth-fixed adapter paints spatial geometry in the unified view.
export function localAnalysisAdapter(model,earth){
    const {points,ids}=spatial(model,'local-ENU-m');
    const selection=selectionState(model.model_sha256,ids,()=>{});
    let mask=defaultSpatialLayers(),links=[];
    return {...selection,analysisOnly:true,
        setSpatialLayers(value){const next=spatialLayerMask(value);if(!next)return false;mask=next;return true;},
        spatialLayers:()=>({...mask}),
        isSpatialObjectVisible:id=>ids.has(id)&&spatialObjectVisible(id,mask,new Set(selection.timeObjects())),
        setAspectLinks(value){
            if(visualizerActiveLinks(value,selection.timeObjects(),points)===null)return false;
            links=value.map(({a,b})=>({a,b}));return true;
        },
        activeAspectLinks:()=>links.map(({a,b})=>({a,b})),
        visibleSurfaceFaces:()=>earth.visibleSurfaceFaces(),
        cameraOrbit:()=>earth.cameraOrbit(),
        restoreOrbit:raw=>earth.restoreOrbit(raw),
        cameraPose:()=>earth.cameraPose(),
        onCameraChange:(callback,gesture)=>earth.onCameraChange(callback,gesture),
        resize(){},dispose(){selection.endSelection();links=[];}
    };
}
