#!/usr/bin/env python3
"""Synthetic rendered forms in Chromium; no live database, network or login.
Run explicitly with Playwright and a local Chromium (outside the offline gate).
"""
from pathlib import Path
import json
import re
import shutil
import subprocess
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
command = [shutil.which('php') or 'php', str(root / 'tests/unified-forms.php')]
fixture = subprocess.check_output(command + ['--fixture'], text=True)
chrome = shutil.which('chromium') or shutil.which('chromium-browser')
if not chrome:
    raise SystemExit('Chromium unavailable')
n = 0

def ck(ok, label):
    global n
    assert ok, label
    n += 1

def validate(form):
    data = form.evaluate('(f) => new URLSearchParams(new FormData(f)).toString()')
    return json.loads(subprocess.check_output(command + ['--validate'], input=data, text=True))

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=chrome, headless=True, args=['--no-sandbox'])
    page = browser.new_page()
    page.route('**/*', lambda route: route.abort())
    for mode, css, body, wrapper in [
        ('public', 'templates/base-minimal/style.css', '', 'base-frame base-main'),
        ('admin', 'templates/admin/assets/panel.css', 'sps-panel', 'panel-main'),
    ]:
        form_html = re.search(r'<form id="' + mode + r'".*?</form>', fixture, re.S).group(0)
        for width in (320, 768, 1440):
            page.set_viewport_size({'width': width, 'height': 850})
            page.set_content('<!doctype html><meta charset="UTF-8"><style>' + (root / css).read_text() + '</style><body class="' + body + '"><main class="' + wrapper + '">' + form_html + '</main></body>')
            form = page.locator('#' + mode)
            ck(page.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{mode} {width}px document width')
            ck(form.evaluate('(f) => [...f.querySelectorAll("input:not([type=hidden]),select,textarea")].every(e=>{const r=e.getBoundingClientRect();return r.left>=0 && r.right<=innerWidth+.5})'), f'{mode} {width}px controls within viewport')
            page.keyboard.press('Tab')
            ck(page.evaluate('document.activeElement.name === "values[text]" && getComputedStyle(document.activeElement).outlineStyle !== "none"'), f'{mode} {width}px keyboard focus')
            ck(not form.evaluate('(f)=>f.checkValidity()'), f'{mode} {width}px blank required fields invalid')
            values = {'text': '🌐🌐', 'textarea': 'Line 1\nLine 2', 'number': '9007199254740993.2500', 'date': '2028-02-29', 'email': 'fixture@example.org', 'url': 'https://example.org/', 'phone': '+31 1234567'}
            for key, value in values.items():
                form.locator(f'[name="values[{key}]"]').fill(value)
            form.locator('[name="values[boolean]"]').select_option('0')
            form.locator('[name="values[choice]"]').select_option('beta')
            form.locator('select[name="values[choices][]"]').select_option(['alpha', 'beta'])
            ck(form.evaluate('(f)=>f.checkValidity()'), f'{mode} {width}px valid controls')
            result = validate(form)
            ck(result['ok'] and result['values']['text'] == '🌐🌐', f'{mode} {width}px Unicode round trip')
            ck(result['values']['number'] == '9007199254740993.25', f'{mode} {width}px decimal round trip')
            ck(result['values']['boolean'] == '0' and result['flag'] == '0', f'{mode} {width}px unchecked and false retained')
            ck(result['values']['choices'] == 'alpha\nbeta' and result['values']['choice'] == 'beta', f'{mode} {width}px choices round trip')
            form.locator('input[type="checkbox"]').check()
            form.locator('select[name="values[choices][]"]').select_option([])
            ck(validate(form)['flag'] == '1' and validate(form)['values']['choices'] == '', f'{mode} {width}px checked and empty multiselect')
            form.locator('[name="values[text]"]').fill('abc')
            ck(not validate(form)['ok'], f'{mode} {width}px server checks exact character limit')
            ck(form.locator('script').count() == 0 and form.locator('option[value="beta"]').first.inner_text() == '<Beta>', f'{mode} {width}px option text not markup')
    browser.close()
print(f'PASS: {n} Chromium responsive, keyboard and server form round-trip checks (synthetic forms).')
