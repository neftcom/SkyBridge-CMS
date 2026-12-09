// SPDX-License-Identifier: MIT
// Geographic preview: an ellipsoid projection, not a measured altitude.
// Depth-free display avoids a clipped surface marker, but the tangent-plane
// visibility test still hides it on the far side of the WGS84 ellipsoid.
export function createLocationPreview(C,widget,marks){
    const scene=widget.scene;
    const marker=marks.add({position:new C.Cartesian3(),show:false,pixelSize:15,
        color:C.Color.fromCssColorString('#eab308'),outlineColor:C.Color.WHITE,outlineWidth:3,
        disableDepthTestDistance:Infinity});
    let surface=null,normal=null;
    const visibility=()=>{
        const eye=widget.camera.positionWC;
        marker.show=!!(surface&&normal&&eye&&
            (eye.x-surface.x)*normal.x+(eye.y-surface.y)*normal.y+(eye.z-surface.z)*normal.z>0);
    };
    scene.preUpdate.addEventListener(visibility);
    return point=>{
        if(point===null){surface=normal=null;marker.show=false;scene.requestRender();return true;}
        const {latitude,longitude}=point;
        if(!Number.isFinite(latitude)||!Number.isFinite(longitude)||Math.abs(latitude)>90||Math.abs(longitude)>180)return false;
        surface=C.Cartesian3.fromDegrees(longitude,latitude,0);
        normal=scene.globe.ellipsoid.geodeticSurfaceNormal(surface,new C.Cartesian3());
        marker.position=surface;
        const frustum=widget.camera.frustum;
        const vertical=frustum?.fovy,aspect=frustum?.aspectRatio;
        // Leave a margin around the whole globe even on a wide tablet.
        const angle=Number.isFinite(vertical)&&vertical>0&&Number.isFinite(aspect)&&aspect>0?
            Math.min(vertical,2*Math.atan(Math.tan(vertical/2)*aspect)):0.6;
        const radius=scene.globe.ellipsoid.maximumRadius;
        const height=Math.min(90000000,Math.max(18000000,radius/Math.sin(Math.max(.04,angle*.42))-radius));
        widget.camera.setView({destination:C.Cartesian3.fromDegrees(longitude,latitude,height),
            orientation:{heading:0,pitch:-Math.PI/2,roll:0},endTransform:C.Matrix4.IDENTITY});
        visibility();scene.requestRender();return true;
    };
}
