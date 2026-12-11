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
export function projectAnalysisVector(point,origin,radius,view,azimuth=45){
    const axes=Object.hasOwn(analysisAxes,view)?analysisAxes[view]:null;
    if(!axes||!Array.isArray(point)||!Array.isArray(origin)||point.length!==3||origin.length!==3||
        !point.every(Number.isFinite)||!origin.every(Number.isFinite)||!Number.isFinite(radius)||radius<=0)return null;
    const values=point.map((x,i)=>(x-origin[i])/radius);
    if(!values.every(Number.isFinite)||Math.hypot(...values)>1.000001)return null;
    // A is the horizontal direction clockwise from geodetic north;
    // R is the horizontal normal 90 degrees clockwise from A.
    if(view==='custom'&&!validPlaneAzimuth(azimuth))return null;
    const a=azimuth*Math.PI/180,[e,n,u]=values;
    const projected=view==='custom'?[e*Math.sin(a)+n*Math.cos(a),u,e*Math.cos(a)-n*Math.sin(a)]:axes.indices.map(i=>values[i]);
    return projected.map(x=>Math.abs(x)<1e-12?0:x);
}
