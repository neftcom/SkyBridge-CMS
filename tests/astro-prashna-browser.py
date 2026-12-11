"""Follow the sky menu into a public Prashna chart, then check the owner's local reading."""

def check(page, origin, sky_check, login_password):
    sky_check(page, origin + '/?veda_tool=astrology')
    menu = page.locator('[data-astrology-methods]')
    menu.locator('summary').click()
    stamp = page.locator('[data-sky-clock]').get_attribute('title')[:19]
    menu.locator('form[action*="/prashna"] button').click()
    form = page.locator('[data-prashna-form]')
    assert form.locator('[name=latitude]').input_value().startswith('48.86')
    assert form.locator('[name=local_time]').evaluate('e=>Date.parse(e.value+"Z")') == page.evaluate('s=>Date.parse(s+"Z")', stamp)
    form.locator('[name=local_time]').fill('2000-01-01T12:00:01')
    form.locator('button[value=chart]').click()
    page.locator('[data-prashna-division="D1"] svg').first.wait_for()
    assert page.locator('[data-prashna-division] svg').count() == 4
    page.locator('[data-prashna-division="D9"] summary').click()
    assert page.locator('[data-prashna-division="D9"] details svg').is_visible()
    timeline = page.locator('[data-prashna-panchang]')
    assert timeline.locator('svg [data-object-id^="lane-"]').count() == 4
    assert timeline.locator('svg [data-object-id^="boundary-"]').count() == timeline.locator('tbody tr').count() > 0
    page.set_viewport_size({'width': 360, 'height': 780})
    for svg in page.locator('[data-prashna-division] svg:visible,[data-prashna-panchang] svg').all():
        bounds = svg.bounding_box()
        assert bounds['width'] > 0 and bounds['x'] + bounds['width'] <= 361, bounds
    assert not form.locator('button[value=rules],button[value=ai]').count()
    form.evaluate('f=>{const b=f.querySelector("button");b.value="rules";f.requestSubmit(b)}')
    page.locator('[role=alert]').first.wait_for()
    assert not page.locator('[data-prashna-rules]').count()
    page.goto(origin + '/vid/')
    page.locator('input[name=login]').fill('owner')
    page.locator('input[name=password]').fill(login_password)
    page.locator('form:has(input[name=password]) button').first.click()
    page.goto(origin + '/prashna')
    form.locator('[name=latitude]').fill('51.4779')
    form.locator('[name=longitude]').fill('0')
    form.locator('[name=local_time]').fill('2000-01-01T12:00:01')
    form.locator('button[value=rules]').click()
    page.locator('[data-prashna-rules]').wait_for()
    assert not form.locator('button[value=ai]').count()
    print('PRASHNA_WEB=PASS observer transfer, public mobile maps, four-lane timeline, grant denial and owner reading', flush=True)
