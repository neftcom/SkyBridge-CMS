// SPDX-License-Identifier: MIT
// Display-only projection and responsive placement of the local observer HUD.
import {earthEnuTransform} from './renderer-location.js';

const rad=Math.PI/180,turn=v=>((v%360)+360)%360;
const vector=v=>Array.isArray(v)&&v.length===3&&v.every(Number.isFinite);
const dot=(a,b)=>a.reduce((s,x,i)=>s+x*b[i],0);
const cross=(a,b)=>[a[1]*b[2]-a[2]*b[1],a[2]*b[0]-a[0]*b[2],a[0]*b[1]-a[1]*b[0]];
const unit=v=>{const n=Math.hypot(...v);return n>1e-10?v.map(x=>x/n):null;};
const degree=(v,min,max)=>typeof v==='string'&&v.trim()===v&&v!==''&&Number.isFinite(Number(v))&&Number(v)>=min&&Number(v)<=max;

// Perspective derivative at the admitted observer, in the same WGS84 ENU
// frame as the sky sample. A screen circle normalizes projected directions,
// not physical distances. Do not invent a bearing for an edge-on view.
export function localHudProjection(pose,observer,origin){
    if(!pose||!vector(origin)||!vector(pose.position)||!vector(pose.direction)||!vector(pose.up)||
        !degree(observer?.latitude,-90,90)||!degree(observer?.longitude,-180,180))return null;
    const frame=earthEnuTransform(origin,[0,0,0],Number(observer.latitude),Number(observer.longitude));
    const d=unit(frame.localVector(pose.direction)),u=unit(frame.localVector(pose.up));
    if(!d||!u||Math.abs(dot(d,u))>1e-6||d[2]>-.35)return null;
    const r=unit(cross(d,u)),eye=frame.localPoint(pose.position),v=eye.map(x=>-x);
    const depth=dot(v,d);
    // The local HUD depends on actual proximity, not the last preset.
    // This scale threshold is presentation only, never observation height.
    if(!r||eye[2]<=0||depth<=0||Math.hypot(...eye)>Math.hypot(...origin)*.15)return null;
    const x=dot(v,r)/depth,y=dot(v,u)/depth;
    // Do not display a map-bound compass if the observer is behind the
    // camera, the view is nearly edge-on, or the projection degenerates.
    if(!Number.isFinite(x)||!Number.isFinite(y)||Math.abs(x)>1.5||Math.abs(y)>1.5)return null;
    const project=a=>[dot(a,r)-x*dot(a,d),-dot(a,u)+y*dot(a,d)];
    const east=project([1,0,0]),north=project([0,1,0]);
    const scale=Math.hypot(...east)*Math.hypot(...north);
    if(scale<.15||east[0]*north[1]-east[1]*north[0]>-.25*scale)return null;
    return {east,north};
}
export function localHudBearing(projection,azimuth){
    if(!projection||!Number.isFinite(azimuth)||azimuth<0||azimuth>=360)return null;
    const a=azimuth*rad,e=Math.sin(a),n=Math.cos(a);
    const x=e*projection.east[0]+n*projection.north[0],y=e*projection.east[1]+n*projection.north[1];
    return Math.hypot(x,y)>1e-10?turn(Math.atan2(x,-y)/rad):null;
}

// Labels may move along the circle to prevent conjunctions from hiding
// bodies. The true tick stays at its exact angle and a leader connects it.
export function localHudLabelLayout(rows,gap=15){
    if(!Array.isArray(rows)||rows.length>10||!Number.isFinite(gap)||gap<=0||rows.length*gap>360||
        rows.some(r=>!r||!Number.isFinite(r.angle)||r.angle<0||r.angle>=360))throw Error('HUD label angles');
    if(!rows.length)return [];
    const sorted=rows.map((r,i)=>({...r,order:i})).sort((a,b)=>a.angle-b.angle||a.order-b.order);
    let cut=0,max=-1;
    for(let i=0;i<sorted.length;i++){
        const next=(i+1)%sorted.length,delta=sorted[next].angle+(next===0?360:0)-sorted[i].angle;
        if(delta>max){max=delta;cut=next;}
    }
    const a=[...sorted.slice(cut),...sorted.slice(0,cut)].map((r,i)=>({...r,raw:r.angle+(i>=sorted.length-cut?360:0)}));
    const placed=a.map(r=>r.raw);
    for(let i=1;i<placed.length;i++)placed[i]=Math.max(placed[i],placed[i-1]+gap);
    for(let i=placed.length-1;i>0;i--)placed[i]=Math.min(placed[i],i===placed.length-1?placed[0]+360-gap:placed[i+1]-gap);
    const shift=a.reduce((s,r,i)=>s+r.raw-placed[i],0)/a.length;
    return a.map(({order,raw,...r},i)=>({...r,labelAngle:turn(placed[i]+shift)}));
}


// Keep the true screen projection of the observer at the centre. Never move
// the ring independently of the observer or overlap the camera controls.
// Coordinates and rectangles use CSS pixels relative to the camera field.
export function localHudViewport(width,height,point,obstacles=[]){
    if(![width,height].every(x=>Number.isFinite(x)&&x>0)||
        !Array.isArray(point)||point.length!==2||!point.every(Number.isFinite)||
        !Array.isArray(obstacles))return null;
    const [x,y]=point;
    let radius=Math.min(x,y,width-x,height-y)-8;
    for(const rect of obstacles){
        if(!rect||![rect.left,rect.top,rect.right,rect.bottom].every(Number.isFinite)||
            rect.right<rect.left||rect.bottom<rect.top)return null;
        const dx=Math.max(rect.left-x,0,x-rect.right),dy=Math.max(rect.top-y,0,y-rect.bottom);
        radius=Math.min(radius,Math.hypot(dx,dy)-8);
    }
    // A clipped or unreadably small ring would suggest a false centre.
    // The existing recenter action restores the local observation view.
    if(radius<72)return null;
    const scale=radius/320;
    return {x,y,radius,scale,compact:scale<.65};
}

// Resolve a completed map tap against the visible token's CSS-pixel ellipse.
// Never intercept a gesture or synthesize native camera input from SVG.
export function localHudHit(x,y,rect){
    if(![x,y,rect?.left,rect?.top,rect?.width,rect?.height].every(Number.isFinite)||
        rect.width<=0||rect.height<=0)return false;
    const rx=rect.width/2,ry=rect.height/2;
    return Math.hypot((x-rect.left-rx)/rx,(y-rect.top-ry)/ry)<=1;
}
