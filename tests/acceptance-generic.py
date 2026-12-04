#!/usr/bin/env python3
"""Offline neutral-install gate; deliberately separate from legacy corpus tests."""
import argparse
import json
from pathlib import Path
import shutil
import sys
sys.dont_write_bytecode = True
from gate_runner import Gate
from browser_runtime import probe as browser_probe

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--development", action="store_true", help="Run the development gate; HTTPS and browser release acceptance remain separate")
parser.add_argument("--fail-fast", action="store_true", help="Stop after the first failed or blocked check (diagnostic mode)")
parser.add_argument("--report", type=Path, help="Write a new machine-readable summary outside the source tree")
parser.add_argument("--browser", action="store_true", help="Run the Chromium fixture suite during development (mandatory outside development)")
parser.add_argument("--https-origin", help="Canonical HTTPS origin of a separate initialized test deployment; read-only boundary checks")
args = parser.parse_args()
root = Path(__file__).resolve().parents[1]
if args.report is not None:
    report = args.report.resolve()
    if root == report or root in report.parents or report.exists() or not report.parent.is_dir():
        parser.error("--report must name a new file in an existing directory outside the source tree")
else:
    report = None
gate = Gate(root, fail_fast=args.fail_fast, report=report)
try:
    defaults = json.loads((root / "system/core/module-defaults.json").read_text(encoding="utf-8"))
    profile = json.loads(defaults["@core/site-profile.json"])
    gate.record("integrity", "neutral profile", "PASS" if profile.get("profile") == "generic" else "FAIL")
except (OSError, KeyError, ValueError, TypeError) as exc:
    gate.record("integrity", "neutral profile", "FAIL", str(exc))
php = shutil.which("php") or "php"
node = shutil.which("node") or "node"

def check(command):
    name = Path(command[-1]).name
    if name.endswith((".php", ".py", ".mjs")):
        group = ("recovery" if any(k in name for k in ("backup", "recovery", "database-update", "module-lifecycle"))
                 else "package" if any(k in name for k in ("package", "budget"))
                 else "functional")
    else:
        group = "functional"
    gate.run(group, name, command)

php_files = [root / "install/index.php", root / "index.php", root / "account.php", root / "block-action.php", root / "error.php"]
for folder in ("system", "modules", "templates", "vid", "tests"):
    php_files.extend(p for p in (root / folder).rglob("*") if p.is_file()
                     and (p.suffix == ".php" or (folder == "system" and p.suffix == ".dat")))
for path in php_files:
    gate.run("syntax", str(path.relative_to(root)), [php, "-d", "error_reporting=-1", "-d", "display_errors=stderr", "-l", str(path)], quiet=True)
js_files = [p for folder in ("modules", "templates", "vid")
            for p in (root / folder).rglob("*.js")]
for path in js_files:
    try:
        gate.run("syntax", str(path.relative_to(root)), [node, "--input-type=module", "--check"],
                 input_text=path.read_text(encoding="utf-8"), quiet=True)
    except (OSError, UnicodeError) as exc:
        gate.record("syntax", str(path.relative_to(root)), "FAIL", str(exc))
