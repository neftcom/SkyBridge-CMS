#!/usr/bin/env python3
"""Exercise the actual isolated alternate-editor bridge in Chromium.

Fixture engines assert the adapter API/configuration, not vendor compatibility.
Real reviewed Jodit/SunEditor distributions require a separate acceptance run.
"""
from pathlib import Path
import shutil
from urllib.parse import urlsplit
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright, Error

root = Path(__file__).resolve().parents[1]
base = '/templates/admin/assets/wysiwyg/'
assets = root / base.lstrip('/')
origin = 'http://127.0.0.1:8765'
fixture = '''<!doctype html><html lang="de"><meta charset="utf-8"><form id="fixture"><textarea class="editor">&lt;p&gt;Original&lt;/p&gt;</textarea></form>
<script src="''' + base + '''alternate.js" data-engines="jodit,suneditor" data-warning="Fixture" data-unavailable="Unavailable" data-apply="Apply" data-cancel="Cancel"></script>'''
# Deterministic API doubles: a retired toolbar key or missing upload guards
# reproduces the adapter initialization failure. No third-party code/network.
engines = {
    'suneditor': """window.SUNEDITOR={plugins:{paragraphStyle:{},list:{},table:{},link:{}},create(node,options){
        if(!options.buttonList.flat().includes('paragraphStyle')||options.buttonList.flat().includes('formatBlock')||
            !['fileUpload','fileBrowser','image','video','audio'].every(x=>options.excludedPlugins.includes(x))||options.lang.code!=='de') throw Error('SunEditor 3 adapter mismatch');
        node.dataset.engine='suneditor';return {$:{html:{get:()=>node.value}}};}};""",
    'jodit': """window.Jodit={make(node,options){if(!options.disablePlugins.includes('filebrowser')||options.uploader.insertImageAsBase64URI!==false||options.language!=='de'||typeof options.i18n.de['Type something']!=='string')throw Error('Jodit adapter mismatch');
        node.dataset.engine='jodit';return {get value(){return node.value;}};}};"""
}
n = 0

def ck(ok, label):
    global n
    assert ok, label
    n += 1

