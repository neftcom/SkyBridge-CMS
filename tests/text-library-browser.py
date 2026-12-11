#!/usr/bin/env python3
"""Exercise the actual minimal reader, without accessing any live site."""
from pathlib import Path
import subprocess
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium
root=Path(__file__).resolve().parents[1]
css=(root/'templates/base-minimal/style.css').read_text()
count=0
with sync_playwright() as pw:
    browser=launch_chromium(pw)
    for language in ('en','ru','de','fr','it','be','sa'):
        fragment=subprocess.check_output(['php','-d','display_errors=stderr',str(root/'tests/text-library-reader-fixture.php'),language],text=True)
        for width in (360,800,1280):
            page=browser.new_page(viewport={'width':width,'height':800})
            page.route('**/*',lambda route:route.abort())
            page.set_content('<meta charset="utf-8"><style>'+css+'</style><main>'+fragment+'</main>')
            cards=page.locator('.text-library article')
            assert cards.count()==3 and cards.first.locator('img').count()==1
            for index, tag in enumerate(('sa-deva','ru','sa-latn')):
                assert cards.nth(index).locator('[lang]').get_attribute('lang') == tag
            assert cards.first.locator('[lang]').inner_text() == 'ज्योतिषम्'
            assert cards.nth(2).locator('[lang]').inner_text() == 'jyotiṣam'
            if language == 'sa':
                assert 'देवनागरी' in cards.first.locator('p small').first.inner_text()
            assert cards.nth(1).locator('script').count()==0 and page.evaluate('window.injected!==true')
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(language,width)
            if width>=800: assert abs(cards.first.bounding_box()['y']-cards.nth(1).bounding_box()['y'])<2
            else: assert cards.first.bounding_box()['y']<cards.nth(1).bounding_box()['y']
            assert 'file_version=1' in cards.first.locator('img').get_attribute('src')
            page.close();count+=1
    browser.close()
print(f'PASS: {count} localized responsive library reader fixtures.')
