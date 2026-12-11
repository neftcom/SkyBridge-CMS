"""Real browser assertions for the reviewed offline city overlay and analytical views."""
from visualizer_camera_browser import check_preview_relief

LABELS = ('title notice earth sky play pause sample body azimuth distance '
          'reference_equator reference_ecliptic reference_longitude surface surface_unavailable '
          'surface_complete surface_partial mode_topocentric mode_geocentric reset previous next altitude_chart altitude camera_overview camera_position camera_zoom time_date time_today '
          'visualization_info earth_view_controls earth_view_overview earth_view_region earth_view_local earth_view_help earth_basemap_missing earth_places '
          'scene_view scene_both scene_global scene_planet scene_places_unavailable scene_layers solar_display scene_bodies scene_tracks scene_horizon scene_terrain scene_layer_help '
          'view_sphere view_horizontal view_meridian view_vertical plane_components plane_notice view_custom_plane plane_azimuth custom_plane_notice plane_rays section_title section_overlay section_overlay_notice section_overlay_unavailable section_profile section_directions observer_marker result_tabs result_positions result_chart result_samples observation_parameters astrology_layer astrology_note astrology_unavailable zodiac_tropical zodiac_lahiri aspects zodiac_ring_unavailable equal_houses houses_unavailable house_layer whole_sign_houses zodiac_ring view_ground ground_notice ground_face ground_contours ground_zoom ground_pan')
def city_markup(run,root):
    return run('php','-r',
               '$t=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");require $argv[1];',
               root/'templates/admin/modules/veda/place-search.php')


def check_cities(page,view):
    search=page.locator('[data-place-search] input')
    page.wait_for_function("() => !document.querySelector('[data-place-search] input').disabled")
    search.fill('Moscow')
    page.locator('[data-place-results] button').first.click()
    assert page.locator('[name=sky_latitude]').input_value()=='55.754110'
    assert page.locator('[name=sky_longitude]').input_value()=='37.613577'
    assert page.locator('[name=sky_height_m]').input_value()==''
    assert view.locator('[data-observer-coordinate-value]').inner_text()=='55.754110°, 37.613577°'
    assert not view.locator('[data-observer-coordinate-marker]').is_visible()
    view.locator('[data-display-menu] > summary').click()
    check_preview_relief(view)
    toggle=view.locator('[data-earth-places]')
    assert toggle.is_checked() and toggle.is_enabled()
    toggle.uncheck()
    toggle.check()
    view.locator('[data-display-menu] > summary').click()
    print('VEDA_EARTH_CITY_BROWSER=PASS')


