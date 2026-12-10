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
            assert page.locator('details[data-earth-info]').count()==0
            assert page.locator('[data-earth-credit]').count()==1
            assert page.locator('[data-result-panel="info"] [data-earth-basemap-diagnostic]').count()==1
            for control in page.locator('.veda-camera-overlay button,.veda-navigation-icon[data-sky-step],button[data-sky-play],[data-display-menu] > summary').all():
                assert control.get_attribute('aria-label') and control.get_attribute('title')
                assert control.locator('svg[aria-hidden="true"]').count()>=1
                assert control.bounding_box()['width']>=43 and control.bounding_box()['height']>=43
            assert page.locator('[data-play-icon]').is_visible() and not page.locator('[data-pause-icon]').is_visible()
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
        # Real control wiring without a GPU: exercise the same logarithmic
        # slider coordinate used by the adapter, including both endpoints.
        page=browser.new_page(viewport={'width':390,'height':900})
        page.set_content(html)
        value=page.evaluate("""async source=>{
            const url=URL.createObjectURL(new Blob([source],{type:'text/javascript'}));
            try {
                const m=await import(url),root=document.querySelector('[data-visualizer-workspace]');
                let v=900,listener=()=>{},mode=null;
                const adapter={hasEarthObserver:()=>true,overviewFit:()=>false,zoomValue:()=>v,
                    setZoom:n=>{v=n;listener();},onCameraChange:fn=>{listener=fn;return ()=>{};},
                    earthView:x=>{mode=x;},basemapReady:true};
                const signal=new AbortController();m.attachEarthControls(root,adapter,signal.signal);
                const plus=root.querySelector('[data-earth-zoom-step="1"]'),minus=root.querySelector('[data-earth-zoom-step="-1"]'),
                    slider=root.querySelector('[data-earth-zoom]');
                plus.click();const top=v===1000&&plus.disabled&&slider.value==='1000';
                minus.click();const back=v===900&&!plus.disabled&&slider.value==='900';
                v=0;listener();const bottom=minus.disabled&&!plus.disabled;
                root.querySelector('[data-earth-view="local"]').click();
                signal.abort();return {top,back,bottom,mode,hidden:root.querySelector('[data-earth-controls]').hidden};
            } finally {URL.revokeObjectURL(url);}
        }""",(UI/'renderer-location.js').read_text())
        assert value=={'top':True,'back':True,'bottom':True,'mode':'local','hidden':True},value
        print('VEDA_CAMERA_ICON_WIRING=PASS')
        page.close()
        # The common 2D layer menu must remain usable with the actual public
        # site styling, without introducing hidden-data or geometry changes.
        panel_markup=subprocess.check_output(['php','-r',
            'define("DR",$argv[1]);$_GET=["lang"=>"ru"];$_COOKIE=[];$_SERVER["REQUEST_METHOD"]="GET";'
            'require DR."/system/core/locale.php";require_once DR."/system/core/runtime-utilities.php";'
            'require_once DR."/system/core/visualizer/browser-panel.php";'
            '$style=["fill"=>"#bb7722","stroke"=>"none","stroke_width"=>"1","opacity"=>"1"];'
            '$layers=[];foreach(["sky-grid","sky-track-0","excluded"] as $i=>$id){'
            '$layers[]=["id"=>$id,"visible"=>true,"objects"=>[["id"=>"point-".$i,"type"=>"circle","style"=>$style,"cx"=>"50","cy"=>"50","r"=>"3"]]];}'
            '$scene=["format"=>1,"title"=>"Sky","description"=>"Fixture","width"=>100,"height"=>100,"layers"=>$layers];'
            '$visualizerModel=cms_visualizer_browser_labels(cms_visualizer_browser_model($scene,["sky-grid","sky-track-0"]),'
            '["sky-track-0"=>cms_t("visualizer_sky_sun")]);require DR."/templates/admin/components/visualizer-panel.php";',
            str(ROOT)]).decode()
        panel_css=(ROOT/'templates/base-minimal/style.css').read_text()+(ROOT/'templates/veda/style.css').read_text()+(
            ROOT/'templates/admin/assets/core/visualizer.css').read_text()
        panel_js=(ROOT/'templates/admin/assets/core/visualizer.js').read_text()
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900})
            page.route('**/*',lambda route:route.abort())
            page.set_content('<!doctype html><meta charset="utf-8"><style>'+panel_css+'</style><body class="base-minimal">'+panel_markup+'</body>')
            page.evaluate("""async source=>{
                const url=URL.createObjectURL(new Blob([source],{type:'text/javascript'}));
                try{await import(url);}finally{URL.revokeObjectURL(url);}
            }""",panel_js)
            menu=page.locator('[data-visualizer-layer-menu]')
            checkbox=menu.locator('[data-visualizer-layer="sky-track-0"]')
            assert not checkbox.is_visible() and checkbox.is_checked()
            assert page.locator('[data-layer-id="excluded"],[data-visualizer-layer="excluded"]').count()==0
            menu.locator('summary').click()
            assert checkbox.is_visible() and 'Солнце' in menu.inner_text()
            assert 'sky-track-0' not in menu.inner_text()
            checkbox.uncheck()
            assert page.locator('[data-layer-id="sky-track-0"]').get_attribute('display')=='none'
            page.locator('[data-visualizer-action="reset"]').click()
            assert checkbox.is_checked() and page.locator('[data-layer-id="sky-track-0"]').get_attribute('display') is None
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            menu.locator('summary').click()
            assert not checkbox.is_visible()
            print(f'CORE_VISUALIZER_LAYER_DISCLOSURE=PASS width={width}')
            page.close()
        # Exercise the actual clock controller in a browser independently of
        # GPU/vendor availability. Calendar submissions must stay UTC.
        page=browser.new_page(viewport={'width':1000,'height':800})
        page.set_content("""<div data-veda-observer>
          <form data-veda-location>
            <input name="sky_start" value="2026-03-29T00:00"><input name="sky_hours" value="24">
            <input name="sky_minutes" value="10"><input type="checkbox" name="sky_bodies[]" checked>
            <select data-veda-clock-mode><option value="utc">UTC</option><option value="observer">Observer</option></select>
            <select data-veda-clock-zone><option>Europe/Berlin</option></select>
          </form><div id="clock-view"><input type="date" data-sky-date><button data-sky-today>Today</button><output></output></div></div>""")
        result=page.evaluate("""async source=>{
            const url=URL.createObjectURL(new Blob([source],{type:'text/javascript'}));
            try {
                const m=await import(url),root=document.querySelector('#clock-view'),form=document.querySelector('form');
                for(let i=0;i<9;i++){const b=document.createElement('input');b.type='checkbox';b.name='sky_bodies[]';b.checked=true;form.append(b);}
                const epoch=Date.parse('2026-03-29T12:00:00Z')/1000,frames=[{epoch:epoch-43200},{epoch}];
                const clock=root.querySelector('output'),abort=new AbortController();let stops=0,posts=0;
                form.addEventListener('submit',e=>{e.preventDefault();posts++;});
                const api=m.attachObservationTime(root,{timeline:{frames}},clock,'en-GB',abort.signal,()=>stops++);
                api.update(epoch);const utc=clock.textContent,identity=clock.title;
                const mode=form.querySelector('[data-veda-clock-mode]');mode.value='observer';mode.dispatchEvent(new Event('change'));
                const local=clock.textContent,unchanged=clock.title===identity&&form.elements.sky_start.value==='2026-03-29T00:00';
                const date=root.querySelector('[data-sky-date]');date.value='2026-03-30';date.dispatchEvent(new Event('change'));
                abort.abort();return {utc,local,unchanged,stops,posts,start:form.elements.sky_start.value,minutes:form.elements.sky_minutes.value};
            } finally {URL.revokeObjectURL(url);}
        }""",(UI/'time-display.js').read_text())
        assert result['utc']=='2026-03-29T12:00:00.000Z' and '14:00:00' in result['local'] and 'Europe/Berlin' in result['local'],result
        assert result['unchanged'] and result['posts']==result['stops']==1 and result['start']=='2026-03-30T00:00' and result['minutes']=='30',result
        print('VEDA_CLOCK_CALENDAR_BROWSER=PASS')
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
