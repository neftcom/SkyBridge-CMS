#!/usr/bin/env python3
"""Optional Chromium regression: real form submission and DOM control contracts."""
import hashlib,json,pathlib,subprocess,shutil
from playwright.sync_api import sync_playwright
root=pathlib.Path(__file__).resolve().parents[1]
fixtures=json.loads(subprocess.check_output(["php","-d","error_reporting=-1",str(root/"tests/admin-form-controls.php"),"render"],text=True))
SCRIPT='''() => {
 const attrs=e=>Array.from(e.attributes).map(x=>[x.name,x.value]).sort((a,b)=>a[0].localeCompare(b[0]));
 const control=e=>({tag:e.tagName,attrs:attrs(e),type:e.type??null,value:e.value??null,checked:e.checked??null,disabled:e.disabled??null,options:e.tagName==='SELECT'?Array.from(e.options).map(o=>({attrs:attrs(o),text:o.textContent,value:o.value,selected:o.selected})):null,text:e.tagName==='BUTTON'?e.textContent:null});
 const forms=Array.from(document.forms);
 const payload=f=>Array.from(new FormData(f).entries());
 const data=forms.map(f=>({attrs:attrs(f),controls:Array.from(f.elements).map(control),data:payload(f),buttons:Array.from(f.querySelectorAll('button')).filter(b=>b.type==='submit').map(b=>Array.from(new FormData(f,b).entries()))}));
 const bindings=Array.from(document.querySelectorAll('*')).filter(e=>Array.from(e.attributes).some(a=>a.name.startsWith('data-'))).map(e=>[e.tagName,attrs(e).filter(x=>x[0].startsWith('data-'))]);
 for (const e of document.querySelectorAll('select')) if(e.options.length) e.selectedIndex=e.options.length-1;
 for (const e of document.querySelectorAll('input[type=checkbox]')) if(!e.disabled) e.checked=!e.checked;
 const changed=forms.map(payload);
 return {data,bindings,changed,scripts:Array.from(document.scripts).map(attrs),bad:document.querySelectorAll('script:not([src])').length};
}'''
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=shutil.which('chromium'),args=['--no-sandbox','--disable-dev-shm-usage'])
    context=browser.new_context();context.route('**/*',lambda route:route.abort());page=context.new_page();out={};forms=controls=0
    for name,html in fixtures.items():
        page.set_content(html,wait_until='domcontentloaded');a=page.evaluate(SCRIPT)
        assert a['bad']==0,name
        if name in ('core-accounts','core-account-create'):
            birthday=page.locator('input[name=birthday]')
            assert birthday.get_attribute('type')=='date'
            assert birthday.get_attribute('max')==page.evaluate("new Date().toISOString().slice(0,10)")
            assert page.locator('nav.panel-tabs a[aria-current=page]').inner_text()=='management'
            for form in a['data']:
                for field in form['controls']:
                    if ['name','birthday'] in field['attrs']:
                        field['attrs']=[(k,'TODAY' if k=='max' else v) for k,v in field['attrs']]
            assert page.locator('form:has(input[value=save_account])').count()==1
            assert bool(page.locator('form:has(input[value=assign_access])').count())==(name=='core-accounts')
        if name.startswith('builder-'):
            composition=page.locator('[data-builder-pane="sections"]')
            rows=composition.locator('[data-builder-row]')
            assert rows.count()==(1 if name=='builder-policy' else 2)
            for row in rows.all():
                assert row.locator('[name$="[title]"]').count()==row.locator('[name$="[address]"]').count()==1
            assert not page.locator('[data-builder-tab="addresses"]').count()
        out[name]=a;forms+=len(a['data']);controls+=sum(len(f['controls']) for f in a['data'])
    browser.close()
raw=json.dumps(out,ensure_ascii=False,sort_keys=True,separators=(',',':')).encode();digest=hashlib.sha256(raw).hexdigest()
# The single-section editor now includes the restore selector and button.
assert 'data-typical-settings' in fixtures['builder-1'] and 'data-typical-settings' not in fixtures['builder-0']
scoped=out['section-navigation']['data']
assert scoped and all(dict(f['data'])['act']=='save_view' and dict(f['data'])['section_uid']=='a'*32 for f in scoped)
assert all(next(c for c in f['controls'] if ['name','view'] in c['attrs'])['options'][0]['value']=='' for f in scoped)
assert any(dict(f['data']).get('act')=='save_view' and dict(f['data']).get('section_uid')=='' for f in out['navigation']['data'])
assert (len(out),forms,controls)==(14,46,587)
assert digest=='fc1fc1844b908fa665b7a047b80de45f3437071b037ff09aa2da34a98cfc6d11',digest
assert out['builder-policy']['data'] and all('sections[abc][feed_modes][json]' not in dict(f['data']) for f in out['builder-policy']['data'])
assert any(dict(f['data']).get('sections[abc][feed_modes][rss]')=='auto' for f in out['builder-policy']['data'])
print(f'PASS: {len(out)} fixtures, {forms} forms, {controls} controls; verified browser payload, selection and bindings.')
