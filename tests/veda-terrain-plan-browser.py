#!/usr/bin/env python3
"""Isolated real DOM/SVG browser fixture; no ephemeris, database or live site."""
from pathlib import Path
import subprocess
from base64 import b64encode
import re
from playwright.sync_api import sync_playwright
from browser_runtime import executable
from veda_places_browser import LABELS, check_terrain_plan

ROOT=Path(__file__).resolve().parents[1]
PREFIX='/templates/admin/modules/veda/'
MARKUP=subprocess.check_output(['php','-r',
    '$visualizerWorkspaceLabels=array_fill_keys(explode(" ",$argv[1]),"Fixture");'
    '$visualizerGroundAvailable=true;require $argv[2];',LABELS,str(ROOT/(PREFIX[1:]+'workspace.php'))])
HTML=(b'<!doctype html><html lang="en"><meta charset="utf-8"><style>'+
      (ROOT/(PREFIX[1:]+'workspace.css')).read_bytes()+b'</style>'+MARKUP).decode('utf-8')
SCRIPT=b"""import {attachAnalysisViews} from '/templates/admin/modules/veda/analysis-views.js';
import {attachResultTabs} from '/templates/admin/modules/veda/result-tabs.js';
import {attachSpatialControls} from '/templates/admin/modules/veda/scene-controls.js';
import {attachTerrainPlan,terrainPlanFrame} from '/templates/admin/modules/veda/terrain-plan.js';
import {defaultSpatialLayers} from '/templates/admin/modules/veda/renderer-shared.js';
const hash='a'.repeat(64),point=(id,position)=>({id,position:position.map(String)});
const faces=[{id:'face-0',a:0,b:1,c:2,color:'#668b63'},{id:'face-1',a:3,b:4,c:5,color:'#668b63'}];
const model={observation:{display_radius_m:'5000',terrain_surface:{faces:2,source_sha256:hash,dataset_sha256:hash}},legend:[],samples:[],
 local:{format:1,frame:'local-ENU-m',model_sha256:hash,dataset_sha256:hash,
 camera:{position:['100','200','300'],target:['0','0','0'],up:['0','0','1']},points:[point('observer',[10,20,5])],paths:[],
 surface:{frame:'local-ENU-m',source_sha256:hash,vertices:[[10,20,5],[110,20,15],[10,120,25],[210,120,-5],[310,120,10],[210,220,35]].map(p=>p.map(String)),faces}},
 earth:{surface:{source_sha256:hash,faces:structuredClone(faces)}}};
const root=document.querySelector('[data-visualizer-workspace]'),abort=new AbortController();let selected=null,changes=0;
const adapter=()=>{let mask=defaultSpatialLayers();return {setSpatialLayers(v){mask={...v};return true;},spatialLayers:()=>({...mask}),selected:()=>selected,timeObjects:()=>[],resize(){}};};
const earth=adapter(),local=adapter(),presentation=attachSpatialControls(root,earth,local,abort.signal);
const select=id=>{selected=id;changes++;root.dispatchEvent(new Event('veda:selection'));};
const results=attachResultTabs(root,abort.signal),views=attachAnalysisViews(root,model,[earth,local],results,presentation,select,abort.signal);
const ground=attachTerrainPlan(root,model,local,select,abort.signal);
window.fixture={models:model,views,results,presentation,ground,terrainPlanFrame,selected:()=>selected,changes:()=>changes,
 mountLarge(){
    abort.abort();selected=null;
    const big=structuredClone(model),vertices=[],faces=[];
    for(let y=0;y<=25;y++)for(let x=0;x<=20;x++)vertices.push([10+x*100,20+y*100,5+2*x+y].map(String));
    for(let y=0;y<25;y++)for(let x=0;x<20;x++){
        const a=y*21+x,b=a+1,c=a+21,d=c+1;
        for(const [i,j,k] of [[a,b,c],[b,d,c]])faces.push({id:'face-'+faces.length,a:i,b:j,c:k,color:'#668b63'});
    }
    big.local.surface.vertices=vertices;big.local.surface.faces=faces;big.earth.surface.faces=structuredClone(faces);
    big.observation.terrain_surface.faces=faces.length;
    return attachTerrainPlan(root,big,local,select,new AbortController().signal);
 },remountMismatch(){abort.abort();const other=structuredClone(model);other.earth.surface.source_sha256='b'.repeat(64);const a=new AbortController();return attachTerrainPlan(root,other,local,select,a.signal)===null;}};
"""

