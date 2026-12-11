from pathlib import Path
import json,shutil,subprocess
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
fixture=subprocess.check_output(['php',str(root/'tests/theme-localization.php'),'--fixture'],text=True)
js=(root/'templates/admin/assets/locale-translate.js').read_text()
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
with sync_playwright() as p:
    b=launch_chromium(p)
    page=b.new_page();page.set_content(fixture)
    page.evaluate('''() => {window.requests=[];window.mode='good';window.fetch=async (url,options)=>{
        const body=Object.fromEntries(options.body);requests.push({url,body});
        if(mode==='error')return {ok:false};
        const result={ru:body.source,en:'EN',de:'DE',fr:'FR',it:'IT',be:'BE',sa:'SA'};
        if(mode==='invalid')delete result.fr;
        if(mode==='stale')document.querySelector('#one [name=title]').value='Edited';
        return {ok:true,json:async()=>({translations:result})};
    }}''')
    page.add_script_tag(content=js)
    def val(form,lang):return page.locator(f'#{form} input[name="translations[{lang}]"]').input_value()
    def click():
        page.locator('#one [data-label-translate]').click();page.wait_for_function("!document.querySelector('#one [data-label-translate]').disabled")
    ck(page.locator('#off [data-label-translate]').is_disabled(),'unavailable AI disabled')
    click();ck(val('one','ru')=='Source' and val('one','de')=='DE' and val('one','sa')=='SA','source and empty target populated')
    ck(val('one','en')=='Existing','manual translation preserved')
    ck(val('two','de')=='' and val('two','en')=='Existing','other form isolated')
    ck(page.evaluate('requests[0].body')=={'action':'translate-label','csrf':'fixture','source':'Source','source_locale':'ru'},'only selected label sent')
    page.locator('#one [data-label-overwrite]').check();click();ck(val('one','en')=='EN','explicit replacement')
    for mode in ('error','invalid','stale'):
        page.evaluate(f"mode='{mode}'");page.locator('#one input[name=\"translations[de]\"]').fill('Manual');click()
        ck(val('one','de')=='Manual','no partial or stale replacement '+mode)
    b.close()
print(f'PASS: {n} Chromium translation widget checks with mocked transport.')
