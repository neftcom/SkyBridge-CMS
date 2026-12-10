#!/usr/bin/env python3
"""Actual selected-evidence form and map interaction, without external AI."""
from base64 import b64encode
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
from browser_runtime import executable

ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'templates/admin/modules/veda'
module='data:text/javascript;base64,'+b64encode((UI/'terrain-evidence.js').read_bytes()).decode('ascii')
markup=subprocess.check_output(['php','-r',
    '$vw=static fn(string $k):string=>htmlspecialchars($k,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");require $argv[1];',
    str(UI/'terrain-evidence.php')]).decode()
h='a'*64;obs='b'*64
common=dict(plan_sha256=h,dataset_sha256=h,observation_sha256=obs)
epochs=[1000,1300]
metric=dict(common,result_sha256=h,cells=[dict(row=2,column=5),dict(row=2,column=6)])
solar=dict(common,state='ready',frames=[dict(epoch=t,result_sha256=str(i+1)*64,cells=[{},{}]) for i,t in enumerate(epochs)],
           duration=dict(result_sha256='3'*64,cells=[{},{}]))
section=dict(common,state='ready',points=[{},{}],frames=[dict(epoch=t,result_sha256=str(i+4)*64,rows=[{},{}]) for i,t in enumerate(epochs)])
def choice(kind,epoch,result,selection):
    return dict(common,kind=kind,epoch=epoch,count=2,result_sha256=result,selection_sha256=selection)
choices=[choice('metrics',None,h,'6'*64),choice('solar-frame',1000,'1'*64,'7'*64),
         choice('solar-frame',1300,'2'*64,'8'*64),choice('solar-duration',None,'3'*64,'9'*64),
         choice('section',1000,'4'*64,'a'*64),choice('section',1300,'5'*64,'b'*64)]
model=dict(binding=dict(observation_sha256=obs),timeline=dict(frames=[dict(epoch=t) for t in epochs]),
    native_terrain_metrics=metric,native_terrain_solar=solar,section_solar_timeline=section,
    terrain_evidence=dict(format=1,observation_sha256=obs,choices=choices))
html=('<!doctype html><meta charset="utf-8"><style>body{margin:8px}.wide{min-width:0}'
    +(UI/'workspace.css').read_text()+'</style><section data-veda-observer>'
    '<form id="veda-observer-form"><input name="sky_latitude" value="0"><input name="sky_section_time" value="2000-01-01T00:00:00"></form>'
    '<div id="root" data-active-view="solar" data-solar-map-mode="frames">'+markup+
    '<svg width="100" height="70"><g data-native-solar-cell="2/6"><rect width="80" height="30" fill="#aaa"/></g>'
    '<circle data-section-sample="section-point-0" cx="30" cy="50" r="10"/></svg>'
    '</div></section>')
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=executable(),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    try:
        for width in (1200,390):
            page=browser.new_page(viewport={'width':width,'height':900});errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)));page.route('**/*',lambda route:route.abort())
            page.set_content(html)
            page.evaluate('''async ([module,model])=>{
                const {attachTerrainEvidence}=await import(module),root=document.querySelector('#root'),form=document.querySelector('form');
                window.submissions=[];form.addEventListener('submit',e=>{e.preventDefault();submissions.push(Object.fromEntries(new FormData(form,e.submitter)));});
                let index=0;window.stopEvidence=new AbortController();
                window.ui=attachTerrainEvidence(root,model,{index:()=>index},null,stopEvidence.signal);
                window.setFrame=i=>{index=i;root.dispatchEvent(new Event('veda:timeline'));};
                window.setView=k=>{root.dataset.activeView=k;root.dispatchEvent(new Event('veda:analysis-view'));};
            }''',[module,model])
            assert page.evaluate('() => !!ui')
            page.locator('[data-terrain-evidence]>summary').click()
            kind=page.locator('[data-evidence-kind]');rows=page.locator('[data-evidence-rows]')
            submit=page.locator('[data-evidence-submit]');add=page.locator('[data-evidence-add]')
            assert kind.input_value()=='solar-frame' and submit.is_disabled()
            page.locator('[data-native-solar-cell] rect').click()
            assert add.is_enabled();add.click();assert rows.input_value()=='2'
            assert submit.is_enabled();submit.click()
            assert page.evaluate("() => submissions.at(-1).veda_evidence_epoch")=='1000'
            assert page.evaluate("() => submissions.at(-1).veda_evidence_expected")=='7'*64
            assert page.evaluate("() => submissions.at(-1).veda_evidence_rows")=='2'
            page.evaluate('() => setFrame(1)')
            assert page.locator('[data-evidence-epoch]').input_value()=='1300'
            assert page.locator('[data-evidence-expected]').input_value()=='8'*64
            rows.fill('1,1');assert submit.is_disabled()
            rows.fill('1,2');assert submit.is_enabled()
            page.evaluate("() => setView('terrain')")
            page.locator('[data-section-sample]').click();assert kind.input_value()=='section'
            add.click();assert rows.input_value()=='1'
            assert page.locator('[data-evidence-expected]').input_value()=='b'*64
            page.locator('input[name="sky_latitude"]').fill('1')
            assert submit.is_disabled() and add.is_disabled()
            assert page.locator('[data-evidence-expected]').input_value()==''
            assert page.evaluate('() => document.documentElement.scrollWidth <= innerWidth+1')
            page.evaluate('() => stopEvidence.abort()')
            assert page.locator('[data-terrain-evidence]').is_hidden()
            assert not errors,errors
            page.close();print(f'VEDA_TERRAIN_EVIDENCE_BROWSER=PASS width={width} map choice, exact time, bounded rows and stale refusal')
    finally:browser.close()
