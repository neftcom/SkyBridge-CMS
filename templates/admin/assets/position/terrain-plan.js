// SPDX-License-Identifier: MIT
import {spatial,validDigest} from '../spatial/renderer-shared.js';

export function terrainPlanGeometry(models){
    const receipt=models?.observation?.terrain_surface,local=models?.local,earth=models?.earth;
    if(!validDigest(receipt?.source_sha256)||!validDigest(receipt.dataset_sha256)||
        !Number.isInteger(receipt.faces)||receipt.faces<1||receipt.faces>1000||
        local?.surface?.source_sha256!==receipt.source_sha256||earth?.surface?.source_sha256!==receipt.source_sha256||
        local.surface.faces?.length!==receipt.faces||earth.surface.faces?.length!==receipt.faces)return null;
    try{
        const scene=spatial(local,'local-ENU-m'),origin=scene.points.get('observer');
        if(!origin||!scene.surface)return null;
        const vertices=scene.surface.vertices.map(p=>p.map((v,i)=>v-origin[i]));
        if(vertices.some(p=>!p.every(Number.isFinite)||Math.hypot(...p)>2e7))return null;
        const faces=new Map(),used=new Set();let omitted=0;
        for(const [i,f] of scene.surface.faces.entries()){
            const other=earth.surface.faces[i];
            if(f.id!==`face-${i}`||other?.id!==f.id||f.indices.some((v,j)=>v!==other[['a','b','c'][j]]))return null;
            const points=f.indices.map(j=>vertices[j]),[a,b,c]=points;
            const area=(b[0]-a[0])*(c[1]-a[1])-(b[1]-a[1])*(c[0]-a[0]);
            if(Math.abs(area)<1e-10){omitted++;continue;}
            for(const j of f.indices)used.add(j);
            faces.set(f.id,{points,indices:f.indices,meanU:points.reduce((s,p)=>s+p[2],0)/3});
        }
        if(!faces.size)return null;
        const samples=[...used].map(i=>vertices[i]),values=samples.map(p=>p[2]);
        return {faces,samples,omitted,minU:Math.min(...values),maxU:Math.max(...values),source:receipt.source_sha256};
    }catch{return null;}
}
export function terrainPlanFrame(samples,view={zoom:0,e:0,n:0}){
    if(!Array.isArray(samples)||!samples.length||samples.some(p=>!Array.isArray(p)||p.length!==3||!p.every(Number.isFinite)))return null;
    const e=samples.map(p=>p[0]),n=samples.map(p=>p[1]);
    const west=Math.min(0,...e),east=Math.max(0,...e),south=Math.min(0,...n),north=Math.max(0,...n);
    if(!Number.isInteger(view.zoom)||view.zoom<0||view.zoom>5||![view.e,view.n].every(Number.isFinite))return null;
    const baseScale=Math.min(500/Math.max(1,east-west),360/Math.max(1,north-south));
    const scale=baseScale*1.5**view.zoom;
    const centerE=(west+east)/2+view.e,centerN=(south+north)/2+view.n;
    return {scale,project:p=>[320+(p[0]-centerE)*scale,236-(p[1]-centerN)*scale],
        west:centerE-260/scale,east:centerE+260/scale,south:centerN-188/scale,north:centerN+188/scale};
}
export const terrainPlanColors=Object.freeze(['#d9ece7','#a8d1b3','#73aa86','#ad9d70','#805c49']);
export function terrainPlanColor(value,min,max){
    if(![value,min,max].every(Number.isFinite)||min>max)return null;
    const k=min===max?2:Math.min(4,Math.max(0,Math.floor(5*(value-min)/(max-min))));
    return terrainPlanColors[k];
}
