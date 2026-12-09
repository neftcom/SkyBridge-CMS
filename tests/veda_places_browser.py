"""Real browser assertions for the reviewed offline city overlay."""
def city_markup(run,root):
    return run('php','-r',
               '$t=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,"UTF-8");require $argv[1];',
               root/'templates/admin/modules/veda/place-search.php')


def check_cities(page,view):
    search=page.locator('[data-place-search] input')
    page.wait_for_function("() => !document.querySelector('[data-place-search] input').disabled")
    search.fill('Moscow')
    page.locator('[data-place-results] button').first.click()
    assert page.locator('[name=sky_latitude]').input_value()=='55.754110'
    assert page.locator('[name=sky_longitude]').input_value()=='37.613577'
    assert page.locator('[name=sky_height_m]').input_value()==''
    assert view.locator('[data-observer-coordinate-value]').inner_text()=='55.754110°, 37.613577°'
    assert not view.locator('[data-observer-coordinate-marker]').is_visible()
    toggle=view.locator('[data-earth-places]')
    assert toggle.is_checked() and toggle.is_enabled()
    toggle.uncheck()
    toggle.check()
    print('VEDA_EARTH_CITY_BROWSER=PASS')
