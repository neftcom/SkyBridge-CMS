#!/usr/bin/env python3
"""Real staged vendor browser fixture; no live site, data, or external network."""
import hashlib
from html import escape
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import mimetypes
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import threading
from urllib.error import HTTPError
from urllib.request import urlopen

from playwright.sync_api import sync_playwright
from browser_runtime import executable
from visualizer_camera_browser import check_independent_cameras, relief_files
from veda_places_browser import city_markup, check_cities, check_display, check_spatial_panel_controls, check_unified_scene, fixture_markup, LABELS
from veda_solar_surface_browser import SOLAR_LABELS, add_solar_fixture, check_solar_surface

ROOT = Path(__file__).resolve().parents[1]
ASSET = '/vendor/spatial-renderers/assets/'
UI = '/templates/admin/modules/veda/'
CSP = ("default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; "
       "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; "
       "connect-src 'self'; worker-src 'self' blob:; font-src 'self' data:; "
       "object-src 'none'; base-uri 'none'; frame-ancestors 'none'")



def run(*args):
    return subprocess.check_output([str(x) for x in args], cwd=ROOT, timeout=300)


def browser_check(origin, model):
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=executable(), headless=True,
            args=['--no-sandbox', '--disable-dev-shm-usage', '--use-gl=angle',
                  '--use-angle=swiftshader', '--enable-unsafe-swiftshader'])
        try:
            check_independent_cameras(browser, origin)
            page = browser.new_page(viewport={'width': 1400, 'height': 1080},device_scale_factor=2)
            outside, errors, responses = [], [], []
            def route(r):
                if r.request.url.startswith(origin + '/') or r.request.url.startswith(('data:', 'blob:')):
                    r.continue_()
                else:
                    outside.append(r.request.url)
                    r.abort()
            page.route('**/*', route)
            page.on('pageerror', lambda e: errors.append(str(e)))
            page.on('response', lambda r: responses.append((r.status, r.url)) if r.status >= 400 else None)
            page.emulate_media(reduced_motion='reduce')
            page.goto(origin + '/', wait_until='load')
            page.locator('[data-renderer-state]').wait_for(state='attached', timeout=90000)
            assert page.evaluate('() => fixture.error || null') is None, (errors, responses, page.evaluate('() => fixture.engines'))
            assert page.evaluate('() => fixture.engines') == {'cesium':'ready','three':'ready','chart':'ready'}
            assert page.locator('.pane canvas').count() >= 3
            def canvas_fits(selector, square=True):
                page.wait_for_function("""([selector,square]) => {
                    const host=document.querySelector(selector),c=host?.querySelector('canvas');
                    if(!c)return false;
                    const h=host.getBoundingClientRect(),r=c.getBoundingClientRect();
                    return h.width>100&&h.height>100&&(!square||Math.abs(h.width-h.height)<2)&&
                        Math.abs(r.width-h.width)<2&&Math.abs(r.height-h.height)<2&&
                        Math.abs(r.x-h.x)<2&&Math.abs(r.y-h.y)<2;
                }""",arg=[selector,square])
            canvas_fits('[data-renderer="cesium"]')
            canvas_fits('[data-renderer="three"]')
            assert page.evaluate('() => fixture.adapters.cesium.basemapReady') is True
            assert page.evaluate('() => fixture.adapters.cesium.earthPlaceCount()')==243
            assert page.locator('[data-renderer="cesium"]').get_attribute('data-basemap') == 'ready'
            assert not page.locator('[data-earth-controls]').is_visible()
            page.locator('[data-map-menu] > summary').click()
            assert page.locator('[data-earth-controls]').is_visible()
            assert not page.locator('[data-earth-basemap-missing]').is_visible()
            assert page.evaluate('() => fixture.adapters.cesium.hasEarthObserver()')
            assert page.evaluate('() => fixture.adapters.cesium.celestialShellVisible()')
            scene_identity=page.evaluate('() => fixture.adapters.cesium.scene_sha256')
            for preset, height in [('region',500000),('local',20000)]:
                page.locator('[data-earth-view="'+preset+'"]').click()
                actual=page.evaluate("""() => Cesium.Cartographic.fromCartesian(
                    new Cesium.Cartesian3(...fixture.adapters.cesium.cameraState().position)).height""")
                assert abs(actual-height)<100, (preset,actual)
                assert page.evaluate('() => fixture.adapters.cesium.scene_sha256')==scene_identity
            page.locator('[data-earth-view="overview"]').click()
            assert page.evaluate("""() => Cesium.Cartographic.fromCartesian(
                new Cesium.Cartesian3(...fixture.adapters.cesium.cameraState().position)).height""")>=17999900
            assert page.evaluate("""() => {
                const {position:p,direction:d}=fixture.adapters.cesium.cameraState();
                return -p.reduce((s,x,i)=>s+x*d[i],0)/Math.hypot(...p)>0.999999999;
            }""")
            page.locator('[data-camera-reset="cesium"]').click()
            page.wait_for_function("() => document.querySelector('[data-earth-credit]').textContent.includes('Natural Earth')")
            assert page.locator('details[data-earth-info]').count()==0
            assert page.locator('[data-earth-credit]').is_visible()
            assert 'CesiumJS' in page.locator('[data-earth-credit]').text_content()
            assert page.locator('[data-earth-credit] img').count() == 0
            assert page.locator('[data-renderer="cesium"]').get_attribute('data-basemap-status') == 'ready'
            # Inspect actual browser-generated pixels, not just provider creation.
            colors=page.evaluate("""async () => {
                const b=await import('/templates/admin/modules/veda/earth-basemap.js');
                const raw=new Uint8Array(await (await fetch(b.EARTH_VECTOR_URL)).arrayBuffer());
                const canvas=b.renderEarthTexture(await b.earthLandPaths(raw));
                const ctx=canvas.getContext('2d');
                return [[10,50],[-140,-10]].map(([lon,lat])=>Array.from(ctx.getImageData(
                    Math.floor((lon+180)*canvas.width/360),Math.floor((90-lat)*canvas.height/180),1,1).data));
            }""")
            assert colors==[[165,184,138,255],[113,158,180,255]], colors
            assert page.evaluate("""() => ['cesium','three'].every(name=>{
                const canvas=document.querySelector('[data-renderer="'+name+'"] canvas');
                const gl=canvas.getContext('webgl2')||canvas.getContext('webgl');
                return gl?.getContextAttributes()?.alpha===true;
            })""")
            assert page.locator('[data-sky-legend] .key').count() == 2
            assert page.locator('[data-sky-samples] tr').count() == 2
            assert page.locator('[data-renderer="cesium"]').get_attribute('data-relief-source')=='regional'
            check_display(page)
            check_solar_surface(page)
            assert model['observation']['terrain_surface']['faces'] == 8
            def frame(index):
                assert page.evaluate('() => fixture.timeline.index()') == index
                assert page.evaluate('() => Object.values(fixture.adapters).map(a=>a.timeObjects().length)') == [2,2,2]
            frame(1)
            assert page.locator('[data-spatial-controls]').is_visible()
            assert page.locator('[data-spatial-panel="earth"]').is_visible()
            assert page.locator('[data-spatial-panel="local"]').is_visible()
            before_identity=page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]')
            tracks=page.locator('[data-spatial-layer="tracks"]')
            tracks.uncheck()
            assert page.evaluate("""() => [fixture.adapters.cesium,fixture.adapters.three].every(a=>
                !a.isSpatialObjectVisible('sky-track-0')&&!a.isSpatialObjectVisible('sky-point-0-0')&&
                a.isSpatialObjectVisible('sky-point-0-1')&&a.isSpatialObjectVisible('observer'))""")
            frame(1)
            bodies=page.locator('[data-spatial-layer="bodies"]')
            bodies.uncheck()
            assert page.evaluate("""() => [fixture.adapters.cesium,fixture.adapters.three].every(a=>
                !a.isSpatialObjectVisible('sky-point-0-1')&&a.project('sky-point-0-1')===null)""")
            bodies.check();tracks.check()
            for layer, object_id in [('horizon','cardinal-0'),('equator','reference-equator'),
                                     ('ecliptic','reference-ecliptic-0'),('terrain','face-0')]:
                toggle=page.locator('[data-spatial-layer="'+layer+'"]')
                assert page.evaluate('(id) => [fixture.adapters.cesium,fixture.adapters.three].every(a=>a.objectIds().has(id))',object_id), (layer,object_id,'fixture missing object')
                assert page.evaluate('(id) => [fixture.adapters.cesium,fixture.adapters.three].every(a=>a.isSpatialObjectVisible(id))',object_id), (layer,object_id,'initially hidden')
                toggle.uncheck()
                assert page.evaluate('(id) => [fixture.adapters.cesium,fixture.adapters.three].every(a=>!a.isSpatialObjectVisible(id))',object_id), (layer,object_id,'not hidden')
                if layer=='terrain':
                    assert page.evaluate('() => fixture.adapters.three.visibleSurfaceFaces().length')==0
                    assert page.locator('[data-region-camera-fit]').is_disabled()
                toggle.check()
                assert page.evaluate('(id) => [fixture.adapters.cesium,fixture.adapters.three].every(a=>a.isSpatialObjectVisible(id))',object_id), (layer,object_id,'not restored')
            check_spatial_panel_controls(page)
            assert page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]')==before_identity
            frame(1)
            assert page.locator('[data-astrology-positions] li').count() == 2
            assert page.evaluate('() => [fixture.adapters.cesium.zodiacSectorCount(),fixture.adapters.three.zodiacSectorCount()]') == [12,12]
            assert not page.locator('[data-zodiac-status]').is_visible()
            assert not page.locator('[data-house-status]').is_visible()
            assert page.locator('[data-house-positions] li').count() == 4
            assert page.evaluate('() => [fixture.adapters.cesium.houseMarkerCount(),fixture.adapters.three.houseMarkerCount()]') == [14,14]
            assert page.locator('[data-astrology-aspects] li').count() == 0
            assert page.evaluate('() => [fixture.adapters.cesium.aspectLinkCount(),fixture.adapters.three.aspectLinkCount()]') == [0,0]
            assert not page.locator('[data-section-stale]').is_visible()
            section_time = page.locator('input[name="sky_section_time"]')
            assert page.evaluate('() => Math.floor(Date.parse(document.querySelector(\'input[name="sky_section_time"]\').value+"Z")/1000)') == model['timeline']['frames'][1]['epoch']
            slider = page.locator('[data-sky-time]')
            slider.press('End')
            frame(len(model['timeline']['frames']) - 1)
            assert page.locator('[data-section-stale]').is_visible()
            assert page.evaluate('() => Math.floor(Date.parse(document.querySelector(\'input[name="sky_section_time"]\').value+"Z")/1000)') == model['timeline']['frames'][1]['epoch']
            slider.press('Home')
            slider.press('ArrowRight')
            frame(1)
            assert not page.locator('[data-section-stale]').is_visible()
            slider.press('End')
            page.locator('[data-sky-step="-1"]').click()
            frame(len(model['timeline']['frames']) - 2)
            slider.press('Home')
            frame(0)
            assert page.locator('[data-astrology-aspects] li').count() == 1
            assert page.evaluate('() => [fixture.adapters.cesium.aspectLinkCount(),fixture.adapters.three.aspectLinkCount()]') == [1,1]
            assert '♓' in page.locator('[data-astrology-positions]').inner_text()
            page.locator('[data-astrology-zodiac]').select_option('tropical')
            assert '♈' in page.locator('[data-astrology-positions]').inner_text()
            page.locator('[data-zodiac-toggle]').uncheck()
            assert page.evaluate('() => [fixture.adapters.cesium.zodiacSectorCount(),fixture.adapters.three.zodiacSectorCount()]') == [0,0]
            assert page.evaluate('() => [fixture.adapters.cesium.houseMarkerCount(),fixture.adapters.three.houseMarkerCount()]') == [14,14]
            page.locator('[data-aspect-toggle]').uncheck()
            assert page.evaluate('() => [fixture.adapters.cesium.aspectLinkCount(),fixture.adapters.three.aspectLinkCount()]') == [0,0]
            assert page.locator('[data-astrology-aspects] li').count() == 1
            page.locator('[data-zodiac-toggle]').check()
            page.locator('[data-aspect-toggle]').check()
            page.locator('[data-house-system]').select_option('whole-sign')
            assert not page.locator('[data-house-status]').is_visible()
            assert page.evaluate('() => [fixture.adapters.cesium.houseMarkerCount(),fixture.adapters.three.houseMarkerCount()]') == [14,14]
            page.locator('[data-house-system]').select_option('equal')
            page.locator('[data-house-toggle]').uncheck()
            assert page.evaluate('() => [fixture.adapters.cesium.houseMarkerCount(),fixture.adapters.three.houseMarkerCount()]') == [0,0]
            assert page.evaluate('() => [fixture.adapters.cesium.zodiacSectorCount(),fixture.adapters.three.zodiacSectorCount()]') == [12,12]
            page.locator('[data-house-toggle]').check()
            assert page.evaluate('() => [fixture.adapters.cesium.houseMarkerCount(),fixture.adapters.three.houseMarkerCount()]') == [14,14]
            page.locator('[data-astrology-toggle]').uncheck()
            assert page.evaluate('() => [fixture.adapters.cesium.zodiacSectorCount(),fixture.adapters.three.zodiacSectorCount()]') == [0,0]
            assert page.evaluate('() => [fixture.adapters.cesium.houseMarkerCount(),fixture.adapters.three.houseMarkerCount()]') == [0,0]
            assert page.evaluate('() => [fixture.adapters.cesium.aspectLinkCount(),fixture.adapters.three.aspectLinkCount()]') == [0,0]
            page.locator('[data-astrology-toggle]').check()
            assert page.evaluate('() => [fixture.adapters.cesium.zodiacSectorCount(),fixture.adapters.three.zodiacSectorCount()]') == [12,12]
            assert page.evaluate('() => [fixture.adapters.cesium.aspectLinkCount(),fixture.adapters.three.aspectLinkCount()]') == [1,1]
            page.locator('[data-result-tab="samples"]').click()
            page.locator('[data-sky-samples] button').first.click()
            assert page.evaluate('() => fixture.selection.key') == 'sky-point-0-0'
            assert page.evaluate('() => [fixture.adapters.cesium.selected(),fixture.adapters.three.selected()]') == ['sky-point-0-0'] * 2
            assert page.evaluate('''() => fixture.controller.select(0,{
                observation_sha256:fixture.models.binding.observation_sha256,
                scene_sha256:fixture.adapters.cesium.scene_sha256,selected:'face-0'})''')
            assert page.evaluate('() => Object.values(fixture.adapters).map(a=>a.selected())') == ['face-0','face-0',None]
            frame(0)
            # Real renderer frustum -> native lattice -> one guarded form submission.
            assert len(page.evaluate('() => fixture.adapters.three.visibleSurfaceFaces()')) == 8
            page.evaluate("""() => {
                window.viewportPosts=[];window.cameraPosts=[];
                document.querySelector('#observer-form').addEventListener('submit',e=>{
                    e.preventDefault();viewportPosts.push(JSON.parse(e.target.elements.region_viewport.value));
                    cameraPosts.push(JSON.parse(e.target.elements.region_camera_state.value));
                });
            }""")
            fit=page.locator('[data-region-camera-fit]')
            assert fit.is_visible()
            auto=page.locator('[data-region-camera-auto]')
            assert auto.is_visible() and auto.is_checked()
            assert page.evaluate("() => !fixture.adapters.three.restoreOrbit({position:[0,0,0],target:[0,0,0]})")
            assert page.evaluate("() => fixture.adapters.three.restoreOrbit(fixture.adapters.three.cameraOrbit())")
            # Restore the original calculation form before allowing an automatic request.
            page.evaluate('() => fixture.timeline.setFrame(1)')
            # Disable and re-enable explicitly: no mode reset on absent saved orbit.
            auto.uncheck();assert not auto.is_checked();auto.check()
            page.evaluate("""() => {
                const adapter=fixture.adapters.three,orbit=adapter.cameraOrbit();
                orbit.position=orbit.position.map((v,i)=>orbit.target[i]+(v-orbit.target[i])*1.01);
                if(!adapter.restoreOrbit(orbit))throw Error('Orbit rejected');
            }""")
            page.wait_for_function('() => viewportPosts.length === 1',timeout=20000)
            fit.click();fit.click()
            assert page.evaluate("() => cameraPosts.length===1 && cameraPosts[0].context==='a'.repeat(64)")
            assert page.evaluate('() => viewportPosts') == [{'column_start':0,'column_end':2,'row_start':0,'row_end':2}]
            for key in ('cesium','three'):
                assert page.evaluate('(k)=>fixture.adapters[k].objectIds().has("face-0")', key)
                page.locator('[data-camera-reset="'+key+'"]').click()
            assert not page.evaluate('() => fixture.violations')
            assert not outside and not errors and not responses, (outside,errors,responses)
            page.evaluate('() => fixture.dispose()')
            assert page.locator('.pane canvas').count() == 0
            assert not page.evaluate('() => fixture.controller.select(0,{})')
            print('VEDA_REAL_RENDERER_BROWSER=PASS browser='+browser.version)
            check_unified_scene(page,origin)
            assert not outside and not errors and not responses,(outside,errors,responses)
            page.goto(origin+'/preview',wait_until='load')
            view=page.locator('[data-observer-location-view]')
            page.wait_for_function("() => document.querySelector('[data-observer-location-view]').dataset.globeReady==='1'",timeout=90000)
            globe=view.locator('[data-observer-location-globe]')
            grid=view.locator('[data-observer-coordinate-grid]')
            marker=grid.locator('[data-observer-coordinate-marker]')
            assert globe.get_attribute('data-basemap-status')=='ready'
            assert globe.locator('canvas').count()==1
            canvas_fits('[data-observer-location-globe]', square=False)
            page.set_viewport_size({'width':800,'height':1000})
            canvas_fits('[data-observer-location-globe]', square=False)
            assert grid.evaluate("(e) => getComputedStyle(e).display")=='none'
            assert marker.get_attribute('visibility')=='hidden'
            assert not marker.is_visible()
            page.locator('input[name="sky_latitude"]').fill('52.25')
            assert marker.get_attribute('visibility')=='hidden'
            assert not marker.is_visible()
            assert view.locator('[data-observer-coordinate-value]').inner_text()=='52.25°, 0°'
            page.locator('[data-earth-view="region"]').click()
            assert not marker.is_visible()
            assert view.locator('details[data-earth-info]').count()==0
            assert view.locator('[data-earth-credit]').is_visible()
            assert 'Natural Earth' in view.locator('[data-earth-credit]').inner_text()
            assert not outside and not errors and not responses,(outside,errors,responses)
            check_cities(page,view)
            print('VEDA_OBSERVER_REAL_BROWSER=PASS: exactly one observer presentation, local map and plain attribution')
            # A separate page deliberately refuses the native runtime. The
            # original geographic fallback and marker must then remain visible.
            failed=browser.new_page(viewport={'width': 1000, 'height': 850})
            def refuse_runtime(r):
                if r.request.url.endswith('/Cesium.csp.js'):r.abort()
                elif r.request.url.startswith(origin+'/') or r.request.url.startswith(('data:','blob:')):r.continue_()
                else:r.abort()
            failed.route('**/*',refuse_runtime)
            failed.goto(origin+'/preview',wait_until='load')
            failed.locator('[data-observer-globe-status]').wait_for(state='visible',timeout=30000)
            assert failed.locator('[data-observer-coordinate-grid]').is_visible()
            assert failed.locator('[data-observer-coordinate-marker]').is_visible()
            assert not failed.locator('[data-observer-location-globe]').is_visible()
            failed.close()
            print('VEDA_OBSERVER_FALLBACK_BROWSER=PASS')
        finally:
            browser.close()


