// SPDX-License-Identifier: MIT
import assert from 'node:assert/strict';
const {projectAnalysisVector,analysisAxes,validPlaneAzimuth}=await import('../templates/admin/modules/veda/analysis-views.js');
const p=[3,-4,12],o=[0,0,0],r=13;
assert.deepEqual(projectAnalysisVector(p,o,r,'horizontal'),[3/r,-4/r,12/r]);
assert.deepEqual(projectAnalysisVector(p,o,r,'meridian'),[-4/r,12/r,3/r]);
assert.deepEqual(projectAnalysisVector(p,o,r,'vertical'),[3/r,12/r,-4/r]);
assert.deepEqual(projectAnalysisVector([4,-2,15],[1,2,3],13,'horizontal'),[3/r,-4/r,12/r]);
assert.deepEqual(projectAnalysisVector(o,o,13,'horizontal'),[0,0,0]);
assert.deepEqual(Object.keys(analysisAxes),['horizontal','meridian','vertical','custom']);
for(const args of [[[20,0,0],o,13,'horizontal'],[p,o,0,'horizontal'],[p,o,13,'unknown'],
    [[Infinity,0,0],o,13,'horizontal'],[p,[0,0],13,'horizontal']])assert.equal(projectAnalysisVector(...args),null);
assert.deepEqual(p,[3,-4,12]);assert.deepEqual(o,[0,0,0]);
console.log('VEDA_ANALYSIS_PLANES=PASS');

// A rotated vertical plane preserves the complete unit-vector length. At
// 90 degrees its signed normal points south; at 0 it points east.
const near=(a,b)=>a.every((x,i)=>Math.abs(x-b[i])<1e-12);
assert(near(projectAnalysisVector(p,o,r,'custom',0),[-4/r,12/r,3/r]));
assert(near(projectAnalysisVector(p,o,r,'custom',90),[3/r,12/r,4/r]));
assert(near(projectAnalysisVector(p,o,r,'custom',180),[4/r,12/r,-3/r]));
for(let az=0;az<360;az++){
    const v=projectAnalysisVector(p,o,r,'custom',az);
    assert(Math.abs(Math.hypot(...v)-1)<1e-12);
    assert(near(projectAnalysisVector(p,o,r,'custom',(az+180)%360),[-v[0],v[1],-v[2]]));
}
for(const bad of [-1,360,NaN,Infinity,'90',90.5]){assert.equal(validPlaneAzimuth(bad),false);assert.equal(projectAnalysisVector(p,o,r,'custom',bad),null);}
console.log('VEDA_ROTATABLE_ANALYSIS_PLANE=PASS angles=360');

// Exercise the scene-local projection cache independently of renderer/DOM.
// Retain the former arithmetic as an independent comparison oracle.
const {prepareAnalysisProjection}=await import('../templates/admin/assets/geometry/projections.js');
function previousProjection(point,origin,radius,view,azimuth=45){
    const axes=Object.hasOwn(analysisAxes,view)?analysisAxes[view]:null;
    if(!axes||!Array.isArray(point)||!Array.isArray(origin)||point.length!==3||origin.length!==3||
        !point.every(Number.isFinite)||!origin.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return null;
    const values=point.map((x,i)=>(x-origin[i])/radius);
    if(!values.every(Number.isFinite)||Math.hypot(...values)>1.000001)return null;
    if(view==='custom'&&!validPlaneAzimuth(azimuth))return null;
    const a=azimuth*Math.PI/180,[e,n,u]=values;
    const projected=view==='custom'?[e*Math.sin(a)+n*Math.cos(a),u,e*Math.cos(a)-n*Math.sin(a)]:axes.indices.map(i=>values[i]);
    return projected.map(x=>Math.abs(x)<1e-12?0:x);
}
const origin=[11,-37,53],radius=5000,points=new Map();
let seed=6217;const rand=()=>((seed=(Math.imul(seed,1664525)+1013904223)>>>0)/2**32);
for(let i=0;i<1018;i++){
    const theta=rand()*Math.PI*2,z=rand()*2-1,w=Math.sqrt(1-z*z),s=radius*(i%11===0?.8:1);
    points.set('p'+i,[origin[0]+s*w*Math.cos(theta),origin[1]+s*w*Math.sin(theta),origin[2]+s*z]);
}
points.set('origin',[...origin]);points.set('near-zero',[origin[0]+1e-10,origin[1]-1e-10,origin[2]]);
points.set('boundary',[origin[0]+radius*1.000001,origin[1],origin[2]]);
points.set('outside',[origin[0]+radius*1.001,origin[1],origin[2]]);
points.set('nan',[NaN,0,0]);points.set('short',[0,0]);
const prepared=prepareAnalysisProjection(points,origin,radius);
let checks=0;
for(const [view,angle] of [...['horizontal','meridian','vertical'].map(v=>[v,45]),...Array.from({length:360},(_,i)=>['custom',i])]){
    const a=prepared(view,angle);assert.equal(prepared(view,angle),a);
    for(const [id,p] of points){
        const expected=previousProjection(p,origin,radius,view,angle);
        assert.deepEqual(projectAnalysisVector(p,origin,radius,view,angle),expected);
        assert.deepEqual(a.get(id),expected??undefined);
        if(expected!==null){assert(Object.isFrozen(a.get(id)));assert.equal(a.get(id),a.get(id));}
        checks++;
    }
}
const fixed=prepared('horizontal'),rot=prepared('custom',359),other=prepared('custom',45);
assert.notEqual(rot,other);assert.notEqual(prepared('custom',359),rot);assert.equal(prepared('horizontal'),fixed);
for(const bad of [-1,360,NaN,Infinity,'90',90.5])assert.equal(prepared('custom',bad),null);
assert.equal(prepared('none'),null);assert.equal(fixed.get('missing'),undefined);
assert.throws(()=>fixed.get('p0')[0]=123,TypeError);
const expected=fixed.get('p0');points.get('p0')[0]=Infinity;origin[0]=100;
assert.equal(fixed.get('p0'),expected);
assert.deepEqual(prepared('vertical').get('p0'),[expected[0],expected[2],expected[1]]);
assert.equal(prepareAnalysisProjection(points,origin,0)('horizontal').get('p1'),undefined);
console.log('PROJECTION_EXACT_PARITY=PASS cases='+checks+' fixed_views=3 latest_custom=1');

await import('./veda-analysis-presentation.mjs');

await import('./veda-terrain-plan.mjs');

await import('./veda-screen-strokes.mjs');

await import('./veda-native-metrics.mjs');

await import('./veda-native-gradient-map.mjs');

await import('./veda-cesium-view.mjs');
