#!/usr/bin/env python3
"""Exercise real templates and workspace controls; no live CMS or DB writes."""
from pathlib import Path
import json, shutil, subprocess
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
fixtures=json.loads(subprocess.check_output(['php','-d','display_errors=stderr',str(root/'tests/admin-workspace-fixtures.php')],text=True))
css=(root/'templates/admin/assets/style.min.css').read_text()+(root/'templates/admin/assets/panel.css').read_text()
js=(root/'templates/admin/assets/workspace.js').read_text()
file_html=subprocess.check_output(['php','-d','display_errors=stderr',str(root/'tests/admin-file-list-fixture.php')],text=True)
counts={'views':0,'panes':0,'forms':0,'pagination':0,'validation':0,'file_lists':0}
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=shutil.which('chromium'),args=['--no-sandbox','--disable-dev-shm-usage'])
    for width,height in [(800,480),(1024,600),(1280,800),(360,800)]:
        page=browser.new_page(viewport={'width':width,'height':height},has_touch=True)
        page.route('**/*',lambda route:route.abort())
        for name,fragment in fixtures.items():
            page.set_content('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><body class="sps-panel"><header class="panel-top">SkyBridge CMS</header><div class="panel-frame"><nav class="panel-nav"><div class="panel-nav-group"><small>General settings</small><a>Website</a><a>Materials</a><a>Accounts</a><a>Files</a><a>Modules</a><a>Settings</a></div></nav><main class="panel-main"><h1 class="panel-context-title">Settings</h1>'+fragment+'</main></div></body>')
            payload='()=>Array.from(document.forms,f=>Array.from(new FormData(f).entries()))'
            before=page.evaluate(payload)
            counts['forms']+=len(before)
            assert page.locator('[data-admin-pane][hidden]').count()==0
            page.add_script_tag(content=js)
            tabs=page.locator('.workspace-tabs button')
            assert tabs.count()>=2,(name,'missing tabs')
            for i in range(tabs.count()):
                tabs.nth(i).click()
                assert page.locator('[data-admin-pane]:visible').count()==1,(name,'one pane only')
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(name,width,'overflow')
                if width>=800 and name!='records':
                    assert page.locator('.panel-main').evaluate('(e)=>e.scrollHeight<=innerHeight*2'),(name,width,i,'height',page.locator('.panel-main').evaluate('(e)=>e.scrollHeight'))
                assert page.evaluate(payload)==before,(name,'payload changed by navigation')
                counts['panes']+=1
            if name=='scope':
                page.locator('.workspace-tabs button').nth(1).click()
                listing=page.locator('[data-admin-pane=roles] [data-admin-list]')
                total=listing.locator(':scope > details').count()
                assert total==20 and listing.locator(':scope > details:visible').count()==8
                pager=page.locator('[data-admin-pane=roles] .workspace-pager')
                pager.locator('button').last.click();pager.locator('button').last.click()
                assert listing.locator(':scope > details:visible').count()==4
                assert pager.locator('button').last.is_disabled()
                assert page.evaluate(payload)==before
                counts['pagination']+=1
            if name=='settings-index':
                tabs.last.click()
                page.locator('[name=header]').evaluate('(e)=>e.value=""')
                page.locator('form.settings-fields').evaluate('(f)=>f.requestSubmit()')
                assert page.locator('[data-admin-pane=general]').is_visible(),'hidden invalid field not revealed'
                counts['validation']+=1
            counts['views']+=1
        page.set_content('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><body class="sps-panel"><div class="panel-frame"><nav class="panel-nav"><a>Files</a></nav><main class="panel-main">'+file_html+'</main></div></body>')
        rows=page.locator('.media-table tbody tr')
        assert rows.count()==8
        assert rows.locator('[data-icon=preview]').count()==8 and rows.locator('[data-icon=trash]').count()==8
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(width,'file list overflow')
        if width>=800: assert page.locator('.panel-main').evaluate('(e)=>e.scrollHeight<=innerHeight*2'),(width,'file list height',page.locator('.panel-main').evaluate('(e)=>e.scrollHeight'))
        row=rows.first
        row.locator('[data-icon=trash]').click()
        form=row.locator('form').last
        assert not form.evaluate('(f)=>f.checkValidity()')
        form.locator('[name=confirm]').check()
        data=form.evaluate('(f)=>Object.fromEntries(new FormData(f))')
        assert data['act']=='dell' and data['confirm']=='1' and data['row_action']=='1' and data['csrf']=='fixture'
        assert data['obj[]']=='folder/document-with-a-long-name-0.txt' and data['return_q']=='document' and data['return_size']=='8'
        counts['file_lists']+=1
        page.close()
    browser.close()
print('PASS: '+', '.join(f'{v} {k}' for k,v in counts.items())+' (Chromium, four viewport sizes).')