def module_url(source,path):
    # Local module graph, embedded as data URLs. No HTTP navigation or
    # vendor startup is required for this isolated presentation fixture.
    def replace(match):
        spec=match.group(1)
        resolved=ROOT/spec[1:] if spec.startswith('/') else (path.parent/spec).resolve()
        assert resolved.is_relative_to(ROOT) and resolved.suffix=='.js',resolved
        return "from '"+module_url(resolved.read_text(),resolved)+"'"
    source=re.sub(r"from '([^']+)'",replace,source)
    return 'data:text/javascript;base64,'+b64encode(source.encode()).decode('ascii')

SCRIPT_URL=module_url(SCRIPT.decode(),ROOT/'fixture.js')

with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900});errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)));page.route('**/*',lambda route:route.abort())
            page.set_content(HTML);page.evaluate('(url)=>import(url)',SCRIPT_URL)
            page.wait_for_function('() => !!window.fixture')
            # Nothing in the hidden terrain plan is built until first use.
            assert page.locator('[data-terrain-plan-object]').count()==0
            assert page.locator('[data-terrain-contour]').count()==0
            assert page.locator('[data-terrain-plan-face] option').count()==1
            assert page.evaluate("() => fixture.ground.setTerrainColors(new Map([['face-0','#123456'],['face-1','#654321']]))")
            assert page.locator('[data-terrain-plan-object]').count()==0
            page.locator('[data-display-menu] > summary').click()
            page.locator('[data-view-tab="ground"]').click()
            assert page.locator('[data-result-panel="ground"]').is_visible()
            check_terrain_plan(page,2)
            assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('fill')=='#123456'
            assert not page.locator('[data-terrain-height-legend]').is_visible()
            assert page.evaluate('() => fixture.ground.setTerrainColors(null)')
            assert page.locator('[data-terrain-height-legend]').is_visible()
            before=page.locator('[data-terrain-plan-object="face-0"]').get_attribute('points')
            contours=page.locator('[data-terrain-contour]')
            assert contours.count()>0 and contours.first.is_visible()
            assert contours.first.evaluate("e=>getComputedStyle(e).vectorEffect")=='non-scaling-stroke'
            assert contours.first.evaluate("e=>getComputedStyle(e).strokeLinejoin")=='round'
            toggle=page.locator('[data-terrain-contours]')
            toggle.uncheck();assert not contours.first.is_visible()
            toggle.check();assert contours.first.is_visible()
            page.locator('[data-terrain-plan-nav="in"]').click()
            assert page.evaluate('() => fixture.ground.view().zoom')==1
            assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('points')==before
            assert page.locator('[data-terrain-plan-faces]').get_attribute('transform')!='translate(0 0) scale(1)'
            page.locator('[data-terrain-plan-nav="e"]').click()
            assert page.evaluate('() => fixture.ground.view().e')>0
            page.locator('[data-terrain-plan-nav="reset"]').click()
            assert page.locator('[data-terrain-plan-object="face-0"]').get_attribute('points')==before
            p=page.locator('[data-terrain-plan-object="face-1"]');p.click()
            assert page.evaluate('() => fixture.selected()')=='face-1'
            assert page.locator('[data-terrain-plan-face]').input_value()=='face-1'
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            page.locator('[data-view-tab="horizontal"]').click()
            assert not page.locator('[data-terrain-plan-svg]').is_visible()
            page.locator('[data-view-tab="ground"]').click()
            assert page.locator('[data-terrain-plan-face]').input_value()=='face-1'
            assert page.evaluate('() => fixture.remountMismatch()')
            assert not page.locator('[data-terrain-plan-svg]').is_visible()
            assert page.locator('[data-terrain-plan-missing]').is_visible()
            assert page.locator('[data-terrain-plan-vertices] tr').count()==0
            assert page.locator('[data-terrain-plan-face]').is_disabled()
            if width==1200:
                count=page.evaluate("""() => {
                    const g=fixture.mountLarge(),svg=document.querySelector('[data-terrain-plan-svg]');
                    const group=svg.querySelector('[data-terrain-plan-faces]'),observer=svg.querySelector('[data-terrain-plan-observer]');
                    const nodes=[...svg.querySelectorAll('*')],polygons=[...group.querySelectorAll('polygon')],paths=[...group.querySelectorAll('path')];
                    if(polygons.length!==1000||!paths.length)throw Error('Large fixture incomplete');
                    const points=polygons.map(p=>p.getAttribute('points')),lines=paths.map(p=>p.getAttribute('d'));
                    const chooser=document.querySelector('[data-terrain-plan-face]');chooser.value='face-0';chooser.dispatchEvent(new Event('change'));
                    const selected=polygons[0],base=fixture.terrainPlanFrame(g.geometry.samples);
                    // Direct coordinates from the old full projection must agree with
                    // the single transform throughout the exact same zoom and pan.
                    for(let i=0;i<polygons.length;i++){
                        const actual=points[i].split(' ').map(p=>p.split(',').map(Number));
                        const expected=g.geometry.faces.get('face-'+i).points.map(p=>base.project(p));
                        if(JSON.stringify(actual)!==JSON.stringify(expected))throw Error('Incorrect base vertices');
                    }
                    let checked=0;
                    const verify=()=>{
                        const f=fixture.terrainPlanFrame(g.geometry.samples,g.view()),m=group.transform.baseVal.consolidate().matrix;
                        const [ox,oy]=f.project([0,0]),om=observer.transform.baseVal.consolidate().matrix;
                        if(Math.abs(om.e-ox)>1e-4||Math.abs(om.f-oy)>1e-4||om.a!==1||om.d!==1)throw Error('Observer projection');
                        for(let i=0;i<polygons.length;i++){
                            const pts=g.geometry.faces.get('face-'+i).points;
                            for(const p of pts){const [x,y]=base.project(p),[a,b]=f.project(p);
                                if(Math.abs(m.a*x+m.e-a)>1e-3||Math.abs(m.d*y+m.f-b)>1e-3)throw Error('Face projection');++checked;}
                        }
                        if(Math.abs(Number(selected.getAttribute('stroke-width'))*m.a-3)>1e-5)throw Error('Selection stroke');
                        const expected=[...g.geometry.faces].filter(([,face])=>{
                            const xs=face.points.map(p=>p[0]),ys=face.points.map(p=>p[1]);
                            return Math.max(...xs)>=f.west&&Math.min(...xs)<=f.east&&Math.max(...ys)>=f.south&&Math.min(...ys)<=f.north;
                        }).map(([id])=>id);
                        const returned=g.visibleFaces();if(JSON.stringify(returned)!==JSON.stringify(expected))throw Error('Visible faces');
                        returned.length=0;if(g.visibleFaces().length!==expected.length)throw Error('Shared mutable culling result');
                    };
                    for(let cycle=0;cycle<10;cycle++){
                        for(let z=1;z<=5;z++){g.setZoom(z);verify();}
                        for(const dir of ['e','n','w','s']){document.querySelector('[data-terrain-plan-nav="'+dir+'"]').click();verify();}
                        g.setZoom(0);verify();
                    }
                    if(nodes.some(n=>!svg.contains(n))||nodes.length!==svg.querySelectorAll('*').length)throw Error('Recreated geometry or axes');
                    if(polygons.some((p,i)=>p.getAttribute('points')!==points[i])||paths.some((p,i)=>p.getAttribute('d')!==lines[i]))throw Error('Changed admitted mesh');
                    if(chooser.value!=='face-0'||document.querySelectorAll('[data-terrain-plan-vertices] tr').length!==3)throw Error('Lost selection');
                    return checked;
                }""")
                assert count==300000,count
                print(f'VEDA_TERRAIN_PLAN_REUSE=PASS 1000 faces, 100 updates, {count} projected vertices, no replaced SVG elements')
            assert not errors,errors
            page.close()
            print(f'VEDA_TERRAIN_PLAN_ISOLATED_BROWSER=PASS width={width}')
    finally:browser.close()
