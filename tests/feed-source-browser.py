#!/usr/bin/env python3
"""Exercise the shared source controls without a database or network."""
from pathlib import Path
import subprocess
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright
root = Path(__file__).resolve().parents[1]
source = (root / 'templates/admin/assets/content-layout.js').read_text()
php = r'''define('DR',$argv[1]);require DR.'/system/core/locale.php';require DR.'/system/core/content-feed-format.php';$_GET['lang']=$argv[2];$feedSourceName='feed[feed_sources]';$feedSourceValue="2\n1";$feedSourceChoices=[1=>'First',2=>'Second',3=>'Third <script>'];require DR.'/templates/admin/components/feed-source-controls.php';'''
count=0
with sync_playwright() as pw:
    browser=launch_chromium(pw)
    for language in ('en','ru','de','fr','it','be'):
        fragment=subprocess.check_output(['php','-r',php,str(root),language],text=True)
        page=browser.new_page(viewport={'width':800,'height':480})
        page.route('**/*',lambda route:route.abort())
        page.set_content('<meta charset="utf-8"><form>'+fragment+'</form>')
        order=page.locator('[data-feed-source-order]')
        choice=page.locator('[data-feed-source-choice]')
        action=lambda name: page.locator('[data-feed-source-action="'+name+'"]')
        assert order.input_value()=='2\n1' and not page.locator('[data-feed-source-tools]').is_visible()
        page.add_script_tag(content=source)
        choice.select_option('1');action('up').click();assert order.input_value()=='1\n2'
        choice.select_option('3');action('add').click();assert order.input_value()=='1\n2\n3'
        assert action('add').is_disabled()
        action('up').click();assert order.input_value()=='1\n3\n2'
        action('down').click();assert order.input_value()=='1\n2\n3'
        action('remove').click();assert order.input_value()=='1\n2'
        order.fill('2 invalid');choice.select_option('1');assert action('add').is_disabled() and order.input_value()=='2 invalid'
        assert page.locator('script').count()==1  # only the actual shared test asset
        assert page.locator('form').evaluate('(form) => Object.fromEntries(new FormData(form))')=={'feed[feed_sources]':'2 invalid'}
        page.close();count+=1
    browser.close()
print(f'PASS: {count} localized source-picker scenarios; add, remove, order, no-JS and invalid text preservation.')