def check_display(page):
    assert page.locator('[data-view-tabs]').is_visible()
    assert page.locator('[data-spatial-view]').count()==0
    assert not page.locator('[data-layer-toolbar]').is_visible()
    page.locator('[data-display-menu] > summary').click()
    # The observer is independent of cities and of auxiliary sky layers.
    assert page.locator('[data-earth-observer-coordinates]').is_visible()
    assert page.evaluate('() => fixture.adapters.cesium.observerVisible() && fixture.adapters.cesium.observerIcon()')
    assert page.locator('[data-layer-toolbar] input[data-earth-places]').count()==1
    assert page.locator('[data-layer-toolbar] input[data-astrology-toggle]').count()==1
    assert page.locator('[data-layer-toolbar] input[data-spatial-layer="bodies"]').count()==1
    assert page.locator('[data-veda-result-tabs] input[type="checkbox"]').count()==0
    assert page.locator('[data-layer-toolbar]').is_visible()
    cities=page.locator('[data-earth-places]')
    assert cities.is_enabled() and cities.is_checked()
    assert page.evaluate('() => fixture.adapters.cesium.earthPlaceVisibleCount()>0')
    cities.uncheck()
    assert page.evaluate('() => fixture.adapters.cesium.observerVisible() && fixture.adapters.cesium.earthPlaceVisibleCount()===0')
    cities.check()
    planet=page.locator('[data-earth-globe]')
    planet.uncheck()
    assert cities.is_disabled() and not cities.is_checked()
    assert page.evaluate('() => !fixture.adapters.cesium.earthGlobeVisible() && fixture.adapters.cesium.observerVisible() && fixture.adapters.cesium.earthPlaceVisibleCount()===0')
    planet.check()
    assert cities.is_enabled() and cities.is_checked()
    assert page.evaluate('() => fixture.adapters.cesium.earthGlobeVisible() && fixture.adapters.cesium.earthPlaceVisibleCount()>0')
    assert page.evaluate("""() => {
        const c=document.querySelector('[data-renderer="cesium"] canvas');
        return c.width>c.clientWidth&&c.height>c.clientHeight&&c.width<=4096&&c.height<=4096&&c.width*c.height<=8*1024*1024;
    }""")
    # Solar display uses the selected exact frame, independent of body visibility.
    solar=page.locator('[data-solar-display]')
    assert solar.is_enabled() and not solar.is_checked()
    saved=page.evaluate('() => fixture.timeline.index()')
    solar.check()
    page.evaluate('() => fixture.timeline.setFrame(1)')
    assert page.evaluate('() => fixture.adapters.cesium.solarState().active && fixture.adapters.three.solarState().rays===1 && fixture.adapters.three.solarState().shadows')
    assert page.evaluate('() => fixture.adapters.cesium.solarState().epoch===fixture.models.timeline.frames[1].epoch && fixture.adapters.three.solarState().epoch===fixture.models.timeline.frames[1].epoch')
    page.evaluate('() => fixture.timeline.setFrame(3)')
    assert page.evaluate('() => fixture.adapters.cesium.solarState().active && fixture.adapters.three.solarState().rays===0 && !fixture.adapters.three.solarState().shadows')
    solar.uncheck()
    assert page.evaluate('() => !fixture.adapters.cesium.solarState().active && !fixture.adapters.three.solarState().active')
    page.evaluate('(index)=>fixture.timeline.setFrame(index)',saved)
    # Close-up intentionally removes only the outer sky display.
    identity=page.evaluate('() => fixture.adapters.cesium.scene_sha256')
    page.locator('[data-earth-view="region"]').click()
    assert not page.evaluate('() => fixture.adapters.cesium.overviewFit()')
    assert not page.evaluate('() => fixture.adapters.cesium.celestialShellVisible()')
    page.locator('[data-earth-view="overview"]').click()
    assert page.evaluate('() => fixture.adapters.cesium.overviewFit()')
    assert page.evaluate('() => fixture.adapters.cesium.celestialShellVisible()')
    canvas=page.locator('[data-renderer="cesium"] canvas')
    canvas.scroll_into_view_if_needed()
    canvas.hover()
    camera_distance=lambda:page.evaluate('() => Math.hypot(...fixture.adapters.cesium.cameraState().position)')
    start=camera_distance()
    page.mouse.wheel(0,-120)
    page.wait_for_function("""before => {
        const a=fixture.adapters.cesium;
        return Math.hypot(...a.cameraState().position)<before*.95&&a.celestialShellVisible();
    }""",arg=start)
    zoomed=camera_distance()
    page.mouse.wheel(0,120)
    page.wait_for_function('before => Math.hypot(...fixture.adapters.cesium.cameraState().position)>before*1.03',arg=zoomed)
    assert abs(camera_distance()-start)<start*.025
    # Deliver a two-finger gesture to the same actual canvas, not an adapter
    # method or a synthetic change of model/camera identity.
    canvas.hover()
    box=canvas.bounding_box()
    x,y=round(box['x']+box['width']/2),round(box['y']+box['height']/2)
    cdp=page.context.new_cdp_session(page)
    cdp.send('Emulation.setTouchEmulationEnabled',{'enabled':True,'maxTouchPoints':2})
    def points(span):
        return [{'x':x-span,'y':y,'id':0},{'x':x+span,'y':y,'id':1}]
    try:
        cdp.send('Input.dispatchTouchEvent',{'type':'touchStart','touchPoints':points(45)})
        cdp.send('Input.dispatchTouchEvent',{'type':'touchMove','touchPoints':points(85)})
        page.wait_for_function("""before => {
            const a=fixture.adapters.cesium;
            return Math.hypot(...a.cameraState().position)<before*.9&&a.celestialShellVisible();
        }""",arg=start)
    finally:
        cdp.send('Input.dispatchTouchEvent',{'type':'touchEnd','touchPoints':[]})
        cdp.send('Emulation.setTouchEmulationEnabled',{'enabled':False})
        cdp.detach()
    assert page.evaluate('() => fixture.adapters.cesium.scene_sha256')==identity
    page.locator('[data-camera-reset="cesium"]').click()
    page.wait_for_function('before => Math.abs(Math.hypot(...fixture.adapters.cesium.cameraState().position)-before)<before*.025',arg=start)
    print('VEDA_OVERVIEW_WHEEL_PINCH_BROWSER=PASS')
    assert page.locator('[data-result-panel]:visible').count()==1
    frame=page.evaluate('() => fixture.timeline.index()')
    for key in ('positions','aspects','houses','chart','samples','info','layers'):
        page.locator('[data-result-tab="'+key+'"]').click()
        assert page.locator('[data-result-panel]:visible').count()==1
        assert page.locator('[data-result-panel="'+key+'"]').is_visible()
        assert page.locator('[data-spatial-panel="earth"]').is_visible()
        assert page.evaluate('() => fixture.timeline.index()')==frame
        if key=='info':assert page.locator('[data-sky-surface]').is_visible()
        if key=='chart':assert page.locator('[data-renderer="chart"] canvas').is_visible()
    check_analysis_views(page)
    print('VEDA_OBSERVER_FIT_TABS_BROWSER=PASS')


