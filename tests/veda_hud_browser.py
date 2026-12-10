"""Unified scene: actual range control, map hit-testing and two-finger zoom."""


def check_hud(page):
    zoom=page.locator('[data-earth-zoom]')
    hud=page.locator('[data-local-hud]')
    zoom.fill('700')
    hud.wait_for(state='visible')
    assert hud.locator('.veda-hud-sign').count()==12
    assert page.locator('[data-earth-info]').evaluate("(e)=>e.parentElement.classList.contains('veda-camera-field')")
    assert page.locator('[data-earth-credit]').is_visible()
    assert hud.locator('.veda-hud-caption').count()==0
    token=hud.locator('.veda-hud-token').first
    assert token.evaluate("(e)=>getComputedStyle(e).pointerEvents")=='none'
    token.scroll_into_view_if_needed()
    box=token.bounding_box()
    x,y=round(box['x']+box['width']/2),round(box['y']+box['height']/2)
    key=token.locator('..').get_attribute('data-hud-object')
    page.mouse.click(x,y)
    assert page.evaluate('() => fixture.adapters.cesium.selected()')==key
    height=lambda:page.evaluate("""() => Cesium.Cartographic.fromCartesian(
        new Cesium.Cartesian3(...fixture.adapters.cesium.cameraState().position)).height""")
    start=height()
    cdp=page.context.new_cdp_session(page)
    cdp.send('Emulation.setTouchEmulationEnabled',{'enabled':True,'maxTouchPoints':2})
    canvas=page.locator('[data-renderer="cesium"] canvas').bounding_box()
    sign=1 if x+120<canvas['x']+canvas['width'] else -1
    try:
        cdp.send('Input.dispatchTouchEvent',{'type':'touchStart','touchPoints':[
            {'x':x,'y':y,'id':0},{'x':x+sign*45,'y':y,'id':1}]})
        cdp.send('Input.dispatchTouchEvent',{'type':'touchMove','touchPoints':[
            {'x':x-sign*5,'y':y,'id':0},{'x':x+sign*80,'y':y,'id':1}]})
        page.wait_for_function("""before => Cesium.Cartographic.fromCartesian(
            new Cesium.Cartesian3(...fixture.adapters.cesium.cameraState().position)).height<before*.9""",arg=start)
    finally:
        cdp.send('Input.dispatchTouchEvent',{'type':'touchEnd','touchPoints':[]})
        cdp.send('Emulation.setTouchEmulationEnabled',{'enabled':False})
        cdp.detach()
    assert page.evaluate('() => fixture.adapters.cesium.selected()')==key
    hud.wait_for(state='visible')
    zoom.fill('0')
    hud.wait_for(state='hidden')
    page.locator('[data-earth-view="local"]').click()
    hud.wait_for(state='visible')
    assert hud.locator('.veda-hud-sign').count()==12
    print('VEDA_SCALE_HUD_TOUCH=PASS')
