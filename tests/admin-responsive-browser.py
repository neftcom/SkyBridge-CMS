#!/usr/bin/env python3
"""Tablet-first layout: real shared stylesheet, representative controls and tabs."""
from pathlib import Path
import shutil, subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
assets = root / 'templates/admin/assets'
css = (assets/'style.min.css').read_text() + '\n' + (assets/'panel.css').read_text()
labels = ['Overview', 'Domains and subdomains', 'Paramètres de publication',
          'Vorlagen und zusätzliche Anzeigeeinstellungen', 'Параметры размещения',
          'Configurazione dei materiali', 'Налады доступу', 'Search and indexing']
tabs = ''.join('<a href="#main">'+label+'</a>' for label in labels)
long = 'https://example.test/' + 'address' * 24
html = f'''<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<style>{css}</style><body class="sps-panel"><header class="panel-top"><div>SkyBridge CMS</div></header>
<div class="panel-frame"><nav class="panel-nav"><div class="panel-nav-group">
<small>General settings</small><a href="#main">Site structure</a><a href="#main">Modules</a>
<div class="panel-nav-children"><a href="#main">Appearance and presentation</a></div>
</div></nav><main class="panel-main" id="main"><div class="panel-context"><h1 class="panel-context-title">Settings</h1>
<nav class="panel-tabs">{tabs}</nav></div><section class="content">
<form class="core-field-form" id="fields">
<label>Title<input name="title" value="Example"></label>
<label>Language<select name="language"><option>Deutsch</option></select></label>
<label>Domain<input name="host" value="{long}"></label>
<label class="core-inline"><input type="checkbox" name="enabled" checked>Enabled</label>
<label>Notes<textarea name="notes">Example</textarea></label>
<div class="core-inline" id="inline"><label>Title<input name="inline1"></label>
<label>Language and localized publication preferences<select name="inline2"><option>English</option></select></label><button type="button">Find</button></div>
<button>Save</button></form>
<table class="tables"><thead><tr><th>Title</th><th>Address</th><th>Actions</th></tr></thead>
<tbody><tr><td>Example</td><td>{long}</td><td class="sps-action-cell"><div class="sps-row-actions">
{''.join('<button class="sps-icon-action" type="button" aria-label="Action">+</button>' for _ in range(6))}
</div></td></tr></tbody></table></section></main></div></body>'''
import json
module_html = json.loads(subprocess.check_output(['php', str(root/'tests/admin-module-list.php'), 'render'], text=True))
module_target = html[html.index('<form class="core-field-form"'):html.index('</section></main>')]
n = 0
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=shutil.which('chromium') or shutil.which('chromium-browser'), args=['--no-sandbox'])
    for width,height in [(800,480),(1024,600),(1280,800),(360,800)]:
        page = browser.new_page(viewport={'width':width,'height':height}, has_touch=True)
        page.set_content(html)
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'), (width,'document')
        assert page.locator('.panel-tabs').evaluate('(n)=>getComputedStyle(n).flexWrap==="wrap" && n.scrollWidth<=n.clientWidth+1'), (width,'tabs')
        assert page.locator('#fields').evaluate('(f)=>[...f.querySelectorAll("input:not([type=hidden]),select,textarea,button")].every(e=>{const r=e.getBoundingClientRect();return r.left>=0 && r.right<=innerWidth+1})'),(width,'fields')
        assert page.evaluate('Math.abs(document.querySelector("[name=title]").getBoundingClientRect().height-document.querySelector("[name=language]").getBoundingClientRect().height)<=1'),(width,'control height')
        if width >= 800:
            assert page.locator('#inline').evaluate('(e)=>{const a=[...e.querySelectorAll("input,select,button")].map(x=>x.getBoundingClientRect());return a.every((r,i)=>a.slice(i+1).every(s=>r.bottom<=s.top+1||s.bottom<=r.top+1||Math.abs((r.top+r.bottom-s.top-s.bottom)/2)<=1))}'),(width,'aligned or wrapped controls')
            assert page.locator('#fields').evaluate('(e)=>e.getBoundingClientRect().height<=innerHeight*2'),(width,'settings height')
        for purpose,fragment in module_html.items():
            page.set_content(html.replace(module_target,fragment))
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),(width,'module page width')
            assert page.locator('.module-group').count()==int(purpose in ('output','input','standalone')),(width,purpose)
            assert page.locator('.module-list-filter').evaluate('(f)=>{const a=[...f.querySelectorAll("input[type=search],select,button")].map(e=>e.getBoundingClientRect());return a.every((r,i)=>a.slice(i+1).every(s=>r.bottom<=s.top+1||s.bottom<=r.top+1||Math.abs(r.bottom-s.bottom)<=1))}'),(width,'module filters aligned or wrapped')
            if width>=800: assert page.locator('.panel-main').evaluate('(e)=>e.getBoundingClientRect().height<=innerHeight*2'),(width,'module page height')
            n+=1
        page.close()
    browser.close()
print(f'PASS: {n} tablet and narrow viewport layout fixtures.')
