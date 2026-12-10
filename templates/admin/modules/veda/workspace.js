// SPDX-License-Identifier: MIT
import {visualizerCesium} from './renderer-cesium.js';
import {visualizerECharts} from './renderer-echarts.js';
import {mountAstrologyLayer} from './astrology-layer.js';
import {localAnalysisAdapter,visualizerVendorController,visualizerVendorTimeline} from './renderer-shared.js';
import {attachResultTabs} from './result-tabs.js';
import {attachAnalysisViews} from './analysis-views.js';
import {attachSectionOverlay} from './section-overlay.js';
import {attachTerrainPlan} from './terrain-plan.js';
import {attachNativeTerrainMetrics} from './terrain-metrics.js';
import {attachTerrainEvidence} from './terrain-evidence.js';
import {attachTerrainDetail,terrainDetailPacket,terrainDetailCameraCandidate} from './terrain-detail.js';
import {attachNativeGradientMap} from './terrain-gradient-map.js';
import {attachNativeSolarMap} from './terrain-solar.js';
import {nativeSolarFaceBinding,attachNativeSolarSurface} from './terrain-solar-surface.js';
import {attachEarthControls} from './renderer-location.js';
import {attachObservationTime} from './time-display.js';
import {mountLocalHud} from './local-hud.js';
import {attachSpatialControls,initialSpatialPresentation} from './scene-controls.js';
import {vedaLocale,vedaChartLocale} from './vendor-locale.js';
import {regionalVisibleViewport,regionalCameraViewport,regionalViewportTransform} from '../../assets/core/terrain-region-selection.js';

