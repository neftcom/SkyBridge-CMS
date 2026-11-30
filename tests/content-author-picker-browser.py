#!/usr/bin/env python3
"""Exercise the shared real HTML controls and JS with a mocked lookup transport."""
from pathlib import Path
import shutil
import subprocess
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
fixture = subprocess.check_output(['php', str(root/'tests/content-author-picker.php'), '--fixture'], text=True)
chrome = shutil.which('chromium') or shutil.which('chromium-browser')
if not chrome:
    raise SystemExit('Chromium unavailable')
checks = 0
def ck(ok, label):
    global checks
    assert ok, label
    checks += 1
first = 'c-'+'1'*32
second = 'c-'+'2'*32
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=chrome,headless=True,args=['--no-sandbox'])
    page = browser.new_page()
    page.route('**/*',lambda route:route.abort())
    page.set_content('<!doctype html><meta charset="UTF-8">'+fixture)
    page.evaluate("""({first,second})=>{
        window.requests=[];
        window.fetch=async (url,options)=>{
            if(url!=='/block-action.php'||options.method!=='POST'||options.credentials!=='same-origin') throw Error('unexpected request');
            const data=Object.fromEntries(options.body);window.requests.push(data);
            let response;
            if(data.query==='error')return new Response('{"error":true}',{status:403});
            if(data.query==='empty')response={items:[],next:null};
            else if(data.field==='attachment')response={items:[{value:'/files/report.pdf',label:'<img src=x onerror=alert(1)> Report'}],next:null};
            else if(data.after===first)response={items:[{value:second,label:'Second'}],next:null};
            else response={items:[{value:first,label:'First'}],next:first};
            return new Response(JSON.stringify(response),{status:200});
        };
    }""",{'first':first,'second':second})
    def sent(): return page.evaluate('window.requests')
    page.evaluate("window.submissions=0;document.addEventListener('submit',e=>{window.submissions++;e.preventDefault()})")
    page.add_script_tag(content=(root/'templates/base-minimal/author-picker.js').read_text())
    def picker(i,key): return page.locator(f'#form-{i} [data-author-picker="{key}"]')
    def value(i,key): return page.locator(f'#form-{i} [name="values[{key}]"]').input_value()
    def open_picker(i,key):
        box=picker(i,key);box.locator('summary').click();box.locator('[data-author-choose]').wait_for(state='visible');page.wait_for_function("e=>!e.disabled",arg=box.locator('[data-author-choose]').element_handle());return box
    media=open_picker(0,'attachment')
    ck(sent()[-1]['field']=='attachment' and sent()[-1]['act']=='content_submit','opening uses scoped form action')
    ck(set(sent()[-1])=={'author_lookup','field','query','after','act','block_id','block_revision','csrf','ui_language','type_revision','entry_id'},'only lookup context sent')
    ck('Private draft text' not in str(sent()),'private draft excluded')
    ck(media.locator('option').inner_text()=='<img src=x onerror=alert(1)> Report' and media.locator('img').count()==0,'untrusted labels inserted as text')
    media.locator('[data-author-choose]').click()
    ck(value(0,'attachment')=='/files/report.pdf' and value(1,'attachment')=='','single choice scoped to form')
    links=open_picker(1,'links')
    ck(sent()[-1]['act']=='content_comment' and sent()[-1]['block_id']=='8','reply carries its own placement context')
    links.locator('[data-author-choose]').click();links.locator('[data-author-choose]').click()
    ck(value(1,'links')==first,'multiple choice does not duplicate')
    links.locator('[data-author-next]').click()
    page.wait_for_function("e=>e.value==='"+second+"'",arg=links.locator('select').element_handle())
    ck(sent()[-1]['after']==first,'continuation uses server cursor')
    links.locator('[data-author-choose]').click()
    ck(value(1,'links')==first+'\n'+second and value(0,'links')=='','append multiple values without touching other form')
    ck(links.locator('[data-author-next]').is_disabled(),'end of catalogue')
    links.locator('[data-author-query]').fill('empty');links.locator('[data-author-query]').press('Enter')
    page.wait_for_function("e=>e.textContent!==''",arg=links.locator('[data-author-status]').element_handle())
    ck(links.locator('[data-author-choose]').is_disabled() and sent()[-1]['query']=='empty' and sent()[-1]['after']=='','search resets paging and empty results')
    links.locator('[data-author-query]').fill('error');links.locator('[data-author-search]').click()
    page.wait_for_function("e=>e.textContent!==''",arg=links.locator('[data-author-status]').element_handle())
    ck(links.locator('[data-author-status]').inner_text()==links.get_attribute('data-error'),'error message; no stale results')
    ck(value(1,'links')==first+'\n'+second,'error preserves user choices')
    ck(page.evaluate('window.submissions')==0,'no automatic submission')
    browser.close()
print(f'PASS: {checks} Chromium shared author picker checks (mock transport).')
