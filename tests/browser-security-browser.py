#!/usr/bin/env python3
"""Local synthetic HTTP-header fixtures; never contacts an installed site."""
from pathlib import Path
import subprocess
import runpy
from playwright.sync_api import sync_playwright
from browser_runtime import launch_chromium
root=Path(__file__).resolve().parents[1]
policy=subprocess.check_output(['php',str(root/'tests/browser-security-policy.php'),'--candidate'],text=True)
collector=runpy.run_path(str(root/'system/cli/browser-diagnostics.py'))
html="""<!doctype html><meta charset="utf-8"><button id="test" onclick="window.clicked=true">Test</button>
<script>window.inlineRan=true;document.createElement('div').innerHTML='fixture';</script>
<script src="/local.js"></script>"""
with sync_playwright() as pw:
    browser=launch_chromium(pw)
    for mode in ('off','report','enforce'):
        page=browser.new_page()
        page.add_init_script('('+collector['INIT']+')()')
        headers={'content-type':'text/html; charset=utf-8'}
        if mode=='report':
            headers['content-security-policy']="object-src 'none'"
            headers['content-security-policy-report-only']=policy
        if mode=='enforce': headers['content-security-policy']=policy
        def fulfill(route):
            if route.request.url=='https://example.test/': route.fulfill(status=200,headers=headers,body=html)
            elif route.request.url=='https://example.test/local.js': route.fulfill(status=200,content_type='application/javascript',body='window.externalRan=true;')
            else: route.abort()
        page.route('**/*',fulfill)
        page.goto('https://example.test/')
        page.locator('#test').click()
        page.wait_for_timeout(200)
        # A page may synthesize a DOM event, but it is not browser evidence.
        page.evaluate("""() => document.dispatchEvent(new SecurityPolicyViolationEvent('securitypolicyviolation',
            {effectiveDirective:'not-a-real-directive', disposition:'enforce', blockedURI:'https://example.test/private'}))""")
        evidence=collector['probe_page'](page)
        detail=evidence['security_directives']
        assert set(detail)=={'enforce','report'} and all(set(m)==set(collector['DIRECTIVES']) for m in detail.values()),evidence
        assert sum(detail['enforce'].values())==evidence['csp_enforced_violations'],evidence
        assert sum(detail['report'].values())==evidence['csp_report_only_violations'],evidence
        assert sum(m['trusted-types']+m['require-trusted-types-for'] for m in detail.values())==evidence['trusted_types_violations'],evidence
        assert detail['enforce']['other']==0 and 'private' not in str(detail),evidence
        assert page.evaluate('window.externalRan===true'),(mode,evidence)
        assert page.evaluate('window.inlineRan===true && window.clicked===true')==(mode!='enforce'),(mode,evidence)
        if mode=='off': assert evidence['csp_report_only_violations']==evidence['csp_enforced_violations']==0,evidence
        elif mode=='report':
            assert evidence['csp_report_only_violations']>=3 and evidence['csp_enforced_violations']==0,evidence
            assert evidence['trusted_types_violations']>=1 and evidence['trusted_types']=='allowed-string-sink',evidence
            assert detail['report']['script-src-attr']>=1 and detail['report']['require-trusted-types-for']>=1,evidence
        else:
            assert evidence['csp_enforced_violations']>=2 and evidence['csp_report_only_violations']==0,evidence
            assert evidence['trusted_types']=='blocked-string-sink',evidence
            assert detail['enforce']['script-src-attr']>=1,evidence
        page.close()
    browser.close()
print('PASS: 3 Chromium browser security profiles (off, report-only, enforce); local fixtures only.')