// The caller supplies an already authorized, immutable server model.
// The loader accepts only the fixed local resource prefix; no URL from data.
const allowedBases=new Set(['/vendor/spatial-renderers/assets/']);
let runtime=null;
function script(src){
    return new Promise((resolve,reject)=>{
        const node=document.createElement('script');node.src=src;
        node.onload=resolve;node.onerror=()=>{node.remove();reject(new Error('Renderer script unavailable'));};
        document.head.append(node);
    });
}
function loadRuntime(base){
    if(!allowedBases.has(base))throw new Error('Invalid local renderer route');
    if(runtime&&runtime.base!==base)throw new Error('Renderer base changed');
    if(!runtime){
        const cesiumBase=base+'cesiumjs/Build/Cesium/';
        window.CESIUM_BASE_URL=cesiumBase;
        // Individual promises allow startup diagnostics even if one vendor
        // fails. All original vendor identities are checked by the adapters.
        const promises={};
        const once=(key,load)=>{
            if(!promises[key]){promises[key]=load();promises[key].catch(()=>{});}
            return promises[key];
        };
        runtime={base,get cesium(){return once('cesium',()=>script(cesiumBase+'Cesium.csp.js').then(()=>window.Cesium));},
            get three(){return once('three',()=>Promise.all([import(base+'threejs/build/three.module.js'),import(base+'threejs/examples/jsm/controls/OrbitControls.js')]));},
            get chart(){return once('chart',()=>script(base+'echarts/dist/echarts.min.js').then(()=>window.echarts));}};
    }
    return runtime;
}
// Initial geographic globe reuses the admitted renderer and neutral model.
export async function mountObserverGlobe(host,model,creditContainer){
    const r=loadRuntime('/vendor/spatial-renderers/assets/');
    const adapter=await visualizerCesium(await r.cesium,host,model,{locationPreview:true,creditContainer});
    const abort=new AbortController();
    let resize,sync=()=>{},disposed=false;
    try{
        resize=new ResizeObserver(()=>adapter.resize());resize.observe(host);
        sync=attachEarthControls(host.closest('[data-observer-location-view]'),adapter,abort.signal);
    }catch(e){abort.abort();resize?.disconnect();adapter.dispose();throw e;}
    return {...adapter,setPreviewLocation(point){const ok=adapter.setPreviewLocation(point);sync();return ok;},
        dispose(){if(disposed)return;disposed=true;abort.abort();resize.disconnect();adapter.dispose();}};
}
function attachPicking(host,adapter,panel,select,signal,pickHud=()=>false){
    const pointers=new Map();let dragged=false;
    host.addEventListener('pointerdown',e=>{
        if(pointers.size===0)dragged=false;else dragged=true;
        pointers.set(e.pointerId,[e.clientX,e.clientY]);
    },{signal});
    window.addEventListener('pointermove',e=>{
        const start=pointers.get(e.pointerId);
        if(start&&Math.hypot(e.clientX-start[0],e.clientY-start[1])>5)dragged=true;
    },{signal,capture:true});
    window.addEventListener('pointerup',e=>pointers.delete(e.pointerId),{signal,capture:true});
    window.addEventListener('pointercancel',e=>{if(pointers.delete(e.pointerId))dragged=true;},{signal,capture:true});
    window.addEventListener('blur',()=>{pointers.clear();dragged=true;},{signal});
    host.addEventListener('click',e=>{
        if(dragged||pointers.size||e.target.tagName!=='CANVAS')return;
        if(pickHud(e.clientX,e.clientY))return;
        const rect=host.getBoundingClientRect(),pick=adapter.pick(e.clientX-rect.left,e.clientY-rect.top);
        select(panel,adapter.scene_sha256,pick?.object_id??null);
    },{signal});
}
function attachTimeline(root,models,panels,select,signal){
    const slider=root.querySelector('[data-sky-time]'),clock=root.querySelector('[data-sky-clock]'),
        legend=root.querySelector('[data-sky-legend]'),tbody=root.querySelector('[data-sky-samples]'),
        previous=root.querySelector('[data-sky-step="-1"]'),next=root.querySelector('[data-sky-step="1"]'),
        play=root.querySelector('[data-sky-play]');
    if(!slider||!clock||!legend||!tbody||!previous||!next||!play)throw new Error('Observation controls unavailable');
    const o=models.observation,locale=vedaLocale(root.lang||document.documentElement.lang||'en');
    const decimal=new Intl.NumberFormat(locale,{minimumFractionDigits:3,maximumFractionDigits:3,useGrouping:false});
    const coordinate=new Intl.NumberFormat(locale,{maximumFractionDigits:8,useGrouping:false});
    root.querySelector('[data-sky-source]').textContent=o.engine.provider+' '+o.engine.version+
        ' · WGS84 '+coordinate.format(Number(o.observer.latitude))+'°, '+coordinate.format(Number(o.observer.longitude))+'° · '+(o.mode==='topocentric-geometric'?root.dataset.modeTopocentric:root.dataset.modeGeocentric);
    const reference=root.querySelector('[data-sky-reference]'),surface=root.querySelector('[data-sky-surface]');
    if(reference&&o.reference_rings){
        const r=o.reference_rings;
        reference.textContent=reference.dataset.equator+' · '+reference.dataset.ecliptic+' · '+reference.dataset.zodiac+
            ' · UTC '+new Date(r.utc*1000).toISOString();
        reference.hidden=false;
    }
    if(surface&&o.terrain_sha256){
        const t=o.terrain_surface;
        surface.textContent=t?.faces?surface.dataset.label+' · '+({complete:surface.dataset.complete,partial:surface.dataset.partial,unavailable:surface.dataset.unavailable}[t.state]??surface.dataset.unavailable)+' · '+t.faces+' △ · ×'+t.stride+
            ' · SHA-256 '+t.dataset_sha256:surface.dataset.unavailable;
        surface.hidden=false;
    }
    const names=new Map(models.legend.map(v=>[v.id,v.label]));
    legend.replaceChildren();
    for(const v of models.legend){
        const key=document.createElement('span'),swatch=document.createElement('span');
        key.className='key';swatch.className='swatch';swatch.style.backgroundColor=v.color;
        key.append(swatch,document.createTextNode(v.label));legend.append(key);
    }
    const byEpoch=new Map();
    for(const sample of models.samples){
        if(!byEpoch.has(sample.epoch))byEpoch.set(sample.epoch,[]);
        byEpoch.get(sample.epoch).push(sample);
    }
    // Only the site view owns the section calculation form. A numerical
    // layer remains tied to its exact UTC sample, never the moving mesh.
    const scope=root.closest('[data-veda-observer]'),section=scope?.querySelector('[data-section-solar]'),
        sectionTime=scope?.querySelector('input[name="sky_section_time"]'),stale=section?.querySelector('[data-section-stale]'),
        viewStale=root.querySelector('[data-section-view-stale]');
    let gridChanged=false;
    if(sectionTime?.form)for(const name of ['sky_start','sky_hours','sky_minutes']) {
        sectionTime.form.elements.namedItem(name)?.addEventListener('change',()=>{
            gridChanged=true;sectionTime.value='';if(stale)stale.hidden=false;if(viewStale)viewStale.hidden=false;
        },{signal});
    }
    const count=models.timeline.frames.length,format=new Intl.NumberFormat(locale,{maximumFractionDigits:0});
    slider.max=String(count-1);let timer=null,closed=false;
    function stop(){
        if(timer!==null){clearInterval(timer);timer=null;}
        play.setAttribute('aria-label',play.dataset.playLabel);play.title=play.dataset.playLabel;play.setAttribute('aria-pressed','false');
    }
    const timeDisplay=attachObservationTime(root,models,clock,locale,signal,stop);
    const astrology=mountAstrologyLayer(root,models,panels,names,locale,signal);
    const solarToggle=root.querySelector('input[data-solar-display]');
    let currentSun=null;
    const syncSolar=()=>{
        const enabled=solarToggle?.checked===true;
        panels[0].setSolarSample?.(enabled?currentSun:null);
        panels[1].setSolarSample?.(currentSun,o.mode,enabled);
    };
    if(solarToggle){
        solarToggle.disabled=!models.samples.some(s=>s.body==='sun');
        solarToggle.checked=!solarToggle.disabled&&solarToggle.dataset.solarVisible==='on';
        solarToggle.addEventListener('change',()=>{
            solarToggle.dataset.solarVisible=solarToggle.checked?'on':'off';syncSolar();
        },{signal});
    }
    const timeline=visualizerVendorTimeline(models.timeline,panels,v=>{
        slider.value=String(v.index);timeDisplay.update(v.epoch);
        // A dynamic packet is independent of the fixed fallback calculation.
        // Keep its anchor unchanged so a camera viewport request remains physical-identical.
        if(sectionTime&&!gridChanged&&(models.section_solar_timeline?.state!=='ready'||!sectionTime.value))sectionTime.value=new Date(v.epoch*1000).toISOString().slice(0,19);
        if(stale)stale.hidden=!gridChanged&&section.dataset.sectionEpoch===String(v.epoch);
        if(viewStale)viewStale.hidden=!gridChanged&&section?.dataset.sectionEpoch===String(v.epoch);
        previous.disabled=v.index===0;next.disabled=v.index===count-1;
        if(v.index===count-1)stop();
        tbody.replaceChildren();
        const samples=byEpoch.get(v.epoch)??[];
        currentSun=samples.find(s=>s.body==='sun')??null;syncSolar();
        astrology(v.index);
        for(const s of samples){
            const tr=document.createElement('tr'),cell=document.createElement('td'),button=document.createElement('button');
            button.type='button';button.textContent=names.get(s.body)??s.body;button.dataset.skyObject=s.object_id;
            cell.append(button);tr.append(cell);
            for(const value of [decimal.format(Number(s.altitude_degrees)),
                s.azimuth_degrees===null?'—':decimal.format(Number(s.azimuth_degrees)),
                s.distance_km===null?'—':format.format(Number(s.distance_km))]){
                const td=document.createElement('td');td.textContent=value;tr.append(td);
            }tbody.append(tr);
        }
        root.dispatchEvent(new Event('veda:timeline'));
    });
    slider.addEventListener('input',()=>{stop();timeline.setFrame(Number(slider.value));},{signal});
    for(const b of [previous,next])b.addEventListener('click',()=>{stop();timeline.setFrame(timeline.index()+Number(b.dataset.skyStep));},{signal});
    play.addEventListener('click',()=>{
        if(timer!==null){stop();return;}
        if(closed||count<2)return;
        if(timeline.index()===count-1)timeline.setFrame(0);
        play.setAttribute('aria-label',play.dataset.pauseLabel);play.title=play.dataset.pauseLabel;play.setAttribute('aria-pressed','true');
        timer=setInterval(()=>{if(!timeline.setFrame(timeline.index()+1))stop();},800);
    },{signal});
    tbody.addEventListener('click',e=>{
        const b=e.target.closest('button[data-sky-object]');if(!b||!tbody.contains(b))return;
        stop();select(0,panels[0].scene_sha256,b.dataset.skyObject);
    },{signal});
    document.addEventListener('visibilitychange',()=>{if(document.hidden)stop();},{signal});
    const selected=section?.dataset.sectionEpoch;
    const initial=selected?models.timeline.frames.findIndex(f=>String(f.epoch)===selected):-1;
    if(!timeline.setFrame(initial>=0?initial:timeDisplay.initial()))throw new Error('Initial observation frame rejected');
    return {...timeline,stop,dispose(){closed=true;stop();timeline.dispose();}};
}

