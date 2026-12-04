"""Verify non-destructive page mode changes using the actual client script."""
from pathlib import Path
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium

root = Path(__file__).resolve().parents[1]
js = (root/'templates/admin/assets/core/site-editor/page-tabs.js').read_text()
row = '''<fieldset data-tab-row><input name="tab_title[]" value="TITLE">
<input name="tab_id[]" value="ID"><textarea name="tab_html[]">HTML</textarea>
<input name="tab_uid[]" value="UID"><input name="tab_blocks[]" value="[]">
<input name="tab_appearance[]" value="standard"><button type="button" data-remove>Delete</button></fieldset>'''
def tab(title,slug,content,uid):
    return row.replace('UID',uid).replace('TITLE',title).replace('ID',slug).replace('HTML',content)
uid='a'*32
fixture='''<form><select name="page_view" id="page-view"><option value="simple">Plain</option><option value="tabs">Tabs</option></select>
<div id="plain-page-body"><textarea name="editor">Original text</textarea></div>
<div id="page-tabs-editor" hidden><div data-tab-rows>'''+tab('First','first','First body',uid)+'''</div>
<button type="button" data-add>Add</button><button type="button" data-merge-tabs>Merge</button>
<template>'''+tab('','','','')+'''</template></div></form>'''
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1

with sync_playwright() as p:
    browser=launch_chromium(p)
    page=browser.new_page()
    page.route('**/*',lambda route:route.abort())
    page.set_content(fixture)
    errors=[]
    page.on('pageerror',lambda error:errors.append(str(error)))
    page.on('dialog',lambda dialog:dialog.accept())
    page.add_script_tag(content=js)
    mode=page.locator('#page-view');body=page.locator('[name=editor]')
    values=lambda:page.evaluate("Object.fromEntries(['tab_title[]','tab_id[]','tab_html[]','tab_uid[]'].map(k=>[k,new FormData(document.querySelector('form')).getAll(k)]))")
    initial=values()
    ck(initial['tab_uid[]']==[uid],'inactive tab submitted on initial simple page')
    body.fill('Changed main text')
    ck(values()==initial,'changed main text does not discard tabs from FormData')
    mode.select_option('tabs')
    ck(page.locator('#page-tabs-editor').is_visible() and values()==initial,'mode switch preserves saved tabs')
    mode.select_option('simple')
    ck(body.input_value()=='Changed main text' and values()==initial,'return preserves independent main text')
    mode.select_option('tabs')
    page.locator('[data-merge-tabs]').click()
    ck(mode.input_value()=='simple' and body.input_value()=='First body','explicit merge updates main text')
    ck(values()==initial,'merge retains original tabs and IDs')
    page.evaluate("document.querySelector('form').dispatchEvent(new CustomEvent('sps-restore-tabs',{detail:{}}))")
    ck(values()['tab_uid[]']==[],'restoring an empty draft removes previous tab rows')
    body.fill('New main text');mode.select_option('tabs')
    ck(values()['tab_html[]']==['New main text'] and values()['tab_uid[]']==[''],'first explicit switch initializes a new tab')
    mode.select_option('simple')
    body.fill('Separate text')
    ck(values()['tab_html[]']==['New main text'],'new inactive tab survives editing')
    data={'tab_title[]':['Draft tab'],'tab_id[]':['draft-tab'],'tab_html[]':['Draft body'],
          'tab_uid[]':[uid],'tab_blocks[]':['[]'],'tab_appearance[]':['standard']}
    page.evaluate("(data)=>document.querySelector('form').dispatchEvent(new CustomEvent('sps-restore-tabs',{detail:data}))",data)
    ck(values()['tab_uid[]']==[uid] and values()['tab_html[]']==['Draft body'],'draft restores exact tab identities and text')
    ck(not errors,'no client errors')
    browser.close()
print(f'PASS: {n} non-destructive page mode, FormData and draft tab checks.')
