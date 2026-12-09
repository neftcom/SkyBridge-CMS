"""Real browser assertions for the reviewed offline city overlay."""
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
    toggle=view.locator('[data-earth-places]')
    assert toggle.is_checked() and toggle.is_enabled()
    toggle.uncheck()
    toggle.check()
    print('VEDA_EARTH_CITY_BROWSER=PASS')


def check_display(page):
    # The observer is independent of cities and of auxiliary sky layers.
    assert page.locator('[data-earth-observer-coordinates]').is_visible()
    assert page.evaluate('() => fixture.adapters.cesium.observerVisible() && fixture.adapters.cesium.observerIcon()')
    assert page.locator('[data-layer-toolbar] input[data-earth-places]').count()==1
    assert page.locator('[data-layer-toolbar] input[data-astrology-toggle]').count()==1
    assert page.locator('[data-layer-toolbar] input[data-spatial-layer="bodies"]').count()==1
    assert page.locator('[data-veda-result-tabs] input[type="checkbox"]').count()==0
    assert page.locator('[data-layer-toolbar]').is_visible()
    cities=page.locator('[data-earth-places]')
    cities.uncheck()
    assert page.evaluate('() => fixture.adapters.cesium.observerVisible()')
    cities.check()
    assert page.evaluate("""() => {
        const c=document.querySelector('[data-renderer="cesium"] canvas');
        return c.width>c.clientWidth&&c.height>c.clientHeight&&c.width<=2048&&c.height<=2048;
    }""")
    # Close-up intentionally removes only the outer sky display.
    identity=page.evaluate('() => fixture.adapters.cesium.scene_sha256')
    page.locator('[data-earth-view="region"]').click()
    assert not page.evaluate('() => fixture.adapters.cesium.overviewFit()')
    assert not page.evaluate('() => fixture.adapters.cesium.celestialShellVisible()')
    page.locator('[data-earth-view="overview"]').click()
    assert page.evaluate('() => fixture.adapters.cesium.overviewFit()')
    assert page.evaluate('() => fixture.adapters.cesium.celestialShellVisible()')
    host=page.locator('[data-renderer="cesium"]')
    host.scroll_into_view_if_needed()
    box=host.bounding_box()
    page.mouse.move(box['x']+box['width']/2,box['y']+box['height']/2)
    for _ in range(5):page.mouse.wheel(0,-900)
    page.wait_for_function("""() => {
        const a=fixture.adapters.cesium,{position:p,direction:d}=a.cameraState();
        return Math.hypot(...p)>=a.overviewMinimumDistance()-2 &&
            -p.reduce((s,x,i)=>s+x*d[i],0)/Math.hypot(...p)>0.999999;
    }""")
    assert page.evaluate('() => fixture.adapters.cesium.scene_sha256')==identity
    page.locator('[data-camera-reset="cesium"]').click()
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
    print('VEDA_OBSERVER_FIT_TABS_BROWSER=PASS')
