#!/usr/bin/env python3
"""Exercise the shared draft browser on a material form; fetch and form submission are stubbed.
The PHP context, SQL and native storage contracts have separate gates.
"""
from html import escape
import json
from pathlib import Path
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium

root = Path(__file__).resolve().parents[1]
script = (root/'templates/admin/assets/core/site-editor/editor-drafts.js').read_text()
guard = (root/'templates/admin/assets/core/site-editor/editor-guard.js').read_text()
fields = ['title','summary','body','state','publish_time','locale','position','discussion_closed','sets[]',
          'page[enabled]','page[slug]','page[presentation]','page[access]','page[published]','page[sitemap]','page[menu]']
identity='c-'+'a'*32
context={'kind':'material','mode':'edit','id':'forum:'+identity,'base':'3:7:2'}
html=f'''<!doctype html><html><head><meta charset="utf-8"></head><body>
<form method="post" action="/vid/core.php" data-sps-material-draft data-sps-catalog-editor>
<input name="csrf" value="test-token" type="hidden"><input name="type_key" value="forum" type="hidden">
<input name="entry_id" value="{identity}" type="hidden"><input name="revision" value="7" type="hidden">
<input name="type_revision" value="3" type="hidden"><input name="page[revision]" value="2" type="hidden">
<input name="page[enabled]" value="1" type="hidden">
<input name="title" value="Original" required><textarea name="summary"></textarea><textarea name="body">Original body</textarea>
<select name="state"><option>published</option><option>draft</option></select>
<input name="publish_time" type="datetime-local"><select name="locale"><option>en</option><option>ru</option></select>
<input name="position" type="number" value="0"><input type="checkbox" name="discussion_closed" value="on">
<input type="checkbox" name="sets[]" value="one" checked><input type="checkbox" name="sets[]" value="two">
<input name="values[photo]" value="/files/original.png" readonly>
<input type="hidden" name="values[tags][]" value=""><select multiple name="values[tags][]"><option value="red" selected>Red</option><option value="blue">Blue</option><option value="gray">Gray</option></select>
<input name="page[slug]" value="original"><select name="page[presentation]"><option>standard</option><option>card</option></select>
<select name="page[access]"><option>1</option><option>2</option></select>
<select name="page[published]"><option>1</option><option>0</option></select>
<select name="page[sitemap]"><option>1</option><option>0</option></select>
<select name="page[menu]"><option>0</option><option>1</option></select>
<button data-editor-save type="submit">Publish</button></form>
<script>window.fetch=async (url,options)=>{{const result=await window.draftRequest(url,Object.fromEntries(options.body));return {{ok:result.status===200,status:result.status,json:async()=>result.body}};}};</script>
<script data-draft-kind="material" data-draft-fields="{escape(json.dumps(fields),quote=True)}">{script}</script>
<script>{guard}</script>
<script>window.addEventListener('submit',e=>{{if(!e.defaultPrevented){{e.preventDefault();window.publishForm(Array.from(new FormData(e.target).entries()));}}}});</script></body></html>'''

saved=None; revision=''; events=[]; serial=0; published=[]; forced_conflict=False

def request(url,p):
    global saved, revision, serial
    assert url=='/vid/editor-draft.php'
    action=p['action'];events.append(action)
    assert p['csrf']=='test-token' and json.loads(p['context'])==context
    status=200
    if action=='read': out={'revision':revision,'draft':saved}
    elif forced_conflict or p['revision']!=revision: status=409;out={'error':'Conflict'}
    elif action=='discard': saved=None;revision='';out={'revision':''}
    elif action=='save':
        serial+=1;revision=f'{serial:064x}';data=json.loads(p['data'])
        saved={'context':context,'data':data,'updated':serial};out={'revision':revision,'updated':serial}
    else: raise AssertionError(action)
    return {'status':status,'body':out}

