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


def check_plane_retained(page, before):
    # Identical redraws perform no child, text or attribute mutations.
    assert page.evaluate("""() => {
        const svg=document.querySelector('[data-plane-svg]'),table=document.querySelector('[data-plane-data]');
        const grid=svg.querySelector('circle'),paths=[...svg.querySelectorAll('polyline')],rows=[...table.children];
        if(!grid||!paths.length||rows.length!==2)return false;
        const observer=new MutationObserver(()=>{});
        for(const node of [svg,table])observer.observe(node,{childList:true,subtree:true,attributes:true,characterData:true});
        for(let i=0;i<20;i++)fixture.analysisViews.update();
        const unchanged=observer.takeRecords().length===0&&rows.every((r,i)=>table.children[i]===r);
        observer.disconnect();
        window.planeRetained={grid,paths};
        return unchanged;
    }""")
    # Moving time updates active objects without rebuilding the fixed grid.
    page.evaluate('(index)=>fixture.timeline.setFrame(index===0?1:0)',before)
    assert page.evaluate("""() => {
        const svg=document.querySelector('[data-plane-svg]'),saved=window.planeRetained;
        delete window.planeRetained;
        return svg.querySelector('circle')===saved.grid && saved.paths.every(p=>p.parentNode===svg);
    }""")
    page.evaluate('(index)=>fixture.timeline.setFrame(index)',before)
    print('VEDA_PLANE_DOM_REUSE=PASS')


def check_sky_sample_table(page):
    # The fixture has the same two bodies at every epoch, with distinct
    # sample identities. A time change must retain rows, not their old IDs.
    assert page.evaluate("""() => {
        const tbody=document.querySelector('[data-sky-samples]'),saved=fixture.timeline.index();
        const sampleAt=i=>fixture.models.samples.filter(s=>s.epoch===fixture.models.timeline.frames[i].epoch);
        const first=sampleAt(saved),rows=[...tbody.children],buttons=rows.map(r=>r.querySelector('button'));
        if(first.length!==rows.length||!rows.length)return false;
        const byBody=new Map(first.map((s,i)=>[s.body,rows[i]]));
        const obs=new MutationObserver(()=>{});
        obs.observe(tbody,{subtree:true,childList:true,characterData:true,attributes:true});
        for(let i=0;i<20;i++)if(!fixture.timeline.setFrame(saved)){obs.disconnect();return false;}
        const idle=obs.takeRecords().length===0;
        obs.disconnect();
        const target=(saved+1)%fixture.models.timeline.frames.length;
        buttons[0].focus();
        if(!fixture.timeline.setFrame(target))return false;
        const second=sampleAt(target),changed=[...tbody.children];
        const exact=second.length===changed.length&&second.every((s,i)=>
            changed[i]===byBody.get(s.body)&&changed[i].querySelector('button').dataset.skyObject===s.object_id);
        const focused=document.activeElement===buttons[0];
        const restored=fixture.timeline.setFrame(saved)&&first.every((s,i)=>
            tbody.children[i]===rows[i]&&buttons[i].dataset.skyObject===s.object_id);
        return idle&&exact&&focused&&restored;
    }""")
    print('VEDA_SKY_TABLE_REUSE=PASS')
