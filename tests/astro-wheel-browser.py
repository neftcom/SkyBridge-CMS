"""Exercise the aspect inspection on a real, authorized chart in Chromium."""

def check(page, *, has_preferred=False):
    root = page.locator('[data-astro-wheel]').first
    select = root.locator('[data-wheel-select]')
    select.wait_for()
    rows = root.locator('[data-wheel-key]')
    assert rows.count() == select.locator('option').count() - 1 and rows.count() >= 2
    preferred = root.locator('[data-preferred]')
    assert preferred.count() == int(has_preferred)
    assert select.input_value() == (preferred.get_attribute('data-wheel-key') if preferred.count() else '')
    row = rows.nth(1)
    key = row.get_attribute('data-wheel-key')
    select.focus()
    select.press('Home')
    select.press('ArrowDown')
    select.press('ArrowDown')
    assert select.input_value() == key
    assert row.evaluate("e => e.classList.contains('wheel-picked')")
    names = row.locator('th').inner_text()
    reading = root.locator('[data-wheel-reading]').inner_text()
    assert names in reading and all(cell.text_content() in reading for cell in row.locator('td').all())
    for attr in ('data-first', 'data-second'):
        number = row.get_attribute(attr)
        assert root.locator(f'[data-object-id="body-{number}-marker"].wheel-picked').count() == 1
    assert root.locator('[data-layer-id="wheel-bodies"] circle.wheel-picked').count() == 2
    orb = root.locator('[data-layer-id="wheel-orbs"]')
    assert orb.locator('.wheel-picked:visible').count() == 3
    assert orb.locator('[data-object-id$="-target"]:visible').get_attribute('data-object-id') == key + '-target'
    meter = root.locator('[data-wheel-meter]')
    assert meter.is_visible()
    assert meter.evaluate('el => [el.value, el.max]') == [float(row.get_attribute(k)) for k in ('data-orb', 'data-limit')]
    layers = root.locator('[data-wheel-layers]')
    layers.locator('summary').click()
    def toggle(layer):
        return layers.locator(f'[data-wheel-layer="{layer}"]')
    def item(name):
        return root.locator(f'[data-object-id="{name}"]')
    def shown(name):
        # A horizontal SVG line can have a zero-height bounding rect while painted.
        return item(name).evaluate("e => getComputedStyle(e.closest('g[data-layer-id]')).display !== 'none'")
    for layer, hidden, visible in [
        ('signs', ['band-1', 'sign-1-label'], ['house-1-label', 'asc-label']),
        ('houses', ['house-1-label', 'house-1-edge'], ['sign-1-label', 'asc-label']),
        ('axes', ['asc-label', 'mc-axis'], ['house-1-edge', 'body-1-marker']),
        ('bodies', ['body-1-marker', 'body-1-tick'], ['mc-axis', 'sign-1-label']),
    ]:
        toggle(layer).uncheck()
        assert all(not shown(name) for name in hidden), (layer, hidden)
        assert all(shown(name) for name in visible), (layer, visible)
        toggle(layer).check()
        assert all(shown(name) for name in hidden), (layer, hidden)
    toggle('aspects').uncheck()
    assert not orb.is_visible() and not meter.is_visible() and not item(key).is_visible()
    assert select.input_value()==key and names in root.locator('[data-wheel-reading]').inner_text()
    toggle('aspects').check()
    assert orb.is_visible() and meter.is_visible() and item(key).is_visible()
    layers.locator('summary').click()
    select.select_option('')
    assert root.locator('.wheel-picked').count() == 0 and not root.locator('[data-wheel-reading]').inner_text()
    assert not meter.is_visible() and not orb.is_visible()
    # Click a point on a physical chord using the SVG transform at this viewport.
    line = root.locator('[data-layer-id="wheel-aspects"] line').first
    line.scroll_into_view_if_needed()
    point = line.evaluate("""l => {
        const a = l.x1.baseVal.value, b = l.y1.baseVal.value;
        const p = new DOMPoint(a * .69 + l.x2.baseVal.value * .31,
                               b * .69 + l.y2.baseVal.value * .31).matrixTransform(l.getScreenCTM());
        return [p.x, p.y];
    }""")
    page.mouse.click(*point)
    assert select.input_value() == line.get_attribute('data-object-id')
    print('ASTRO_WHEEL_INSPECTION=PASS native keyboard picker, pointer hit, both markers, angles and reset', flush=True)
