#!/usr/bin/env python3
"""Offline neutral-install gate; deliberately separate from legacy corpus tests."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--development", action="store_true", help="Run the same functional checks without requiring the final installation size")
args = parser.parse_args()
root = Path(__file__).resolve().parents[1]
defaults = json.loads((root / "system/core/module-defaults.json").read_text(encoding="utf-8"))
profile = json.loads(defaults["@core/site-profile.json"])
if profile.get("profile") != "generic":
    raise SystemExit("Expected the clean generic installation profile")
php = shutil.which("php")
node = shutil.which("node")
if not php or not node:
    raise SystemExit("PHP and Node.js are required")

def check(args):
    result = subprocess.run(args, cwd=root, text=True, capture_output=True)
    if result.returncode or result.stderr.strip():
        raise SystemExit("FAILED: " + " ".join(map(str, args)) + "\n" + result.stdout + result.stderr)
    return result.stdout.strip()

php_files = [root / "index.php", root / "account.php", root / "block-action.php"]
for folder in ("system", "modules", "templates", "vid", "tests"):
    php_files.extend(p for p in (root / folder).rglob("*") if p.is_file()
                     and (p.suffix == ".php" or (folder == "system" and p.suffix == ".dat")))
for path in php_files:
    check([php, "-d", "error_reporting=-1", "-d", "display_errors=stderr", "-l", str(path)])
js_files = [p for folder in ("modules", "templates", "vid")
            for p in (root / folder).rglob("*.js")]
for path in js_files:
    result = subprocess.run([node, "--input-type=module", "--check"], cwd=root,
                            input=path.read_text(encoding="utf-8"), text=True, capture_output=True)
    if result.returncode or result.stderr.strip():
        raise SystemExit(f"FAILED: {path.relative_to(root)}\n{result.stderr}")
print(f"Syntax checks: {len(php_files)} PHP and {len(js_files)} JavaScript")
# The exact installation inventory is verified, not a hand-maintained estimate.
print(check(["python3", str(root / "system/cli/package-site.py"), str(root), "--tree"] + ([] if args.development else ["--check-install"])))
print(check(["python3", str(root / "tests/package-budget.py")]))
print(check(["python3", str(root / "tests/asset-policy.py")]))
print(check(["python3", str(root / "tests/core-structure.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-security.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-render.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "runtime-utilities.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "login-policy.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "form-values.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "form-config.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "form-rate.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-feed-format.php")]))
for test in ("component-format.php", "component-render.php", "content-components.php", "content-order.php", "content-import-format.php", "content-import.php", "content-delivery-format.php", "content-delivery.php", "digest-source-catalog.php", "digest-search-policy.php", "digest-queue-state.php", "digest-import.php", "digest-source-revisions.php", "admin-news-tabs.php"):
    print(check([php, "-d", "error_reporting=-1", str(root / "tests" / test)]))
print(check([node, str(root / "tests" / "component-editor.mjs")]))
print(check([node, str(root / "tests" / "digest-queue-refresh.mjs")]))
print(check(["python3", str(root / "tests/content-order-sql.py")]))
print(check(["python3", str(root / "tests/content-delivery-schema.py")]))
print(check(["python3", str(root / "tests/content-import-schema.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-feeds.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "request-core.php")]))
print(check(["python3", str(root / "tests/retired-catalogs.py")]))
print(check(["python3", str(root / "tests/license-provenance.py")]))
for test in ("core-admin-views.php", "admin-module-tabs.php", "admin-settings-scope.php", "admin-structure-icons.php"):
    print(check([php, "-d", "error_reporting=-1", str(root / "tests" / test)]))
print(check(["python3", str(root / "tests/catalog-schema.py")]))
print(check(["python3", str(root / "tests/catalog-metadata-schema.py")]))
print(check(["python3", str(root / "tests/content-schema.py")]))
print(check(["python3", str(root / "tests/content-language.py")]))
print(check(["python3", str(root / "tests/content-discussion.py")]))
print(check(["python3", str(root / "tests/site-sections.py")]))
print(check(["python3", str(root / "tests/content-pages.py")]))
print(check(["python3", str(root / "tests/content-access.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-access.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-language.php")]))
print(check(["python3", str(root / "tests/access-contract.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-migration-plan.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-capabilities.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-policy-format.php")]))
print(check(["python3", str(root / "tests" / "ai-policy-source.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-profiles.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-identity.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "localized-text.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-value.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-conditions.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-layout.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-choices.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "search-policy.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "sitemap-format.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "wysiwyg-packages.php")]))
for test in ("generic-install.php", "site-templates.php", "base-minimal.php", "core-localization.php", "core-prompts.php", "branding-format.php", "branding.php"):
    print(check([php, "-d", "error_reporting=-1", str(root / "tests" / test)]))
print(check([node, str(root / "tests" / "branding.mjs")]))
print(check([node, str(root / "tests" / "editor-preview.mjs")]))
print(check([node, str(root / "tests" / "editor-media-client.mjs")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "editor-revision.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "editor-media.php")]))
for test in ("admin-actions.php", "admin-storage.php", "record-core.php", "publication-links.php", "article-format.php"):
    print(check([php, "-d", "error_reporting=-1", str(root / "tests" / test)]))
print(check([php, str(root / "tests" / "page-composition.php")]))
print(check(["python3", str(root / "tests/branding-schema.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-sqlite.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "database-update.php")]))
print(check(["python3", str(root / "tests" / "database-update-schema.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-core.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "account-lifecycle.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-modules.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "chat-format.php")]))
print(check(["python3", str(root / "tests" / "chat-schema.py")]))
print(check(["python3", str(root / "tests" / "guest-chat-schema.py")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "chat-layout.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "chat-scenarios.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-scenarios.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "extension-catalog.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-localization.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-module-store.php")]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-lifecycle.php")]))
for test in ("backup-selection-format.php", "recovery-format.php", "backup-validation.php", "backup-archive.php", "backup-selection.php"):
    print(check([php, "-d", "error_reporting=-1", str(root / "tests" / test)]))
print(check([php, "-d", "error_reporting=-1", str(root / "tests" / "access-policy.php")]))
print("PASS: development functional gate; NOT a release" if args.development else "PASS: offline generic installation gate; HTTP/Apache and live API acceptance are separate.")
