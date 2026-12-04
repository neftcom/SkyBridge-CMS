"""Exercise the shared source renderer and live side-by-side editor in Chromium."""
from pathlib import Path
import html
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium

root = Path(__file__).resolve().parents[1]
assets = root/'templates/admin/assets'
engine = (assets/'core/code-view.js').read_text()
editor = (assets/'core/site-editor/theme-editor.js').read_text()
css = (assets/'panel.css').read_text()
original = '<?php echo "<img src=x onerror=alert(1)>"; ?>\n' + '\n'.join('line '+str(i) for i in range(100)) + '\n'
source = original.replace('line 12\n','changed 12\n').replace('line 84\n','changed 84\n')
escaped = html.escape(original)
fixture = '''<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<style>:root{--surface:#fff;--line:#aaa;--muted:#667085}body{margin:8px}form{min-width:0}''' + css + '''</style>
<form data-theme-editor data-theme-dirty="0"><label><input type="checkbox" data-theme-wrap checked>Wrap</label>
<label><input type="checkbox" data-theme-highlight checked>Highlight</label><label><input type="checkbox" data-theme-compare>Compare</label>
<div class="cms-theme-workspace"><section class="cms-theme-main"><div class="cms-theme-split-scroll" data-theme-split-scroll>
<div class="cms-theme-split" data-theme-split><div class="cms-theme-code" data-theme-code data-language="php"><pre data-theme-colors aria-hidden="true"></pre><textarea class="cms-theme-source" name="source" rows="12" wrap="soft" spellcheck="false">\n''' + escaped + '''</textarea></div>
<section class="cms-theme-compare-pane" data-theme-comparison hidden><pre tabindex="0" data-theme-active class="cms-theme-source">\n''' + escaped + '''</pre></section></div></div></section></div>
<div data-theme-compare-controls hidden><output data-theme-diff></output><small data-theme-diff-approx hidden>Approximate</small><input type="range" min="25" max="75" value="50" data-theme-split-width><input type="checkbox" data-theme-sync checked></div>
<button type="button" data-theme-copy>Copy</button><button type="button" data-theme-download>Download</button></form>'''
n = 0

def ck(ok,label):
    global n
    assert ok,label
    n += 1

with sync_playwright() as p:
    browser = launch_chromium(p)
    for size in (360,800,1280):
        page = browser.new_page(viewport={'width':size,'height':700}, has_touch=True)
        page.route('**/*',lambda route:route.abort())
        page.set_content(fixture)
        errors=[]
        page.on('pageerror',lambda error:errors.append(str(error)))
        page.add_script_tag(content=engine)
        page.add_script_tag(content=editor)
        work=page.locator('[name=source]');base=page.locator('[data-theme-active]');toggle=page.locator('[data-theme-compare]')
        pane=page.locator('[data-theme-comparison]');overlay=page.locator('[data-theme-colors]')
        ck(pane.is_hidden() and work.input_value()==original,'collapsed editor and literal text')
        full=work.bounding_box()['width']
        toggle.check()
        page.wait_for_function("document.querySelector('[data-theme-diff]').textContent==='='")
        left=work.bounding_box();right=base.bounding_box()
        ck(abs(left['y']-right['y'])<2 and right['x']>=left['x']+left['width']-1,'same row on the right')
        ck(left['width']<full and abs(left['height']-right['height'])<2,'equal pane heights')
        ck(base.text_content()==original and base.locator('img').count()==0,'reference displayed literally')
        ck(base.locator('.cms-token-keyword').count()>0,'reference syntax decorated')
        ck(base.locator('.cms-code-line').count()==len(original.split('\n')),'numbered reference lines')
        work.fill(source)
        page.wait_for_function("document.querySelector('[data-theme-diff]').textContent==='− 2 / + 2 @ 14'")
        ck(overlay.locator('.cms-code-added').count()==2 and base.locator('.cms-code-removed').count()==2,'separate edits marked on both sides')
        ck(base.text_content()==original and overlay.text_content()==source+'\n','lossless rendering')
        ck(work.evaluate("e=>new FormData(e.form).get('source')")==source,'only editable code submitted')
        ck(page.evaluate("new FormData(document.querySelector('form')).has('active')") is False,'reference not a writable field')
        page.locator('[data-theme-highlight]').uncheck()
        page.wait_for_function("!document.querySelector('[data-theme-active] .cms-token-keyword')")
        ck(overlay.locator('.cms-code-added').count()==2,'diff survives disabling syntax')
        page.locator('[data-theme-wrap]').uncheck()
        ck(work.get_attribute('wrap')=='off' and base.evaluate("e=>e.classList.contains('cms-theme-nowrap')"),'shared no-wrap setting')
        page.locator('[data-theme-split-width]').evaluate("e=>{e.value='65';e.dispatchEvent(new Event('input'))}")
        ck(work.bounding_box()['width']>left['width'],'adjustable pane width')
        work.evaluate('e=>e.scrollTop=e.scrollHeight')
        page.wait_for_function("()=>{const e=document.querySelector('[data-theme-active]');return e.scrollTop>0&&Math.abs(e.scrollHeight-e.clientHeight-e.scrollTop)<=2}")
        ck(base.evaluate('e=>Math.abs(e.scrollHeight-e.clientHeight-e.scrollTop)<=2'),'synchronized vertical scrolling')
        base.evaluate('e=>e.scrollTop=0')
        page.wait_for_function("document.querySelector('[name=source]').scrollTop<=2")
        ck(work.evaluate('e=>e.scrollTop<=2'),'reference scroll synchronizes editor')
        for width_value in ('35','65','45'):
            page.locator('[data-theme-split-width]').evaluate("(e,v)=>{e.value=v;e.dispatchEvent(new Event('input'))}",width_value)
            work.evaluate('e=>e.scrollTop=e.scrollHeight')
            page.wait_for_function("()=>{const e=document.querySelector('[data-theme-active]');return Math.abs(e.scrollHeight-e.clientHeight-e.scrollTop)<=2}")
            base.evaluate('e=>e.scrollTop=0')
            page.wait_for_function("document.querySelector('[name=source]').scrollTop<=2")
        ck(True,'repeated width changes preserve bidirectional sync')
        page.locator('[data-theme-sync]').uncheck();base.evaluate('e=>e.scrollTop=0');work.evaluate('e=>e.scrollTop=0')
        work.evaluate('e=>e.scrollTop=e.scrollHeight')
        page.wait_for_timeout(80)
        ck(base.evaluate('e=>e.scrollTop')==0,'independent scroll option')
        toggle.uncheck()
        ck(pane.is_hidden() and abs(work.bounding_box()['width']-full)<2,'full width restored')
        ck(work.input_value()==source,'closing comparison preserves draft')
        ck(page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'no page-level horizontal overflow')
        ck(not errors,'no script errors')
        page.close()
    browser.close()
print(f'PASS: {n} Chromium side-by-side comparison, syntax, form and scroll checks.')
