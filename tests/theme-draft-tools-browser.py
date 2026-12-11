from pathlib import Path
import shutil, subprocess
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
fixture = subprocess.check_output(['php', str(root/'tests/theme-draft-tools.php'), '--fixture'], text=True)
n=0

def ck(ok,label):
    global n
    assert ok,label
    n+=1

with sync_playwright() as p:
    browser=launch_chromium(p)
    page=browser.new_page();requests=[];dialogs=[]
    page.route('**/*',lambda route:(requests.append(route.request.url),route.abort()))
    page.on('dialog',lambda dialog:(dialogs.append(dialog.message),dialog.dismiss()))
    page.set_content(fixture)
    page.add_script_tag(content=(root/'templates/admin/assets/core/site-editor/theme-editor.js').read_text())
    frame=page.frame_locator('[data-theme-preview] iframe')
    frame.locator('h2').wait_for()
    ck(frame.locator('h2').inner_text()=='[<unsafe>]','sample escaped')
    ck(frame.locator('p').inner_text()=='Static','static structure rendered')
    ck(frame.locator('script,img,iframe,svg,form,input,a,link').count()==0,'active and network elements omitted')
    ck(frame.locator('[onclick],[onload],[onerror],[href],[src],[style]').count()==0,'no dynamic attributes')
    ck(frame.get_by_text('Visible',exact=True).count()==1,'safe text retained')
    ck(page.locator('[data-theme-preview] iframe').get_attribute('sandbox')=='','no sandbox escape permissions')
    ck(page.evaluate("document.querySelector('[data-theme-preview] iframe').contentDocument===null"),'opaque preview origin')
    ck(page.evaluate('window.bad===undefined') and not dialogs and not requests,'no execution or network requests')
    page.evaluate('''() => {window.requests=[];window.mode='good';window.fetch=async (url,options)=>{
        const body=Object.fromEntries(options.body);requests.push({url,body});
        const result={en:body.source,ru:'RU {id}',de:'DE {id}',fr:'FR {id}',it:'IT {id}',be:'BE {id}',sa:'SA {id}'};
        if(mode==='stale')document.querySelector('#row input[name="translations[en]"]').value='Changed {id}';
        if(mode==='invalid')delete result.fr;
        return {ok:true,json:async()=>({translations:result})};
    }}''')
    page.add_script_tag(content=(root/'templates/admin/assets/locale-translate.js').read_text())
    row=page.locator('#row');row.locator('[data-label-language]').select_option('en')
    def val(lang):return row.locator(f'input[name="translations[{lang}]"]').input_value()
    def click():
        row.locator('[data-label-translate]').click();page.wait_for_function("!document.querySelector('#row [data-label-translate]').disabled")
    click();ck(val('en')=='Original {id}' and val('ru')=='RU {id}' and val('sa')=='SA {id}' and val('de')=='Existing','source and existing translation preserved')
    ck(page.evaluate('requests[0].body')=={'action':'translate-theme-label','csrf':'fixture','source':'Original {id}','source_locale':'en'},'only selected row sent')
    row.locator('[data-label-overwrite]').check();click();ck(val('de')=='DE {id}','explicit replacement')
    for mode in ('invalid','stale'):
        page.evaluate(f"mode='{mode}'");row.locator('input[name="translations[de]"]').fill('Manual');click()
        ck(val('de')=='Manual','no partial or stale replacement '+mode)
    browser.close()
print(f'PASS: {n} Chromium sandbox preview, network isolation and selected-row translation checks.')
