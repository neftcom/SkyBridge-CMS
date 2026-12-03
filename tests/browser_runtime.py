"""One Chromium selection and startup contract for all isolated browser fixtures."""
import os
from pathlib import Path
import shutil


def executable():
    selected = os.environ.get("CMS_TEST_CHROMIUM", "")
    if selected == "managed":
        return None  # Playwright's own installed, version-matched Chromium.
    if selected:
        path = Path(selected)
        if not path.is_absolute() or not path.is_file() or not os.access(path, os.X_OK):
            raise ValueError("CMS_TEST_CHROMIUM must be managed or an absolute executable path.")
        return str(path)
    return shutil.which("chromium") or shutil.which("chromium-browser")


def launch_chromium(playwright):
    # Existing fixtures run isolated synthetic pages, not an external site.
    return playwright.chromium.launch(executable_path=executable(), headless=True,
                                      args=["--no-sandbox", "--disable-dev-shm-usage"])


def probe():
    try:
        from playwright.sync_api import sync_playwright
    except ImportError as exc:
        return False, "Python Playwright unavailable: " + str(exc)
    try:
        with sync_playwright() as pw:
            browser = launch_chromium(pw)
            try:
                page = browser.new_page()
                page.route("**/*", lambda route: route.abort())
                page.set_content("<input value='fixture'>")
                if page.locator("input").input_value() != "fixture":
                    return False, "Chromium fixture probe did not render."
                return True, "Chromium " + browser.version
            finally:
                browser.close()
    except Exception as exc:
        return False, "Chromium startup unavailable: " + str(exc)


if __name__ == "__main__":
    ready, detail = probe()
    print(("PASS: " if ready else "BLOCKED: ") + detail)
    raise SystemExit(0 if ready else 1)
