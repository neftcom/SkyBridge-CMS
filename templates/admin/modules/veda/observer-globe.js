// SPDX-License-Identifier: MIT
import {loadVisualizerRuntime} from '../../assets/core/visualizer-runtime.js';
import {visualizerCesium} from '../../assets/spatial/renderer-cesium.js';
import {attachEarthControls} from '../../assets/spatial/renderer-location.js';
import {attachLayerChoices} from './analysis-presentation.js';

// Initial geographic globe reuses the admitted renderer and neutral model.
export async function mountObserverGlobe(host,model,creditContainer){
    const r=loadVisualizerRuntime('/vendor/spatial-renderers/assets/');
    const adapter=await visualizerCesium(await r.cesium,host,model.scene??model,{locationPreview:true,openingSky:model.sky??[],creditContainer,reliefOverview:model.relief_overview});
    const abort=new AbortController();
    const view=host.closest('[data-observer-location-view]');
    let resize,sync=()=>{},disposed=false;
    try{
        resize=new ResizeObserver(()=>adapter.resize());resize.observe(host);
        sync=attachEarthControls(view,adapter,abort.signal);
        attachLayerChoices(view,abort.signal);
    }catch(e){abort.abort();resize?.disconnect();adapter.dispose();throw e;}
    return {...adapter,get terrainAvailable(){return adapter.terrainAvailable;},
        get basemapReady(){return adapter.basemapReady;},get basemapStatus(){return adapter.basemapStatus;},
        get earthPlacesReady(){return adapter.earthPlacesReady;},get earthPlacesPending(){return adapter.earthPlacesPending;},setPreviewLocation(point){
            const height=Number(view?.dataset.cameraHeight);
            const ok=adapter.setPreviewLocation(point);
            if(ok&&point&&Number.isFinite(height)&&height>0)adapter.restoreZoomHeight(height);
            sync();return ok;
        },
        dispose(){if(disposed)return;disposed=true;abort.abort();resize.disconnect();adapter.dispose();}};
}
