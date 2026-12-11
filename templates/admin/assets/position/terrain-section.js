// SPDX-License-Identifier: MIT
import {spatial,validDigest} from '../spatial/renderer-shared.js';
import {validPlaneAzimuth} from '../geometry/projections.js';

export function metricSectionProjection(point,origin,bearing){
    if(!validPlaneAzimuth(bearing)||!Array.isArray(point)||!Array.isArray(origin)||
        point.length!==3||origin.length!==3||!point.every(Number.isFinite)||!origin.every(Number.isFinite))return null;
    const a=bearing*Math.PI/180,[e,n,u]=point.map((x,i)=>x-origin[i]);
    return [e*Math.sin(a)+n*Math.cos(a),u,e*Math.cos(a)-n*Math.sin(a)].map(x=>Math.abs(x)<1e-10?0:x);
}
export function metricSectionGeometry(model,sectionDigest,bearing){
    if(!validDigest(sectionDigest)||model?.observation?.section_sha256!==sectionDigest||
        !validPlaneAzimuth(bearing)||bearing>=180||bearing%5!==0)return null;
    const local=spatial(model.local,'local-ENU-m'),origin=local.points.get('observer');
    if(!origin)return null;
    const samples=new Map();
    for(const [id,p] of local.points)if(/^section-point-[0-9]+$/.test(id)){
        const v=metricSectionProjection(p,origin,bearing);
        if(!v||Math.hypot(...v)>2e7||samples.size>=33||Number(id.slice('section-point-'.length))>32)return null;
        samples.set(id,v);
    }
    const paths=[],used=new Set();
    for(const p of model.local.paths)if(/^terrain-section-[0-9]+$/.test(p.id)){
        if(p.points.length<2||p.points.some(id=>!samples.has(id)||used.has(id)))return null;
        // The server splits runs at missing sample indices. Reject any
        // attempt to silently connect across missing terrain observations.
        const indices=p.points.map(id=>Number(id.slice('section-point-'.length)));
        if(indices.some((n,i)=>i>0&&n!==indices[i-1]+1))return null;
        for(const id of p.points)used.add(id);
        paths.push({id:p.id,points:p.points.map(id=>samples.get(id))});
    }
    if(!samples.size)return null;
    return {origin,samples,paths,local};
}
export function metricSectionExtent(samples){
    const points=[...samples.values()];
    if(!points.length||points.some(p=>!Array.isArray(p)||p.length!==3||!p.every(Number.isFinite)))return null;
    // One metric scale; retain the observer at the centre, including
    // cases with all known terrain above/below or on only one side.
    const extent=Math.max(1,...points.flatMap(p=>[Math.abs(p[0]),Math.abs(p[1])*1.5]));
    return {x:extent*1.12,y:extent*1.12*170/255};
}
export function clipSectionDirection(vector,extent){
    if(!Array.isArray(vector)||vector.length!==3||!vector.every(Number.isFinite)||
        Math.hypot(...vector)>1.000001||!extent||![extent.x,extent.y].every(x=>Number.isFinite(x)&&x>0))return null;
    const [a,u]=vector;
    if(Math.hypot(a,u)<1e-10)return null; // exactly perpendicular to plane
    const t=Math.min(a===0?Infinity:extent.x/Math.abs(a),u===0?Infinity:extent.y/Math.abs(u));
    return [a*t,u*t];
}
