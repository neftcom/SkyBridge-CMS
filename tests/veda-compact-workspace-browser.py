#!/usr/bin/env python3
"""Responsive disclosure and canvas-width checks with the real workspace markup."""
from pathlib import Path
import json
import subprocess
from playwright.sync_api import sync_playwright
from browser_runtime import executable
from veda_places_browser import LABELS

ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'templates/admin/modules/veda'
markup=subprocess.check_output(['php','-r',
    '$visualizerWorkspaceLabels=array_fill_keys(explode(" ",$argv[1]),"Fixture");'
    '$visualizerWorkspaceLabels+=["local_hud"=>"Local rings","local_hud_help"=>"Ring coordinates","cardinal_labels"=>"N|E|S|W",'
    '"azimuth"=>"Azimuth","altitude"=>"Altitude"];'
    '$visualizerWorkspaceLabels["azimuth"]="Azimuth";$visualizerWorkspaceLabels["altitude"]="Altitude";'
    '$visualizerObserverSettings=\'<details class="veda-observer-settings" data-veda-observer-settings open><summary class="veda-navigation-icon">Settings</summary><div class="veda-popup-panel"><form class="veda-workspace-form"><label>Latitude<input name="sky_latitude" value="55.59"></label></form></div></details>\';'
    '$visualizerPositionButton=\'<button type="button" class="veda-navigation-icon" data-observer-position>GPS</button>\';'
    '$visualizerInitialView="unified";$visualizerSiteCalendar=true;require $argv[2];',
    LABELS,str(UI/'workspace.php')]).decode()
