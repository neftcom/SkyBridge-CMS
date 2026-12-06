"""Exercise the editor JS in Chromium without executing any template source."""
from pathlib import Path
import shutil
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
js = (root/'templates/admin/assets/core/code-view.js').read_text() + '\n' + (root/'templates/admin/assets/core/site-editor/theme-editor.js').read_text()
fixture = '''<form data-theme-editor data-theme-dirty="0">
<input type="checkbox" data-theme-wrap checked><input type="checkbox" data-theme-highlight checked><input type="checkbox" data-theme-compare><button type="button" data-theme-complete>Complete</button>
<div class="cms-theme-split-scroll"><div class="cms-theme-split" data-theme-split><div class="cms-theme-code" data-theme-code data-language="php"><pre data-theme-colors aria-hidden="true"></pre><textarea class="cms-theme-source" name="source" rows="24" wrap="soft" spellcheck="false">\nalpha\nbeta\nalpha</textarea></div>
<section class="cms-theme-compare-pane" data-theme-comparison hidden><pre data-theme-active class="cms-theme-source">\nalpha\nbeta\nalpha</pre></section></div></div>
<div data-theme-compare-controls hidden><output data-theme-diff></output><small data-theme-diff-approx hidden>Approximate</small><input type="range" min="25" max="75" value="50" data-theme-split-width><input type="checkbox" data-theme-sync checked></div>
<div data-theme-completions hidden><select data-theme-completion-list size="5"></select><button type="button" data-theme-completion-apply>Insert</button><output data-theme-completion-status data-empty="No match"></output></div>
<select name="history_revision"><option value="">—</option><option value="new" data-matching-base="1">New</option><option value="old" data-matching-base="0">Old</option></select>
<button type="button" data-theme-inspect disabled>Inspect</button><button type="button" data-theme-restore data-allowed="1" disabled>Restore</button>
<button type="button" data-theme-copy>Copy</button><button type="button" data-theme-download>Download</button>
<input data-theme-code-query><button type="button" data-theme-code-next>Find</button><output data-theme-code-position></output></form>
<input data-theme-find-snippet><output data-theme-snippet-count></output><output data-theme-copy-status data-copied="Copied" data-manual="Copy selected code"></output>
<div class="cms-theme-snippet">Title <code>&lt;?= title ?&gt;</code><button type="button" data-theme-snippet-copy="&lt;?= title ?&gt;" data-completion="1">Copy</button></div><div class="cms-theme-snippet">Author <code>&lt;?= author ?&gt;</code><button type="button" data-theme-snippet-copy="&lt;?= author ?&gt;" data-completion="1">Copy</button></div>'''
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
with sync_playwright() as p:
    browser=launch_chromium(p)
    page=browser.new_page();page.set_content(fixture);page.add_script_tag(content=js)
    source=page.locator('[name=source]');restore=page.locator('[data-theme-restore]');inspect=page.locator('[data-theme-inspect]');history=page.locator('[name=history_revision]')
    ck(restore.is_disabled() and inspect.is_disabled(),'no version selected')
    history.select_option('old');ck(restore.is_disabled() and inspect.is_enabled(),'old base view only')
    history.select_option('new');ck(restore.is_enabled(),'matching base selectable')
    page.locator('[data-theme-compare]').check()
    page.wait_for_function("document.querySelector('[data-theme-diff]').textContent==='='")
    source.fill('alpha\nchanged\nalpha');ck(restore.is_disabled(),'dirty text protected')
    page.wait_for_function("document.querySelector('[data-theme-diff]').textContent==='− 1 / + 1 @ 2'")
    ck(page.locator('[data-theme-diff]').inner_text()=='− 1 / + 1 @ 2','changed range')
    source.fill('alpha\nbeta\nalpha');page.wait_for_function("document.querySelector('[data-theme-diff]').textContent==='='")
    ck(restore.is_enabled() and page.locator('[data-theme-diff]').inner_text()=='=','unchanged text')
    page.locator('[data-theme-find-snippet]').fill('author');ck(page.locator('.cms-theme-snippet:visible').count()==1 and page.locator('[data-theme-snippet-count]').inner_text()=='1 / 2','filter contextual help')
    page.locator('[data-theme-code-query]').fill('alpha');source.evaluate('(e)=>e.setSelectionRange(0,0)');page.locator('[data-theme-code-next]').click()
    ck(source.evaluate('(e)=>[e.selectionStart,e.selectionEnd]')==[0,5],'first occurrence')
    page.locator('[data-theme-code-next]').click();ck(source.evaluate('(e)=>[e.selectionStart,e.selectionEnd]')==[11,16],'next occurrence')
    page.locator('[data-theme-code-next]').click();ck(source.evaluate('(e)=>e.selectionStart')==0,'wrap search')
    page.evaluate("""Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async text=>{window.copiedSnippet=text}}})""")
    before=source.input_value()
    selection=source.evaluate('(e)=>[e.selectionStart,e.selectionEnd]')
    page.locator('.cms-theme-snippet:visible button').click()
    page.wait_for_function("document.querySelector('[data-theme-copy-status]').textContent==='Copied'")
    ck(page.evaluate('window.copiedSnippet')=='<?= author ?>','exact fragment copied')
    ck(source.input_value()==before and source.evaluate('(e)=>[e.selectionStart,e.selectionEnd]')==selection,'copy preserves source and cursor selection')
    ck(restore.is_enabled(),'copy does not mark draft changed')
    page.evaluate("""() => { navigator.clipboard.writeText=async()=>{throw Error('clipboard denied')}; }""")
    page.locator('.cms-theme-snippet:visible button').click()
    page.wait_for_function("document.querySelector('[data-theme-copy-status]').textContent==='Copy selected code'")
    ck(page.evaluate('window.getSelection().toString()')=='<?= author ?>' and source.input_value()==before,'clipboard denial selects only snippet for manual copy')
    page.set_content(fixture.replace('data-theme-dirty="0"','data-theme-dirty="1"'));page.add_script_tag(content=js);page.locator('[name=history_revision]').select_option('new');ck(page.locator('[data-theme-restore]').is_disabled(),'server reports unsaved checked text')
    page.set_content(fixture);page.add_script_tag(content=js);source=page.locator('[name=source]')
    hostile = '<?php echo "<img src=x onerror=alert(1)>"; ?>'
    source.fill(hostile);page.wait_for_function("(s)=>document.querySelector('[data-theme-colors]').textContent===s+'\\n'",arg=hostile)
    ck(page.locator('[data-theme-colors] img').count()==0 and source.input_value()==hostile,'highlight uses literal text nodes')
    ck(page.locator('[data-theme-colors] span').count()>0,'source tokens styled')
    source.fill('<?= au');source.evaluate('(e)=>e.setSelectionRange(e.value.length,e.value.length)')
    source.press('Control+Space')
    ck(page.locator('[data-theme-completion-list] option').count()==1,'contextual prefix narrows insertions')
    page.locator('[data-theme-completion-apply]').click()
    ck(source.input_value()=='<?= author ?>','completion replaces partial opening tag')
    source.fill('<?= missing');source.evaluate('(e)=>e.setSelectionRange(e.value.length,e.value.length)')
    source.press('Control+Space');ck(page.locator('[data-theme-completion-apply]').is_disabled(),'unknown prefix cannot insert')
    source.fill('<?= ti');source.evaluate('(e)=>e.setSelectionRange(e.value.length,e.value.length)');source.press('Control+Space')
    source.fill('changed');ck(page.locator('[data-theme-completions]').is_hidden(),'edit invalidates completion')
    page.locator('[data-theme-highlight]').uncheck();page.wait_for_function("!document.querySelector('[data-theme-code]').classList.contains('cms-theme-colored')")
    ck(source.input_value()=='changed','disable coloring preserves source')
    original = "a"*300 + "\n" + "    indented"
    source.fill(original)
    wrap=page.locator("[data-theme-wrap]")
    ck(source.get_attribute("wrap")=="soft","soft wrap enabled by default")
    wrap.uncheck()
    ck(source.get_attribute("wrap")=="off" and page.locator("[data-theme-code]").evaluate("(e)=>e.classList.contains('cms-theme-nowrap')"),"horizontal scroll mode")
    wrap.check()
    ck(source.get_attribute("wrap")=="soft" and source.input_value()==original,"wrap preserves text and line breaks")
    # Use the actual stylesheet and native disclosures, at the same widths as
    # the supported tablet/phone administration tests. Check FormData rather
    # than merely checking the textarea property.
    css=(root/'templates/admin/assets/style.min.css').read_text()+'\n'+(root/'templates/admin/assets/panel.css').read_text()
    html='''<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <body class="sps-panel"><div class="panel-frame"><nav class="panel-nav"><a href="#">Navigation</a></nav><main class="panel-main">
    <div class="content cms-theme-workspace">
    <details class="cms-theme-panel cms-theme-files" data-theme-panel="files"><summary>Files</summary><div class="cms-theme-panel-body"><a href="#">site/page.php</a></div></details>
    <section class="cms-theme-main">'''+fixture+'''</section>
    <details class="cms-theme-panel cms-theme-inserts" data-theme-panel="inserts"><summary>Insertions</summary><div class="cms-theme-panel-body"><code>'''+('long_identifier_'*40)+'''</code></div></details>
    </div></main></div></body>'''
    for width,height in [(360,800),(800,480),(1024,600),(1280,800)]:
        view=browser.new_page(viewport={'width':width,'height':height},has_touch=True)
        view.route('https://fixture.test/editor',lambda route:route.fulfill(content_type='text/html',body=html.replace('<body class=','<style>'+css+'</style><body class=',1)))
        view.goto('https://fixture.test/editor')
        ck(view.evaluate('document.compatMode')=='CSS1Compat','standards mode like the live admin')
        view.add_script_tag(content=js)
        editor=view.locator('[name=source]')
        workspace=view.locator('.cms-theme-workspace')
        files=view.locator('[data-theme-panel=files]')
        inserts=view.locator('[data-theme-panel=inserts]')
        ck(not files.evaluate('(e)=>e.open') and not inserts.evaluate('(e)=>e.open'),'auxiliary panels collapsed initially')
        ck(editor.bounding_box()['width']>=workspace.bounding_box()['width']-40,'editor occupies available workspace')
        text='<?php echo "'+('long_identifier_'*50)+'"; ?>\n    next line\n'
        editor.fill(text)
        view.wait_for_function("(s)=>document.querySelector('[data-theme-colors]').textContent===s+'\\n'",arg=text)
        ck(editor.evaluate('(e)=>e.scrollWidth<=e.clientWidth+1'),'soft wrap has no horizontal overflow')
        ck(editor.evaluate("(e)=>new FormData(e.form).get('source')")==text,'soft wrapping does not introduce stored line breaks')
        view.locator('[data-theme-wrap]').uncheck()
        ck(editor.evaluate('(e)=>e.scrollWidth>e.clientWidth'),'no-wrap allows internal horizontal scrolling')
        ck(editor.evaluate("(e)=>new FormData(e.form).get('source')")==text,'no-wrap preserves submission')
        files.locator('summary').click();inserts.locator('summary').click()
        ck(view.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'expanded panels do not overflow page')
        view.wait_for_function("sessionStorage.getItem('sps.theme.editor.panel.files')==='1' && sessionStorage.getItem('sps.theme.editor.panel.inserts')==='1'")
        view.reload();view.add_script_tag(content=js)
        ck(files.evaluate('(e)=>e.open') and inserts.evaluate('(e)=>e.open'),'panel preference survives file navigation')
        ck(not view.locator('[data-theme-wrap]').is_checked(),'wrap preference survives navigation')
        ck(view.evaluate("!Object.values(sessionStorage).some(v=>v.includes('long_identifier'))"),'no source text stored')
        view.close()
    browser.close()
print(f'PASS: {n} Chromium source search, history, syntax decoration and contextual completion checks.')
