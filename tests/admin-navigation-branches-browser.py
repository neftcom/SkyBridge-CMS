#!/usr/bin/env python3
"""Real server-rendered sidebar and folder tree, shared stylesheet; no live CMS."""
from pathlib import Path
import json, shutil, subprocess
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
nav=json.loads(subprocess.check_output(['php',str(root/'tests/admin-navigation-branches.php'),'render'],text=True))
tree=subprocess.check_output(['php',str(root/'tests/admin-folder-tree.php'),'render'],text=True)
nav['folders']=nav['settings'].replace('</details></nav>',tree+'</details></nav>')
css=(root/'templates/admin/assets/style.min.css').read_text()+(root/'templates/admin/assets/panel.css').read_text()
count=0
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=shutil.which('chromium'),args=['--no-sandbox','--disable-dev-shm-usage'])
    for w,h in [(800,480),(1024,600),(1280,800),(360,800)]:
        page=browser.new_page(viewport={'width':w,'height':h},has_touch=True)
        for name,fragment in nav.items():
            page.set_content('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><body class="sps-panel"><header class="panel-top">SkyBridge CMS</header><div class="panel-frame">'+fragment+'<main class="panel-main"><h1>Settings</h1><nav class="panel-tabs"><a aria-current="page">General</a><a>Fields</a></nav><section class="content"><label>Name <input value="Example"></label></section></main></div></body>')
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(name,w,'horizontal overflow')
            assert page.locator('.panel-main .panel-tabs').count()==1
            assert page.locator('.panel-frame > .panel-nav').count()==1
            menu=page.locator('.panel-nav').bounding_box()
            main=page.locator('.panel-main').bounding_box()
            if w>=700:
                assert menu['x']+menu['width']<=main['x']+1,(name,w,'left sidebar')
            else:
                assert menu['y']+menu['height']<=main['y']+1,(name,w,'stacked navigation')
            if name=='folders':
                assert page.locator('.media-folder-tree .panel-nav-children > a').count()==8
                assert page.locator('.media-folder-tree a[aria-current=page]').count()==1
                assert page.locator('.media-tree-pager a[data-icon=right]').get_attribute('href').find('tree_p=3')>=0
            elif name=='module':
                back=page.locator('.panel-nav-group').last.locator('a').first
                assert 'group=services' in back.get_attribute('href') and 'p=2' in back.get_attribute('href')
            else:
                assert page.locator('.panel-nav-route-group a[aria-current=page]').count()==1
            assert page.locator('.panel-domains a[aria-current=location]').count()==1
            if name=='settings':
                drawer=page.locator('.panel-drawer')
                summary=drawer.locator('summary').first
                style="e=>[getComputedStyle(e).fontSize,getComputedStyle(e).color]"
                domain=page.locator('.panel-domains a:not([aria-current])').first.evaluate(style)
                branch=page.locator('.panel-nav-route-group a:not([aria-current])').first.evaluate(style)
                assert domain==branch and domain[0]==page.locator('.panel-main input').evaluate(style)[0]
                assert drawer.evaluate('d=>d.open')  # Server-rendered fallback.
                page.add_script_tag(content=(root/'templates/admin/assets/workspace.js').read_text())
                assert drawer.evaluate('d=>d.open')==(w>=700)
                if w<700: summary.click()
                field=page.locator('.panel-main input')
                field.fill('Unsaved')
                open_width=page.locator('.panel-main').bounding_box()['width']
                summary.focus()
                page.keyboard.press('Enter')
                assert not drawer.evaluate('d=>d.open') and field.input_value()=='Unsaved'
                if w>=700:
                    assert page.locator('.panel-main').bounding_box()['width']>open_width
                assert summary.get_attribute('aria-label')
                assert not drawer.locator('.panel-domains').is_visible()
            count+=1
        page.close()
    browser.close()
print(f'PASS: {count} sidebar/branch viewport scenarios (Chromium).')
