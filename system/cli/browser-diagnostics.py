#!/usr/bin/env python3
"""Collect Chromium runtime evidence on an independently isolated host.

Do NOT run untrusted pages on the CMS host. An independent egress firewall
is mandatory. Playwright routing is defense in depth, not a network sandbox.
No credentials, persistent profile, or raw logs.
"""
import argparse
from datetime import datetime, timezone
import ipaddress
import json
import os
import re
import socket
from urllib.parse import urlsplit, unquote
from playwright.sync_api import sync_playwright

INIT = """() => {
    const counts = {csp_enforced_violations: 0, csp_report_only_violations: 0,
                    trusted_types_violations: 0};
    document.addEventListener('securitypolicyviolation', event => {
        if (event.effectiveDirective === 'require-trusted-types-for' ||
            event.effectiveDirective === 'trusted-types') counts.trusted_types_violations++;
        if (event.disposition === 'enforce') counts.csp_enforced_violations++;
        else if (event.disposition === 'report') counts.csp_report_only_violations++;
    }, true);
    Object.defineProperty(globalThis, '__cmsDiagnosticCounts', {value: counts});
}"""
PROBE = """async () => {
    const counts = {...(globalThis.__cmsDiagnosticCounts || {})};
    let trusted_types = 'api-unavailable', inline_script = 'unavailable';
    if (globalThis.trustedTypes) {
        try {
            const node = document.createElement('div');
            node.innerHTML = 'cms-diagnostic';
            trusted_types = 'allowed-string-sink';
        } catch (e) {
            trusted_types = e instanceof TypeError ? 'blocked-string-sink' : 'unavailable';
        }
    }
    // A fixed benign marker only. A Trusted Types assignment failure is
    // NOT proof that the inline-script CSP directive blocked execution.
    const marker = '__cmsDiagnosticInlineProbe';
    globalThis[marker] = false;
    const script = document.createElement('script');
    try {
        script.textContent = 'globalThis.__cmsDiagnosticInlineProbe = true;';
        let violation = false;
        const listener = e => {
            if (e.disposition === 'enforce' &&
                ['script-src', 'script-src-elem'].includes(e.effectiveDirective) &&
                e.blockedURI === 'inline') violation = true;
        };
        document.addEventListener('securitypolicyviolation', listener);
        try {
            document.documentElement.appendChild(script);
            await new Promise(resolve => setTimeout(resolve, 150));
            inline_script = globalThis[marker] ? 'allowed-inline' :
                            violation ? 'blocked-inline' : 'unavailable';
        } finally { document.removeEventListener('securitypolicyviolation', listener); }
    } catch (e) {} finally { script.remove(); delete globalThis[marker]; }
    const nav = performance.getEntriesByType('navigation')[0];
    const webmcp = typeof document.modelContext?.registerTool === 'function' ?
                   'api-present' : 'api-absent';
    return {...counts, trusted_types, inline_script, webmcp,
        navigation_ttfb_ms: nav && nav.responseStart > 0 ? nav.responseStart : null,
        navigation_dom_ms: nav && nav.domContentLoadedEventEnd > 0 ? nav.domContentLoadedEventEnd : null,
        navigation_load_ms: nav && nav.loadEventEnd > 0 ? nav.loadEventEnd : null};
}"""

def safe_url(url, host=None):
    if not isinstance(url, str) or len(url) > 8192 or re.search(r'[\x00-\x20\x7f\\]', url):
        return False
    try:
        p = urlsplit(url)
        if p.scheme != 'https' or not p.hostname or p.username or p.password or p.port is not None or p.query or p.fragment:
            return False
        if host is not None and p.hostname != host:
            return False
        if not re.fullmatch(r'[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?', p.hostname) or '.' not in p.hostname:
            return False
        path = unquote(p.path)
        if re.search(r'[\x00-\x20\x7f\\%?#]', path) or any(x in ('.','..') for x in path.split('/')):
            return False
        if re.search(r'(?:^|/)(?:\.|(?:data|system|vid|install|update|modules|vendor|tests|docs)(?:/|$))', path, re.I):
            return False
        if re.search(r'\.(?:php\d*|phar|phtml|dat|ini|sql|key|pem|log)(?:/|$)', path, re.I):
            return False
        return True
    except (ValueError, UnicodeError):
        return False

def probe_page(page):
    return page.evaluate(PROBE)

def collect(url, device, binary):
    host = urlsplit(url).hostname
    addresses = {ipaddress.ip_address(row[4][0]) for row in socket.getaddrinfo(host, 443, type=socket.SOCK_STREAM)}
    if not addresses or any(not ip.is_global for ip in addresses):
        raise ValueError('Public DNS required.')
    ip = sorted(addresses, key=lambda a: (a.version, int(a)))[0]
    pin = str(ip) if ip.version == 4 else '[' + str(ip) + ']'
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=binary, headless=True,
            chromium_sandbox=True, args=['--host-resolver-rules=MAP ' + host + ' ' + pin,
            '--disable-background-networking', '--disable-quic'])
        try:
            opts = {'service_workers': 'block', 'accept_downloads': False, 'ignore_https_errors': False}
            if device == 'mobile':
                opts.update(pw.devices['Pixel 7'])
            context = browser.new_context(**opts)
            count = 0
            def route(r):
                nonlocal count
                q = r.request
                if q.method not in ('GET','HEAD') or not safe_url(q.url, host) or (q.is_navigation_request() and q.url != url):
                    count += 1
                    return r.abort()
                r.continue_()
            context.route('**/*', route)
            context.route_web_socket('**/*', lambda ws: ws.close())
            page = context.new_page()
            page.add_init_script('(' + INIT + ')()')
            response = page.goto(url, wait_until='load', timeout=30000)
            if response is None or response.status >= 400 or page.url != url:
                raise RuntimeError('Navigation unavailable.')
            runtime = probe_page(page)
            runtime['blocked_requests'] = count
            return {'schema':'cms.browser.runtime/1','url':url,'final_url':page.url,
                    'device':device,'browser_version':browser.version,
                    'observed_at':datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'),
                    'runtime':runtime}
        finally:
            browser.close()

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('url')
    parser.add_argument('--device', choices=('mobile','desktop'), default='desktop')
    parser.add_argument('--chromium', help='Absolute trusted Chromium executable')
    parser.add_argument('--isolated-network', action='store_true',
                        help='Confirm independent browser host with restricted public egress')
    args = parser.parse_args()
    if not args.isolated_network or os.geteuid() == 0:
        parser.error('Dedicated non-root, egress-isolated browser host required.')
    if not safe_url(args.url):
        parser.error('Public query-free HTTPS URL required.')
    if args.chromium and (not os.path.isabs(args.chromium) or not os.access(args.chromium,os.X_OK)):
        parser.error('Invalid Chromium executable.')
    try:
        print(json.dumps(collect(args.url,args.device,args.chromium),allow_nan=False))
    except Exception:
        parser.exit(1,'Browser measurement unavailable.\n')

if __name__ == '__main__':
    main()
