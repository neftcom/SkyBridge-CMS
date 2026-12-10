#!/usr/bin/env python3
"""Render the real diagnostic panel with deterministic measurements; no live site."""
from pathlib import Path
import html, json, runpy, subprocess
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
fixtures=json.loads(subprocess.check_output(['php','-d','display_errors=stderr',str(root/'tests/site-diagnostics-panel-fixture.php')],text=True))
css=(root/'templates/admin/assets/style.min.css').read_text()+(root/'templates/admin/assets/panel.css').read_text()
count=0
with sync_playwright() as pw:
    browser=launch_chromium(pw)
    for width,height in [(800,480),(1024,600),(1280,800),(360,800)]:
        page=browser.new_page(viewport={'width':width,'height':height})
        page.route('**/*',lambda route:route.abort())
        for name,fragment in fixtures.items():
            page.set_content('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+css+'</style><body class="sps-panel"><div class="panel-frame"><nav class="panel-nav"><a>Modules</a></nav><main class="panel-main">'+fragment+'</main></div></body>')
            assert page.locator('select[name=origin]').input_value()=='https://example.test'
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(name,width,'overflow')
            assert page.evaluate('window.injected!==true'),(name,'provider text interpreted as script')
            view=name.split('/')[1]
            if view in ('crawl','index'):
                forms=page.locator('form[method=post]')
                assert forms.count()>=3
                for form in forms.all():
                    data=form.evaluate('(f)=>Object.fromEntries(new FormData(f))')
                    assert data['csrf']=='fixture' and data['origin']=='https://example.test' and data['revision']=='a'*32 and data['return_view']==view
                assert page.locator('progress').get_attribute('value')=='1'
            if view in ('index','crawl','history'):
                assert page.locator('a[href*="download=csv"]').count()==2
                assert page.locator('a[href*="download=json"]').count()==2
                assert page.locator('select[name=kind]').count()==1
                assert page.locator('a[href*="&p=2"]').count()==1
                assert page.locator('select[name=result]').count()==1
                page.locator('details').first.locator('summary').click()
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(name,width,'expanded overflow')
            if view in ('index','crawl','history','feedback'):
                form=page.locator('#diagnostic-feedback')
                assert form.count()==1 and form.locator('input[name=feedback_preview]').input_value()=='1'
                choices=page.locator('input[name="findings[]"]')
                assert choices.count()==1 and choices.first.get_attribute('form')=='diagnostic-feedback' and choices.first.input_value()=='p-0'
                if view=='feedback':
                    packet=json.loads(page.locator('textarea[readonly]').input_value())
                    assert packet['coverage']=='selected-findings' and len(packet['findings'])==1 and packet['findings'][0]['reference']=='p-0'
                    assert 'example.test' not in page.locator('textarea[readonly]').input_value()
                    assert choices.first.is_checked() and page.locator('a[href*="selection=feedback"][href*="feedback_digest="]').count()==1
                else:
                    assert not choices.first.is_checked()
            if view=='sources':
                assert page.locator('a[href*="source_page=2"]').count()==1
                assert page.locator('script').count()==0
            if view=='browser':
                assert page.get_by_text('lcp_ms',exact=True).count()==1
                assert page.get_by_text('inp_ms',exact=True).count()==1
                assert page.get_by_text('unused-javascript',exact=True).count()==1
                assert page.locator('form[action*="translate_import"]').count()==1
                assert page.locator('a[href*="download=csv"]').count()==1
                assert page.locator('a[href*="snapshot=20261205000000"]').count()>=1
            if view=='browser-runtime':
                table=page.locator('table[data-csp-directives]')
                assert table.count()==1 and table.locator('tbody tr').count()==2
                assert table.locator('tbody tr').nth(0).locator('code').inner_text()=='script-src-attr'
                assert table.locator('tbody tr').nth(0).locator('td').all_inner_texts()==['2','0']
                assert table.locator('tbody tr').nth(1).locator('code').inner_text()=='trusted-types'
                assert table.locator('tbody tr').nth(1).locator('td').all_inner_texts()==['0','1']
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),(name,width,'directive table overflow')
            if view=='settings':
                assert page.locator('input[name=scope]').input_value()=='/news'
                assert not page.locator('input[name=external]').is_checked()
                assert not page.locator('input[name=alerts]').is_checked()
                assert page.locator('input[name=interval]').input_value()=='60'
                assert page.locator('select[name=browser_mode]').input_value()=='off'
                assert page.locator('form[method=post] button').is_disabled()
            count+=1
        page.close()
    collector=runpy.run_path(str(root/'system/cli/browser-diagnostics.py'))
    policies=[
        ('',('allowed-inline','allowed-string-sink')),
        ("script-src 'none'",('blocked-inline','allowed-string-sink')),
        ("require-trusted-types-for 'script'",('unavailable','blocked-string-sink'))
    ]
    for policy,expected in policies:
        page=browser.new_page()
        page.route('**/*',lambda route:route.abort())
        meta='<meta http-equiv="Content-Security-Policy" content="'+html.escape(policy,quote=True)+'">' if policy else ''
        page.set_content('<html><head>'+meta+'</head><body>Fixture</body></html>')
        page.evaluate(collector['INIT'])
        result=collector['probe_page'](page)
        assert (result['inline_script'],result['trusted_types'])==expected,(policy,result)
        page.close()
    browser.close()
print(f'PASS: {count} Site Diagnostics panel views (six locales, four Chromium viewports; fixture data, no live site); 3 runtime policy probes.')
