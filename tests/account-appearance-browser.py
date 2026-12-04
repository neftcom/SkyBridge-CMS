#!/usr/bin/env python3
"""Exercise the actual account form and base-minimal assets in an isolated browser."""
from pathlib import Path
import subprocess
import re
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium

root = Path(__file__).resolve().parents[1]
fixture = root / 'tests/account-appearance.php'
html = subprocess.check_output(['php', str(fixture), '--render', 'light', '50', '100'], text=True)
assert 'data-appearance-controls' in html
n = 0
with sync_playwright() as pw:
    browser = launch_chromium(pw)
    def render(page, html):
        # Inline the exact local assets for the isolated about:blank fixture;
        # no HTTP server, browser network or database is required.
        html = re.sub(r'<link rel="stylesheet" href="/templates/base-minimal/style\.css[^"]*">',
                      lambda _: '<style>'+ (root/'templates/base-minimal/style.css').read_text()+'</style>',html)
        html = re.sub(r'<script src="/templates/base-minimal/([^"?]+)(?:\?[^"]*)?" defer></script>',
                      lambda m: '<script>document.addEventListener("DOMContentLoaded",()=>{'+(root/'templates/base-minimal'/m[1]).read_text()+'});</script>',html)
        page.set_content(html,wait_until='domcontentloaded')
    for width, height in [(360,800),(800,480),(1024,600),(1280,800)]:
        page = browser.new_page(viewport={'width': width, 'height': height}, color_scheme='dark')
        page.route('**/*', lambda route: route.abort())
        render(page, html)
        page.wait_for_function("document.documentElement.dataset.uiDensity === '50'")
        theme = page.locator('[name=ui_theme]'); density = page.locator('[name=ui_density]'); scale = page.locator('[name=ui_scale]')
        assert theme.input_value() == 'light' and density.input_value() == '50' and scale.input_value() == '100'
        page.evaluate("document.querySelector('main').insertAdjacentHTML('beforeend','<div class=\"cms-board-row\"><div>Forum</div><div>3</div><div>4</div><div>Last</div></div><article class=\"cms-thread-post\"><div>Author</div><p>Text</p></article><div class=\"cms-content-cards\"><div class=\"cms-material\">Gallery</div></div>')")
        row = page.locator('.cms-board-row'); post = page.locator('.cms-thread-post'); card = page.locator('.cms-material')
        def pads(): return [loc.evaluate('(e)=>parseFloat(getComputedStyle(e).paddingTop)') for loc in (row, post, card)]
        density.press('Home'); page.wait_for_function("document.documentElement.dataset.uiDensity === '0'"); compact=pads()
        density.press('End'); page.wait_for_function("document.documentElement.dataset.uiDensity === '100'"); spacious=pads()
        assert all(a < b for a,b in zip(compact,spacious)), (compact,spacious)
        assert page.locator('output').inner_text() == '100%'
        assert page.locator('.base-account>summary').bounding_box()['height'] >= 44
        for mode, expected in [('dark','dark'),('system','dark'),('light','light')]:
            theme.select_option(mode)
            assert page.evaluate('getComputedStyle(document.documentElement).colorScheme') == expected
            n += 1
        theme.select_option('dark')
        assert page.locator('[name=ui_theme]').evaluate('(e)=>getComputedStyle(e).backgroundColor') == 'rgb(25, 29, 36)'
        for value in ('100','125','150','200'):
            scale.select_option(value)
            assert page.evaluate('parseFloat(getComputedStyle(document.documentElement).fontSize)') == 16*int(value)/100
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'), (width,height,value,page.evaluate('document.documentElement.scrollWidth'))
            n+=1
        form = page.locator('form').filter(has=theme)
        data = form.evaluate('(e)=>Object.fromEntries(new FormData(e))')
        assert data['ui_theme']=='dark' and data['ui_scale']=='200' and data['ui_density']=='100' and data['revision']=='1' and data['act']=='account_preferences'
        render(page,html);assert theme.input_value()=='light' and scale.input_value()=='100' and density.input_value()=='50'
        page.close(); n+=5
    # Server-rendered saved values are effective without JS as well.
    html = subprocess.check_output(['php',str(fixture),'--render','system','0','125'],text=True)
    ctx = browser.new_context(java_script_enabled=False,color_scheme='dark',viewport={'width':800,'height':480})
    page=ctx.new_page();page.route('**/*',lambda route: route.abort());render(page,html)
    assert page.locator('html').get_attribute('data-ui-theme')=='system'
    assert page.locator('[name=ui_density]').input_value()=='0' and page.locator('[name=ui_scale]').input_value()=='125'
    ctx.close();browser.close();n+=2
print(f'PASS: {n} appearance preview, density, scale, scheme, form and responsive browser checks.')
