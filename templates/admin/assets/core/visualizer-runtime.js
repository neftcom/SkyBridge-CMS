// SPDX-License-Identifier: MIT
// Call only after the server admits the installed browser set for this build.
const rendererBase='/vendor/spatial-renderers/assets/';
let runtime;

function loadScript(src){
    return new Promise((resolve,reject)=>{
        const node=document.createElement('script');
        node.src=src;
        node.onload=resolve;
        node.onerror=()=>{
            node.remove();
            reject(new Error('Renderer script unavailable'));
        };
        document.head.append(node);
    });
}

export function loadVisualizerRuntime(base){
    if(base!==rendererBase)throw new Error('Invalid local renderer route');
    if(runtime)return runtime;
    const cesiumBase=base+'cesiumjs/Build/Cesium/';
    const pending=new Map();
    function once(key,load){
        if(!pending.has(key)){
            pending.set(key,load().catch(error=>{
                pending.delete(key);
                throw error;
            }));
        }
        return pending.get(key);
    }
    runtime=Object.freeze({
        base,
        get cesium(){
            return once('cesium',async()=>{
                window.CESIUM_BASE_URL=cesiumBase;
                await loadScript(cesiumBase+'Cesium.csp.js');
                return window.Cesium;
            });
        },
        get three(){
            return once('three',()=>Promise.all([
                import(base+'threejs/build/three.module.js'),
                import(base+'threejs/examples/jsm/controls/OrbitControls.js')
            ]));
        },
        get chart(){
            return once('chart',async()=>{
                await loadScript(base+'echarts/dist/echarts.min.js');
                return window.echarts;
            });
        }
    });
    return runtime;
}
