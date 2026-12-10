#!/usr/bin/env python3
"""Responsive disclosure and canvas-width checks with the real workspace markup."""
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
from browser_runtime import executable
from veda_places_browser import LABELS

ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'templates/admin/modules/veda'
markup=subprocess.check_output(['php','-r',
    '$visualizerWorkspaceLabels=array_fill_keys(explode(" ",$argv[1]),"Fixture");$visualizerInitialView="unified";$visualizerSiteCalendar=true;require $argv[2];',
    LABELS,str(UI/'workspace.php')]).decode()
css=(ROOT/'templates/veda/style.css').read_text()+(UI/'workspace.css').read_text()
html='''<!doctype html><html lang="en"><meta charset="utf-8"><style>'''+css+'''</style>
<body class="base-minimal"><main class="base-frame base-main veda-full-workspace">
<div class="veda-observer-layout"><details class="veda-observer-settings" data-veda-observer-settings open>
<summary>Дополнительные параметры</summary><form class="veda-workspace-form"><label>Latitude<input name="sky_latitude" value="55.59"></label></form></details>
<section class="veda-observer-stage">'''+markup+'''</section></div></main></body>'''
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900})
            page.route('**/*',lambda route:route.abort())
            page.set_content(html)
            # Match the ready controller's initial presentation without WebGL.
            page.evaluate("""() => {
                const root=document.querySelector('[data-visualizer-workspace]');
                root.dataset.activeView='sphere';root.dataset.sphereMode='unified';
                root.querySelector('[data-spatial-layout]').dataset.spatialLayout='unified';
                for(const e of root.querySelectorAll('[data-view-tabs],[data-spatial-controls],[data-earth-controls]'))e.hidden=false;
                for(const e of root.querySelectorAll('[data-result-panel]'))e.hidden=e.dataset.resultPanel!=='info';
            }""")
            assert page.locator('[data-view-tab]').count()==5
            assert page.locator('[data-view-tabs]').is_visible()
            assert page.locator('[data-spatial-view]').count()==0
            assert not page.locator('[data-layer-toolbar]').is_visible()
            field=page.locator('input[name="sky_latitude"]')
            assert field.is_visible()
            stage=page.locator('.veda-observer-stage')
            before=stage.bounding_box()['width']
            page.locator('[data-veda-observer-settings] > summary').click()
            assert not field.is_visible() and field.input_value()=='55.59'
            after=stage.bounding_box()['width']
            assert after>=before-1
            if width>850:assert after>before+150,(before,after)
            rail=page.locator('[data-veda-observer-settings]').bounding_box()
            stage_box=stage.bounding_box()
            assert rail['x']+rail['width']<=stage_box['x']+1
            assert abs(rail['y']-stage_box['y'])<2
            pane=page.locator('[data-renderer="cesium"]')
            assert abs(pane.bounding_box()['width']-pane.locator('xpath=..').bounding_box()['width'])<3
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            camera=page.locator('.veda-camera-overlay').bounding_box();field_box=pane.bounding_box()
            assert camera['x']>=field_box['x'] and camera['x']+camera['width']<=field_box['x']+field_box['width']+1
            assert camera['y']+camera['height']<=field_box['y']+field_box['height']+1
            assert page.locator('[data-earth-zoom]').is_visible() and page.locator('[data-sky-date]').is_visible()
            assert page.locator('[data-map-menu],[data-camera-reset="cesium"]').count()==0
            assert page.locator('[data-veda-observer-settings] > summary').evaluate('(e)=>e.scrollWidth<=e.clientWidth+1')
            page.locator('[data-display-menu] > summary').click()
            assert page.locator('[data-earth-globe]').is_visible()
            assert page.locator('[data-spatial-panel-toggle]').count()==0
            assert page.locator('[data-spatial-panel="local"],[data-renderer="three"]').count()==0
            assert page.locator('[data-sky-grid]').get_attribute('type')=='checkbox'
            assert page.locator('[data-sky-grid]').is_checked()
            page.locator('[data-display-menu] > summary').click()
            assert not page.locator('[data-earth-globe]').is_visible()
            page.locator('[data-veda-observer-settings] > summary').click()
            assert field.is_visible() and field.input_value()=='55.59'
            print(f'VEDA_COMPACT_WORKSPACE=PASS width={width} stage={before:.0f}->{after:.0f}')
            page.close()
        # The real owner entrypoint must leave an authorized fallback usable
        # when the dependency graph is missing or stale. Blob-relative
        # imports are intentionally unavailable in this isolated test.
        page=browser.new_page(viewport={'width':390,'height':900})
        page.route('**/*',lambda route:route.abort())
        errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
        page.set_content('<div data-visualizer-workspace></div><template data-visualizer-model>{}</template>'
                         '<details data-visualizer-fallback hidden><summary>Fallback</summary><p>Numeric result</p></details>'
                         '<p data-visualizer-status data-failure="Unavailable">Loading</p>')
        page.evaluate("""async source=>{
            const url=URL.createObjectURL(new Blob([source],{type:'text/javascript'}));
            try{await import(url);}finally{URL.revokeObjectURL(url);}
        }""",(UI/'owner.js').read_text())
        assert page.locator('[data-visualizer-workspace]').get_attribute('data-renderer-error')=='asset-import'
        assert page.locator('[data-visualizer-status]').inner_text()=='Unavailable'
        assert page.locator('[data-visualizer-fallback]').get_attribute('open') is not None
        assert page.locator('[data-visualizer-fallback] p').is_visible()
        assert not errors,errors
        print('VEDA_OWNER_ASSET_FAILURE_FALLBACK=PASS')
        page.close()
    finally:browser.close()
