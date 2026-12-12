"""Browser checks for the observation viewport and its controls."""
from visualizer_camera_browser import check_preview_relief


def canvas_fits(page,selector, square=True):
    page.wait_for_function("""([selector,square]) => {
        const host=document.querySelector(selector),c=host?.querySelector('canvas');
        if(!c)return false;
        const h=host.getBoundingClientRect(),r=c.getBoundingClientRect();
        return h.width>100&&h.height>100&&(!square||Math.abs(h.width-h.height)<2)&&
            Math.abs(r.width-h.width)<2&&Math.abs(r.height-h.height)<2&&
            Math.abs(r.x-h.x)<2&&Math.abs(r.y-h.y)<2;
    }""",arg=[selector,square])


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
    toggle=view.locator('input[data-earth-places]')
    assert toggle.is_checked() and toggle.is_enabled()
    toggle.uncheck()
    toggle.check()
    view.locator('[data-display-menu] > summary').click()
    print('VEDA_EARTH_CITY_BROWSER=PASS')


def check_diagram_scales(page):
    scale=page.locator('[data-diagram-zoom]')
    for view in ('ground','gradients','solar','terrain'):
        page.locator('[data-view-tab="'+view+'"]').click()
        assert scale.is_enabled(),view
        scale.press('ArrowRight')
        assert scale.input_value()=='1',view
        if view=='ground':
            assert page.evaluate('() => fixture.terrainPlan.view().zoom')==1
            page.locator('[data-terrain-plan-nav="reset"]').click()
            assert scale.input_value()=='0'
        else:
            assert page.locator('[data-view-panel="'+view+'"] [data-diagram-level="1"] svg').first.evaluate(
                "el=>getComputedStyle(el).transform!=='none'")
