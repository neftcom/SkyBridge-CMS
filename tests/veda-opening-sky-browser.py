"""Guest browser check against a prepared Veda test installation with the three viewing rights."""
import sys
from playwright.sync_api import sync_playwright
from browser_runtime import executable


def check(page, url):
    page.add_init_script("""Object.defineProperty(navigator,'geolocation',{value:{
        getCurrentPosition(success, failure){window.positionFix=success;window.positionFailure=failure;}
    }});""")
    requests, errors = [], []
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.on('request', lambda r: requests.append((r.resource_type, r.method, r.url)))
    page.goto(url, wait_until='domcontentloaded')
    page.wait_for_function('typeof positionFix==="function"')
    stage = page.locator('[data-observer-stage]')
    assert stage.locator('[data-opening-sphere]').count() == 1
    assert stage.locator('[data-observer-coordinate-grid]').is_hidden()
    assert stage.locator('template[data-observer-location-model]').evaluate(
        '(t)=>JSON.parse(t.content.textContent).sky.length') > 0
    page.evaluate("""() => {window.originalStage=document.querySelector('[data-observer-stage]');
        positionFailure({code:1});}""")
    settings = page.locator('[data-veda-observer-settings]')
    assert settings.evaluate('e=>e.open') and stage.locator('[data-observer-progress]').is_visible()
    assert not any(method == 'POST' for _, method, _ in requests)
    stage.locator('[data-observer-position]').click()
    page.evaluate('positionFix({coords:{longitude:37.62,latitude:55.75,altitude:null,accuracy:10}})')
    stage.locator('[data-visualizer-workspace][data-renderer-state="ready"]').wait_for(timeout=90000)
    assert page.locator('input[name=sky_latitude]').input_value() == '55.75000000'
    assert page.evaluate("originalStage===document.querySelector('[data-observer-stage]')")
    assert stage.locator('[data-renderer="cesium"] canvas').count() == 1
    settings.locator('summary').first.click()
    latitude = page.locator('input[name=sky_latitude]')
    latitude.fill('48.86')
    page.locator('form[data-veda-location] button[type=submit]').first.click()
    page.wait_for_function("""() => document.querySelector('[data-renderer-state=ready]') &&
        originalStage===document.querySelector('[data-observer-stage]') &&
        document.querySelector('input[name=sky_latitude]').defaultValue==='48.86'""", timeout=90000)
    assert sum(kind == 'document' for kind, _, _ in requests) == 1
    assert sum(kind == 'xhr' and method == 'POST' for kind, method, _ in requests) == 2
    assert not errors, errors
    print('OPENING_SKY_POSITION=PASS initial celestial bodies, denied GPS, retry, manual update, same guest document and stage')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=executable(), headless=True,
            args=['--no-sandbox','--disable-dev-shm-usage','--use-angle=swiftshader','--enable-unsafe-swiftshader'])
        try:
            check(browser.new_page(), sys.argv[1])
        finally:
            browser.close()
