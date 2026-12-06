#!/usr/bin/env python3
"""Real initialized HTTPS deployment checks; no credentials or mutations."""
import json
import re
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request

parts = urllib.parse.urlsplit(sys.argv[1])
assert parts.scheme == 'https' and parts.hostname and not parts.username and not parts.password
assert parts.path in ('', '/') and not parts.query and not parts.fragment
origin = sys.argv[1].rstrip('/')

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

opener = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPSHandler(context=ssl.create_default_context()))
def request(path, status, code=None, method='GET', extra=None):
    req = urllib.request.Request(origin + path, method=method, headers={'Accept': 'application/json', **(extra or {})})
    try:
        response = opener.open(req, timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        assert response.code == status, (path, response.code, status)
        assert response.headers.get('Content-Type', '').startswith('application/json'), path
        assert 'no-store' in response.headers.get('Cache-Control', ''), path
        assert response.headers.get('Set-Cookie') is None, path
        assert response.headers.get('Location') is None, path
        body = response.read()
        if method == 'HEAD':
            assert not body
            return
        obj = json.loads(body)
        assert obj['api_version'] == 1 and re.fullmatch('[a-f0-9]{32}', obj['request_id'])
        assert obj['ok'] == (status == 200)
        if code is not None:
            assert obj['error'] == {'code': code}
            assert 'result' not in obj
        return obj

cap = request('/api/v1/capabilities', 200)['result']
assert cap['origin'] == origin and cap['authentication'] in ('anonymous_only', 'device_code')
assert type(cap['calculations_available']) is bool
if cap['authentication'] == 'anonymous_only':
    assert cap['calculations_available'] is False
expected = ['/api/v1/capabilities', '/api/v1/addresses', '/api/v1/search']
if cap['authentication'] == 'device_code':
    expected += ['/api/v1/device', '/api/v1/token', '/api/v1/revoke', '/api/v1/session', '/api/v1/structures', '/api/v1/calculations', '/api/v1/calculate', '/api/v1/runs', '/api/v1/runstatus', '/api/v1/runresults', '/api/v1/runcontrol']
assert [r['path'] for r in cap['operations']] == expected
request('/api/v1/capabilities', 200, method='HEAD')
addresses = request('/api/v1/addresses?number=1&size=1', 200)['result']
assert len(addresses['items']) <= 1
for row in addresses['items']:
    assert row['url'].startswith(origin + '/') and set(row) == {'url','title','modified','child'}
search = request('/api/v1/search?q=&size=1', 200, extra={'Cookie': '__Host-cms_user=fixture-invalid; cms_lang=de'})['result']
assert search['items'] == [] and search['total'] == 0
request('/api/v1/search?q=x&size=51', 400, 'invalid_page_size')
request('/api/v1/search?q=x&q=y', 400, 'invalid_query')
request('/api/v1/search?q=x&actor=1', 400, 'invalid_argument')
request('/api/v1/capabilities?operation_version=2', 409, 'operation_version_unavailable')
request('/api/v1/calculations', 401, 'invalid_token')
request('/api/v1/calculate', 401, 'invalid_token', method='POST')
request('/api/v1/runs', 401, 'invalid_token', method='POST')
request('/api/v1/unknown', 404, 'route_not_found')
request('/api/v1/capabilities', 405, 'method_not_allowed', method='POST')
request('/api/v1/capabilities', 403, 'authorization_not_allowed', extra={'Authorization': 'Bearer fixture-invalid'})
request('/api/v1/session', 401, 'invalid_token')
request('/api/v1/structures', 401, 'invalid_token', extra={'Cookie': '__Host-cms_user=fixture-invalid'})
request('/api/v1/device', 405, 'method_not_allowed')
print('PASS: initialized HTTPS mobile API version, routing, public reads and isolation.')
