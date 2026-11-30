"""Exercise the editor JS in Chromium without executing any template source."""
from pathlib import Path
import shutil
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
js = (root/'templates/admin/assets/core/site-editor/theme-editor.js').read_text()
fixture = '''<form data-theme-editor data-theme-dirty="0"><textarea name="source">\nalpha\nbeta\nalpha</textarea>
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
    browser.close()
print(f'PASS: {n} Chromium source search, context search, history controls and changed-range checks.')
