// SPDX-License-Identifier: MIT
// Presentation-only screen-space strokes for the existing model segments.
// Keep the admitted coordinates: no curve fitting or physical interpolation.
export const aspectStrokeWidth=2.5;
export const spatialStrokeWidth=(width,selected=false)=>Math.max(1.5,width)+(selected?1.5:0);
export const polylineSegments=points=>points.slice(1).map((p,i)=>[points[i],p]);

// Expand each segment in clip space, not in world metres. Clip to the
// frustum (with a screen-space margin) before perspective division.
const vertexShader=`
attribute vec3 strokeEnd;
attribute vec2 strokeCorner;
uniform vec2 strokeViewport;
uniform float strokeWidth;
varying vec2 vScreen;
varying float vWeight;
varying float vLength;
bool clipPlane(float a,float b,inout vec2 range){
    if(a<0.0&&b<0.0)return false;
    if(a<0.0)range.x=max(range.x,a/(a-b));
    if(b<0.0)range.y=min(range.y,a/(a-b));
    return range.x<=range.y;
}
void main(){
    vec4 a=projectionMatrix*modelViewMatrix*vec4(position,1.0);
    vec4 b=projectionMatrix*modelViewMatrix*vec4(strokeEnd,1.0);
    float extent=strokeWidth*0.5+1.5;
    vec2 margin=vec2(1.0)+2.0*extent/strokeViewport;
    vec2 range=vec2(0.0,1.0);
    vScreen=vec2(0.0);vWeight=1.0;vLength=0.0;
    if(!clipPlane(a.w+a.z,b.w+b.z,range)||!clipPlane(a.w-a.z,b.w-b.z,range)||
       !clipPlane(margin.x*a.w+a.x,margin.x*b.w+b.x,range)||!clipPlane(margin.x*a.w-a.x,margin.x*b.w-b.x,range)||
       !clipPlane(margin.y*a.w+a.y,margin.y*b.w+b.y,range)||!clipPlane(margin.y*a.w-a.y,margin.y*b.w-b.y,range)){
        gl_Position=vec4(2.0,2.0,2.0,1.0);return;
    }
    vec4 ca=mix(a,b,range.x),cb=mix(a,b,range.y);
    if(ca.w<=0.0||cb.w<=0.0){gl_Position=vec4(2.0,2.0,2.0,1.0);return;}
    vec2 delta=(cb.xy/cb.w-ca.xy/ca.w)*strokeViewport*0.5;
    float len=length(delta);
    vec2 dir=len>0.00001?delta/len:vec2(1.0,0.0);
    vec2 normal=vec2(-dir.y,dir.x);
    float along=strokeCorner.x<0.5?-extent:extent;
    float across=strokeCorner.y*extent;
    vec4 p=strokeCorner.x<0.5?ca:cb;
    p.xy+=(dir*along+normal*across)*2.0/strokeViewport*p.w;
    gl_Position=p;
    // Undo perspective interpolation for screen-space signed distances.
    vScreen=vec2(strokeCorner.x*len+along,across)*p.w;
    vWeight=p.w;vLength=len;
}`;
const fragmentShader=`
uniform vec3 strokeColor;
uniform float strokeWidth;
varying vec2 vScreen;
varying float vWeight;
varying float vLength;
void main(){
    vec2 p=vScreen/vWeight;
    float d=length(vec2(p.x-clamp(p.x,0.0,vLength),p.y))-strokeWidth*0.5;
    float aa=clamp(fwidth(d)*0.5,0.25,1.0);
    float alpha=1.0-smoothstep(-aa,aa,d);
    if(alpha<=0.0)discard;
    gl_FragColor=vec4(strokeColor,alpha);
    #include <colorspace_fragment>
}`;
// Both triangles share two vertices. The index order expands to exactly
// the previous six shader inputs, with the same winding and interpolation.
const corners=[0,-1,0,1,1,-1,1,1];
const verticesPerSegment=4;
// Keep exact-sized GPU buffers while the non-degenerate segment count is
// unchanged. Picking still uses the original (double precision) endpoints.
function strokeGeometry(T,segments,previous=null){
    let count=0;
    for(const [a,b] of segments)if(!a.equals(b))++count;
    const reuse=previous?.getAttribute('position').count===count*verticesPerSegment;
    const g=reuse?previous:new T.BufferGeometry();
    if(!reuse){
        g.setAttribute('position',new T.BufferAttribute(new Float32Array(count*12),3).setUsage(T.DynamicDrawUsage));
        g.setAttribute('strokeEnd',new T.BufferAttribute(new Float32Array(count*12),3).setUsage(T.DynamicDrawUsage));
        const sides=new Float32Array(count*8);
        // 0xffff is the reserved WebGL2 restart index, not a vertex.
        const indices=count<16384?new Uint16Array(count*6):new Uint32Array(count*6);
        for(let i=0;i<count;i++){
            sides.set(corners,i*8);
            const v=i*verticesPerSegment,k=i*6;
            indices[k]=v;indices[k+1]=v+1;indices[k+2]=v+2;
            indices[k+3]=v+2;indices[k+4]=v+1;indices[k+5]=v+3;
        }
        g.setAttribute('strokeCorner',new T.BufferAttribute(sides,2));
        g.setIndex(new T.BufferAttribute(indices,1));
    }
    const start=g.getAttribute('position'),end=g.getAttribute('strokeEnd');
    let offset=0,startChanged=false,endChanged=false;
    for(const [a,b] of segments){
        if(a.equals(b))continue;
        const ax=Math.fround(a.x),ay=Math.fround(a.y),az=Math.fround(a.z),bx=Math.fround(b.x),by=Math.fround(b.y),bz=Math.fround(b.z);
        for(let i=0;i<verticesPerSegment;i++,offset+=3){
            if(!Object.is(start.array[offset],ax)||!Object.is(start.array[offset+1],ay)||!Object.is(start.array[offset+2],az)){
                start.setXYZ(offset/3,ax,ay,az);startChanged=true;
            }
            if(!Object.is(end.array[offset],bx)||!Object.is(end.array[offset+1],by)||!Object.is(end.array[offset+2],bz)){
                end.setXYZ(offset/3,bx,by,bz);endChanged=true;
            }
        }
    }
    if(reuse){
        if(startChanged)start.needsUpdate=true;
        if(endChanged)end.needsUpdate=true;
        if(startChanged||endChanged){g.boundingBox=null;g.boundingSphere=null;}
    }
    return g;
}
// The same homogeneous frustum inequalities as the shader. Clipping is
// presentation only; the range still refers to the original segment.
export function strokeClipRange(a,b,viewport,width){
    const marginX=1+(width+3)/viewport.x,marginY=1+(width+3)/viewport.y;
    let lo=0,hi=1;
    const planes=p=>[p.w+p.z,p.w-p.z,marginX*p.w+p.x,marginX*p.w-p.x,marginY*p.w+p.y,marginY*p.w-p.y];
    const first=planes(a),last=planes(b);
    for(let i=0;i<6;i++){
        const x=first[i],y=last[i];
        if(x<0&&y<0)return null;
        if(x<0)lo=Math.max(lo,x/(x-y));
        if(y<0)hi=Math.min(hi,x/(x-y));
        if(lo>hi)return null;
    }
    return [lo,hi];
}
// Picking uses the same screen distance and clipped straight segments. No
// wide invisible world-space tube, no picking of decorative aspect/ring lines.
function hitDistance(T,segments,camera,viewport,width,x,y,ray){
    const matrix=new T.Matrix4().multiplyMatrices(camera.projectionMatrix,camera.matrixWorldInverse);
    const a=new T.Vector4(),b=new T.Vector4(),p=new T.Vector4(),q=new T.Vector4(),hit=new T.Vector3();
    let best=Infinity;
    for(const [start,end] of segments){
        if(start.equals(end))continue;
        a.set(start.x,start.y,start.z,1).applyMatrix4(matrix);b.set(end.x,end.y,end.z,1).applyMatrix4(matrix);
        const range=strokeClipRange(a,b,viewport,width);if(!range)continue;
        p.copy(a).lerp(b,range[0]);q.copy(a).lerp(b,range[1]);
        if(p.w<=0||q.w<=0)continue;
        const ax=(p.x/p.w+1)*viewport.x/2,ay=(1-p.y/p.w)*viewport.y/2;
        const dx=(q.x/q.w-p.x/p.w)*viewport.x/2,dy=(p.y/p.w-q.y/q.w)*viewport.y/2;
        const l2=dx*dx+dy*dy,t=l2>1e-10?Math.max(0,Math.min(1,((x-ax)*dx+(y-ay)*dy)/l2)):(p.w<=q.w?0:1);
        if(Math.hypot(x-ax-t*dx,y-ay-t*dy)>width/2+1.5)continue;
        // Recover the original world parameter from the screen parameter.
        const u=t*p.w/((1-t)*q.w+t*p.w);
        hit.copy(start).lerp(end,range[0]+u*(range[1]-range[0])).sub(ray.origin);
        const d=hit.dot(ray.direction);
        if(d>=0&&d<best)best=d;
    }
    return best;
}
export function createThreeStrokes(T,camera){
    const viewport=new T.Vector2(1,1);
    return {
        resize(w,h){viewport.set(Math.max(1,w),Math.max(1,h));},
        create(initial,color,width){
            let segments=initial;
            const material=new T.ShaderMaterial({vertexShader,fragmentShader,
                uniforms:{strokeViewport:{value:viewport},strokeWidth:{value:width},
                    strokeColor:{value:new T.Color(color)}},
                side:T.DoubleSide,transparent:true,depthTest:true,depthWrite:false,toneMapped:false});
            const mesh=new T.Mesh(strokeGeometry(T,segments),material);
            mesh.frustumCulled=false;mesh.raycast=()=>{};
            return {mesh,width:()=>material.uniforms.strokeWidth.value,count:()=>segments.length,
                replace(next){const geometry=strokeGeometry(T,next,mesh.geometry);
                    if(geometry!==mesh.geometry){mesh.geometry.dispose();mesh.geometry=geometry;}segments=next;},
                style(color,value){material.uniforms.strokeColor.value.set(color);material.uniforms.strokeWidth.value=value;},
                hit(x,y,ray){return mesh.visible?hitDistance(T,segments,camera,viewport,material.uniforms.strokeWidth.value,x,y,ray):Infinity;},
                dispose(){mesh.removeFromParent();mesh.geometry.dispose();material.dispose();segments=[];}};
        }
    };
}