with tempfile.TemporaryDirectory(prefix='cms-veda-browser-') as name:
    work = Path(name).resolve()
    verified, site = work / 'verified', work / 'site'
    module = site / 'modules/veda'
    module.mkdir(parents=True)
    (site/'vendor/spatial-renderers').mkdir(parents=True)
    shutil.copyfile(ROOT / 'VERSION', site / 'VERSION')
    shutil.copyfile(ROOT / 'modules/veda/module.json', module / 'module.json')
    build = (site / 'VERSION').read_text(encoding='ascii').splitlines()[1]
    run(sys.executable, '-B', ROOT / 'docs/tools/import-veda-vendors.py', '--output', verified)
    run('php', ROOT / 'docs/tools/stage-browser-set.php', 'spatial-renderers', verified, site, build)
    raw = run('php', ROOT / 'tests/visualizer-spatial-sky.php', '--browser-model')
    model = json.loads(raw)
    assert model['observation']['engine']['provider'] == 'fixture'
    camera_faces=run('php', ROOT / 'tests/visualizer-spatial-sky.php', '--browser-camera-map').decode()
    raw=add_solar_fixture(model,camera_faces)
    camera_fields=('<input name="region_viewport" value="'+escape(json.dumps({'column_start':0,'column_end':1,'row_start':0,'row_end':1}),quote=True)+'"><input name="region_stride" value="0">'
        '<input name="region_spec" value="'+escape(json.dumps({'region':{'columns':3,'rows':3}}),quote=True)+'">'
        '<input name="region_camera_state"><input type="hidden" name="region_camera_mode_present" value="1"><label hidden><input type="checkbox" name="region_camera_auto" value="1" data-region-camera-auto checked>Auto</label>'
        '<button type="button" data-camera-context="'+'a'*64+'" data-region-camera-fit="'+escape(camera_faces,quote=True)+'" data-source-sha256="'+
        model['observation']['terrain_surface']['source_sha256']+'" hidden>Fit terrain</button>'
        '<output data-region-camera-status hidden>Unavailable</output>').encode()
    markup=fixture_markup(run,ROOT,LABELS+SOLAR_LABELS,model['observation']['section_sha256'])
    unified=fixture_markup(run,ROOT,LABELS+SOLAR_LABELS+' local_hud local_hud_help cardinal_labels',
        model['observation']['section_sha256'],True).replace(b'data-cardinals="Fixture"',b'data-cardinals="N|E|S|W"')
    html = (b'<!doctype html><html lang="en"><meta charset="utf-8"><title>Renderer fixture</title>'
            b'<link rel="icon" href="data:,"><link rel="stylesheet" href="/templates/admin/modules/veda/workspace.css"><link rel="stylesheet" href="/templates/admin/modules/veda/viewport-controls.css">'
            b'<link rel="stylesheet" href="/vendor/spatial-renderers/assets/cesiumjs/Build/Cesium/Widgets/widgets.css">'
            b'<link rel="stylesheet" href="/templates/admin/modules/veda/local-hud.css">'
            + b'<div data-veda-observer><form id="observer-form" data-region-navigation-form><input type="datetime-local" step="1" name="sky_section_time">' + camera_fields
            + b'<input name="sky_start"><input name="sky_hours"><input name="sky_minutes"></form>'
            + markup + ('<section data-section-solar data-section-epoch="%d"><p data-section-stale hidden>Stale</p></section></div>'
                        % model['timeline']['frames'][1]['epoch']).encode('ascii')
            + b'<script type="module" src="/fixture.js"></script></html>')
    script = b"""import {mountVisualizerWorkspace} from '/templates/admin/modules/veda/workspace.js';
const state=window.fixture={};
try{
    const response=await fetch('/models');
    if(!response.ok)throw new Error('Model unavailable');
    await mountVisualizerWorkspace(document.querySelector('[data-visualizer-workspace]'),await response.json(),{state});
}catch(e){
    state.error=String(e);
    document.querySelector('[data-visualizer-workspace]').dataset.rendererState='error';
    throw e;
}"""
    assets = site / 'vendor/spatial-renderers/assets'
    receipt = json.loads((assets / 'receipt.json').read_bytes())
    # Serve only exact staged members and declared static program files.
    files = {ASSET + row['path']: assets / row['path'] for row in receipt['files']}
    manifest = json.loads((module / 'module.json').read_bytes())
    files.update({'/'+p:ROOT/p for p in manifest['template_files'] if Path(p).suffix in ('.js','.css','.svg','.json')})
    for name in ('visualizer.js','visualizer-echarts.js','visualizer-runtime.js','visualizer-cesium-camera.js','visualizer-three-camera.js','terrain-region-selection.js'):
        files['/templates/admin/assets/core/'+name] = ROOT / 'templates/admin/assets/core' / name
    files.update(relief_files(ROOT))
    preview_markup=run('php','-r',
        'define("DR",$argv[1]);define("BUILD_ID",$argv[2]);'
        'require $argv[3]."/modules/veda/renderer.php";'
        'require $argv[3]."/system/core/visualizer/spatial-model.php";'
        'putenv("CMS_VISUALIZER_CANDIDATE=".BUILD_ID);'
        '$t=$h=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");'
        '$actor=["owner"=>false,"rights"=>["view"=>true]];require $argv[3]."/templates/veda/site/workspace-location.php";',
        site,build,ROOT)
    preview_html=(b'<!doctype html><html lang="en"><meta charset="utf-8"><title>Observer fixture</title>'
        b'<link rel="icon" href="data:,"><link rel="stylesheet" href="/templates/admin/modules/veda/workspace.css"><link rel="stylesheet" href="/templates/admin/modules/veda/viewport-controls.css">'
        b'<div class="veda-observer-layout"><form data-veda-location data-auto-location="0">'
        b'<input name="sky_latitude" value="51.4779"><input name="sky_longitude" value="0">'
        b'<input name="sky_height_m" value="20"><button type="button" data-location-request>Location</button>'
        b'<output data-location-status></output>'+city_markup(run,ROOT)+b'</form><section class="veda-observer-stage" data-observer-stage>'
        +preview_markup+b'</section></div><script type="module" src="/templates/admin/modules/veda/observer-location.js"></script></html>')
    memory = {'/':(html,'text/html; charset=utf-8'),'/unified':(html.replace(markup,unified,1),'text/html; charset=utf-8'),
              '/preview':(preview_html,'text/html; charset=utf-8'),'/models':(raw,'application/json'),
              '/fixture.js':(script,'text/javascript; charset=utf-8')}
    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass
        def do_GET(self):
            if self.path in memory:
                data, kind = memory[self.path]
            elif self.path in files:
                p = files[self.path]
                data = p.read_bytes()
                kind = {'.js':'text/javascript','.wasm':'application/wasm'}.get(p.suffix,
                       mimetypes.guess_type(p.name)[0] or 'application/octet-stream')
            else:
                self.send_error(404)
                return
            self.send_response(200)
            self.send_header('Content-Type', kind)
            self.send_header('Content-Security-Policy', CSP)
            self.send_header('X-Content-Type-Options', 'nosniff')
            self.send_header('Cache-Control', 'no-store')
            self.send_header('Content-Length', str(len(data)))
            self.end_headers()
            self.wfile.write(data)
    with ThreadingHTTPServer(('127.0.0.1',0), Handler) as server:
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        origin = 'http://127.0.0.1:'+str(server.server_port)
        try:
            with urlopen(origin+ASSET+'cesiumjs/Build/Cesium/SkyBridgeWorkers.js',timeout=10) as r:
                assert hashlib.sha256(r.read()).hexdigest() == 'b10e9add125eb483d7937cc0ea3565a677b77a3ced81dbdce803295ac9a2ac9a'
            for path in (ASSET+'receipt.json',ASSET+'threejs/receipt.json',
                         ASSET+'echarts/dist%2fecharts.min.js','/vendor/echarts/library/dist/echarts.min.js'):
                try:
                    urlopen(origin+path,timeout=5)
                except HTTPError as e:
                    assert e.code == 404
                else:
                    raise AssertionError('Unexpected fixture exposure: '+path)
            browser_check(origin, model)
        finally:
            server.shutdown()
            thread.join(timeout=10)

# Verify actual pixels of the shared Three.js screen-space strokes at DPR 1/2.
print(run(sys.executable, '-B', ROOT/'tests/veda-three-strokes-browser.py').decode(), end='')

# Native-cell diagram: independent DOM/SVG check at desktop and mobile widths.
print(run(sys.executable, '-B', ROOT/'tests/veda-native-gradient-browser.py').decode(), end='')

# Native disclosures and responsive workspace expansion.
print(run(sys.executable, '-B', ROOT/'tests/veda-compact-workspace-browser.py').decode(), end='')
