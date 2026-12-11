"""Private module tab, real ephemeris and independent accounts in a disposable HTTPS installation."""
import secrets
import subprocess
from playwright.sync_api import expect


def check_house_selection(page, owner=False):
    root = page.locator('[data-astro-wheel]')
    rows = root.locator('[data-natal-house-groups] [data-wheel-group]')
    counts = [int(value) for value in rows.locator('td:first-of-type').all_text_contents()]
    assert len(counts) == 3 and sum(counts) == 10
    if owner:
        buttons = root.locator('[data-natal-house-rule] button')
        assert buttons.count() == counts.count(max(counts))
        button = buttons.first
    else:
        assert not root.locator('[data-natal-house-rule]').count()
        button = rows.locator('button').first
    key = button.get_attribute('data-wheel-group-link')
    row = root.locator(f'[data-wheel-group="{key}"]')
    button.click()
    assert root.locator('[data-wheel-select]').input_value() == key
    assert row.locator('[data-wheel-group-bodies]').inner_text() in root.locator('[data-wheel-reading]').inner_text()
    bodies = row.get_attribute('data-wheel-members').split()
    if owner:
        assert len(bodies) == max(counts)
    marks = root.locator('[data-layer-id="wheel-bodies"] circle.wheel-picked')
    assert set(marks.evaluate_all("els=>els.map(e=>e.dataset.objectId)")) == {f'body-{n}-marker' for n in bodies}
    houses = row.get_attribute('data-wheel-houses').split()
    lines = root.locator('[data-layer-id="wheel-houses"] line.wheel-picked')
    assert set(lines.evaluate_all("els=>els.map(e=>e.dataset.objectId)")) == {f'house-{n}-edge' for n in houses}
    root.locator('[data-wheel-select]').select_option('')
    assert not root.locator('.wheel-picked').count()

def check_pattern_selection(page, owner=False):
    root = page.locator('[data-astro-wheel]')
    pattern = root.locator('[data-wheel-config]').first
    key = pattern.get_attribute('data-wheel-config')
    rule = root.locator(f'[data-natal-pattern-rule="{key}"]')
    assert rule.count() == int(owner)
    (rule if owner else pattern).locator('[data-wheel-config-link]').click()
    assert root.locator('[data-wheel-select]').input_value() == key
    lines = root.locator('[data-layer-id="wheel-aspects"] .wheel-picked')
    assert set(lines.evaluate_all('els=>els.map(e=>e.dataset.objectId)')) == set(pattern.get_attribute('data-wheel-edges').split())
    focal = pattern.get_attribute('data-wheel-focal')
    mark = root.locator('.wheel-focal')
    assert mark.get_attribute('data-object-id') == f'body-{focal}-marker'
    assert mark.evaluate('el => getComputedStyle(el).strokeDasharray') != 'none'
    closest = pattern.locator('[data-wheel-choice]').first
    pair = closest.get_attribute('data-wheel-choice')
    closest.click()
    assert root.locator('[data-wheel-select]').input_value() == pair
    assert lines.count() == 1 and not root.locator('.wheel-focal').count()
    assert root.locator('[data-wheel-orb-guide]').is_visible()
    root.locator('[data-wheel-select]').select_option('')