css=(ROOT/'templates/veda/style.css').read_text()+(UI/'workspace.css').read_text()+(UI/'viewport-controls.css').read_text()+(UI/'local-hud.css').read_text()
html='''<!doctype html><html lang="en"><meta charset="utf-8"><style>'''+css+'''</style>
<body class="base-minimal"><main class="base-frame base-main veda-full-workspace">
<div class="veda-observer-layout" data-veda-inline-observation>
<section class="veda-observer-stage">'''+markup+'''</section></div></main></body>'''
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        # Verify the actual HTML tokenizer, including hostile labels.
        values=['</template><script>window.templateProbe=1</script>',
                '<img src=x onerror=window.templateProbe=1>', '&quot; &amp; &#60;',
                "\"quoted\" and 'apostrophe'", 'line\nnext\rline\tindent',
                'Русский · संस्कृत · français · \u2028\u2029', r'\u003C', '0.000000000000123']
        model={'labels':values,'nested':{'<tag>&quot;':values[0]},'points':[[str(i),'1.2500','-0'] for i in range(512)]}
        compact=subprocess.check_output(['php','-r',
            'require $argv[1];echo cms_visualizer_template_json(json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR));',
            str(ROOT/'system/core/visualizer/dataset.php')],input=json.dumps(model,ensure_ascii=False).encode()).decode()
        assert '<' not in compact and '&' not in compact
        page=browser.new_page()
        page.route('**/*',lambda route:route.abort())
        page.set_content('<template data-visualizer-model>'+compact+'</template><p id="after">after</p>')
        assert page.locator('template').count()==1 and page.locator('script,img').count()==0
        assert page.locator('#after').inner_text()=='after'
        decoded=page.locator('template').evaluate('t=>({model:JSON.parse(t.content.textContent),elements:t.content.querySelectorAll("*").length})')
        assert decoded=={'model':model,'elements':0}
        assert page.evaluate('() => typeof window.templateProbe')=='undefined'
        page.close()
        print('VISUALIZER_TEMPLATE_JSON=PASS exact text transport, hostile labels, entities, Unicode, decimal strings, inert DOM')
        for width in (1200,390,360):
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
            assert abs(after-before)<1
            rail=page.locator('[data-view-tabs]').bounding_box()
            assert page.locator('[data-view-tabs]').get_attribute('aria-orientation')=='vertical'
            pane=page.locator('[data-renderer="cesium"]')
            scene=pane.bounding_box()
            assert rail['x']+rail['width']<=scene['x']+1
            gear=page.locator('[data-veda-observer-settings] > summary').bounding_box()
            assert abs(gear['x']+gear['width']-scene['x']-scene['width'])<12
            assert abs(gear['y']-scene['y'])<16
            gps=page.locator('[data-observer-position]').bounding_box()
            assert gps['y']>scene['y']+scene['height']-56
            for el in page.locator('.veda-scene-tools summary.veda-navigation-icon,[data-observer-position],.veda-camera-overlay button').all():
                assert el.evaluate("e=>getComputedStyle(e).backgroundColor")=='rgba(0, 0, 0, 0)'
            assert page.locator('[data-veda-result-tabs]').bounding_box()['y']>=scene['y']+scene['height']-1
            assert page.locator('[data-renderer="cesium"]').evaluate('''el=>{
                el.scrollIntoView({block:'center'});
                const r=el.getBoundingClientRect();
                return [.25,.5,.75].every(f=>el.contains(document.elementFromPoint(r.x+r.width*f,r.y+r.height*.5)));
            }''')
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
        assets={p.relative_to(ROOT).as_posix():p for p in (UI/'renderer-location.js',ROOT/'templates/admin/assets/spatial/renderer-location.js',
               ROOT/'templates/admin/assets/core/visualizer-cesium-camera.js')}
        def controls_route(route):
            name=route.request.url.removeprefix('https://controls.test/')
            if name in assets:
                route.fulfill(path=assets[name],content_type='text/javascript')
            elif name=='':
                route.fulfill(body=html,content_type='text/html')
            else:
                route.abort()
        page.route('**/*',controls_route)
        page.goto('https://controls.test/')
        value=page.evaluate("""async ()=>{
            const m=await import('/templates/admin/modules/veda/renderer-location.js'),
                root=document.querySelector('[data-visualizer-workspace]');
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
        }""")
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
        for width in (1200,390,360):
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
        # Real SVG overlay and shared markup with a deterministic camera,
        # without another GPU canvas or a network ephemeris provider.
        page=browser.new_page(viewport={'width':1200,'height':900})
        modules={'local-hud.js','local-hud-geometry.js','renderer-location.js','astrology-layer.js',
                 'analysis-presentation.js','house-renderer.js','zodiac-renderer.js'}
        def local_route(route):
            url=route.request.url
            if url=='https://local-hud.test/':
                route.fulfill(body=html,content_type='text/html')
            elif url.split('https://local-hud.test/')[-1].startswith(('assets/spatial/','assets/astrology/')):
                name=url.split('https://local-hud.test/')[-1]
                route.fulfill(path=ROOT/'templates/admin'/name,content_type='application/json' if name.endswith('.json') else 'text/javascript')
            elif url=='https://local-hud.test/assets/core/visualizer-cesium-camera.js':
                route.fulfill(path=ROOT/'templates/admin/assets/core/visualizer-cesium-camera.js',content_type='text/javascript')
            elif url.startswith('https://local-hud.test/') and url.rsplit('/',1)[1] in modules:
                route.fulfill(path=UI/url.rsplit('/',1)[1],content_type='text/javascript')
            else:
                route.abort()
        page.route('**/*',local_route)
        page.goto('https://local-hud.test/')
        page.evaluate("""async()=>{
            const {mountLocalHud}=await import('/local-hud.js');
            const root=document.querySelector('[data-visualizer-workspace]');
            const host=root.querySelector('[data-renderer="cesium"]');
            document.querySelector('[data-veda-observer-settings]').open=false;
            root.dataset.activeView='sphere';
            root.querySelector('[data-earth-controls]').hidden=false;
            const samples=[
                {epoch:100,object_id:'sun-0',body:'sun',altitude_degrees:'20',azimuth_degrees:'90'},
                {epoch:100,object_id:'moon-0',body:'moon',altitude_degrees:'-10',azimuth_degrees:'270'},
                {epoch:200,object_id:'sun-1',body:'sun',altitude_degrees:'90',azimuth_degrees:null},
                {epoch:200,object_id:'moon-1',body:'moon',altitude_degrees:'30',azimuth_degrees:'0'}];
            const digest='a'.repeat(64),frames=[{epoch:100},{epoch:200}];
            const model={earth:{points:[{id:'observer',position:['6378137','0','0']}]},
                observation:{mode:'topocentric-geometric',observer:{latitude:'0',longitude:'0'},track_sha256:digest},
                legend:[{id:'sun',label:'Sun'},{id:'moon',label:'Moon'}],samples,timeline:{frames}};
            model.astrology={format:1,track_sha256:digest,profile:'major',coordinate_frame:'geocentric-ecliptic-longitude',
                frames:frames.map(f=>({epoch:f.epoch,aspects:[],positions:samples.filter(s=>s.epoch===f.epoch).map((s,i)=>({
                    body:s.body,object_id:s.object_id,tropical:{longitude:String(30+90*i),sign:2+3*i},
                    lahiri:{longitude:String(6+90*i),sign:1+3*i}}))}))};
            let pose={regional:false,position:[12756274,0,0],direction:[-1,0,0],up:[0,0,1]};
            let index=0,selected=null,changed=()=>{},stops=0,bodies=true,x=.5,visible=true,abort=new AbortController();
            const point=()=>{const r=host.getBoundingClientRect();return [r.width*x,r.height*.5];};
            const adapter={cameraPose:()=>pose,project:()=>point(),observerVisible:()=>visible,
                earthGlobeVisible:()=>root.querySelector('[data-earth-globe]').checked,
                objectIds:()=>new Set(samples.map(s=>s.object_id)),
                timeObjects:()=>samples.filter(s=>s.epoch===frames[index].epoch).map(s=>s.object_id),
                spatialLayers:()=>({bodies}),selected:()=>selected,onCameraChange:f=>{changed=f;return ()=>{};}};
            const timeline={index:()=>index,stop:()=>stops++};
            const mount=()=>mountLocalHud(root,model,adapter,timeline,id=>{
                selected=id;root.dispatchEvent(new Event('veda:selection'));
            },abort.signal);
            let pick=mount();
            host.addEventListener('click',event=>pick(event.clientX,event.clientY));
            window.hudFixture={
                local(){pose={...pose,position:[6398137,0,0]};changed();},
                rotate(){pose={...pose,up:[0,1,0]};changed();},
                pan(v){x=v;changed();},
                geometry(){
                    const group=root.querySelector('[data-local-hud] svg > g');
                    if(!group)return null;
                    const m=group.transform.baseVal.consolidate().matrix;
                    const actual=[300*m.a+m.e,300*m.d+m.f];
                    return {actual,expected:point(),scale:m.a};
                },
                frame(i){index=i;root.dispatchEvent(new Event('veda:timeline'));},
                stale(){
                    const old=root.querySelector('[data-hud-object="sun-0"][data-hud-ring="sky"] circle');
                    index=1;root.dispatchEvent(new Event('veda:timeline'));
                    old.dispatchEvent(new MouseEvent('click',{bubbles:true}));
                },
                bodies(v){bodies=v;root.dispatchEvent(new Event('veda:spatial-presentation'));},
                astrology(v){root.querySelector('[data-astrology-toggle]').checked=v;
                    root.dispatchEvent(new Event('veda:astrology-presentation'));},
                selection:()=>[selected,stops],
                noGrant(){abort.abort();root.removeAttribute('data-astrology-layer');abort=new AbortController();pick=mount();},
                close(){abort.abort();}
            };
        }""")
        hud=page.locator('[data-local-hud]')
        assert not hud.is_visible()
        page.evaluate('() => hudFixture.local()')
        hud.wait_for()
        assert hud.locator('.veda-hud-cardinal').count()==4
        assert hud.locator('[data-hud-ring="sky"]').count()==2
        assert hud.locator('.veda-hud-below').count()==1
        assert hud.locator('.veda-hud-sign').count()==12
        geometry=page.evaluate('() => hudFixture.geometry()')
        assert all(abs(a-b)<.1 for a,b in zip(geometry['actual'],geometry['expected'])),geometry
        if geometry['scale']>=.65:
            assert sorted(hud.locator('.veda-hud-altitude').all_text_contents())==['+20°','-10°']
        north=hud.locator('.veda-hud-cardinal').first
        assert abs(float(north.get_attribute('x'))-300)<.01
        page.evaluate('() => hudFixture.rotate()')
        page.wait_for_function("() => Number(document.querySelector('.veda-hud-cardinal').getAttribute('x'))<150")
        page.evaluate('() => hudFixture.pan(.4)')
        page.wait_for_function("""() => {
            const v=hudFixture.geometry();return v&&Math.abs(v.actual[0]-v.expected[0])<.1;
        }""")
        page.evaluate('() => hudFixture.pan(.01)')
        hud.wait_for(state='hidden')
        page.evaluate('() => hudFixture.pan(.5)')
        hud.wait_for()
        token=hud.locator('[data-hud-object="sun-0"][data-hud-ring="sky"] circle').bounding_box()
        assert token
        page.mouse.click(token['x']+token['width']/2,token['y']+token['height']/2)
        assert page.evaluate('() => hudFixture.selection()')==['sun-0',1]
        page.locator('[data-local-hud-selection]').wait_for()
        assert '+20°' in page.locator('[data-local-hud-selection]').inner_text()
        page.evaluate('() => hudFixture.stale()')
        assert page.evaluate('() => hudFixture.selection()')==['sun-0',1]
        hud.locator('[data-hud-object="moon-1"][data-hud-ring="sky"]').wait_for()
        assert hud.locator('[data-hud-ring="sky"]').count()==1
        assert page.locator('[data-local-hud-vertical]').is_visible()
        page.evaluate('() => hudFixture.astrology(false)')
        page.wait_for_function("() => !document.querySelector('.veda-hud-sign')")
        assert hud.is_visible()
        page.evaluate('() => hudFixture.astrology(true)')
        page.wait_for_function("() => document.querySelectorAll('.veda-hud-sign').length===12")
        page.evaluate('() => hudFixture.noGrant()')
        assert hud.is_visible() and hud.locator('.veda-hud-sign').count()==0
        page.evaluate('() => hudFixture.bodies(false)')
        page.wait_for_function("() => !document.querySelector('[data-hud-ring=sky]')")
        assert hud.locator('.veda-hud-cardinal').count()==4
        page.evaluate('() => hudFixture.close()')
        assert not hud.is_visible()
        print('VEDA_LOCAL_HUD_BROWSER=PASS projected centre, altitude, rotation, pan, stale selection, grant and disposal')
        page.close()
    finally:browser.close()
