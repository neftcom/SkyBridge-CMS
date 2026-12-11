// SPDX-License-Identifier: MIT
// Display-only isolines of the piecewise-linear admitted ENU mesh.
// Never extrapolate, invent a missing triangle, or smooth its coordinates.
export function contourInterval(min,max){
    const range=max-min;
    if(!Number.isFinite(range)||range<=0)return null;
    const target=range/8;
    if(target<=0)return null;
    const power=10**Math.floor(Math.log10(target));
    if(!Number.isFinite(power)||power<=0)return null;
    return [1,2,5,10].map(v=>v*power).find(v=>v>=target)??null;
}
function triangleCut(face,height){
    const {points,indices}=face;
    if(points.every(p=>p[2]===height))return null;
    const nodes=new Map();
    for(let i=0;i<3;i++){
        let j=(i+1)%3,a=points[i],b=points[j],u=indices[i],v=indices[j];
        if(a[2]===height)nodes.set('v'+u,a.slice(0,2));
        if(b[2]===height)nodes.set('v'+v,b.slice(0,2));
        if((a[2]<height&&b[2]>height)||(b[2]<height&&a[2]>height)){
            // Canonical edge orientation makes adjacent triangles agree exactly.
            if(u>v){[u,v]=[v,u];[a,b]=[b,a];}
            const t=(height-a[2])/(b[2]-a[2]);
            nodes.set('e'+u+':'+v,[a[0]+t*(b[0]-a[0]),a[1]+t*(b[1]-a[1])]);
        }
    }
    return nodes.size===2?[...nodes]:null;
}
function chains(segments){
    const points=new Map(),edges=new Map(),neighbors=new Map();
    const connect=(a,b)=>{if(!neighbors.has(a))neighbors.set(a,[]);neighbors.get(a).push(b);};
    const key=(a,b)=>a<b?a+'|'+b:b+'|'+a;
    for(const [[a,p],[b,q]] of segments){
        const k=key(a,b);
        if(edges.has(k)||a===b||Math.hypot(p[0]-q[0],p[1]-q[1])<1e-10)continue;
        points.set(a,p);points.set(b,q);edges.set(k,[a,b]);connect(a,b);connect(b,a);
    }
    const paths=[],used=new Set();
    const walk=(start,next)=>{
        const path=[points.get(start)];let a=start,b=next;
        while(!used.has(key(a,b))){
            used.add(key(a,b));path.push(points.get(b));
            if(neighbors.get(b).length!==2)break;
            const c=neighbors.get(b).find(v=>v!==a);a=b;b=c;
        }
        if(path.length>1)paths.push(path);
    };
    // Stop at junctions: no arbitrary connection across a saddle vertex.
    for(const [a,adj] of neighbors)if(adj.length!==2)for(const b of adj)walk(a,b);
    for(const [a,b] of edges.values())walk(a,b); // closed loops
    return paths;
}
export function terrainContourLines(geometry){
    const {faces,minU,maxU}=geometry,step=contourInterval(minU,maxU),levels=[];
    if(!step||!Number.isSafeInteger(Math.floor(minU/step))||!Number.isSafeInteger(Math.ceil(maxU/step)))return {step:null,levels};
    const first=Math.floor(minU/step)+1,last=Math.ceil(maxU/step)-1;
    if(last-first>12)return {step:null,levels};
    for(let k=first;k<=last;k++){
        const height=k*step;
        if(height<=minU||height>=maxU)continue;
        const segments=[];
        for(const face of faces.values()){
            const cut=triangleCut(face,height);if(cut)segments.push(cut);
        }
        const paths=chains(segments);
        if(paths.length)levels.push({height,major:k%5===0,paths});
    }
    return {step,levels};
}