def check_spatial_panel_controls(page):
    before=page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]')
    earth=page.locator('[data-spatial-panel-toggle="earth"]')
    local=page.locator('[data-spatial-panel-toggle="local"]')
    local.uncheck()
    assert not page.locator('[data-spatial-panel="local"]').is_visible()
    assert page.locator('[data-spatial-panel="earth"]').is_visible()
    assert page.locator('[data-astrology-layer]').is_visible()
    assert page.locator('[data-region-camera-fit]').is_disabled()
    local.check();earth.uncheck()
    assert page.locator('[data-spatial-panel="local"]').is_visible()
    assert not page.locator('[data-spatial-panel="earth"]').is_visible()
    assert not page.locator('[data-map-menu]').is_visible()
    assert page.evaluate('() => fixture.adapters.three.observerVisible()')
    # Last canvas cannot be unchecked; the UI restores its checked state.
    local.click();assert local.is_checked()
    earth.check()
    assert page.locator('[data-spatial-panel="earth"]').is_visible()
    assert page.locator('[data-spatial-panel="local"]').is_visible()
    assert page.evaluate('() => [fixture.adapters.cesium.scene_sha256,fixture.adapters.three.scene_sha256]')==before
    print('VEDA_PANEL_LAYER_CONTROLS=PASS')


