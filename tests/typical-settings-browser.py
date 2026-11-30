#!/usr/bin/env python3
"""Exercise the actual preset widget and shared form controls in Chromium."""
from pathlib import Path
import json
import shutil
import subprocess
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
command = [shutil.which('php') or 'php', str(root/'tests/typical-settings.php')]
fixture = subprocess.check_output(command+['--fixture'], text=True)
profiles = json.loads(subprocess.check_output(command+['--profiles'], text=True))
chrome = shutil.which('chromium') or shutil.which('chromium-browser')
if not chrome:
    raise SystemExit('Chromium unavailable')
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=chrome,headless=True,args=['--no-sandbox'])
    page=browser.new_page()
    page.route('**/*',lambda route:route.abort())
    page.set_content('<!doctype html><meta charset="UTF-8">'+fixture)
    page.evaluate("window.submissions=0;document.addEventListener('submit',e=>{window.submissions++;e.preventDefault()})")
    page.add_script_tag(content=(root/'templates/admin/assets/content-layout.js').read_text())
    def data(selector):
        return page.locator(selector).evaluate('(f)=>Object.fromEntries(new FormData(f))')
    target=page.locator('#target');orig=data('#target');other=data('#other');initial=data('#input')
    for key,profile in profiles['output'].items():
        target.locator('[data-typical-profile]').select_option(key)
        target.locator('[data-typical-apply]').click()
        current=data('#target');expected={k:str(v) for k,v in profile['values'].items()}
        ck(all(current[k]==v for k,v in expected.items()),'actual control reset '+key)
        ck(all(current[k]==v for k,v in orig.items() if k not in expected),'all unrelated settings preserved '+key)
        ck(data('#other')==other and data('#input')==initial,'other forms unaffected '+key)
        ck(page.evaluate('window.submissions')==0,'no automatic submit '+key)
        ck(target.locator('[data-typical-status]').inner_text()!='','status displayed')
        target.locator('[data-typical-apply]').click()
        ck(data('#target')==current,'repeatable '+key)
    page.locator('#input [data-typical-apply]').click()
    current=data('#input');expected={k:str(v) for k,v in profiles['input']['system']['values'].items()}
    ck(all(current[k]==v for k,v in expected.items()),'input modes restored')
    ck(all(current[k]==v for k,v in initial.items() if k not in expected),'input permissions and identity retained')
    ck(data('#other')==other,'other structure preserved')
    ck(page.evaluate('window.submissions')==0,'no submit on input restore')
    for key,profile in profiles['input'].items():
        page.locator('#input [data-typical-profile]').select_option(key)
        page.locator('#input [data-typical-apply]').click()
        current=data('#input');expected={k:str(v) for k,v in profile['values'].items()}
        ck(all(current[k]==v for k,v in expected.items()),'input modes restored '+key)
        ck(all(current[k]==v for k,v in initial.items() if k not in expected),'input permissions and identity retained '+key)
        ck(data('#other')==other and page.evaluate('window.submissions')==0,'other structure preserved '+key)
    # The actual site builder uses the structure's original profile, not the edited view.
    structure=page.locator('#structure');before=data('#structure')
    page.add_script_tag(content=(root/'templates/admin/assets/site-builder.js').read_text())
    structure.locator('[data-builder-tab=views]').click()
    widget=structure.locator('[data-builder-pane=views] [data-builder-row=new-blog] [data-typical-settings]')
    ck(widget.locator('[data-typical-profile]').input_value()=='blog','original structure profile selected')
    widget.locator('[data-typical-apply]').click()
    current=data('#structure');expected={k.replace('config[','sections[new-blog]['):str(v) for k,v in profiles['output']['blog']['values'].items()}
    ck(all(current[k]==v for k,v in expected.items()),'actual structure editor restores original profile')
    ck(all(current[k]==v for k,v in before.items() if k not in expected),'all other sections, addresses and permissions unchanged')
    ck(page.evaluate('window.submissions')==0,'no automatic structure write')
    # Invalid or incomplete controls must never cause a partial reset.
    target.locator('[name="config[view]"]').evaluate('(e)=>e.remove()')
    before=data('#target');target.locator('[data-typical-profile]').select_option('forum')
    ck(target.locator('[data-typical-apply]').is_disabled(),'incomplete form disables restore')
    ck(data('#target')==before,'no partial update')
    browser.close()
print(f'PASS: {n} Chromium typical-settings restoration and isolation checks.')
