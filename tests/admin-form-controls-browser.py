#!/usr/bin/env python3
"""Optional Chromium regression: real form submission and DOM control contracts."""
import hashlib,json,pathlib,subprocess,shutil
from browser_runtime import launch_chromium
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
    browser=launch_chromium(pw)
    context=browser.new_context();context.route('**/*',lambda route:route.abort());page=context.new_page();out={};forms=controls=0
    for name,html in fixtures.items():
        page.set_content(html,wait_until='domcontentloaded');a=page.evaluate(SCRIPT)
        assert a['bad']==0,name
        if name in ('core-accounts','core-account-create'):
            birthday=page.locator('input[name=birthday]')
            assert birthday.get_attribute('type')=='date'
            assert birthday.get_attribute('max')==page.evaluate("new Date().toISOString().slice(0,10)")
            assert page.locator('nav.panel-tabs a[aria-current=page]').inner_text()=='Management'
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
# The old global digest included a retired backup screen, obsolete placement
# identity and obsolete selected-block list. Assert the current per-form
# semantics instead of accepting an unreviewed new snapshot hash.
assert set(out)=={'builder-0','builder-1','builder-policy','access','access-empty','access-placement','access-inherited','navigation','section-navigation','core-accounts','core-account-create','core-hosts','core-translations','core-widgets','core-blocks-0','core-blocks-1'}
def actions(name):
    return [dict(f['data']).get('act') for f in out[name]['data']]
assert actions('core-widgets')==['save_widgets']
widget=dict(out['core-widgets']['data'][0]['data'])
assert widget['csrf']=='a'*64 and widget['catalog']=='b'*64 and widget['complete']=='1'
assert widget['policy[fixture-widget]']=='deny' and 'policy[fixture-automatic]' not in widget
assert sorted(x for x in actions('core-blocks-0') if x)==['delete_block','save_block','save_block']
assert actions('core-blocks-1')==['save_block']
for name in ('core-blocks-0','core-blocks-1'):
    for form in out[name]['data']:
        values=dict(form['data'])
        if values.get('act')=='save_block':
            assert values['module_id']=='@selection' and values['page_uid']=='one'
            assert values['block_id'] in ('7','0') and values['revision'] in ('9','0')
            if name=='core-blocks-1':
                assert values['block_id']=='7' and 'enabled' not in values
assert sorted(x for x in actions('core-hosts') if x)==['delete_host','save_host','save_host']
assert sorted(x for x in actions('core-translations') if x)==['delete_translation','save_translation']
assert sorted(x for x in actions('core-accounts') if x)==['assign_access','delete_account','individual_mode','save_account']
assert actions('core-account-create')==['save_account']
assert {'save_default','save_scope_role','assign_account','assign_group'}<=set(actions('access'))
assert 'assign_group' in actions('access-placement') and 'assign_group' not in actions('access-inherited')
assert all(dict(f['data']).get('placement_id')=='7' for f in out['access-placement']['data'] if dict(f['data']).get('act') in ('save_default','assign_group','assign_account','save_scope_role'))
# Every live POST form has a CSRF and all hidden identities survive changes
# to visible choices; the three isolated builder fixtures have no controller.
for name,view in out.items():
    for form,changed in zip(view['data'],view['changed']):
        attrs=dict(form['attrs'])
        payload=dict(form['data'])
        after=dict(changed)
        if attrs.get('method','get').lower()=='post' and not name.startswith('builder-'):
            assert payload.get('csrf')=='a'*64,(name,payload.get('act'))
        for control in form['controls']:
            if control['type']=='hidden':
                attrs=dict(control['attrs'])
                if attrs.get('name') and not control['disabled']:
                    assert payload[attrs['name']]==after[attrs['name']]==control['value'],(name,attrs['name'])
print('Current fixture payload SHA-256: '+digest)
assert out['builder-policy']['data'] and all('sections[abc][feed_modes][json]' not in dict(f['data']) for f in out['builder-policy']['data'])
assert any(dict(f['data']).get('sections[abc][feed_modes][rss]')=='auto' for f in out['builder-policy']['data'])
print(f'PASS: {len(out)} fixtures, {forms} forms, {controls} controls; verified browser payload, selection and bindings.')