def check(chromium, origin, site, php, env, prashna=False):
    password = secrets.token_urlsafe(27)
    # Use the runtime connection and ordinary verified account creation for both storage engines.
    setup = """define('DR',getcwd()); require DR.'/system/install-site.php';
        $db=cms_db(); $hash=cms_account_password(trim(fgets(STDIN)));
        cms_transaction($db,static function(PDO $db)use($hash): void {
            foreach(['alice','bob'] as $name){
                $id=cms_account_create_inside($db,$name,$name.'@example.test',$hash,true);
                if($name==='alice') cms_query($db,'UPDATE core_accounts SET profile_json=? WHERE id=?',[
                    json_encode(['birthday'=>'2000-01-01','data'=>['city'=>'Residence','timezone'=>'Asia/Tokyo']]),$id]);
            }
        });"""
    subprocess.run([php, '-r', setup], cwd=site, env=env, input=password+'\n', text=True, check=True)

    def visit(path):
        page = chromium.new_page(ignore_https_errors=True, viewport={'width': 820, 'height': 1040})
        page.set_default_timeout(7000)
        page.goto(origin+path)
        return page

    def sign_in(name):
        page = visit('/account.php')
        form = page.locator('form:has(input[name=login])')
        form.locator('[name=login]').fill(name)
        form.locator('[name=password]').fill(password)
        form.locator('button').first.click()
        if page.locator('[data-account-module]').count() == 0:
            page.goto(origin+'/account.php')
        tab = page.locator('[data-account-module=astro-natal]')
        assert tab.count() == 1, (name, page.locator('[role=alert]').all_text_contents())
        tab.click()
        assert tab.get_attribute('aria-current') == 'page' and '/account.php?' in page.url
        assert page.locator('[data-module-sections] a').count() == 4
        return page

    def form(page):
        return page.locator('[data-natal-form]')

    def switch(page, tab):
        page.locator(f'[data-module-sections] a[href*="section={tab}"]').click()
        assert page.locator('[data-account-module=astro-natal][aria-current=page]').count() == 1

    def fields(page, **values):
        for key, value in values.items():
            form(page).locator(f'[name={key}]').fill(value)

    def submit(page, mode):
        form(page).locator(f'button[value={mode}]').click()

    def chart(page):
        expect(page.locator('[data-natal-chart] svg')).to_have_count(1)
        expect(page.locator('[data-natal-matrix] tbody tr')).to_have_count(10)

    guest = visit('/natal?natal_tab=history')
    assert not guest.locator('[data-natal-tabs], [data-saved-chart], button[value=remember]').count()
    sample = dict(birth_date='2000-01-01', birth_time='12:00', zone='UTC', latitude='51.4779', longitude='0')
    fields(guest, **sample)
    submit(guest, 'chart')
    chart(guest)
    wheel = guest.locator('[data-astro-wheel]')
    wheel.locator('[data-object-id="body-1-label"]').click()
    assert wheel.locator('[data-wheel-select]').input_value() == 'body-1'
    assert '280.3689209233' in wheel.locator('[data-wheel-reading]').inner_text()
    wheel.locator('.astro-wheel-positions summary').click()
    point = wheel.locator('[data-wheel-point="2"] button')
    point.click()
    assert point.get_attribute('aria-pressed') == 'true'
    assert wheel.locator('[data-object-id="body-2-marker"]').get_attribute('class').find('wheel-picked') >= 0
    check_house_selection(guest)
    halves = guest.locator('[data-natal-hemispheres] tbody tr')
    counts = [int(value) for value in halves.locator('td:first-of-type').all_text_contents()]
    assert len(counts) == 4 and sum(counts[:2]) == sum(counts[2:]) == 10
    selected_half = halves.locator('button').first
    selected_half.click()
    assert wheel.locator('[data-wheel-select]').input_value() == selected_half.get_attribute('data-wheel-group-link')
    assert not guest.locator('[data-natal-hemisphere-rule]').count()
    check_pattern_selection(guest)
    assert '280.3689209233' in guest.locator('main').inner_text()
    assert guest.locator('[data-natal-matrix] button').count() == guest.locator('[data-wheel-key]').count()
    guest.locator('[data-natal-matrix] button').first.click()
    assert guest.locator('[data-layer-id=wheel-bodies] circle.wheel-picked').count() == 2

    alice = sign_in('alice')
    if prashna:
        tab = alice.locator('[data-account-module=astro-prashna]')
        assert tab.count() == 1
        tab.click()
        assert tab.get_attribute('aria-current') == 'page'
        question = alice.locator('[data-prashna-form]')
        assert question.locator('[name=latitude]').input_value() == ''
        assert question.locator('[name=longitude]').input_value() == ''
        assert question.locator('button[value=rules]').count() == 0
        alice.locator('[data-account-module=astro-natal]').click()
    if prashna:
        tab = alice.locator('[data-account-module=astro-jyotish]')
        assert tab.count() == 1
        tab.click()
        assert form(alice).locator('[name=birth_date]').input_value() == '2000-01-01'
        fields(alice, place='Private Jyotish fixture', **sample)
        submit(alice, 'store')
        switch_jy = lambda section: alice.locator(f'[data-module-sections] a[href*="section={section}"]').click()
        switch_jy('chart')
        submit(alice, 'use')
        submit(alice, 'remember')
        alice.locator('[data-jyotish-map="9"]').wait_for()
        assert alice.locator('[data-jyotish-strength] svg [data-object-id^="strength-"]').count() == 7
        switch_jy('history')
        entry = alice.locator('[data-saved-chart]')
        assert entry.count() == 1
        entry.click()
        alice.locator('[name=jy_varga]').select_option('30')
        alice.locator('[name=jy_layout]').select_option('south')
        alice.locator('form:has([name=jy_varga]) button').click()
        assert alice.locator('[data-jyotish-map="30"][data-layout="south"]').count() == 1
        private_url = alice.url
        alice.locator('[data-account-module=astro-natal]').click()
    assert form(alice).locator('[name=birth_date]').input_value() == '2000-01-01'
    assert all(not form(alice).locator(f'[name={key}]').input_value() for key in ('birth_time','place','zone'))
    submit(alice, 'store')
    assert form(alice).locator('[name=birth_revision]').input_value() == '1'
    switch(alice, 'chart')
    submit(alice, 'use')
    assert not form(alice).locator('[name=birth_time]').evaluate('e=>e.checkValidity()')
    switch(alice, 'data')
    fields(alice, place='Private birthplace', **sample)
    submit(alice, 'store')
    assert form(alice).locator('[name=birth_revision]').input_value() == '2'
    switch(alice, 'chart')
    submit(alice, 'use')
    assert form(alice).locator('[name=place]').input_value() == 'Private birthplace'
    submit(alice, 'chart')
    chart(alice)
    switch(alice, 'history')
    assert alice.locator('[data-saved-chart]').count() == 0
    switch(alice, 'chart')
    submit(alice, 'use')
    for _ in range(2):
        submit(alice, 'remember')
        chart(alice)
        assert not alice.locator('[role=alert]').count()
    fields(alice, birth_date='2000-01-02')
    submit(alice, 'remember')
    switch(alice, 'history')
    entries = alice.locator('[data-saved-chart]')
    assert entries.count() == 2
    first = entries.filter(has_text='2000-01-01T12:00:00Z').get_attribute('data-saved-chart')
    entries.filter(has_text='2000-01-01T12:00:00Z').click()
    chart(alice)
    check_house_selection(alice)
    switch(alice, 'analysis')
    alice.locator(f'[data-saved-chart="{first}"]').click()
    alice.locator(f'[data-saved-chart]:not([data-saved-chart="{first}"])').click()
    rows = alice.locator('[data-natal-comparison] tbody tr')
    assert rows.count() == 10 and 1 < float(rows.first.locator('td').last.text_content().rstrip('°')) < 1.1

    bob = sign_in('bob')
    assert not form(bob).locator('[name=birth_date]').input_value()
    switch(bob, 'history')
    assert not bob.locator('[data-saved-chart]').count()
    assert 'no-store' in bob.goto(bob.url+'&natal_id='+first).headers['cache-control']
    assert bob.locator('[role=alert]').count() and not bob.locator('[data-natal-chart], [data-saved-chart]').count()
    assert 'Private birthplace' not in bob.content()
    guest.goto(origin+'/natal?natal_tab=history&natal_id='+first)
    assert not guest.locator('[data-natal-chart], [data-natal-tabs], [data-saved-chart]').count()
    if prashna:
        bob.goto(private_url)
        assert not bob.locator('[data-jyotish-map], [data-saved-chart]').count()
        assert 'Private Jyotish fixture' not in bob.content()
        print('JYOTISH_ACCOUNT=PASS personal birthday, opt-in save, divisional selection on recall and account isolation')
    assert alice.locator('[data-saved-reading]').count() == 0
    grant_reading = """define('DR',getcwd()); require DR.'/system/install-site.php';
        $db=cms_db();cms_transaction($db,static function(PDO $db) {
            $id=cms_query($db,'SELECT id FROM core_accounts WHERE login=?',['alice'])->fetchColumn();
            cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$id]);
            foreach(['chart','interpret'] as $g)
                cms_query($db,'INSERT INTO core_account_individual_permissions(account_id,permission) VALUES(?,?)',[$id,'module.astro-natal.'.$g]);
        });"""
    subprocess.run([php,'-r',grant_reading],cwd=site,env=env,check=True)
    alice.reload()
    alice.locator('[data-saved-reading] button[value=compare]').click()
    expect(alice.locator('[data-comparison-guides] details')).to_have_count(3)
    assert alice.locator('[data-comparison-guides] time').count()==6
    switch(alice,'history')
    alice.locator(f'[data-saved-chart="{first}"]').click()
    alice.locator('[data-saved-reading] button[value=rules]').click()
    expect(alice.locator('[data-reading-handbook] details')).to_have_count(3)
    print('NATAL_PRIVATE_READING_BROWSER=PASS account history and comparison')
    for page in (alice, bob, guest):
        page.context.close()
    print('NATAL_ACCOUNT=PASS guest wheel/matrix, one module tab, two accounts, private inputs, deduplicated history and ten-body comparison', flush=True)
