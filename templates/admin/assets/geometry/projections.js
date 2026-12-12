// SPDX-License-Identifier: MIT
export const analysisAxes=Object.freeze({
    horizontal:Object.freeze({indices:Object.freeze([0,1,2]),labels:Object.freeze(['E','N','U'])}),
    meridian:Object.freeze({indices:Object.freeze([1,2,0]),labels:Object.freeze(['N','U','E'])}),
    vertical:Object.freeze({indices:Object.freeze([0,2,1]),labels:Object.freeze(['E','U','N'])}),
    custom:Object.freeze({labels:Object.freeze(['A','U','R'])})
});
export function validPlaneAzimuth(value){
    return typeof value==='number'&&Number.isInteger(value)&&value>=0&&value<360;
}
function analysisComponents(point,origin,radius){
    if(!Array.isArray(point)||!Array.isArray(origin)||point.length!==3||origin.length!==3||
        !point.every(Number.isFinite)||!origin.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return null;
    const values=point.map((x,i)=>(x-origin[i])/radius);
    if(!values.every(Number.isFinite)||Math.hypot(...values)>1.000001)return null;
    return values;
}
function analysisRotation(azimuth){
    const a=azimuth*Math.PI/180;
    return [Math.sin(a),Math.cos(a)];
}
function analysisProject(values,axes,rotation){
    // A is clockwise from geodetic north; R is its horizontal normal.
    const [e,n,u]=values;
    const projected=rotation?[e*rotation[0]+n*rotation[1],u,e*rotation[1]-n*rotation[0]]:axes.indices.map(i=>values[i]);
    return projected.map(x=>Math.abs(x)<1e-12?0:x);
}
export function projectAnalysisVector(point,origin,radius,view,azimuth=45){
    const axes=Object.hasOwn(analysisAxes,view)?analysisAxes[view]:null;
    if(!axes||(view==='custom'&&!validPlaneAzimuth(azimuth)))return null;
    const values=analysisComponents(point,origin,radius);
    return values===null?null:analysisProject(values,axes,view==='custom'?analysisRotation(azimuth):null);
}
// The admitted local scene belongs to one workspace. Normalize its exact
// vectors once; defer projection until a plane actually requests a point.
// Keep three fixed planes and only the latest custom angle. No frame, ACL,
// selection or visibility data are cached. Returned coordinates are immutable.
export function prepareAnalysisProjection(points,origin,radius){
    const values=new Map();
    for(const [id,p] of points){
        const v=analysisComponents(p,origin,radius);
        if(v!==null)values.set(id,v);
    }
    const fixed=new Map();let angle=null,custom=null;
    return (view,azimuth=45)=>{
        if(!Object.hasOwn(analysisAxes,view)||(view==='custom'&&!validPlaneAzimuth(azimuth)))return null;
        if(view==='custom'&&angle===azimuth)return custom;
        if(view!=='custom'&&fixed.has(view))return fixed.get(view);
        const axes=analysisAxes[view],rotation=view==='custom'?analysisRotation(azimuth):null,cache=new Map();
        const projection=Object.freeze({get(id){
            if(cache.has(id))return cache.get(id);
            const v=values.get(id);if(v===undefined)return undefined;
            const out=Object.freeze(analysisProject(v,axes,rotation));cache.set(id,out);return out;
        }});
        if(view==='custom'){angle=azimuth;custom=projection;}else fixed.set(view,projection);
        return projection;
    };
}
