"""Use the common camera APIs in a browser with no Veda resources available."""

import json
from pathlib import Path
import subprocess


GRID = '/templates/admin/assets/position/gebco-2025-10m.bin'
HELPER = '/templates/admin/assets/core/visualizer-globe-relief.js'


def relief_files(root):
    files = {path: root / path[1:] for path in (GRID, HELPER)}
    for group in ('spatial','position','geometry','astronomy','astrology'):
        for asset in (root/'templates/admin/assets'/group).iterdir():
            if asset.is_file():files['/'+asset.relative_to(root).as_posix()]=asset
    return files


def check_preview_relief(view):
    globe=view.locator('[data-observer-location-globe]')
    view.page.wait_for_function("() => document.querySelector('[data-observer-location-globe]').dataset.reliefSource==='overview'", timeout=30000)
    assert globe.get_attribute('data-relief-source')=='overview'
    relief=view.locator('[data-earth-relief]')
    assert relief.is_enabled() and relief.is_checked()
    relief.uncheck()
    relief.check()


def check_relief(page):
    root = Path(__file__).resolve().parents[1]
    receipt = json.loads(subprocess.check_output(['php', '-r',
        'require "system/core/api.php";echo json_encode(cms_core_api_call("block.position.relief_overview",[],null,1));'],
        cwd=root))
    page.evaluate("""async receipt=>{
        const C=await runtime.cesium;
        const {loadGlobeRelief,attachGlobeRelief}=await import('/templates/admin/assets/core/visualizer-globe-relief.js');
        if(await loadGlobeRelief(C,{...receipt,sha256:'0'.repeat(64)}))throw Error('Incorrect grid accepted');
        const relief=await loadGlobeRelief(C,receipt);
        if(!relief?.imagery)throw Error('Verified offline terrain or shade unavailable');
        const coords=[[86.9,27.98],[-140,-10],[-180,-12],[180,-12]].map(p=>C.Cartographic.fromDegrees(...p));
        const values=await C.sampleTerrain(relief.terrain,5,coords);
        if(!(values[0].height>4000&&values[1].height===0&&Math.abs(values[2].height-values[3].height)<1))
            throw Error('Mountain, ocean or seam height incorrect: '+values.map(p=>p.height));
        const w=new C.CesiumWidget('earth',{baseLayer:false,skyBox:false,skyAtmosphere:false});
        const scene=w.scene,flat=scene.globe.terrainProvider;
        window.reliefFixture={w,scene,flat,position:coords[0],show:attachGlobeRelief(C,scene,relief)};
        w.camera.setView({destination:C.Cartesian3.fromDegrees(86.9,27.98,45000)});
    }""", receipt)
    page.wait_for_function('reliefFixture.scene.globe.getHeight(reliefFixture.position)>4000', timeout=45000)
    page.evaluate("""()=>{
        const {w,scene,flat,show}=reliefFixture;
        show(false);
        if(scene.globe.terrainProvider!==flat||scene.imageryLayers.get(0).show)throw Error('Relief stayed visible');
        show(true);
        if(scene.globe.terrainProvider===flat||!scene.imageryLayers.get(0).show)throw Error('Relief did not return');
        w.destroy();
    }""")
    print('GLOBAL_RELIEF_WEBGL=PASS Himalayan elevation, ocean, antimeridian, globe geometry and layer switch')


