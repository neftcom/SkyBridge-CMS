#!/usr/bin/env python3
"""Render the real language control with both theme styles, no live site."""
from pathlib import Path
import shutil
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
form = subprocess.check_output(['php','-r', '''$_GET=['lang'=>'de','view'=>'content_records','ctype'=>'forum','cset'=>'group-a','language'=>'de','token'=>'private'];require 'system/core/locale.php';echo cms_language_switch();'''],cwd=root,text=True)
assert 'private' not in form
styles = {
    'admin': (root/'templates/admin/assets/style.min.css').read_text() + (root/'templates/admin/assets/panel.css').read_text(),
    'public': (root/'templates/base-minimal/style.css').read_text()
}
html = {
    'admin': '<body class="sps-panel"><header class="panel-top"><div><a class="panel-brand" href="/">Website</a> <small>SkyBridge CMS 0.1b.8-dev</small></div><div class="panel-actions">'+form+'<form><button type="button" class="cms-icon-action" aria-label="Logout">×</button></form></div></header>',
    'public': '<body class="base-minimal"><header class="base-header"><div class="base-frame base-header-inner"><a class="base-brand" href="/">SkyBridge CMS</a><nav class="base-nav"><ul><li><a href="/">Home</a></li><li><a href="/forum">Forum</a></li></ul></nav>'+form+'</div></header>'
}
count=0
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=shutil.which('chromium') or shutil.which('chromium-browser'),args=['--no-sandbox'])
    for kind in styles:
        for width,height in [(800,480),(1024,600),(1280,800),(360,640)]:
            page=browser.new_page(viewport={'width':width,'height':height})
            page.set_content('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+styles[kind]+'</style>'+html[kind]+'</body>')
            selector=page.locator('.cms-language select')
            assert selector.input_value()=='de'
            assert selector.locator('option').count()>=6
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'),(kind,width,'page overflow')
            page.evaluate("document.querySelector('.cms-language').addEventListener('submit',e=>{e.preventDefault();window.values=Object.fromEntries(new FormData(e.target));})")
            selector.select_option('fr')
            page.locator('.cms-language button').click()
            assert page.evaluate('window.values')=={'lang':'fr','view':'content_records','ctype':'forum','cset':'group-a','language':'de'}
            count+=1
            page.close()
    browser.close()
print(f'PASS: {count} language dropdown viewport and native GET form scenarios (Chromium, no live site).')
