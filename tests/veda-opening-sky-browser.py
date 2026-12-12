"""Guest browser check against a prepared Veda test installation with the three viewing rights."""
import sys
from playwright.sync_api import sync_playwright
from browser_runtime import executable


def check(page, url):
    page.add_init_script("""Object.defineProperty(navigator,'geolocation',{value:{
        getCurrentPosition(success, failure){window.positionFix=success;window.positionFailure=failure;}
    }});""")
    requests, errors = [], []
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.on('request', lambda r: requests.append((r.resource_type, r.method, r.url)))
    page.goto(url, wait_until='domcontentloaded')
    page.wait_for_function('typeof positionFix==="function"')
    stage = page.locator('[data-observer-stage]')
    assert stage.locator('[data-opening-sphere]').count() == 1
    assert stage.locator('[data-observer-coordinate-grid]').is_hidden()
    assert stage.locator('template[data-observer-location-model]').evaluate(
        '(t)=>JSON.parse(t.content.textContent).sky.length') > 0
    zoom=stage.locator('input[data-earth-zoom]')
    page.wait_for_function("() => !document.querySelector('[data-earth-zoom]').disabled", timeout=90000)
    original_zoom=int(zoom.input_value())
    zoom.press('ArrowLeft' if original_zoom==1000 else 'ArrowRight')
    page.wait_for_function("v=>Number(document.querySelector('[data-earth-zoom]').value)!==v", arg=original_zoom)
    height=stage.locator('[data-observer-location-view]').evaluate('el=>Number(el.dataset.cameraHeight)')
    assert height>0
    controls=stage.locator('[data-scene-tools]')
    layers=controls.locator('[data-display-menu] > summary')
    gear=controls.locator('[data-veda-observer-settings] > summary')
    layers.click()
    places=controls.locator('[data-earth-places]')
    relief=controls.locator('[data-earth-relief]')
    globe=stage.locator('[data-observer-location-globe]')
    page.wait_for_function("() => document.querySelector('[data-observer-location-globe]').dataset.reliefSource==='overview'", timeout=30000)
    assert globe.get_attribute('data-relief-source')=='overview'
    assert places.is_enabled() and places.is_checked(), 'Initial city catalogue'
    assert relief.is_enabled() and relief.is_checked(), 'Initial overview relief'
    places.uncheck()
    relief.uncheck()
    gear.click()
    controls.locator('[data-earth-relief]').wait_for(state='hidden')
    gear.press('Escape')
    assert gear.evaluate('el => !el.parentElement.open && document.activeElement===el')
    page.evaluate("""() => {window.originalStage=document.querySelector('[data-observer-stage]');
        positionFailure({code:1});}""")
    settings = page.locator('[data-veda-observer-settings]')
    assert settings.evaluate('e=>e.open') and stage.locator('[data-observer-progress]').is_visible()
    assert not any(method == 'POST' for _, method, _ in requests)
    stage.locator('[data-observer-position]').click()
    page.evaluate('positionFix({coords:{longitude:37.62,latitude:55.75,altitude:null,accuracy:10}})')
    stage.locator('[data-visualizer-workspace][data-renderer-state="ready"]').wait_for(timeout=90000)
    workspace=stage.locator('[data-visualizer-workspace]')
    assert abs(workspace.evaluate('el=>Number(el.dataset.cameraHeight)')-height)<1
    assert page.locator('input[name=sky_latitude]').input_value() == '55.75000000'
    assert page.evaluate("originalStage===document.querySelector('[data-observer-stage]')")
    assert stage.locator('[data-renderer="cesium"] canvas').count() == 1
    sphere=stage.locator('[data-view-tab="sphere"]')
    layers.click()
    terrain=controls.locator('[data-spatial-layer="terrain"]')
    bodies=controls.locator('[data-spatial-layer="bodies"]')
    tracks=controls.locator('[data-spatial-layer="tracks"]')
    planet=controls.locator('[data-earth-globe]')
    assert terrain.is_enabled() and not terrain.is_checked()
    assert places.is_enabled() and not places.is_checked()
    terrain.check()
    bodies.uncheck()
    tracks.check()
    planet.uncheck()
    assert places.is_disabled()
    layers.click()
    chart_settings=stage.locator('[data-result-tab="layers"]')
    zodiac=stage.locator('[data-astrology-zodiac]')
    houses=stage.locator('[data-house-system]')
    chart_settings.click()
    assert zodiac.input_value()=='lahiri' and houses.input_value()=='equal'
    zodiac.select_option('tropical')
    houses.select_option('whole-sign')
    chart=stage.locator('[data-result-tab="chart"]')
    chart.click()
    sphere.focus()
    sphere.press('ArrowDown')
    horizontal=stage.locator('[data-view-tab="horizontal"]')
    assert horizontal.get_attribute('aria-selected')=='true'
    assert stage.locator('[data-plane-title]').inner_text()==horizontal.get_attribute('aria-label')
    diagram=stage.locator('[data-diagram-zoom]')
    assert diagram.is_enabled() and stage.locator('[data-diagram-controls] [data-observer-position]').is_visible()
    diagram.press('End')
    area=stage.locator('[data-diagram-scroll]:visible').first
    assert area.evaluate('el=>el.scrollWidth>el.clientWidth*2 && el.scrollHeight>el.clientHeight*2')
    horizontal.press('ArrowDown')
    assert diagram.input_value()=='0'
    stage.locator('[data-view-tab="meridian"]').press('ArrowUp')
    assert diagram.input_value()=='5'
    stage.locator('[data-result-tab="plane"]').click()
    stage.locator('[data-view-tab="horizontal"]').press('ArrowUp')
    assert chart.get_attribute('aria-selected')=='true'
    assert stage.locator('[data-earth-zoom]').is_enabled()
    assert stage.locator('.veda-camera-field [data-observer-position]').is_visible()
    horizontal.click()
    layers.click()
    rays=controls.locator('[data-plane-rays]')
    rays.check()
    layers.click()
    settings.locator('summary').first.click()
    latitude = page.locator('input[name=sky_latitude]')
    latitude.fill('48.86')
    page.locator('form[data-veda-location] button[type=submit]').first.click()
    page.wait_for_function("""() => document.querySelector('[data-renderer-state=ready]') &&
        originalStage===document.querySelector('[data-observer-stage]') &&
        document.querySelector('input[name=sky_latitude]').defaultValue==='48.86'""", timeout=90000)
    assert horizontal.get_attribute('aria-selected')=='true'
    assert diagram.input_value()=='5' and area.evaluate('el=>el.scrollWidth>el.clientWidth*2')
    assert abs(workspace.evaluate('el=>Number(el.dataset.cameraHeight)')-height)<1
    layers.click()
    assert rays.is_checked() and tracks.is_checked() and not bodies.is_checked()
    assert stage.locator('[data-plane-ray]').count()==0
    bodies.check()
    assert stage.locator('[data-plane-ray]').count()>0
    layers.click()
    sphere.click()
    layers.click()
    assert terrain.is_checked() and not planet.is_checked() and places.is_disabled()
    planet.check()
    assert places.is_enabled() and not places.is_checked()
    layers.click()
    chart_settings.click()
    assert zodiac.input_value()=='tropical' and houses.input_value()=='whole-sign'
    assert stage.locator('[data-house-positions] li').count()>=2
    assert stage.locator('[data-house-status]').is_hidden()
    positions=stage.locator('[data-astrology-positions] li')
    tropical=positions.all_text_contents()
    assert tropical
    zodiac.select_option('lahiri')
    assert positions.all_text_contents()!=tropical
    zodiac.select_option('tropical')
    assert positions.all_text_contents()==tropical
    # The positions tab may be collapsed; selecting it uses the public navigation.
    chart_settings.click()
    stage.locator('[aria-controls="veda-result-positions"]').click()
    body = positions.first.locator('button')
    body.click()
    assert body.get_attribute('aria-pressed')=='true'
    assert stage.locator('[data-astrology-positions] [aria-pressed=true]').count()==1
    print('ASTROLOGY_DISPLAY_OPTIONS=PASS tropical zodiac and whole-sign houses after moving observer, derived positions redrawn')
    assert sum(kind == 'document' for kind, _, _ in requests) == 1
    assert sum(kind == 'xhr' and method == 'POST' for kind, method, _ in requests) == 2
    assert not errors, errors
    print('OBSERVATION_LAYER_CHOICES=PASS preview cities and relief, globe dependencies, tracks and projected body rays after recalculation')
    print('OPENING_SKY_POSITION=PASS initial celestial bodies, denied GPS, retry, manual update, same guest document and stage')

    # The caller continues with the successful positioned scene. Failure
    # injection must not leave its routes, UTC cursor or observer changed.
    # browser.new_page() owns its implicit context and forbids a second page.
    # A separate explicit guest context also isolates cookies and routes.
    fallback_context = page.context.browser.new_context(ignore_https_errors=True)
    try:
        fallback_page = fallback_context.new_page()
        fallback_page.add_init_script("""Object.defineProperty(navigator,'geolocation',{value:{
            getCurrentPosition(success, failure){window.positionFix=success;window.positionFailure=failure;}
        }});""")
        check_native_fallback(fallback_page, url)
    finally:
        fallback_context.close()