def check_analysis_views(page):
    # All top views share the same exact model and renderer objects. The
    # lower row remembers its choice independently for each representation.
    page.evaluate("() => {window.beforeView=[fixture.adapters.cesium,fixture.adapters.three,fixture.adapters.chart]}")
    before=page.evaluate('() => fixture.timeline.index()')
    tabs=lambda:page.locator('[data-result-tab]:visible').evaluate_all('(rows)=>rows.map(t=>t.dataset.resultTab)')
    view=lambda key:page.locator('[data-view-tab="'+key+'"]').click()
    lower=lambda key:page.locator('[data-result-tab="'+key+'"]').click()
    lower('positions')
    for key,axes in [('horizontal',['E','N','U']),('meridian',['N','U','E']),('vertical',['E','U','N'])]:
        view(key)
        assert page.locator('[data-view-panel]:visible').count()==1
        assert page.locator('[data-view-panel="plane"]').is_visible()
        assert not page.locator('[data-view-panel="sphere"]').is_visible()
        assert tabs()==['plane','aspects','chart','samples','info']
        assert page.locator('[data-result-panel="plane"]').is_visible()
        assert page.locator('[data-plane-x],[data-plane-y],[data-plane-normal]').all_text_contents()==axes
        assert page.locator('[data-plane-data] tr').count()==2
        assert page.locator('[data-plane-object]').count()==2
        assert page.evaluate('() => fixture.timeline.index()')==before
        assert page.evaluate("""() => {
            const id=document.querySelector('[data-plane-data] button').dataset.planeSelect;
            const source=fixture.models.local.points.find(p=>p.id===id).position.map(Number);
            const radius=Number(fixture.models.observation.display_radius_m);
            const axes={horizontal:[0,1,2],meridian:[1,2,0],vertical:[0,2,1]}[fixture.analysisViews.active()];
            const actual=[...document.querySelector('[data-plane-data] tr').cells].slice(1).map(td=>Number(td.textContent));
            return axes.every((k,i)=>Math.abs(source[k]/radius-actual[i])<0.000002);
        }""")
        if key=='horizontal':
            bodies=page.locator('[data-spatial-layer="bodies"]')
            bodies.uncheck()
            assert page.locator('[data-plane-object]').count()==0
            assert page.locator('[data-plane-data] tr').count()==2
            bodies.check()
            row=page.locator('[data-plane-data] button').first
            row.focus()
            identity=row.get_attribute('data-plane-select')
            row.press('Enter')
            assert page.evaluate('() => document.activeElement.dataset.planeSelect')==identity
            assert page.evaluate('() => fixture.adapters.three.selected()===fixture.adapters.cesium.selected()')
            lower('samples')
    view('custom')
    assert page.locator('[data-custom-plane-settings]').is_visible()
    assert page.locator('[data-plane-x],[data-plane-y],[data-plane-normal]').all_text_contents()==['A','U','R']
    angle=page.locator('input[data-plane-azimuth]')
    assert angle.count()==1
    exact=page.locator('input[data-plane-azimuth-exact]')
    page.locator('[data-plane-preset="180"]').click()
    assert angle.input_value()==exact.input_value()=='180'
    assert page.locator('[data-plane-preset="180"]').get_attribute('aria-pressed')=='true'
    page.locator('[data-plane-section-bearing]').click()
    assert angle.input_value()==exact.input_value()=='90'
    exact.fill('137')
    exact.press('Enter')
    assert angle.input_value()==exact.input_value()=='137'
    exact.fill('360')
    exact.press('Enter')
    assert exact.input_value()=='137'
    angle.evaluate("(el)=>{el.value='138';el.dispatchEvent(new Event('input',{bubbles:true}))}")
    assert exact.input_value()=='138'
    angle.evaluate("(el)=>{el.value='137';el.dispatchEvent(new Event('input',{bubbles:true}))}")
    assert page.locator('[data-plane-azimuth-value]').inner_text()=='137° / 317°'
    assert page.evaluate('() => fixture.analysisViews.azimuth()')==137
    assert page.evaluate("""() => {
        const id=document.querySelector('[data-plane-data] button').dataset.planeSelect;
        const [e,n,u]=fixture.models.local.points.find(p=>p.id===id).position.map(Number);
        const r=Number(fixture.models.observation.display_radius_m),a=137*Math.PI/180;
        const expected=[(e*Math.sin(a)+n*Math.cos(a))/r,u/r,(e*Math.cos(a)-n*Math.sin(a))/r];
        const actual=[...document.querySelector('[data-plane-data] tr').cells].slice(1).map(td=>Number(td.textContent));
        return expected.every((v,i)=>Math.abs(v-actual[i])<0.000002);
    }""")
    rays=page.locator('[data-plane-rays]')
    rays.check()
    assert page.locator('[data-plane-ray]').count()==2
    rays.uncheck()
    assert page.locator('[data-plane-ray]').count()==0
    page.evaluate('() => fixture.timeline.setFrame(0)')
    assert page.locator('[data-plane-aspect]').count()==1
    aspect=page.locator('[data-aspect-toggle]')
    aspect.uncheck()
    assert page.locator('[data-plane-aspect]').count()==0
    lower('aspects')
    assert page.locator('[data-astrology-aspects] li').count()==1
    aspect.check()
    assert page.locator('[data-plane-aspect]').count()==1
    page.evaluate('(index)=>fixture.timeline.setFrame(index)',before)
    lower('samples')
    view('terrain')
    dynamic=page.locator('[data-section-shadow-toggle]').count()
    assert tabs()==['terrain','section-rays']+(['section-shadow'] if dynamic else [])+['info']
    assert page.locator('[data-layer-toolbar] input:visible').count()==2+dynamic
    assert page.locator('[data-layer-toolbar] [data-spatial-layer="bodies"]').is_visible()
    assert page.locator('[data-layer-toolbar] [data-section-ray-toggle]').is_visible()
    assert not page.locator('[data-plane-rays]').is_visible()
    assert not page.locator('[data-earth-places]').is_visible()
    assert page.locator('[data-fixture-section]').is_visible()
    assert page.locator('[data-fixture-terrain]').is_visible()
    check_section_overlay(page)
    if dynamic:
        from veda_solar_surface_browser import check_section_solar_timeline
        check_section_solar_timeline(page)
    view('ground')
    extra=(['native-metrics','solar-cells'] if page.locator('[data-native-solar-map]').count() else [])
    assert tabs()==['ground']+extra+['terrain','info']
    check_terrain_plan(page,8)
    assert page.evaluate('() => fixture.adapters.cesium.selected()===fixture.adapters.three.selected()')
    view('custom')
    assert page.locator('[data-plane-rays]').is_visible()
    assert not page.locator('[data-section-ray-toggle]').is_visible()
    assert page.locator('[data-result-panel="samples"]').is_visible()
    assert page.locator('[data-plane-azimuth-value]').inner_text()=='137° / 317°'
    view('horizontal')
    assert page.locator('[data-result-panel="samples"]').is_visible()
    view('sphere')
    assert page.locator('[data-result-panel="positions"]').is_visible()
    assert page.evaluate('() => Object.values(fixture.adapters).every((a,i)=>a===window.beforeView[i])')
    assert page.evaluate('() => fixture.timeline.index()')==before
    lower('layers')
    print('VEDA_ANALYSIS_CONTEXT_BROWSER=PASS')


