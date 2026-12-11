#!/usr/bin/env python3
"""Offline neutral-install gate; deliberately separate from legacy corpus tests."""
import argparse
import json
from pathlib import Path
import shutil
import sys
sys.dont_write_bytecode = True
from gate_runner import Gate
from managed_browser_gate import EXPECTED_MANAGED_BROWSER_DIAGNOSTICS
from acceptance_storage_modules import run_storage_modules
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

# Exact transcripts of deliberate refusal/retry cases. These are assertions,
# not a global stderr whitelist; all other test output remains strict.
_slice = "CMS: calculation slice failed: "
_repair = "CMS: scheduled title repair not confirmed: "
_expected_diagnostics = {
    "managed-browser-set.py": EXPECTED_MANAGED_BROWSER_DIAGNOSTICS,
    "calculations.php": (
        [_slice + "DomainException"] * 4 + [_slice + "CmsCalculationBusy"],
        ["CALCULATION_SCHEDULER_FIXTURE=PASS checks="]),
    "calculation-continuation.py": (
        [_slice + cls for cls in ("DomainException", "LogicException", "DomainException", "DomainException", "DomainException")],
        ["CALCULATION_CONTINUATION_FIXTURE=PASS checks=", "CALCULATION_CONTINUATION_INTEGRATION=PASS"]),
    "calculation-remote.php": (
        [_slice + cls for cls in ("DomainException", "RuntimeException", "DomainException", "DomainException")],
        ["CALCULATION_REMOTE_FIXTURE=PASS checks="]),
    "database-update.php": (
        [_repair + "RuntimeException", _repair + "DomainException"],
        ["DATABASE_TITLE_INDEX_REPAIR_SCHEDULER=PASS ", "PASS: "]),
}

def check(command):
    name = Path(command[-1]).name
    if name.endswith((".php", ".py", ".mjs")):
        group = ("recovery" if any(k in name for k in ("backup", "recovery", "database-update", "module-lifecycle"))
                 else "package" if any(k in name for k in ("package", "budget"))
                 else "functional")
    else:
        group = "functional"
    gate.run(group, name, command, expected_diagnostics=_expected_diagnostics.get(name))