def check_independent_cameras(browser, origin):
    page = browser.new_page(viewport={'width': 640, 'height': 480})
    base = '/vendor/spatial-renderers/assets/'
    core = '/templates/admin/assets/core/'
    requests, unexpected, errors = [], [], []
    def route(r):
        url = r.request.url
        if url == origin + '/independent-camera':
            r.fulfill(content_type='text/html', body='<!doctype html><link rel="icon" href="data:,">'
                      '<canvas id="local" width="300" height="200"></canvas>'
                      '<div id="earth" style="width:300px;height:200px"></div>')
        elif url.startswith((origin + '/templates/admin/assets/', origin + base)):
            path = url[len(origin):]
            requests.append(path)
            if path.endswith('/Cesium.csp.js') and requests.count(path) == 1:
                r.abort()
            else:
                r.continue_()
        elif url.startswith(('data:', 'blob:')):
            r.continue_()
        else:
            unexpected.append(url)
            r.abort()
    page.route('**/*', route)
    page.on('pageerror', lambda error: errors.append(str(error)))
    try:
        page.goto(origin + '/independent-camera')
        page.evaluate("""async base=>{
            const {loadVisualizerRuntime}=await import('/templates/admin/assets/core/visualizer-runtime.js');
            let refused=false;
            try{loadVisualizerRuntime('/unregistered/');}catch{refused=true;}
            if(!refused)throw Error('Unexpected renderer route');
            window.runtime=loadVisualizerRuntime(base);
            if(runtime!==loadVisualizerRuntime(base))throw Error('Separate loader for the same set');
        }""", base)
        assert not any(path.startswith(base) for path in requests)
        page.evaluate("""async ()=>{
            const {createThreeOrbitCamera}=await import('/templates/admin/assets/core/visualizer-three-camera.js');
            const pending=runtime.three;
            if(runtime.three!==pending)throw Error('Concurrent Three loads');
            const [T,{OrbitControls}]=await pending;
            const source={position:[0,-10,5],target:[0,0,0],up:[0,0,1]};
            const canvas=document.getElementById('local');
            const camera=createThreeOrbitCamera(T,OrbitControls,canvas,source,[]);
            window.orbit=camera;
            window.changes=0;
            camera.onCameraChange(()=>++window.changes);
            const same=(a,b)=>a.every((v,i)=>Math.abs(v-b[i])<1e-8);
            const initial=camera.cameraOrbit();
            if(!same(initial.position,source.position)||!same(initial.target,source.target))throw Error('ENU axes');
            if(!camera.restoreOrbit({position:[4,-8,3],target:[1,0,0]})||
                camera.restoreOrbit({position:[1e5,0,0],target:[0,0,0]}))throw Error('Orbit bounds');
            camera.resetCamera();
            if(!same(camera.pose().position,source.position))throw Error('Reset did not restore ENU pose');
        }""")
        assert not any('/cesiumjs/' in p or '/echarts/' in p for p in requests)
        assert sum(p.endswith('/three.module.js') for p in requests) == 1
        page.locator('#local').hover()
        page.mouse.wheel(0, -180)
        page.wait_for_function('Math.hypot(...orbit.cameraOrbit().position)<10.9')
        page.evaluate("""()=>{
            orbit.dispose();
            const p=JSON.stringify(orbit.cameraOrbit()),n=changes;
            document.querySelector('#local').dispatchEvent(new WheelEvent('wheel',{deltaY:-180,cancelable:true}));
            if(n!==changes||p!==JSON.stringify(orbit.cameraOrbit()))throw Error('Detached orbit consumed input');
        }""")
        assert page.evaluate('async ()=>{try{await runtime.cesium;return false;}catch{return true;}}')
        page.evaluate("""async ()=>{
            const {createEarthNavigation,attachEarthOverviewZoom}=await import('/templates/admin/assets/core/visualizer-cesium-camera.js');
            const pending=runtime.cesium;
            if(runtime.cesium!==pending)throw Error('Concurrent Cesium loads');
            const C=await pending;
            const widget=new C.CesiumWidget('earth',{baseLayer:false,skyBox:false,skyAtmosphere:false,
                terrainProvider:new C.EllipsoidTerrainProvider(),requestRenderMode:true});
            const scene=widget.scene, c=scene.screenSpaceCameraController;
            const nav=createEarthNavigation(C,widget);
            if(nav.hasObserver()||nav.navigate('local',false)||!nav.navigate('overview',false))throw Error('Observer-free fit');
            nav.setObserver({latitude:52,longitude:10});
            if(!nav.navigate('local',false)||Math.abs(widget.camera.positionCartographic.height-20000)>1)
                throw Error('Regional preset');
            const previousLimits=[c.minimumZoomDistance,c.maximumZoomDistance];
            c.minimumZoomDistance=100;c.maximumZoomDistance=80000;
            for(const [request,wanted] of [[5,100],[12345.6,12345.6],[90000,80000]]){
                if(!nav.restoreZoomHeight(request)||Math.abs(nav.zoomHeight()-wanted)>.1)
                    throw Error('Restored ellipsoidal height');
            }
            if(nav.restoreZoomHeight(NaN)||nav.restoreZoomHeight(-1))throw Error('Invalid zoom height');
            [c.minimumZoomDistance,c.maximumZoomDistance]=previousLimits;
            nav.navigate('local',false);
            const original=c.tiltEventTypes;
            const release=attachEarthOverviewZoom(C,scene,c,()=>true,true);
            if(c.tiltEventTypes===original)throw Error('Native pinch still active');
            const z=nav.zoomValue();
            if(!Number.isFinite(z)||!nav.setZoom(z+10)||nav.zoomValue()!==z+10)throw Error('Logarithmic slider');
            const wheel=()=>scene.canvas.dispatchEvent(new WheelEvent('wheel',{deltaY:-120,cancelable:true}));
            const height=widget.camera.positionCartographic.height;
            wheel();
            const next=widget.camera.positionCartographic.height;
            if(next>=height)throw Error('Ellipsoid zoom did not approach Earth');
            release();release();wheel();
            if(c.tiltEventTypes!==original||widget.camera.positionCartographic.height!==next)throw Error('Zoom disposal');
            widget.destroy();
        }""")
        check_relief(page)
        page.evaluate("""async ()=>{
            const {visualizerCesium}=await import('/templates/admin/assets/spatial/renderer-cesium.js');
            const model={format:1, frame:'WGS84-ECEF-m',model_sha256:'a'.repeat(64),dataset_sha256:'b'.repeat(64),
                points:[],paths:[],camera:{position:['18000000','0','9000000'],target:['0','0','0'],up:['0','0','1']}};
            const host=document.getElementById('earth');
            const adapter=await visualizerCesium(await runtime.cesium,host,model,{
                locationPreview:true,openingSky:[{id:'sample',label:'Sample',vector:[0,1,0]}]});
            if(!await adapter.basemapSettled||!adapter.basemapReady||!adapter.celestialShellVisible()||adapter.hasEarthObserver())
                throw Error('Independent sky or geographic layer');
            adapter.setPreviewLocation({latitude:50,longitude:10});
            if(!adapter.hasEarthObserver()||host.querySelectorAll('canvas').length!==1)
                throw Error('Independent observer or canvas');
            adapter.dispose();
        }""")
        print('INDEPENDENT_OPENING_SKY_BROWSER=PASS single canvas, basemap, sky and observer without Veda')
        assert sum(p.endswith('/Cesium.csp.js') for p in requests) == 2
        assert not any('/echarts/' in p for p in requests)
        assert not unexpected and not errors, (unexpected, errors)
        print('INDEPENDENT_CAMERA_BROWSER=PASS Three orbit, ENU, gestures, Cesium presets, retry and disposal')
    finally:
        page.close()