// Only the owner site form exposes the reviewed face-to-lattice mapping.
// A settled gesture can submit one ordinary guarded POST, never a data grant.
function attachCameraViewport(root,models,adapter,signal,onViewport){
    const scope=root.closest('[data-veda-observer]');
    const button=scope?.querySelector('[data-region-camera-fit]'),status=scope?.querySelector('[data-region-camera-status]');
    const auto=scope?.querySelector('[data-region-camera-auto]');
    const form=button?.form,field=form?.elements.namedItem('region_viewport'),
        spec=form?.elements.namedItem('region_spec'),stride=form?.elements.namedItem('region_stride'),
        saved=form?.elements.namedItem('region_camera_state');
    if(!button||!status||!field||!spec||!stride||!adapter.visibleSurfaceFaces||
        button.dataset.sourceSha256!==models.observation?.terrain_surface?.source_sha256)return;
    try {
        const faces=JSON.parse(button.dataset.regionCameraFit),region=JSON.parse(spec.value).region;
        if(!Array.isArray(faces)||faces.length!==models.observation.terrain_surface.faces||!faces.length)return;
        const cameraPanel=root.dataset.initialView==='unified'?'earth':'local';
        const toolbar=root.querySelector('[data-spatial-panel="'+cameraPanel+'"] .panel-head');
        if(!toolbar||!form.id)return;
        const context=button.dataset.cameraContext;
        const automatic=!!(auto&&saved&&/^[a-f0-9]{64}$/.test(context??'')&&adapter.cameraOrbit&&adapter.restoreOrbit&&adapter.onCameraChange);
        button.setAttribute('form',form.id);toolbar.append(button,status);button.hidden=false;
        if(automatic){
            try{const state=JSON.parse(saved.value);if(state.context===context)adapter.restoreOrbit(state.orbit);}catch{}
            saved.value='';
            const label=auto.closest('label');auto.setAttribute('form',form.id);toolbar.append(label);label.hidden=false;
        }
        const snapshot=()=>JSON.stringify([...new FormData(form)].filter(([k])=>!k.startsWith('veda_evidence_')&&!k.startsWith('veda_display_')&&!['region_viewport','region_stride','region_camera_state','region_camera_auto'].includes(k)));
        const initial=snapshot();let readyAt=performance.now()+12000;
        let baseline=automatic?adapter.cameraOrbit():null;
        const detail=terrainDetailPacket(models),cameraKey=()=>JSON.stringify(adapter.cameraPose?.()??adapter.cameraOrbit());
        let timer=null,busy=false,gesturing=false,changed=false,schedule=()=>{};
        const stop=()=>{if(timer!==null)clearTimeout(timer);timer=null;};
        const canCameraRegion=()=> (!root.dataset.activeView||root.dataset.activeView==='sphere')&&
            !root.querySelector('[data-spatial-panel="'+cameraPanel+'"]')?.hidden&&adapter.spatialLayers().terrain;
        const syncCamera=()=>{
            const enabled=canCameraRegion();button.disabled=!enabled;
            if(auto)auto.closest('label').hidden=!enabled||!automatic;
            if(!enabled){changed=false;stop();status.hidden=true;}
        };
        root.addEventListener('veda:spatial-presentation',syncCamera,{signal});
        root.addEventListener('veda:analysis-view',syncCamera,{signal});syncCamera();
        const eligible=()=>!!(onViewport&&automatic&&button.dataset.viewportPhysical&&snapshot()===initial);
        const submit=async(isAuto,ground=null)=>{
            stop();if(busy||signal.aborted||document.hidden||(!ground&&!canCameraRegion())||(isAuto&&(gesturing||!auto.checked||snapshot()!==initial)))return;
            let view=ground;
            if(!view){
                const visible=regionalVisibleViewport(faces,adapter.visibleSurfaceFaces(),region.columns,region.rows);
                view=visible;
                if(isAuto){
                    let current;try{current=JSON.parse(field.value);}catch{return;}
                    const orbit=adapter.cameraOrbit();
                    if(!baseline||!orbit)return;
                    view=terrainDetailCameraCandidate(detail,regionalCameraViewport(current,visible,region.columns,region.rows,baseline,orbit),baseline,orbit);
                }
            }
            status.hidden=view!==null;if(!view)return;
            const next=JSON.stringify(view);
            if(field.value===next&&stride.value==='0'||!form.reportValidity())return;
            const orbit=automatic?adapter.cameraOrbit():null,poseKey=automatic?cameraKey():null;
            if(eligible()){
                busy=true;readyAt=performance.now()+12000;button.setAttribute('aria-busy','true');
                const controller=new AbortController();const cancel=()=>controller.abort();
                signal.addEventListener('abort',cancel,{once:true});
                form.addEventListener('submit',cancel,{once:true});
                window.addEventListener('pagehide',cancel,{once:true});
                const stillCurrent=()=>!controller.signal.aborted&&!document.hidden&&(!!ground||canCameraRegion())&&snapshot()===initial&&
                    (!isAuto||auto.checked)&&cameraKey()===poseKey;
                try {await onViewport({form,view,region,button,orbit,context,signal:controller.signal,stillCurrent});}
                catch {if(stillCurrent())status.hidden=false;}
                finally {signal.removeEventListener('abort',cancel);form.removeEventListener('submit',cancel);
                    window.removeEventListener('pagehide',cancel);busy=false;button.removeAttribute('aria-busy');
                    if(automatic&&!signal.aborted)schedule();}
                return;
            }
            if(automatic&&orbit)saved.value=JSON.stringify({context,orbit});
            field.value=next;stride.value='0';form.requestSubmit();
        };
        button.addEventListener('click',()=>submit(false),{signal});
        form.addEventListener('cms:region-viewport-request',e=>{
            if(!eligible()&&!busy)return;
            e.preventDefault();
            const view=regionalViewportTransform(e.detail?.viewport,region.columns-1,region.rows-1);
            if(view&&!busy)submit(false,view);
        },{signal});
        form.addEventListener('submit',()=>{busy=true;stop();},{signal});
        document.addEventListener('visibilitychange',()=>{if(document.hidden){changed=false;stop();}},{signal});
        window.addEventListener('pagehide',stop,{signal});
        if(automatic){
            schedule=()=>{
                stop();if(!changed||gesturing||!auto.checked||busy||document.hidden||!canCameraRegion())return;
                timer=setTimeout(()=>{changed=false;submit(true);},Math.max(750,readyAt-performance.now()));
            };
            const unsubscribe=adapter.onCameraChange(()=>{
                const orbit=adapter.cameraOrbit();
                if(!orbit){baseline=null;changed=false;stop();return;}
                if(!baseline){baseline=orbit;return;}
                changed=true;schedule();
            },active=>{
                gesturing=active;if(active)stop();else schedule();
            });
            auto.addEventListener('change',()=>{changed=false;stop();},{signal});
            signal.addEventListener('abort',()=>{unsubscribe();auto.closest('label').hidden=true;},{once:true});
        }
        signal.addEventListener('abort',()=>{stop();button.hidden=true;status.hidden=true;},{once:true});
    } catch {return;}
}
export async function mountVisualizerWorkspace(root,models,{assetBase='/vendor/spatial-renderers/assets/',state={},onViewport=null,presentation=null}={}){
    const unified=root.dataset.initialView==='unified';
    const hosts=['cesium','three','chart'].map(k=>root.querySelector('[data-renderer="'+k+'"]'));
    if(!hosts[0]||!hosts[2]||(unified?!!hosts[1]:!hosts[1])||!models?.binding)throw new Error('Invalid renderer workspace');
    // Reopen the spatial field before initialization. The unified site's
    // ENU analysis adapter has no canvas or graphics context at all.
    const layout=root.querySelector('[data-spatial-layout]');
    const sphere=root.querySelector('[data-view-panel="sphere"]');
    if(sphere)sphere.hidden=false;
    if(layout)layout.dataset.spatialLayout=unified?'unified':'both';
    for(const section of root.querySelectorAll('[data-spatial-panel],[data-result-panel]'))section.hidden=false;
    const adapters=state.adapters={},engines=state.engines={};
    Object.assign(state,{models,selection:null,changes:0,violations:[]});
    const abort=new AbortController(),signal=abort.signal;
    let controller=null,timeline=null,observer=null,disposed=false;
    const dispose=()=>{
        if(disposed)return;disposed=true;abort.abort();observer?.disconnect();timeline?.dispose();controller?.dispose();
        for(const a of Object.values(adapters))a.dispose();
    };
    state.dispose=dispose;
    document.addEventListener('securitypolicyviolation',e=>state.violations.push({directive:e.violatedDirective,blocked:e.blockedURI}),{signal});
    const select=(panel,digest,selected)=>controller?.select(panel,{observation_sha256:models.binding.observation_sha256,scene_sha256:digest,selected});
    const attempt=async(name,init)=>{
        try {adapters[name]=await init();engines[name]='ready';}
        catch(e){engines[name]=String(e?.stack||e);}
    };
    try{
        const r=loadRuntime(assetBase);
        await attempt('cesium',async()=>visualizerCesium(await r.cesium,hosts[0],models.earth,{observationMode:models.observation?.mode??null,observerLabel:root.dataset.observerLabel||'Observer',
            creditContainer:root.querySelector('[data-earth-credit]')??undefined,
            ...(unified?{localModel:models.local,observerCoordinates:models.observation.observer}:{})}));
        if(unified){
            if(engines.cesium!=='ready')throw Error('Unified renderer startup: '+engines.cesium);
            adapters.enu=localAnalysisAdapter(models.local,adapters.cesium);
        }else await attempt('three',async()=>{const [{visualizerThree},[T,O]]=await Promise.all([import('./renderer-three.js'),r.three]);return visualizerThree(T,hosts[1],models.local,O.OrbitControls,root.dataset.observerLabel||'Observer');});
        await attempt('chart',async()=>{const E=await r.chart,lang=vedaLocale(root.lang||document.documentElement.lang);return visualizerECharts(E,hosts[2],models.chart,v=>select(2,v.scene_sha256,v.object_id),vedaChartLocale(E,lang),lang);});
        if(Object.values(engines).some(v=>v!=='ready'))throw new Error('Renderer startup: '+JSON.stringify(engines));
        const panels=state.panels=[adapters.cesium,unified?adapters.enu:adapters.three,adapters.chart];
        controller=state.controller=visualizerVendorController(models.binding,panels,v=>{
            state.selection=v;++state.changes;
            if(timeline&&v.key!==null)timeline.selectObject(0,{scene_sha256:panels[0].scene_sha256,selected:v.key});
            root.dispatchEvent(new Event('veda:selection'));
        });
        let hudPick=null;
        for(let i=0;i<2;i++)if(hosts[i])attachPicking(hosts[i],panels[i],i,select,signal,
            (x,y)=>i===0&&hudPick?.(x,y)===true);
        state.presentation=attachSpatialControls(root,panels[0],panels[1],signal,presentation??initialSpatialPresentation(root));
        attachEarthControls(root,adapters.cesium,signal);
        const point=root.querySelector('[data-earth-observer-coordinates]'),obs=models.observation?.observer;
        if(point&&obs){
            point.textContent=obs.latitude+'°, '+obs.longitude+'°';
            point.hidden=unified;
        }
        for(const b of root.querySelectorAll('[data-camera-reset]')){
            const a=adapters[b.dataset.cameraReset];if(!a?.resetCamera)throw new Error('Invalid camera control');
            b.addEventListener('click',()=>a.resetCamera(),{signal});
        }
        if(models.timeline)timeline=state.timeline=attachTimeline(root,models,panels,select,signal);
        attachCameraViewport(root,models,panels[1],signal,onViewport);
        observer=new ResizeObserver(entries=>{
            if(disposed)return;
            for(const entry of entries){const i=hosts.indexOf(entry.target);
                if(i>=0&&entry.contentRect.width>0&&entry.contentRect.height>0)panels[i].resize();}
        });
        for(const host of hosts)if(host)observer.observe(host);
        state.resultTabs=attachResultTabs(root,signal,()=>adapters.chart.resize());
        state.analysisViews=attachAnalysisViews(root,models,panels,state.resultTabs,state.presentation,
            id=>select(1,panels[1].scene_sha256,id),signal);
        if(unified)hudPick=mountLocalHud(root,models,adapters.cesium,timeline,id=>select(0,panels[0].scene_sha256,id),signal);
        state.sectionOverlay=attachSectionOverlay(root,models,panels[1],
            id=>select(1,panels[1].scene_sha256,id),signal,timeline);
        state.terrainPlan=attachTerrainPlan(root,models,panels[1],
            id=>select(1,panels[1].scene_sha256,id),signal);
        attachNativeTerrainMetrics(root,models);
        state.nativeGradientMap=attachNativeGradientMap(root,models,signal);
        const solarBinding=nativeSolarFaceBinding(models);
        const solarLink=solarBinding?{faces:solarBinding.faces,cells:solarBinding.cells,selected:()=>panels[1].selected(),
            select:id=>select(1,panels[1].scene_sha256,id)}:null;
        state.nativeSolarMap=attachNativeSolarMap(root,models,timeline,signal,solarLink);
        state.nativeSolarSurface=attachNativeSolarSurface(root,solarBinding,timeline,panels,state.terrainPlan,signal);
        state.terrainDetail=attachTerrainDetail(root,models,panels[1],state.terrainPlan,signal);
        state.terrainEvidence=attachTerrainEvidence(root,models,timeline,solarLink,signal);
        state.ready=true;root.dataset.rendererState='ready';
        return state;
    }catch(e){state.error=String(e);root.dataset.rendererState='error';dispose();throw e;}
}