def check_section_overlay(page):
    assert page.locator('[data-section-overlay]').is_visible()
    assert page.locator('[data-section-overlay-svg] [data-section-trace]').count()==1
    assert page.locator('[data-section-overlay-svg] [data-section-sample]').count()==3
    # Fixture frame 1 includes one exactly perpendicular direction: no
    # fictitious line for that body. Frame 2 has two in-plane directions.
    saved=page.evaluate('() => fixture.timeline.index()')
    page.evaluate('() => fixture.timeline.setFrame(1)')
    assert page.locator('[data-section-object]').count()==1
    page.evaluate('() => fixture.timeline.setFrame(2)')
    assert page.locator('[data-section-object]').count()==2
    before=page.locator('[data-section-trace]').get_attribute('points')
    toggle=page.locator('[data-section-ray-toggle]')
    bodies=page.locator('[data-spatial-layer="bodies"]')
    bodies.uncheck()
    assert page.locator('[data-section-object]').count()==0
    assert page.locator('[data-section-trace]').get_attribute('points')==before
    assert page.locator('[data-section-rays-data] tr').count()==2
    bodies.check()
    assert page.locator('[data-section-object]').count()==2
    toggle.uncheck()
    assert page.locator('[data-section-object]').count()==0
    assert page.locator('[data-section-trace]').get_attribute('points')==before
    toggle.check()
    page.locator('[data-result-tab="section-rays"]').click()
    assert page.locator('[data-section-rays-data] tr').count()==2
    assert page.evaluate("""() => {
        const id=document.querySelector('[data-section-rays-data] button').dataset.sectionSelect;
        const [e,n,u]=fixture.models.local.points.find(p=>p.id===id).position.map(Number);
        const r=Number(fixture.models.observation.display_radius_m);
        const actual=[...document.querySelector('[data-section-rays-data] tr').cells].slice(1).map(td=>Number(td.textContent));
        return [e/r,u/r,-n/r].every((v,i)=>Math.abs(v-actual[i])<0.000002);
    }""")
    row=page.locator('[data-section-rays-data] button').first
    row.focus()
    identity=row.get_attribute('data-section-select')
    row.press('Enter')
    assert page.evaluate('() => document.activeElement.dataset.sectionSelect')==identity
    assert page.evaluate('() => fixture.adapters.three.selected()===fixture.adapters.cesium.selected()')
    # A stale/mismatched section receipt must not show previous rays, samples or an empty result tab.
    assert page.evaluate("""async () => {
        const {attachSectionOverlay}=await import('/templates/admin/modules/veda/section-overlay.js');
        const root=document.querySelector('[data-visualizer-workspace]').cloneNode(true);
        const model={...fixture.models,observation:{...fixture.models.observation,section_sha256:'f'.repeat(64)}};
        const abort=new AbortController();
        const result=attachSectionOverlay(root,model,fixture.adapters.three,()=>{},abort.signal);
        abort.abort();
        return result===null&&root.querySelector('[data-section-overlay]').hidden&&
            !root.querySelector('[data-section-overlay-missing]').hidden&&
            root.querySelector('[data-result-tab="section-rays"]').disabled&&
            root.querySelector('[data-section-overlay-svg]').children.length===0&&
            root.querySelector('[data-section-rays-data]').children.length===0;
    }""")
    page.evaluate('(index)=>fixture.timeline.setFrame(index)',saved)
    page.locator('[data-result-tab="terrain"]').click()
    print('VEDA_SECTION_OVERLAY_BROWSER=PASS')


