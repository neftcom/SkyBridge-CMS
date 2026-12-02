#!/usr/bin/env python3
"""Exercise the shared disclosure controller without moving or disabling controls."""
from pathlib import Path
import shutil
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
js = (root / 'templates/admin/assets/disclosures.js').read_text()
css = (root / 'templates/admin/assets/panel.css').read_text()
fixture = '''<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<body class="sps-panel"><main class="panel-main">
<form id="settings" method="post"><input type="hidden" name="csrf" value="fixture">
<div id="group" data-admin-disclosures class="admin-disclosure-group" aria-label="Output settings">
<details id="site"><summary>Site defaults</summary><label>Site name<input name="site" required value="Example"></label>
<div data-admin-disclosures id="nested" class="admin-disclosure-group">
<details open><summary>General</summary><input name="general" value="1"></details>
<details><summary>Advanced</summary><input name="advanced" required value="2"></details>
</div></details>
<details id="structures" open><summary>Structures</summary><label>Output<input name="structure" value="list"></label></details>
</div><button type="submit">Save</button></form>
<div id="matrix" data-admin-disclosures class="admin-disclosure-group"><details><summary>Matrix</summary><input name="mode" value="auto" form="external" required></details><details open><summary>Help</summary><p>Help</p></details></div>
<form id="external"><input type="hidden" name="csrf" value="fixture"><button>Save matrix</button></form>
<details id="delete" class="cms-icon-delete"><summary class="cms-icon-action">Delete</summary><form><input type="checkbox" required name="confirm"><button>Confirm</button></form></details>
<details id="plain"><summary>Standalone</summary><p>Native fallback</p></details>
</main></body>'''
checks = 0

def ck(ok, message):
    global checks
    assert ok, message
    checks += 1

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=shutil.which('chromium'), args=['--no-sandbox','--disable-dev-shm-usage'])
    for width,height in [(360,800),(800,480),(1280,800)]:
        page = browser.new_page(viewport={'width':width,'height':height}, has_touch=True)
        page.set_content(f'<style>{css}</style>'+fixture)
        page.locator('#site > summary').click()
        ck(page.locator('#site').evaluate('(e)=>e.open'), 'native details fallback')
        page.locator('#site > summary').click()
        payload = '()=>Array.from(document.forms,f=>Array.from(new FormData(f).entries()))'
        before = page.evaluate(payload)
        page.add_script_tag(content=js)
        buttons = page.locator('#group > .admin-disclosure-list > button')
        ck(buttons.count()==2 and buttons.nth(1).get_attribute('aria-expanded')=='true','initial selected pane')
        ck(page.locator('#group > details[open]').count()==1,'one selected pane')
        ck(buttons.nth(1).bounding_box()['y']+buttons.nth(1).bounding_box()['height']<=page.locator('#structures').bounding_box()['y'],'all controls above content')
        buttons.first.click()
        ck(page.locator('#site [name=site]').is_visible() and not page.locator('#structures [name=structure]').is_visible(),'switch')
        ck(page.evaluate(payload)==before,'form submission values unchanged')
        page.locator('[name=site]').fill('changed')
        buttons.last.click();buttons.first.click()
        ck(page.locator('[name=site]').input_value()=='changed','unsaved value preserved')
        buttons.first.click()
        ck(page.locator('#group > details[open]').count()==0,'collapse selected')
        ck(buttons.first.get_attribute('aria-expanded')=='false','collapsed ARIA state')
        page.locator('[name=advanced]').evaluate('(e)=>e.value=""')
        page.locator('#settings').evaluate('(f)=>f.requestSubmit()')
        ck(page.locator('[name=advanced]').is_visible(),'reveal invalid nested control')
        ck(page.locator('#site').evaluate('(e)=>e.open'),'reveal outer group')
        page.locator('[name=advanced]').fill('2')
        page.locator('[name=mode]').evaluate('(e)=>e.value=""')
        page.locator('#external').evaluate('(f)=>f.requestSubmit()')
        ck(page.locator('[name=mode]').is_visible(),'reveal invalid externally-associated control')
        ck(page.locator('#delete > summary').is_visible() and page.locator('#delete .admin-disclosure-list').count()==0,'row action unchanged')
        page.locator('#delete > summary').click()
        ck(not page.locator('#delete form').evaluate('(f)=>f.checkValidity()'),'delete confirmation unchanged')
        page.locator('#plain > summary').click()
        ck(page.locator('#plain p').is_visible(),'standalone disclosure unchanged')
        ck(page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'responsive width')
        page.close()
    browser.close()
print(f'PASS: {checks} disclosure navigation, native form and responsive checks.')
