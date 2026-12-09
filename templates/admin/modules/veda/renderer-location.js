// SPDX-License-Identifier: MIT
// Geographic preview: a projection onto the ellipsoid, never an inferred
// observer altitude or a selectable calculated observation.
export function createLocationPreview(C,widget,marks){
    const scene=widget.scene;
    const marker=marks.add({position:new C.Cartesian3(),show:false,pixelSize:12,
        color:C.Color.fromCssColorString('#eab308'),outlineColor:C.Color.WHITE,outlineWidth:2,
        disableDepthTestDistance:0});
    return point=>{
        if(point===null){marker.show=false;scene.requestRender();return true;}
        const {latitude,longitude}=point;
        if(!Number.isFinite(latitude)||!Number.isFinite(longitude)||Math.abs(latitude)>90||Math.abs(longitude)>180)return false;
        marker.position=C.Cartesian3.fromDegrees(longitude,latitude,0);
        marker.show=true;
        widget.camera.setView({destination:C.Cartesian3.fromDegrees(longitude,latitude,14000000),
            orientation:{heading:0,pitch:-Math.PI/2,roll:0},endTransform:C.Matrix4.IDENTITY});
        scene.requestRender();return true;
    };
}