def check_terrain_plan(page, count):
    assert page.locator('[data-terrain-plan-svg]').is_visible()
    assert page.locator('[data-terrain-plan-object]').count()==count
    assert page.locator('[data-layer-toolbar] input:visible').count()==2+page.locator('[data-solar-surface]').count()
    assert page.locator('[data-terrain-plan-observer]').is_visible()
    picker=page.locator('[data-terrain-plan-face]')
    picker.select_option('face-0')
    assert page.evaluate("() => !fixture.adapters || [fixture.adapters.cesium,fixture.adapters.three].every(a=>a.selected()==='face-0')")
    assert page.locator('[data-terrain-plan-vertices] tr').count()==3
    assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('stroke')=='#f59e0b'
    assert page.evaluate("""() => {
        const m=fixture.models.local,f=m.surface.faces[0],origin=m.points.find(p=>p.id==='observer').position.map(Number);
        const actual=[...document.querySelectorAll('[data-terrain-plan-vertices] tr')].map(tr=>[...tr.cells].slice(1).map(td=>Number(td.textContent)));
        return [f.a,f.b,f.c].every((v,i)=>m.surface.vertices[v].every((p,j)=>Math.abs(Number(p)-origin[j]-actual[i][j])<.005001));
    }""")
    terrain=page.locator('[data-spatial-layer="terrain"]')
    terrain.uncheck()
    assert not page.locator('[data-terrain-plan-object="face-0"]').is_visible()
    assert page.locator('[data-terrain-plan-observer]').is_visible()
    assert page.locator('[data-terrain-plan-vertices] tr').count()==3
    terrain.check()
    assert page.locator('[data-terrain-plan-object="face-0"]').is_visible()
    picker.select_option('')
    assert page.locator('[data-terrain-plan-vertices] tr').count()==0
    assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('stroke')=='#466b61'
    print('VEDA_TERRAIN_PLAN_BROWSER=PASS')

