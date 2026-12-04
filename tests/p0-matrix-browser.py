#!/usr/bin/env python3
"""Exercise the matrix on a disposable installed HTTPS site; creates two forum instances."""
import argparse
import ipaddress
import json
import re
import shutil
import subprocess
import sys
import uuid
from pathlib import Path
from urllib.parse import parse_qs, urlparse, urlencode
from browser_runtime import launch_chromium
from playwright.sync_api import sync_playwright

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("origin", help="Loopback HTTPS origin of a disposable CMS, password on stdin")
args = parser.parse_args()
origin = urlparse(args.origin)
if origin.scheme != "https" or origin.path not in ("", "/") or origin.username or origin.password or origin.query or origin.fragment:
    parser.error("Use a loopback HTTPS origin.")
if origin.hostname != "localhost" and not ipaddress.ip_address(origin.hostname).is_loopback:
    parser.error("This test creates data and requires a loopback site.")
base = args.origin.rstrip("/")
password = sys.stdin.readline().rstrip("\r\n")
if not password:
    parser.error("Supply the local test owner's password on stdin.")

with sync_playwright() as pw:
    browser = launch_chromium(pw)
    ctx = browser.new_context(ignore_https_errors=True, java_script_enabled=False)
    page = ctx.new_page()
    page.goto(base + '/vid/')
    form = page.locator('form').filter(has=page.locator('[name=password]'))
    form.locator('[name=login]').fill('owner')
    form.locator('[name=password]').fill(password)
    form.locator('button').click()
    repo = Path(__file__).resolve().parents[1]
    core_views = json.loads(subprocess.check_output(
        ['php', '-r', "require 'system/core/admin-views.php'; echo json_encode(cms_core_admin_views());"], cwd=repo))
    controllers = ['index.php', 'pages.php', 'files.php', 'bloks.php', 'modules.php', 'setting.php', 'notifications.php', 'update.php']
    for path in controllers + ['core.php?view=' + v for v in core_views]:
        response = page.goto(base + '/vid/' + path)
        assert response.status == 200 and page.locator('main#main').count() == 1, (path, response.status)
        assert 'Fatal error:' not in page.locator('body').inner_text(), path
    print(f'PASS: authenticated GET for {len(core_views)} registered core views and {len(controllers)} top-level controllers.', flush=True)
    names = []
    ids = []
    for k in range(2):
        name = 'P0 ' + uuid.uuid4().hex[:10]
        names.append(name)
        page.goto(base + '/vid/core.php?view=site_builder&structure=forum')
        form = page.locator('form').filter(has=page.locator('[value=create_structure]'))
        form.locator('[name=title]').fill(name)
        form.locator('[name=address]').fill('/' + name.replace(' ', '-').lower())
        form.locator('button[type=submit],button:not([type])').first.click()
        page.goto(base + '/vid/core.php?view=site_builder&structure=%40functions')
        link = page.get_by_role('columnheader').get_by_role('link', name=name, exact=True)
        ids.append(parse_qs(urlparse(link.get_attribute('href', timeout=2000)).query)['section_uid'][0])

    def scope(uid):
        return base + '/vid/core.php?view=site_builder&structure=%40functions&section_uid=' + uid
    for uid in ids:
        page.goto(base + '/vid/index.php')
        toggle = page.locator('form').filter(has=page.locator('[value=toggle_structure]')).filter(has=page.locator('[name=section_uid][value="' + uid + '"]'))
        toggle.locator('button').click()
    page.goto(scope(ids[0]))
    current = page.locator('form[id^=features-]')
    rss = page.locator('select[name="features[rss]"]')
    jsfeed = page.locator('select[name="features[json]"]')
    page.goto(scope(ids[1]))
    peer = (rss.input_value(), jsfeed.input_value())
    page.goto(scope(ids[0]))
    rss.select_option('0')
    jsfeed.select_option('1')
    oldtoken = current.locator('[name=token]').input_value()
    current.locator('button[type=submit]').click()
    assert 'section_uid=' + ids[0] in page.url and rss.input_value() == '0' and jsfeed.input_value() == '1'
    page.goto(scope(ids[1]))
    assert (rss.input_value(), jsfeed.input_value()) == peer
    page.goto(scope(ids[0]))
    csrf = current.locator('[name=csrf]').input_value()
    cat = current.locator('[name=catalog]').input_value()

    def reject(uid, token, csrf_value):
        resp = ctx.request.post(scope(ids[0]), headers={'Origin': base, 'Referer': scope(ids[0])}, form={'act': 'save_functions', 'complete': '1', 'section_uid': uid, 'token': token, 'catalog': cat, 'csrf': csrf_value, 'features[json]': '0'}, max_redirects=0)
        assert resp.status in (400, 403, 409, 422), (resp.status, uid)
    reject(ids[0], oldtoken, csrf)
    reject(ids[1], current.locator('[name=token]').input_value(), csrf)
    reject(ids[0], current.locator('[name=token]').input_value(), 'invalid')
    page.reload()
    assert jsfeed.input_value() == '1'
    for view in ('content_types', 'section_access'):
        first = page.locator(f'nav a[href*="view={view}"]').first.get_attribute('href')
        assert parse_qs(urlparse(first).query)['section_uid'] == [ids[0]]
        target = base + '/vid/' + first
        good = ctx.request.get(target)
        assert good.status == 200
        other = target.replace(ids[0], ids[1])
        assert ctx.request.get(other).status == 404
        response = ctx.request.post(other, headers={'Origin': base, 'Referer': target},
                                    form={'csrf': csrf, 'act': 'save_default', 'complete': '1'},
                                    max_redirects=0)
        assert response.status == 409
    for route in ['core.php?view=search', 'core.php?view=public_addresses', 'core.php?view=backups', 'modules.php', 'files.php', 'setting.php']:
        separator = '&' if '?' in route else '?'
        global_url = base + '/vid/' + route
        assert ctx.request.get(global_url + separator + 'section_uid=' + ids[0]).status == 404
        refused = ctx.request.post(global_url, headers={'Origin': base, 'Referer': scope(ids[0])},
                                   form={'csrf': csrf, 'section_uid': ids[0]}, max_redirects=0)
        assert refused.status == 409
    create_in_section = ctx.request.post(scope(ids[0]), headers={'Origin': base, 'Referer': scope(ids[0])},
                                         form={'csrf': csrf, 'section_uid': ids[0], 'act': 'create_structure'}, max_redirects=0)
    assert create_in_section.status == 409
    blocks_href = page.locator('nav a[href*="view=blocks&section_uid="]').get_attribute('href')
    blocks_url = base + '/vid/' + blocks_href
    page.goto(blocks_url)
    assert page.locator('select[name=page_uid]').count() == 0
    assert set(page.locator('input[name=page_uid]').evaluate_all('(xs) => xs.map(x => x.value)')) == {ids[0]}
    primary = page.locator('form').filter(has=page.locator('[name=module_id][value="@content"]')).first
    block_id = primary.locator('[name=block_id]').input_value()
    assert int(block_id) > 0
    revision = primary.locator('[name=revision]').input_value()
    assert ctx.request.get(blocks_url + '&page_uid=' + ids[1]).status == 404
    assert ctx.request.get(blocks_url.replace(ids[0], ids[1]) + '&block_id=' + block_id).status == 404
    response = ctx.request.post(blocks_url, headers={'Origin': base, 'Referer': blocks_url},
                                form={'csrf': csrf, 'act': 'delete_block', 'page_uid': ids[1], 'block_id': block_id, 'revision': revision},
                                max_redirects=0)
    assert response.status == 409
    def open_disclosure(locator):
        details = locator.locator('xpath=ancestor::details[1]')
        if not details.count() or details.evaluate('(e)=>e.open'):
            return
        summary=details.locator(':scope > summary')
        if summary.get_attribute('hidden') is not None:
            page.locator('button[aria-controls="'+details.get_attribute('id')+'"]').click()
        else:
            summary.click()
    open_disclosure(primary)
    primary.locator('button[type=submit],button:not([type])').last.click()
    page.wait_for_url('**/*saved=1*')
    assert parse_qs(urlparse(page.url).query)['section_uid'] == [ids[0]]
    assert primary.locator('[name=revision]').input_value() == str(int(revision) + 1)
    anon = browser.new_context(ignore_https_errors=True)
    resp = anon.request.get(base + '/' + names[0].replace(' ', '-').lower())
    assert resp.status == 200, resp.status
    url = re.search('/feeds/block-([1-9][0-9]*)/feed\\.json', resp.text())
    assert url, 'public template exposes the enabled JSON feed'
    path = base + '/feeds/block-' + url.group(1)
    assert anon.request.get(path + '/rss.xml').status == 404
    json_feed = anon.request.get(path + '/feed.json')
    assert json_feed.status == 200 and isinstance(json_feed.json()['items'], list)
    assert anon.request.head(path + '/feed.json').status == 200
    assert anon.request.post(path + '/feed.json').status == 405
    anon.close()
    global_matrix = base + '/vid/core.php?view=feed_catalog'
    # The combined catalog keeps both stable addresses and independent toggles
    # in the same placement form. A toggle must reopen the selected placement.
    page.goto(global_matrix + '&feed_block=' + block_id)
    placement = page.locator('details[data-feed-placement="' + block_id + '"]')
    assert placement.evaluate('(e) => e.open')
    rss_row = placement.locator('[data-feed-format=rss]')
    json_row = placement.locator('[data-feed-format=json]')
    assert rss_row.locator('input[type=url]').input_value().startswith(path + '/rss.xml')
    assert json_row.locator('input[type=url]').input_value().startswith(path + '/feed.json')
    assert rss_row.locator('button[data-copy-url]').is_enabled()
    assert rss_row.locator('button[data-icon=external]').is_disabled()
    assert json_row.locator('a[data-icon=external]').count() == 1
    assert rss_row.locator('button[data-icon=power]').get_attribute('aria-pressed') == 'false'
    assert json_row.locator('button[data-icon=power]').get_attribute('aria-pressed') == 'true'
    rss_row.locator('button[data-icon=power]').click()
    page.wait_for_url('**/*saved=1*')
    assert placement.evaluate('(e) => e.open')
    assert rss_row.locator('a[data-icon=external]').count() == 1
    assert json_row.locator('button[data-icon=power]').get_attribute('aria-pressed') == 'true'
    rss_row.locator('button[data-icon=power]').click()
    page.wait_for_url('**/*saved=1*')
    assert rss_row.locator('button[data-icon=external]').is_disabled()
    assert json_row.locator('a[data-icon=external]').count() == 1
    feed_title = placement.locator('input[name="feed[feed_title]"]')
    original_title = feed_title.input_value()
    feed_title.fill('Combined feed regression')
    feed_title.press('Enter')
    page.wait_for_url('**/*saved=1*')
    assert placement.evaluate('(e) => e.open')
    assert feed_title.input_value() == 'Combined feed regression'
    assert rss_row.locator('button[data-icon=power]').get_attribute('aria-pressed') == 'false'
    assert json_row.locator('button[data-icon=power]').get_attribute('aria-pressed') == 'true'
    feed_title.fill(original_title)
    placement.locator('button[data-icon=save]').click()
    page.wait_for_url('**/*saved=1*')
    site_form = page.locator('form').filter(has=page.locator('input[name=discovery_action][value=site]'))
    def select_site_json(value):
        page.goto(global_matrix)
        open_disclosure(site_form)
        selector = site_form.locator('select[name="policy[json]"]')
        previous = selector.input_value()
        selector.select_option(value)
        site_form.locator('button').click()
        assert 'saved=1' in page.url
        return previous

    # The editor's shared draft is not a second structure-specific source.
    # Its form revision must still match the selected placement and policy.
    editor_shared = base + '/vid/core.php?' + urlencode(dict(view='theme_editor', theme='base-minimal', file='blocks/core-content.php'))
    editor_url = editor_shared + '&' + urlencode(dict(placement=block_id + ':forum'))
    page.goto(editor_url)
    editor = page.locator('form[data-theme-editor]')
    feed_sample = "<?= cms_theme_feature($m, $view, $block, 'feed_links') ?>"
    def editor_samples():
        return page.locator('[data-theme-snippet-copy]').evaluate_all('(xs) => xs.map(x => x.dataset.themeSnippetCopy)')
    assert feed_sample in editor_samples()
    editor_form = {key: editor.locator(f'[name="{key}"]').input_value() for key in ('csrf', 'base', 'revision', 'placement_revision', 'source')}
    editor_form['action'] = 'check'
    response = ctx.request.post(editor_shared, headers={'Origin': base, 'Referer': editor_url}, form=editor_form, max_redirects=0)
    assert response.status == 409, 'stripping placement must invalidate the form'
    previous = select_site_json('deny')
    try:
        response = ctx.request.post(editor_url, headers={'Origin': base, 'Referer': editor_url}, form=editor_form, max_redirects=0)
        assert response.status == 409, 'site policy change invalidates old editor context'
        page.goto(editor_url)
        assert feed_sample not in editor_samples()
        page.goto(base + '/vid/core.php?view=site_builder&structure=forum&section_uid=' + ids[0])
        prefix = 'sections[' + ids[0] + '][feed_modes]'
        assert page.locator('select[name="' + prefix + '[rss]"] option').evaluate_all('(xs) => xs.map(x => x.value)') == ['auto', '0', '1']
        assert page.locator('[name="' + prefix + '[json]"]').count() == 0
        page.goto(blocks_url + '&block_id=' + block_id)
        assert page.locator('select[name="config[feed_modes][rss]"] option').evaluate_all('(xs) => xs.map(x => x.value)') == ['auto', '0', '1']
        assert page.locator('[name="config[feed_modes][json]"]').count() == 0
    finally:
        select_site_json(previous)
    # Edit the same independent feed modes through both real settings forms.
    page.goto(blocks_url + '&block_id=' + block_id)
    form = page.locator('form').filter(has=page.locator('input[value=save_block]'))
    feed = form.locator('select[name="config[feed_modes][rss]"]')
    open_disclosure(feed)
    feed.select_option('auto')
    form.locator('button[type=submit],button:not([type])').last.click()
    page.wait_for_url('**/*saved=1*')
    page.goto(scope(ids[0]))
    assert rss.input_value() == 'auto' and jsfeed.input_value() == '1'
    page.goto(base + '/vid/core.php?view=site_builder&structure=forum&section_uid=' + ids[0])
    prefix = 'sections[' + ids[0] + '][feed_modes]'
    page.locator('select[name="' + prefix + '[rss]"]').select_option('0')
    form = page.locator('form').filter(has=page.locator('input[value=save_structure]'))
    form.locator('.structure-actions button[type=submit]:not([name])').click()
    page.wait_for_url('**/*saved=1*')
    page.goto(scope(ids[0]))
    assert rss.input_value() == '0' and jsfeed.input_value() == '1'
    page.goto(scope(ids[1]))
    assert (rss.input_value(), jsfeed.input_value()) == peer
    # Exercise representative writes on the specialized screens through their own HTML forms.
    suffix = uuid.uuid4().hex[:12]
    page.goto(base + '/vid/core.php?view=accounts&tab=manage')
    member = page.locator('form').filter(has=page.locator('input[value=save_account]')).first
    login = 'p0' + suffix
    member.locator('[name=login]').fill(login)
    member.locator('[name=email]').fill(login + '@example.test')
    member.locator('[name=password]').fill(uuid.uuid4().hex + 'Q2!')
    member.locator('button[type=submit],button:not([type])').first.click()
    assert parse_qs(urlparse(page.url).query).get('account_open')
    page.reload()
    assert member.locator('input[name=old_login]').input_value() == login

    page.goto(base + '/vid/files.php')
    directory = 'p0-' + suffix
    folder = page.locator('form').filter(has=page.locator('input[value=new_dir]'))
    folder.locator('xpath=ancestor::details[1]/summary').click()
    folder.locator('[name=new_dir_name]').fill(directory)
    folder.locator('button[type=submit],button:not([type])').first.click()
    page.reload()
    assert page.locator('input[name=folder]').first.input_value().split('/')[-1] == directory

    page.goto(base + '/vid/core.php?view=content_records')
    article = page.locator('form').filter(has=page.locator('input[value=save_entry]'))
    title = 'P0 draft ' + suffix
    article.locator('[name=title]').fill(title)
    article.locator('[name=state]').select_option('draft')
    article.locator('button[type=submit]').last.click()
    assert parse_qs(urlparse(page.url).query).get('entry_id')
    page.reload()
    assert article.locator('[name=title]').input_value() == title
    assert article.locator('[name=state]').input_value() == 'draft'
    print('PASS: owner created and re-opened a member, a media directory, and a publication draft.', flush=True)

    page.goto(base + '/vid/core.php?view=ai_prompts')
    prompt = page.locator('form').filter(has=page.locator('textarea[name=prompt_text]')).first
    prompt_text = prompt.locator('[name=prompt_text]')
    original = prompt_text.input_value()
    changed = original + '\nP0 ' + suffix
    for value in (changed, original):
        prompt.locator('xpath=ancestor::details[1]/summary').click()
        prompt_text.fill(value)
        prompt.locator('button[value=prompt-save]').click()
        assert 'prompt_saved=1' in page.url
        page.reload()
        assert prompt_text.input_value() == value
    print('PASS: saved and restored local integration settings without an external service call.', flush=True)

    for size in [(800, 480), (1024, 600), (1280, 800), (360, 800)]:
        page.set_viewport_size(dict(width=size[0], height=size[1]))
        for lang in ('ru', 'en', 'be', 'de', 'fr', 'it'):
            page.goto(scope(ids[0]) + '&lang=' + lang)
            assert page.locator('html').get_attribute('lang') == lang
            assert page.locator('form[id^=features-]').count() == 1
            assert page.locator('nav a[href="index.php"]').first.is_visible()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1'), (lang, size)
    page.locator('nav a[href="index.php"]').first.click()
    assert page.url.endswith('/vid/index.php')
    print('PASS: authenticated HTTPS, two new forum instances, isolated RSS/JSON and block settings, stale form, wrong scope, CSRF, six locales x four viewports without JavaScript, return to dashboard.', flush=True)
    browser.close()
