// SPDX-License-Identifier: MIT
import {validId,validDigest,selectionState,visualizerVendorController,visualizerVendorTimeline,visualizerSpatialLayerIndex}
    from '../core/visualizer.js';
export {validId,validDigest,selectionState,visualizerVendorController,visualizerVendorTimeline};
// Candidate display-only adapters. No vendor discovery, fetching, ACL, domain
// math, remote imagery, persistence or application activation here.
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
    const index=model.layers===undefined?null:visualizerSpatialLayerIndex(model.layers,frame,ids);
    const layerOf=index===null?spatialLayer:id=>index.get(id)??null;
    const appearance=spatialAppearance(model.appearance,points,model.paths);
    // Keep auxiliary geometry in coordinate lookup but never in picking or
    // the set of objects that can be bound to the application controller.
    for(const [id,style] of appearance.points)if(!style.marker)ids.delete(id);
    return {points,ids,camera,surface,appearance,layerOf};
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

// Keep the full initialization/repair path, but thereafter update only
// the symmetric difference of admitted active IDs. The order of the
// source frame is still retained by selectionState, not by this painter.
export function createSpatialTimePainter(apply){
    let ready=false;
    return (old,next)=>{
        const changed=[];
        for(const id of old)if(!next.has(id))changed.push(id);
        for(const id of next)if(!old.has(id))changed.push(id);
        if(ready&&!changed.length)return;
        const full=!ready;ready=false;
        apply(next,changed,full);
        ready=true;
    };
}
// Positions belong to this renderer's fixed admitted geometry. Validate
// every request against current membership before reusing ordered links.
// Failed native writes must not mark a partially applied update as ready.
export function createActiveLinkUpdater(positions,apply){
    let previous=null;
    return {set(links,active){
        const segments=visualizerActiveLinks(links,active,positions);
        if(segments===null)return false;
        if(previous&&previous.length===links.length&&
            previous.every((v,i)=>v.a===links[i].a&&v.b===links[i].b))return true;
        const next=links.map(({a,b})=>({a,b}));
        previous=null;
        apply(segments);
        previous=next;return true;
    },links:()=>previous?.map(({a,b})=>({a,b}))??[]};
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
export function spatialObjectVisible(id,mask,active,layerOf=spatialLayer){
    const layer=layerOf(id);
    return layer===null|| (layer==='bodies'?mask.bodies&&(mask.tracks||active.has(id)):(mask[layer]??true));
}

// Preserve the exact ENU selection/timeline identities for numerical
// projections, terrain and linked evidence without another WebGL renderer.
// Only the Earth-fixed adapter paints spatial geometry in the unified view.
export function localAnalysisAdapter(model,earth){
    const {points,ids,layerOf}=spatial(model,'local-ENU-m');
    const selection=selectionState(model.model_sha256,ids,()=>{});
    let mask=defaultSpatialLayers(),links=[];
    return {...selection,analysisOnly:true,
        setSpatialLayers(value){const next=spatialLayerMask(value);if(!next)return false;mask=next;return true;},
        spatialLayers:()=>({...mask}),
        isSpatialObjectVisible:id=>ids.has(id)&&spatialObjectVisible(id,mask,new Set(selection.timeObjects()),layerOf),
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