def fixture_markup(run,root,labels,digest,unified=False):
    return run('php','-r',
        ('$visualizerInitialView="unified";' if unified else '')+
        '$visualizerWorkspaceLabels=array_fill_keys(explode(" ",$argv[1]),"Fixture");'
        '$visualizerTerrainMarkup="<p data-fixture-terrain>Measured section data</p>";'
        '$visualizerSectionMarkup="<p data-fixture-section>Section chart</p>";'
        '$visualizerSectionBearing=90;$visualizerSectionDigest=$argv[3];'
        '$visualizerGroundAvailable=$visualizerNativeMetricsAvailable=$visualizerSolarAvailable=$visualizerSectionSolarAvailable=true;require $argv[2];',
        labels,root/'templates/admin/modules/veda/workspace.php',digest)


def check_unified_scene(page,origin):
    """Actual calculated site path, not the native comparison fixture."""
    requests=[]
    record=lambda r:requests.append(r.url)
    page.on('request',record)
    try:
        page.goto(origin+'/unified',wait_until='load')
        page.locator('[data-renderer-state]').wait_for(state='attached',timeout=90000)
        assert page.evaluate('() => fixture.error || null') is None,page.evaluate('() => fixture.engines')
        assert page.evaluate('() => fixture.engines')=={'cesium':'ready','chart':'ready'}
        assert page.evaluate('() => fixture.adapters.enu.analysisOnly && !fixture.adapters.three')
        assert page.locator('[data-spatial-panel]').count()==1
        assert page.locator('[data-view-panel="sphere"] canvas').count()==1
        assert page.locator('[data-spatial-panel-toggle],[data-renderer="three"]').count()==0
        assert page.evaluate("() => fixture.presentation.snapshot().mode==='unified'")
        assert page.evaluate("() => fixture.adapters.cesium.earthGlobeVisible() && fixture.adapters.cesium.celestialShellVisible() && fixture.adapters.cesium.observerVisible()")
        identity=page.evaluate('() => fixture.panels.map(a=>a.scene_sha256)')
        page.locator('[data-display-menu] > summary').click()
        auto=page.locator('[data-region-camera-auto]')
        if auto.is_visible():auto.uncheck()
        planet=page.locator('[data-earth-globe]')
        grid=page.locator('[data-sky-grid]')
        horizon=page.locator('[data-spatial-layer="horizon"]')
        bodies=page.locator('[data-spatial-layer="bodies"]')
        frame=page.evaluate('() => fixture.timeline.index()')
        assert planet.is_checked() and grid.is_checked() and horizon.is_checked() and bodies.is_checked()
        planet.uncheck()
        assert page.evaluate("""() => {
            const a=fixture.adapters.cesium;return !a.earthGlobeVisible() && a.celestialShellVisible() &&
                a.isSpatialObjectVisible(a.timeObjects()[0]) && a.zodiacSectorCount()===12 && a.houseMarkerCount()===14;
        }""")
        planet.check()
        grid.uncheck()
        assert page.evaluate("() => !fixture.adapters.cesium.celestialShellVisible() && fixture.adapters.cesium.isSpatialObjectVisible('cardinal-0')")
        horizon.uncheck();grid.check()
        assert page.evaluate("() => fixture.adapters.cesium.celestialShellVisible() && !fixture.adapters.cesium.isSpatialObjectVisible('cardinal-0')")
        horizon.check()
        bodies.uncheck()
        assert page.evaluate('() => fixture.adapters.cesium.earthGlobeVisible() && !fixture.adapters.cesium.isSpatialObjectVisible(fixture.adapters.cesium.timeObjects()[0])')
        bodies.check()
        assert page.evaluate('() => fixture.timeline.index()')==frame

        assert page.locator('[data-map-menu],[data-camera-reset="cesium"]').count()==0
        zoom=page.locator('[data-earth-zoom]');before=int(zoom.input_value())
        zoom.fill(str(min(before+100,1000)));assert int(zoom.input_value())>before
        from veda_hud_browser import check_hud
        check_hud(page)
        assert page.evaluate('() => fixture.adapters.cesium.celestialShellVisible() && fixture.adapters.cesium.zodiacSectorCount()===12')
        assert page.evaluate("""() => {
            const a=fixture.adapters.cesium,m=fixture.models.local;
            return a.restoreOrbit({position:m.camera.position.map(Number),target:m.camera.target.map(Number)});
        }""")
        assert page.evaluate('() => fixture.adapters.enu.cameraOrbit()!==null && fixture.adapters.enu.visibleSurfaceFaces().length>0')
        assert page.evaluate("""() => {
            const a=fixture.adapters.enu;
            return fixture.controller.select(1,{observation_sha256:fixture.models.binding.observation_sha256,
                scene_sha256:a.scene_sha256,selected:'face-0'}) && fixture.adapters.cesium.selected()==='face-0';
        }""")
        solar=page.locator('[data-solar-display]');solar.check()
        page.evaluate('() => fixture.timeline.setFrame(1)')
        assert page.evaluate('() => fixture.adapters.cesium.localSolarRayCount()===1 && fixture.adapters.cesium.terrainShadowDisplay()')
        palette=page.locator('[data-solar-surface]');palette.check()
        assert page.evaluate("() => fixture.adapters.cesium.terrainColor('face-0')!==null && !fixture.adapters.cesium.terrainShadowDisplay()")
        palette.uncheck()
        page.evaluate('() => fixture.timeline.setFrame(3)')
        assert page.evaluate('() => fixture.adapters.cesium.localSolarRayCount()===0 && !fixture.adapters.cesium.terrainShadowDisplay()')
        solar.uncheck()
        page.evaluate('() => fixture.timeline.setFrame(1)')
        pose=page.evaluate('() => fixture.adapters.cesium.cameraPose()')
        page.locator('[data-view-tab="horizontal"]').click()
        assert page.locator('[data-view-panel="plane"]').is_visible()
        assert page.locator('[data-plane-data] tr').count()==2
        page.locator('[data-view-tab="sphere"]').click()
        assert page.locator('[data-view-panel="sphere"] canvas').count()==1
        assert page.evaluate('() => fixture.adapters.cesium.cameraPose()')==pose
        assert page.evaluate('() => fixture.panels.map(a=>a.scene_sha256)')==identity
        page.locator('[data-earth-view="overview"]').click()
        page.wait_for_function('() => fixture.adapters.cesium.overviewFit() && fixture.adapters.cesium.celestialShellVisible()')
        page.evaluate('() => new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
        assert not page.evaluate('() => fixture.violations')
        assert not [url for url in requests if '/threejs/' in url or url.endswith('/renderer-three.js')],requests
        page.evaluate('() => fixture.dispose()')
        assert page.locator('.pane canvas').count()==0
        print('VEDA_UNIFIED_REAL_SCENE=PASS one WebGL field, independent layers, ENU selection, terrain, solar, camera and views')
    finally:
        page.remove_listener('request',record)