php_files = [root / "install/index.php", root / "index.php", root / "account.php", root / "workspace-file.php", root / "block-action.php", root / "error.php"]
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
check([php, "-d", "error_reporting=-1", str(root / "tests" / "browser-security-policy.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "webmcp-public-search.php")])
check([node, str(root / "tests" / "webmcp-public-search.mjs")])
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
check([php, "-d", "error_reporting=-1", str(root / "tests" / "mobile-api-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "native-auth.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "api-read-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-render-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-render-plan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "navigation-plan.php")])
check([sys.executable, "-B", str(root / "tests" / "search-ranking-sql.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "public-search.php")])
check([sys.executable, "-B", str(root / "tests/content-field-options.py")])
check([sys.executable, "-B", str(root / "tests/content-filter-options.py")])
check([sys.executable, "-B", str(root / "tests/content-values.py")])
check([sys.executable, "-B", str(root / "tests/content-write-batch.py")])
gate.run("functional", "native material writer SQL budget", [sys.executable, "-B", str(root / "tests/content-write-batch.py"), "--native"])
check([php, "-d", "error_reporting=-1", str(root / "tests/content-projection.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "runtime-utilities.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "login-policy.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "password-policy.php")])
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
check([sys.executable, "-B", str(root / "tests/theme-without-modules.py")])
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
for test in ("component-format.php", "component-render.php", "content-components.php", "content-order.php", "selection-block.php", "content-import-format.php", "content-import.php", "document-import-format.php", "document-import.php", "document-structure.php", "document-vision.php", "document-vision-attempt.php", "document-vision-import.php", "document-prepare-job.php", "document-prepare-view.php", "document-prepare-control.php", "document-inspect-job.php", "content-delivery-format.php", "content-delivery.php", "contact-recipient-policy.php", "contact-delivery-receipts.php", "digest-source-catalog.php", "digest-search-policy.php", "digest-queue-state.php", "digest-import.php", "digest-source-revisions.php", "admin-news-tabs.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([node, str(root / "tests" / "component-editor.mjs")])
check([node, str(root / "tests" / "code-view.mjs")])
check([node, str(root / "tests" / "digest-queue-refresh.mjs")])
check(["python3", str(root / "tests/content-order-sql.py")])
check(["python3", str(root / "tests/content-delivery-schema.py")])
check(["python3", str(root / "tests/content-import-schema.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-feeds.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-probe.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "request-core.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "navigation-fallback.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-overview.php")])
check([sys.executable, "-B", str(root / "tests" / "navigation-fallback-http.py")])
check([node, str(root / "tests" / "update-agent-navigation.cjs"), str(root / "templates" / "admin" / "assets" / "update-agent.js")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-settings-security.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "admin-recovery.php")])
gate.run("recovery", "owner credential transaction", [php, "-d", "error_reporting=-1", str(root / "tests" / "admin-recovery.php"), "--integration"])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "bot-network.php")])
check([sys.executable, "-B", str(root / "tests" / "network-contract.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "network-transport.php")])
check([php, "-d", "error_reporting=-1", "-d", "disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo,curl_errno,curl_close", str(root / "tests" / "network-profiles.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "network-profiles-store.php")])
check([php, "-d", "error_reporting=-1", "-d", "disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo,curl_errno,curl_close", str(root / "tests" / "network-adapters.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "digest-source-network.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "digest-scan-worker.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "digest-scaled-queue.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "messaging-service.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "telegram-forum-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "discussion-bridge-model.php")])
check(["python3", str(root / "tests/retired-catalogs.py")])
check([sys.executable, "-B", str(root / "tests/documentation-contract.py")])
check([sys.executable, "-B", str(root / "tests/common-edition-contract.py")])
check([sys.executable, "-B", str(root / "tests/veda-vendor-offline.py")])
check([sys.executable, "-B", str(root / "tests/veda-renderer-staging.py")])
check([node, str(root / "tests/veda-observer-location.mjs")])
gate.run("functional", "Veda independent modules, six-language installation and backup matrix", [sys.executable, "-B", str(root / "tests/veda-install-matrix.py")])
check([node, str(root / "tests/vendor-localization.mjs")])
check([node, str(root / "tests/visualizer-vendor-links.mjs")])
check([node, str(root / "tests/veda-astrology-layer.mjs")])
for test in ("veda-module-astrology.php", "veda-astrology-layer.php", "veda-setup-contract.php", "veda-avatars.php", "astro-calculations-archive.php", "astro-horary.php", "astro-calendar.php", "astro-panchang.php", "astro-months.php", "astro-interpretation.php", "astro-ai-evidence.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([sys.executable, "-B", str(root / "tests/versioning-contract.py")])
check([sys.executable, "-B", str(root / "tests/release-identity.py"), php])
check(["python3", str(root / "tests/license-provenance.py")])
for test in ("core-admin-views.php", "admin-module-tabs.php", "admin-settings-scope.php", "admin-structure-icons.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check(["python3", str(root / "tests/content-schema.py")])
check(["python3", str(root / "tests/content-parameters.py")])
check(["python3", str(root / "tests/content-language.py")])
check([sys.executable, "-B", str(root / "tests/update-flat-worker.py")])
check([sys.executable, "-B", str(root / "tests/managed-vendor-switch.py")])
check([sys.executable, "-B", str(root / "tests/managed-browser-set.py")])
check([sys.executable, "-B", str(root / "tests/flat-update-identity.py")])
check(["python3", str(root / "tests/install-maintenance.py")])
check([sys.executable, "-B", str(root / "tests/folder-package.py")])
check(["python3", str(root / "tests/content-discussion.py")])
check(["python3", str(root / "tests/content-unified-chain.py")])
check(["python3", str(root / "tests/content-group-policy.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "structure-address.php")])
check(["python3", str(root / "tests/site-sections.py")])
check([sys.executable, "-B", str(root / "tests/placement-identity.py")])
check([sys.executable, "-B", str(root / "tests/placement-acl.py")])
check([sys.executable, "-B", str(root / "tests/scheduler-state.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests/delivery-scheduler.php")])
check([sys.executable, "-B", str(root / "tests/event-subscriptions.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "scheduler-native.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "system-scheduler.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "calculations.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "calculations-native.php")])
check([sys.executable, "-B", str(root / "tests" / "calculation-composition.py")])
check([sys.executable, "-B", str(root / "tests" / "calculation-continuation.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "calculation-export.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "calculation-remote.php")])
check([sys.executable, "-B", str(root / "tests/u2-placement-audit.py")])
check(["python3", str(root / "tests/content-pages.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "page-write.php")])
check([sys.executable, "-B", str(root / "tests/page-write-sql.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "page-write-native.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-event-contract.php")])
check([sys.executable, "-B", str(root / "tests/page-removal-contract.py")])
check(["python3", str(root / "tests/content-access.py")])
check([sys.executable, "-B", str(root / "tests" / "access-batch.py")])
gate.run("functional", "native ACL equivalence and SQL budget", [sys.executable, "-B", str(root / "tests" / "access-batch.py"), "--native"])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-access.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-language.php")])
check(["python3", str(root / "tests/access-contract.py")])
check([sys.executable, "-B", str(root / "tests/project-groups-model.py")])
check([sys.executable, "-B", str(root / "tests/project-groups-core-integration.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "project-groups-service.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "project-role-batch.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "acl-relation-delta.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "scoped-role-unification.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "group-unification.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "membership-transitions.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "access-principals.php")])
check([sys.executable, "-B", str(root / "tests/workspace-model.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "workspaces.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "workspace-batch.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "workspace-api.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "workspace-http.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-stream.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-transport.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-record-unification.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "backup-media-unification.php")])
check([sys.executable, "-B", str(root / "tests" / "file-transport-http.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-variants-delivery.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-identity-disk.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-tree.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "workspace-tree.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-records.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-record-batch.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-payload-unification.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "file-tree-backup.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-location.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "project-groups-api.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "project-account-ui.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ui-surfaces.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-migration-plan.php")])
check([sys.executable, str(root / "tests" / "module-autonomy.py")])
check([sys.executable, str(root / "tests" / "core-block-autonomy.py")])
check([sys.executable, str(root / "tests" / "core-block-dependencies.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-autonomy-runtime.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "contact-intake.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-capabilities.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-api-isolated.php")])
for test in ("module-groups.php", "module-operations.php", "page-routes.php", "tab-identity.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-adapters.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-capabilities.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-policy-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-core-dialogue.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-core-execution.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-web.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-source-checks.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-runtime.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "site-diagnostics.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "diagnostics-integrity.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "storage-root-boundary.php")])
check(["python3", str(root / "tests" / "ai-policy-source.py")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "ai-profiles.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-identity.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-batch.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "media-usage-scan.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "localized-text.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "material-value.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-conditions.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-layout.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "content-choices.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "search-policy.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "discovery-query.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "catalog-batch.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "structure-discovery.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "sitemap-format.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "sitemap-providers.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "sitemap-state.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "module-public-routes.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "wysiwyg-packages.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "vendor-registry.php")])
check([php, "-d", "error_reporting=-1", str(root / "tests" / "package-catalog.php")])
check([node, str(root / "tests" / "alternate-frame.mjs")])
gate.run("functional", "neutral composition fixtures and native setup", [sys.executable, "-B", str(root / "tests" / "composition_fixture.py"), "--native"])
for test in ("site-templates.php", "base-minimal.php", "core-localization.php", "core-prompts.php", "branding-format.php", "branding.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
check([node, str(root / "tests" / "branding.mjs")])
check([node, str(root / "tests" / "editor-preview.mjs")])
check([node, str(root / "tests" / "editor-media-client.mjs")])
check([node, str(root / "tests" / "editor-guard.mjs")])
run_storage_modules(check, gate, root, php, node)
gate.run("package", "actual installation ZIP", [sys.executable, "-B", str(root / "tests/install-tree-package.py")] + (["--development"] if args.development else []))
for test in ("admin-page-list.php", "admin-module-list.php", "admin-folder-tree.php", "admin-navigation-branches.php"):
    check([php, "-d", "error_reporting=-1", str(root / "tests" / test)])
if args.browser or not args.development:
    browser_tests = ("material-drafts-browser.py", "account-appearance-browser.py", "admin-form-controls-browser.py", "admin-responsive-browser.py", "admin-navigation-branches-browser.py", "admin-workspace-browser.py", "admin-disclosures-browser.py", "language-switch-browser.py", "content-author-picker-browser.py", "locale-translate-browser.py", "theme-editor-browser.py", "code-comparison-browser.py", "page-tabs-browser.py", "typical-settings-browser.py", "unified-forms-browser.py", "theme-draft-tools-browser.py", "alternate-editors-browser.py", "site-diagnostics-browser.py", "browser-security-browser.py", "feed-source-browser.py", "chat-interaction-browser.py", "text-library-browser.py", "veda-renderer-browser.py")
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
    gate.run("deployment", "public mobile JSON API", [sys.executable, "-B", str(root / "tests/mobile-api-http.py"), args.https_origin])
else:
    gate.record("deployment", "initialized HTTPS boundary", "NOT_RUN" if args.development else "BLOCKED", "Supply --https-origin for an isolated initialized test deployment.")
gate.record("external", "authenticated end-to-end flows, real vendor editors and live API acceptance", "NOT_RUN", "Separate mandatory release evidence; the read-only boundary and fixture tests cannot replace it.")
gate.summary()
if gate.failed:
    raise SystemExit(1)
print("PASS: development functional gate; NOT a release" if args.development else "PASS: candidate gate including browser fixtures and HTTPS boundary; authenticated flows, real vendor editors and live API acceptance are separate.")