def check_native_fallback(page, url):
    # Hold the result entry point so the assertions inspect the first paint after positioning.
    pending = []
    page.route('**/owner.js*', lambda route: pending.append(route))
    page.route('**/Cesium.csp.js', lambda route: route.abort())
    page.goto(url, wait_until='domcontentloaded')
    stage = page.locator('[data-observer-stage]')
    stage.locator('[data-observer-globe-status]').wait_for(state='visible')
    globe = stage.locator('[data-observer-location-view] [data-orbit-sphere]')
    globe.wait_for(state='visible')
    globe.focus()
    globe.press('ArrowLeft')
    assert stage.locator('[data-observer-location-view]').get_attribute('data-orbit-yaw')
    assert stage.locator('[data-observer-coordinate-grid]').is_hidden()
    with page.expect_request('**/owner.js?build=*', timeout=90000):
        page.evaluate("""() => {window.originalStage=document.querySelector('[data-observer-stage]');
            positionFix({coords:{longitude:0,latitude:51.48,altitude:null,accuracy:10}});}""")
    workspace = stage.locator('[data-site-sky]')
    fallback = workspace.locator('[data-visualizer-fallback]')
    sky = fallback.locator('[data-visualizer-canvas] svg').first
    sky.wait_for(state='visible', timeout=90000)
    assert workspace.locator('[data-renderer="cesium"]').is_hidden()
    assert workspace.locator('[data-sky-date]').is_hidden()
    assert workspace.locator('[data-observer-position]').is_visible()
    assert workspace.locator('[data-renderer="cesium"]').evaluate('e=>e.clientWidth>0 && e.clientHeight>0')
    assert len(pending)==1
    pending[0].fallback()
    page.wait_for_function("document.querySelector('[data-site-sky]')?.dataset.rendererState==='orbit'")
    assert sky.is_visible() and fallback.evaluate('e=>e.open')
    assert page.evaluate("originalStage===document.querySelector('[data-observer-stage]')")
    workspace.locator('[data-veda-observer-settings] > summary').click()
    assert workspace.locator('input[name="sky_latitude"]').is_visible()
    workspace.locator('[data-veda-observer-settings] > summary').click()
    orbit=workspace.locator('[data-orbit-sphere]')
    assert orbit.is_visible() and orbit.locator('text').count()>0
    assert workspace.get_attribute('data-renderer-error')=='vendor-runtime'
    assert workspace.get_attribute('data-orbit-yaw')
    zoom=workspace.locator('[data-earth-zoom]')
    previous_radius=orbit.locator('circle').first.get_attribute('r')
    zoom.press('ArrowRight')
    page.wait_for_function("r=>document.querySelector('[data-site-sky] [data-orbit-sphere] circle').getAttribute('r')!==r",arg=previous_radius)
    # Send two actual touch contacts, then lift them before using the timeline.
    session=page.context.new_cdp_session(page)
    orbit.scroll_into_view_if_needed()
    box=orbit.bounding_box()
    x=box['x']+box['width']/2
    y=box['y']+min(120,box['height']/2)
    original_zoom=zoom.input_value()
    def pinch(kind,distance):
        points=[] if kind=='touchEnd' else [
            {'x':x-distance,'y':y,'id':1},{'x':x+distance,'y':y,'id':2}]
        session.send('Input.dispatchTouchEvent',{'type':kind,'touchPoints':points})
    try:
        pinch('touchStart',26)
        pinch('touchMove',38)
        pinch('touchEnd',0)
    finally:
        session.detach()
    page.wait_for_function("v=>Number(document.querySelector('[data-site-sky] [data-earth-zoom]').value)>v",arg=int(original_zoom))
    previous=orbit.locator('g').inner_html()
    next_sample = fallback.locator('[data-time-step="1"]')
    next_sample.click()
    assert int(fallback.locator('[data-time-index]').input_value())==1
    page.wait_for_function("s=>document.querySelector('[data-site-sky] [data-orbit-sphere] g').innerHTML!==s",arg=previous)
    assert sky.is_visible()
    # Read the expected epoch from the admitted server model, independently
    # of the clock's formatted display. The actual formdata event must
    # transfer that frame rather than the beginning of the observation.
    assert page.evaluate("""() => {
        const timeline=document.querySelector('[data-visualizer-fallback] [data-visualizer-timeline]');
        const index=Number(timeline.querySelector('[data-time-index]').value);
        const epoch=JSON.parse(timeline.dataset.timeline).frames[index].epoch;
        const expected=new Date(epoch*1000).toISOString();
        const clock=timeline.querySelector('[data-time-label]');
        const form=document.querySelector('form[data-astro-method][action*="/prashna"]');
        if(!form||clock.title!==expected)return false;
        const values=new FormData(form);
        return values.get('local_time')===expected.slice(0,19) &&
            Number(values.get('latitude'))===51.48 && Number(values.get('longitude'))===0;
    }""")
    print('SKY_FALLBACK_UTC_TRANSFER=PASS exact active epoch and observer')
    print('SKY_DURING_STARTUP_AND_WEBGL_FAILURE=PASS interactive orbit, zoom and linked calculated UTC frames')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=executable(), headless=True,
            args=['--no-sandbox','--disable-dev-shm-usage','--use-angle=swiftshader','--enable-unsafe-swiftshader'])
        try:
            check(browser.new_page(), sys.argv[1])
        finally:
            browser.close()