print(f"Syntax checks scheduled: {len(php_files)} PHP and {len(js_files)} JavaScript")
# Keep integrity, installation inventory, package regressions and actual ZIP
# generation independent, even when one fails.
package = [sys.executable, "-B", str(root / "system/cli/package-site.py"), str(root), "--tree"]
gate.run("integrity", "source inventory", package)
gate.run("package", "installation inventory", package + ["--check-install"])
check([sys.executable, "-B", str(root / "tests/package-budget.py")])
check([sys.executable, "-B", str(root / "tests/release-package.py")])
check([sys.executable, "-B", str(root / "tests/gate-runner-test.py")])
check([sys.executable, "-B", str(root / "tests/acceptance-runtime-tool.py")])
check([sys.executable, "-B", str(root / "tests/native-gate-launcher.py")])
check(["python3", str(root / "tests/asset-policy.py")])
check(["python3", str(root / "tests/core-structure.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-security.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "runtime-check.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "runtime-feature-boundaries.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "image-variants.php")])
gate.run("environment", "target PHP/SQLite and required extensions", [php, str(root / "system/cli/runtime-check.php"), "--release" if not args.development else "--full"])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-render.php")])
check([sys.executable, "-B", str(root / "tests/block-variants.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "presentation-functions.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "presentation-extension.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-components.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-author-targets.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-author-picker.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "audit-refactor.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "api-cleanup.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-public-api.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "api-read-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-render-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-render-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "navigation-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "public-search.php")])
check([sys.executable, "-B", str(root / "tests/content-field-options.py")])
check([sys.executable, "-B", str(root / "tests/content-filter-options.py")])
check([sys.executable, "-B", str(root / "tests/content-values.py")])
check([sys.executable, "-B", str(root / "tests/content-write-batch.py")])
gate.run("functional", "native material writer SQL budget", [sys.executable, "-B", str(root / "tests/content-write-batch.py"), "--native"])
check([php, "-d", "error_reporting=-1", str(root / "tests/content-projection.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "runtime-utilities.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "login-policy.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "form-values.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "unified-forms.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "typical-settings.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-form-controls.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "error-pages.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "locale-dictionaries.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "locale-position-fixture.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "locale-packed.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-localization.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-draft-tools.php")])
check([sys.executable, "-B", str(root / "tests/theme-stage.py")])
check([sys.executable, "-B", str(root / "tests/content-locations.py")])
check([sys.executable, "-B", str(root / "tests/content-source-union.py")])
gate.run("functional", "native shared source selection budget", [sys.executable, "-B", str(root / "tests/content-source-union.py"), "--native"])
gate.run("functional", "native PDO route and final link budget", [sys.executable, "-B", str(root / "tests/content-locations.py"), "--native"])
check([sys.executable, "-B", str(root / "tests/production-build.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "locale-unified.php")])
check([sys.executable, "-B", str(root / "tests" / "locale-dictionaries.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "form-config.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "form-rate.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-feed-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "structure-matrix-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "function-policy-transaction.php")])
check([sys.executable, "-B", str(root / "tests" / "module-runtime-batch.py")])
gate.run("functional", "native module readiness SQL budget", [sys.executable, "-B", str(root / "tests" / "module-runtime-batch.py"), "--native"])
check([sys.executable, "-B", str(root / "tests" / "language-view-sql.py")])
gate.run("functional", "native language view SQL budget", [sys.executable, "-B", str(root / "tests" / "language-view-sql.py"), "--native"])
check([sys.executable, "-B", str(root / "tests" / "module-health-batch.py")])
gate.run("functional", "native module health and navigation SQL budget", [sys.executable, "-B", str(root / "tests" / "module-health-batch.py"), "--native"])
check([sys.executable, "-B", str(root / "tests" / "admin-page-matrix-sql.py")])
gate.run("functional", "native administrative page and matrix SQL budget", [sys.executable, "-B", str(root / "tests" / "admin-page-matrix-sql.py"), "--native"])
for test in ("component-format.php", "component-render.php", "content-components.php", "content-order.php", "selection-block.php", "content-import-format.php", "content-import.php", "content-delivery-format.php", "content-delivery.php", "digest-source-catalog.php", "digest-search-policy.php", "digest-queue-state.php", "digest-import.php", "digest-source-revisions.php", "admin-news-tabs.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([node, str(root / "tests" / "component-editor.mjs")])
check([node, str(root / "tests" / "digest-queue-refresh.mjs")])
check(["python3", str(root / "tests/content-order-sql.py")])
check(["python3", str(root / "tests/content-delivery-schema.py")])
check(["python3", str(root / "tests/content-import-schema.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-feeds.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "request-core.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "navigation-fallback.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-overview.php")])
check([sys.executable, "-B", str(root / "tests" / "navigation-fallback-http.py")])
check([node, str(root / "tests" / "update-agent-navigation.cjs"), str(root / "templates" / "admin" / "assets" / "update-agent.js")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-settings-security.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-recovery.php")])
gate.run("recovery", "owner credential transaction", [php, "-d", "error_reporting=-1", str(root / "tests" / "admin-recovery.php"), "--integration"])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "bot-network.php")])
check(["python3", str(root / "tests/retired-catalogs.py")])
check([sys.executable, "-B", str(root / "tests/documentation-contract.py")])
check(["python3", str(root / "tests/license-provenance.py")])
for test in ("core-admin-views.php", "admin-module-tabs.php", "admin-settings-scope.php", "admin-structure-icons.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check(["python3", str(root / "tests/content-schema.py")])
check(["python3", str(root / "tests/content-parameters.py")])
check(["python3", str(root / "tests/content-language.py")])
check([sys.executable, "-B", str(root / "tests/update-flat-worker.py")])
check(["python3", str(root / "tests/install-maintenance.py")])
check([sys.executable, "-B", str(root / "tests/folder-package.py")])
check(["python3", str(root / "tests/content-discussion.py")])
check(["python3", str(root / "tests/content-unified-chain.py")])
check(["python3", str(root / "tests/content-group-policy.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "structure-address.php")])
check(["python3", str(root / "tests/site-sections.py")])
check([sys.executable, "-B", str(root / "tests/placement-identity-migration.py")])
check([sys.executable, "-B", str(root / "tests/placement-acl-migration.py")])
check([sys.executable, "-B", str(root / "tests/scheduler-migration.py")])
check([sys.executable, "-B", str(root / "tests/scheduler-state.py")])
check([sys.executable, "-B", str(root / "tests/event-subscriptions.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "scheduler-native.php")])
check([sys.executable, "-B", str(root / "tests/u2-placement-audit.py")])
check(["python3", str(root / "tests/content-pages.py")])
check(["python3", str(root / "tests/content-access.py")])
check([sys.executable, "-B", str(root / "tests" / "access-batch.py")])
gate.run("functional", "native ACL equivalence and SQL budget", [sys.executable, "-B", str(root / "tests" / "access-batch.py"), "--native"])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-access.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-language.php")])
check(["python3", str(root / "tests/access-contract.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-migration-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-capabilities.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-api-isolated.php")])
for test in ("module-groups.php", "module-operations.php", "page-routes.php", "tab-identity.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-adapters.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-policy-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-web.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-runtime.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-integrity.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "storage-root-boundary.php")])
check(["python3", str(root / "tests" / "ai-policy-source.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-profiles.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-identity.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "localized-text.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-value.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-conditions.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-layout.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-choices.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "search-policy.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "structure-discovery.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "sitemap-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-public-routes.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "wysiwyg-packages.php")])
check([node, str(root / "tests" / "alternate-frame.mjs")])
for test in ("generic-install.php", "demo-site.php", "site-templates.php", "base-minimal.php", "core-localization.php", "core-prompts.php", "branding-format.php", "branding.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([node, str(root / "tests" / "branding.mjs")])
check([node, str(root / "tests" / "editor-preview.mjs")])
check([node, str(root / "tests" / "editor-media-client.mjs")])
check([node, str(root / "tests" / "editor-guard.mjs")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "editor-revision.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "editor-media.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-admin.php")])
check([node, str(root / "tests" / "file-picker-path.mjs")])
for test in ("admin-actions.php", "admin-storage.php", "record-core.php", "publication-links.php", "article-format.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([php, str(root / "tests" / "page-composition.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "editor-drafts.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-draft-contract.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "editor-preview.php")])
check(["python3", str(root / "tests/branding-schema.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-sqlite.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "database-update.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-release-panel.php")])
check([sys.executable, "-B", str(root / "tests" / "update-agent-contract.py")])
check([sys.executable, "-B", str(root / "tests" / "update-agent-executor.py")])
check([sys.executable, "-B", str(root / "tests" / "update-agent-signing.py")])
check([sys.executable, "-B", str(root / "tests" / "update-agent-lifecycle.py")])
check([sys.executable, "-B", str(root / "tests" / "update-agent-bootstrap.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "install-cleanup.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "locale-schema.php")])
check(["python3", str(root / "tests" / "database-update-schema.py")])
gate.run("functional", "SQLite index plans and concurrent load", [sys.executable, "-B", str(root / "tests" / "index-plans.py"), "--load"])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-presets-scope.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-input.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-core.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "account-lifecycle.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "avatars.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "account-appearance.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-history-view.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-modules.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "chat-format.php")])
check(["python3", str(root / "tests" / "chat-schema.py")])
check(["python3", str(root / "tests" / "guest-chat-schema.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "chat-layout.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "chat-scenarios.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "theme-scenarios.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "extension-catalog.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-localization.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "core-module-store.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-lifecycle.php")])
for test in ("backup-selection-format.php", "recovery-format.php", "backup-validation.php", "backup-archive.php", "backup-publication-restore.php", "backup-selection.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "access-policy.php")])
gate.run("package", "actual installation ZIP", [sys.executable, "-B", str(root / "tests/install-tree-package.py")] + (["--development"] if args.development else []))
for test in ("admin-page-list.php", "admin-module-list.php", "admin-folder-tree.php", "admin-navigation-branches.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
if args.browser or not args.development:
    browser_tests = ("material-drafts-browser.py", "account-appearance-browser.py", "admin-form-controls-browser.py", "admin-responsive-browser.py", "admin-navigation-branches-browser.py", "admin-workspace-browser.py", "admin-disclosures-browser.py", "language-switch-browser.py", "content-author-picker-browser.py", "locale-translate-browser.py", "theme-editor-browser.py", "typical-settings-browser.py", "unified-forms-browser.py", "theme-draft-tools-browser.py", "alternate-editors-browser.py")
    # Missing an optional test dependency is an explicit failed prerequisite,
    # never evidence that the actual browser scenarios passed.
    browser_ready, browser_detail = browser_probe()
    gate.record("environment", "Chromium and Python Playwright", "PASS" if browser_ready else "BLOCKED", browser_detail)
    for test in browser_tests:
        if browser_ready:
            gate.run("browser", test, [sys.executable, "-B", str(root / "tests" / test)])
        else:
            gate.record("browser", test, "BLOCKED", "Chromium/Playwright prerequisite failed; fixture not executed.")
else:
    gate.record("browser", "Chromium fixture suite", "NOT_RUN", "Use --browser during development.")
if args.https_origin:
    gate.run("deployment", "initialized HTTPS boundary", [sys.executable, "-B", str(root / "tests/deployment-http.py"), args.https_origin])
else:
    gate.record("deployment", "initialized HTTPS boundary", "NOT_RUN" if args.development else "BLOCKED", "Supply --https-origin for an isolated initialized test deployment.")
gate.record("external", "authenticated end-to-end flows, real vendor editors and live API acceptance", "NOT_RUN", "Separate mandatory release evidence; the read-only boundary and fixture tests cannot replace it.")
gate.summary()
if gate.failed:
    raise SystemExit(1)
print("PASS: development functional gate; NOT a release" if args.development else "PASS: candidate gate including browser fixtures and HTTPS boundary; authenticated flows, real vendor editors and live API acceptance are separate.")