with sync_playwright() as p:
    browser = launch_chromium(p)
    page = browser.new_page()
    failed = set()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def route_handler(route):
        url = urlsplit(route.request.url)
        if f'{url.scheme}://{url.netloc}' != origin:
            route.abort()
            return
        path = url.path
        if path == '/':
            route.fulfill(status=200, content_type='text/html', body=fixture)
        elif path in [base + x for x in ('alternate.js', 'alternate.html', 'alternate-frame.js', 'vendor-skin.css')]:
            route.fulfill(status=200, content_type='text/html' if path.endswith('.html') else ('text/css' if path.endswith('.css') else 'application/javascript'), body=(assets / Path(path).name).read_text())
        elif path in {base + 'vendor-i18n/' + engine + '/' + lang + '.js'
                      for engine in engines for lang in ('en','ru','be','de','fr','it')}:
            route.fulfill(status=200, content_type='application/javascript',
                          body=(root / path.lstrip('/')).read_text(encoding='utf-8'))
        elif path in ('/vendor/jodit/es2021/jodit.min.js','/vendor/jodit/es2021/jodit.min.css',
                      '/vendor/suneditor/dist/suneditor.min.js','/vendor/suneditor/dist/suneditor.min.css'):
            engine = path.split('/')[2]
            name = Path(path).suffix
            if engine not in engines or engine in failed:
                route.fulfill(status=404, body='')
            elif name == '.js':
                route.fulfill(status=200, content_type='application/javascript', body=engines[engine])
            elif name == '.css':
                route.fulfill(status=200, content_type='text/css', body='textarea{display:block;width:90%;height:100px}')
            else:
                route.fulfill(status=404, body='')
        else:
            route.fulfill(status=404, body='')

    page.route('**/*', route_handler)
    try:
        page.goto(origin+'/')
    except Error as exc:
        if 'ERR_BLOCKED_BY_ADMINISTRATOR' not in str(exc):
            raise
        browser.close()
        print('BLOCKED: Chromium navigation prohibited by the test environment.')
        raise SystemExit(1)
    page.evaluate("window.submissions=0;document.addEventListener('submit',e=>{window.submissions++;e.preventDefault()})")
    source=page.locator('form textarea')
    dialog=page.locator('dialog')
    apply=dialog.get_by_role('button',name='Apply',exact=True)
    cancel=dialog.get_by_role('button',name='Cancel',exact=True)

    def open_editor(engine):
        page.get_by_role('button',name=engine,exact=True).click()
        page.wait_for_function("document.querySelector('dialog button')?.disabled===false || document.querySelector('dialog [role=status]')?.textContent==='Unavailable'")
        ck(not apply.is_disabled(),'editor initialized instead of reporting unavailable')
        return page.frame_locator('dialog iframe').locator('#editor')

    for name in ('SunEditor','Jodit'):
        source.fill('<p>Original</p>')
        editor=open_editor(name)
        ck(editor.get_attribute('data-engine')==name.lower(),'correct adapter initialized')
        ck(editor.input_value()=='<p>Original</p>','source copy')
        ck(dialog.locator('iframe').get_attribute('sandbox')=='allow-scripts' and page.evaluate("document.querySelector('dialog iframe').contentDocument===null"),'opaque iframe')
        for event,prop in [('paste','clipboardData'),('drop','dataTransfer')]:
            result=editor.evaluate("(e,p)=>{const event=new Event(p[0],{bubbles:true,cancelable:true});Object.defineProperty(event,p[1],{value:{files:[new File(['fixture'],'test.txt')]}});return !e.dispatchEvent(event)&&event.defaultPrevented}",[event,prop])
            ck(result,'binary '+event+' blocked')
        # Unsolicited result from the isolated editor cannot commit text.
        editor.evaluate("e=>parent.postMessage({type:'cms-editor-result',html:'unsolicited'},new URL(location.href).origin)")
        ck(source.input_value()=='<p>Original</p>','unsolicited result ignored')
        editor.fill('<p>Applied</p>');apply.click();dialog.wait_for(state='detached')
        ck(source.input_value()=='<p>Applied</p>' and page.evaluate('window.submissions')==0,'apply only updates native form')
        editor=open_editor(name);editor.fill('<p>Cancelled</p>');cancel.click();dialog.wait_for(state='detached')
        ck(source.input_value()=='<p>Applied</p>','cancel preserves original')
        editor=open_editor(name);editor.fill('<p>Stale</p>');source.evaluate("e=>e.value='<p>Concurrent</p>'");apply.click();dialog.wait_for(state='detached')
        ck(source.input_value()=='<p>Concurrent</p>','concurrent source edit wins')
        page.locator('#fixture').evaluate("e=>e.setAttribute('data-uploading','')")
        page.get_by_role('button',name=name,exact=True).click()
        ck(dialog.count()==0,'active upload prevents open')
        page.locator('#fixture').evaluate("e=>e.removeAttribute('data-uploading')")
        editor=open_editor(name);editor.fill('<p>During upload</p>');page.locator('#fixture').evaluate("e=>e.setAttribute('data-uploading','')");apply.click();dialog.wait_for(state='detached')
        ck(source.input_value()=='<p>Concurrent</p>','active upload prevents commit')
        page.locator('#fixture').evaluate("e=>e.removeAttribute('data-uploading')")
    failed.add('suneditor')
    page.get_by_role('button',name='SunEditor',exact=True).click()
    dialog.get_by_text('Unavailable',exact=True).wait_for()
    ck(apply.is_disabled() and source.input_value()=='<p>Concurrent</p>','missing vendor leaves native editor intact')
    cancel.click();dialog.wait_for(state='detached')
    ck(not errors,'no uncaught browser errors')
    browser.close()
print(f'PASS: {n} Chromium alternate-editor bridge checks (API fixtures, not real vendor binaries).')
