// SPDX-License-Identifier: MIT
import {regionalCameraOrbit} from './terrain-region-selection.js';

// Coordinates supplied by the common spatial model use east, north, up.
export function threeEnuVector(T, point){
    return new T.Vector3(point[0],point[2],-point[1]);
}
const fromThree=point=>[point.x,-point.z,point.y];

// scenePoints are prepared Three.js world positions, including any surface
// vertices. The caller owns rendering and the canvas; this adapter owns input.
export function createThreeOrbitCamera(T,OrbitControls,canvas,modelCamera,scenePoints){
    if(T?.REVISION!=='187'||typeof OrbitControls!=='function')throw Error('Unexpected Three/OrbitControls runtime');
    const vector=point=>Array.isArray(point)&&point.length===3&&point.every(Number.isFinite);
    if(!modelCamera||!['position','target','up'].every(key=>vector(modelCamera[key])))throw Error('Invalid ENU camera');
    const toThree=point=>threeEnuVector(T,point);
    const eye=toThree(modelCamera.position),target=toThree(modelCamera.target);
    const distance=eye.distanceTo(target),up=toThree(modelCamera.up);
    if(!Number.isFinite(distance)||distance===0||up.clone().cross(target.clone().sub(eye)).lengthSq()===0)
        throw Error('Invalid ENU camera orientation');
    let extent=Math.max(1,distance);
    for(const point of scenePoints)extent=Math.max(extent,point.distanceTo(eye));
    const camera=new T.PerspectiveCamera(45,1,Math.max(0.0001,distance/100000),Math.max(extent*4,distance*24));
    camera.position.copy(eye);
    camera.up.copy(up.normalize());
    camera.lookAt(target);

    const controls=new OrbitControls(camera,canvas);
    controls.target.copy(target);
    controls.cursor.copy(target);
    controls.enableDamping=false;
    controls.enablePan=true;
    controls.autoRotate=false;
    controls.minDistance=Math.max(0.001,distance/100);
    controls.maxDistance=distance*8;
    controls.maxTargetRadius=distance*2;
    controls.update();
    controls.saveState();
    const center=fromThree(target);
    const subscriptions=new Set();
    function onCameraChange(callback,gesture=()=>{}){
        const start=()=>gesture(true),end=()=>gesture(false);
        controls.addEventListener('change',callback);
        controls.addEventListener('start',start);
        controls.addEventListener('end',end);
        const remove=()=>{
            controls.removeEventListener('change',callback);
            controls.removeEventListener('start',start);
            controls.removeEventListener('end',end);
            subscriptions.delete(remove);
        };
        subscriptions.add(remove);
        return remove;
    }
    return {camera,distance,onCameraChange,
        pose(){
            camera.updateMatrixWorld();
            return {position:fromThree(camera.position),direction:fromThree(camera.getWorldDirection(new T.Vector3())),
                up:fromThree(new T.Vector3(0,1,0).applyQuaternion(camera.quaternion))};
        },
        cameraOrbit(){return {position:fromThree(camera.position),target:fromThree(controls.target)};},
        restoreOrbit(raw){
            const orbit=regionalCameraOrbit(raw,center,distance);
            if(!orbit)return false;
            camera.position.copy(toThree(orbit.position));
            controls.target.copy(toThree(orbit.target));
            controls.update();
            return true;
        },
        resetCamera(){controls.reset();},
        dispose(){
            for(const remove of subscriptions)remove();
            controls.dispose();
        }
    };
}
