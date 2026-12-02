"""Exercise the editor JS in Chromium without executing any template source."""
from pathlib import Path
import shutil
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
js = (root/'templates/admin/assets/core/site-editor/theme-editor.js').read_text()
fixture = '''<form data-theme-editor data-theme-dirty="0">
<input type="checkbox" data-theme-wrap checked><input type="checkbox" data-theme-highlight checked><button type="button" data-theme-complete>Complete</button>
<div data-theme-code data-language="php"><pre data-theme-colors></pre><textarea name="source">\nalpha\nbeta\nalpha</textarea></div>
<div data-theme-completions hidden><select data-theme-completion-list size="5"></select><button type="button" data-theme-completion-apply>Insert</button><output data-theme-completion-status data-empty="No match"></output></div>
<select name="history_revision"><option value="">—</option><option value="new" data-matching-base="1">New</option><option value="old" data-matching-base="0">Old</option></select>
<button type="button" data-theme-inspect disabled>Inspect</button><button type="button" data-theme-restore data-allowed="1" disabled>Restore</button>
<button type="button" data-theme-copy>Copy</button><button type="button" data-theme-download>Download</button>
<input data-theme-code-query><button type="button" data-theme-code-next>Find</button><output data-theme-code-position></output></form>
<details data-theme-comparison open><pre data-theme-active>\nalpha\nbeta\nalpha</pre><output data-theme-diff></output></details>
<input data-theme-find-snippet><output data-theme-snippet-count></output>
<div class="cms-theme-snippet">Title <code>title</code><button data-theme-insert="&lt;?= title ?&gt;">Insert</button></div><div class="cms-theme-snippet">Author <code>author</code><button data-theme-insert="&lt;?= author ?&gt;">Insert</button></div>'''
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=shutil.which('chromium'),headless=True,args=['--no-sandbox'])
    page=browser.new_page();page.set_content(fixture);page.add_script_tag(content=js)
    source=page.locator('[name=source]');restore=page.locator('[data-theme-restore]');inspect=page.locator('[data-theme-inspect]');history=page.locator('[name=history_revision]')
    ck(restore.is_disabled() and inspect.is_disabled(),'no version selected')
    history.select_option('old');ck(restore.is_disabled() and inspect.is_enabled(),'old base view only')
    history.select_option('new');ck(restore.is_enabled(),'matching base selectable')
    source.fill('alpha\nchanged\nalpha');ck(restore.is_disabled(),'dirty text protected')
    ck(page.locator('[data-theme-diff]').inner_text()=='− 1 / + 1 @ 2','changed range')
    source.fill('alpha\nbeta\nalpha');ck(restore.is_enabled() and page.locator('[data-theme-diff]').inner_text()=='=','unchanged text')
    page.locator('[data-theme-find-snippet]').fill('author');ck(page.locator('.cms-theme-snippet:visible').count()==1 and page.locator('[data-theme-snippet-count]').inner_text()=='1 / 2','filter contextual help')
    page.locator('[data-theme-code-query]').fill('alpha');source.evaluate('(e)=>e.setSelectionRange(0,0)');page.locator('[data-theme-code-next]').click()
    ck(source.evaluate('(e)=>[e.selectionStart,e.selectionEnd]')==[0,5],'first occurrence')
    page.locator('[data-theme-code-next]').click();ck(source.evaluate('(e)=>[e.selectionStart,e.selectionEnd]')==[11,16],'next occurrence')
    page.locator('[data-theme-code-next]').click();ck(source.evaluate('(e)=>e.selectionStart')==0,'wrap search')
    page.locator('.cms-theme-snippet:visible button').click();ck(source.input_value().startswith('<?= author ?>'),'insert is text only')
    ck(restore.is_disabled(),'insert prevents destructive restore')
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
    original = "a"*300 + "\\n" + "    indented"
    source.fill(original)
    wrap=page.locator("[data-theme-wrap]")
    ck(source.get_attribute("wrap")=="soft","soft wrap enabled by default")
    wrap.uncheck()
    ck(source.get_attribute("wrap")=="off" and page.locator("[data-theme-code]").evaluate("(e)=>e.classList.contains('cms-theme-nowrap')"),"horizontal scroll mode")
    wrap.check()
    ck(source.get_attribute("wrap")=="soft" and source.input_value()==original,"wrap preserves text and line breaks")
    browser.close()
print(f'PASS: {n} Chromium source search, history, syntax decoration and contextual completion checks.')