with sync_playwright() as pw:
    browser=launch_chromium(pw);page=None;errors=[]
    def open_form(hidden=False):
        global page
        if page: page.close()
        page=browser.new_page(viewport={'width':800,'height':480})
        page.route('**/*',lambda route:route.abort())
        page.on('dialog',lambda dialog:dialog.accept())
        page.on('pageerror',lambda error:errors.append(str(error)))
        page.expose_function('draftRequest',request);page.expose_function('publishForm',lambda data:published.append(data))
        page.set_content(html.replace('<form method=', '<section data-admin-pane hidden><form method=',1).replace('</form>','</form></section>',1) if hidden else html)
        page.locator('.sps-editor-drafts [role=status]').wait_for(state='attached')
    open_form(hidden=True);page.wait_for_timeout(1100);assert events==[]
    page.locator('section[data-admin-pane]').evaluate('el=>el.hidden=false')
    page.wait_for_function("document.querySelector('.sps-editor-drafts [role=status]').textContent==='draft_auto'")
    page.wait_for_timeout(2100)
    assert events==['read'] and not published
    page.locator('[name=title]').fill('Recovered title');page.locator('[name=body]').fill('Recovered body')
    page.locator('[name="values[tags][]"][multiple]').select_option(['blue','gray'])
    page.locator('[name="values[photo]"]').evaluate("el=>{el.value='/files/next.png';el.dispatchEvent(new Event('change',{bubbles:true}));}")
    page.locator('[name="sets[]"][value=two]').check();page.locator('[name="sets[]"][value=one]').uncheck()
    page.locator('[name="page[slug]"]').fill('new-slug');page.locator('[name=discussion_closed]').check()
    page.wait_for_function("document.querySelector('.sps-editor-drafts [role=status]').textContent==='draft_saved'",timeout=6500)
    assert saved['data']['values[tags][]']==['','blue','gray'] and saved['data']['sets[]']==['two']
    assert saved['data']['values[photo]']==['/files/next.png'] and saved['data']['page[slug]']==['new-slug']
    assert saved['data']['state']==['published'] and not published
    for secret in ['csrf','revision','entry_id','type_key','page[revision]','draft_revision']:
        assert secret not in saved['data']
    open_form();page.get_by_role('button',name='draft_restore',exact=True).click()
    assert page.locator('[name=title]').input_value()=='Recovered title'
    assert page.locator('[name=body]').input_value()=='Recovered body'
    assert page.locator('[name="values[photo]"]').input_value()=='/files/next.png'
    assert page.locator('[name="values[tags][]"][multiple]').evaluate('(el)=>Array.from(el.selectedOptions,o=>o.value)')==['blue','gray']
    assert page.locator('[name="sets[]"][value=two]').is_checked() and not page.locator('[name="sets[]"][value=one]').is_checked()
    assert page.locator('[name=discussion_closed]').is_checked() and page.locator('[name="page[slug]"]').input_value()=='new-slug'
    assert page.locator('[name=state]').input_value()=='published' and not published
    # Unchanged restored draft does not autosave again.
    count=events.count('save');page.wait_for_timeout(2200);assert events.count('save')==count
    # Draft from another source revision is exportable but cannot be restored.
    saved['context']=dict(context,base='3:6:2');open_form()
    page.wait_for_function("document.querySelector('.sps-editor-drafts [role=status]').textContent==='draft_conflict'")
    assert not page.get_by_role('button',name='draft_restore',exact=True).is_visible()
    assert page.get_by_role('button',name='draft_download',exact=True).is_visible()
    assert page.locator('[name=title]').input_value()=='Original'
    page.get_by_role('button',name='draft_delete',exact=True).click()
    page.wait_for_function("document.querySelector('.sps-editor-drafts [role=status]').textContent==='draft_deleted'")
    assert saved is None and not published
    # Concurrent draft conflict keeps unsaved form text and makes recovery/export available.
    forced_conflict=True;page.locator('[name=title]').fill('Conflict text');page.get_by_role('button',name='draft_save',exact=True).click()
    page.wait_for_function("document.querySelector('.sps-editor-drafts [role=status]').textContent.includes('Conflict')")
    assert page.locator('[name=title]').input_value()=='Conflict text' and not published
    forced_conflict=False;page.get_by_role('button',name='retry',exact=True).click()
    page.wait_for_function("document.querySelector('.sps-editor-drafts [role=status]').textContent==='draft_auto'")
    # Normal submit keeps the canonical POST and saves the draft before sending it.
    page.locator('[name=title]').fill('Final title');page.get_by_role('button',name='Publish',exact=True).click()
    page.wait_for_timeout(600);assert len(published)==1 and dict(published[0])['title']=='Final title' and dict(published[0])['draft_revision']==revision
    assert saved['data']['title']==['Final title'] and not errors,errors
    browser.close()
print('PASS: material autosave, no idle writes, multiple values, media and page controls, recovery, stale base, conflicts and normal submit (isolated Chromium).')
