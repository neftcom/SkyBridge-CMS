#!/usr/bin/env python3
"""Independent native suites. Keep every failure visible; never convert failures to passes."""
from pathlib import Path
import os
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
CORE = [
    ('python3', 'composition_fixture.py', '--native'),
    ('php', 'common-module-installation.php'),
    ('php', 'browser-security-policy.php'),
    ('php', 'core-schema-reference-cache.php'),
    ('php', 'ai-capabilities.php'),
    ('php', 'document-import-format.php'),
    ('php', 'document-import.php'),
    ('php', 'document-structure.php'),
    ('php', 'document-vision.php'),
    ('php', 'document-vision-attempt.php'),
    ('php', 'document-vision-import.php'),
    ('php', 'document-prepare-job.php'),
    ('php', 'document-prepare-view.php'),
    ('php', 'document-prepare-control.php'),
    ('php', 'document-inspect-job.php'),
    ('php', 'media-trash-restore.php'),
    ('php', 'media-trash-purge.php'),
    ('php', 'webmcp-public-search.php'),
    ('node', 'webmcp-public-search.mjs'),
    ('php', 'visualizer-chart-capacity.php'),
    *[('php', name + '.php') for name in (
        'account-localization', 'module-package-layout', 'core-public-api', 'core-visualizer',
        'database-adapter', 'database-schema-candidate', 'database-content-read',
        'database-crash-recovery', 'database-portable-data',
        'database-update', 'backup-archive', 'backup-publication-restore', 'backup-selection',
        'core-security', 'module-groups', 'diagnostics-localization', 'core-block-datasets',
        'core-modules', 'search-policy-regression', 'signed-evidence', 'wysiwyg-packages', 'vendor-registry', 'vendor-catalog-intake', 'vendor-zip', 'vendor-editor-lifecycle')],
    ('python3', 'page-history-contract.py'),
    ('python3', 'database-update-schema.py'),
    ('python3', 'release-package.py'),
    ('python3', 'flat-update-identity.py'),
    ('python3', 'update-flat-worker.py'),
    ('python3', 'managed-vendor-switch.py'),
    ('python3', 'managed-browser-set.py'),
    ('python3', 'veda-renderer-staging.py'),
    ('node', 'veda-observer-location.mjs'),
    ('node', 'veda-earth-texture.mjs'),
    ('node', 'veda-scene-controls.mjs'),
    ('node', 'visualizer-vendor-links.mjs'),
    ('python3', 'update-agent-contract.py'),
    ('python3', 'update-agent-package-contract.py'),
    ('python3', 'update-agent-package-stage.py'),
    ('python3', 'update-agent-package-core.py'),
    ('python3', 'update-agent-package-native.py'),
    ('python3', 'update-agent-package-rehearsal.py'),
    ('python3', 'update-agent-package-rehearsal-native.py'),
    ('python3', 'update-agent-package-checkpoint.py'),
    ('python3', 'update-agent-package-transaction.py'),
    ('python3', 'update-agent-package-view.py'),
    ('python3', 'update-agent-package-service.py'),
    ('python3', 'update-agent-package-daemon.py'),
    ('php', 'login-policy.php'),
    ('php', 'admin-recovery.php', '--integration'),
    ('php', 'account-lifecycle.php'),
    ('php', 'admin-update-centre.php'),
    ('python3', 'update-agent-package-host.py'),
    ('python3', 'update-agent-package-module.py'),
    ('python3', 'update-agent-package-module.py', '--native'),
    ('python3', 'update-agent-package-module-data.py'),
    ('python3', 'update-agent-package-module-transaction.py'),
    ('python3', 'update-agent-package-vendor.py'),
    ('python3', 'update-agent-package-vendor.py', '--native'),
    ('python3', 'update-agent-package-vendor-transaction.py'),
    ('python3', 'update-agent-package-composition.py'),
    ('python3', 'update-agent-package-composition.py', '--native'),
    ('python3', 'update-agent-package-composition-transaction.py'),
    ('python3', 'update-agent-executor.py'),
    ('python3', 'update-agent-lifecycle.py'),
    ('python3', 'folder-source-composition.py'),
    ('python3', 'folder-package.py'),
    ('python3', 'access-batch.py', '--native'),
    ('python3', 'content-locations.py', '--native'),
    ('python3', 'acceptance-runtime-tool.py'),
    ('python3', 'database-query-fragments.py'),
    ('php', 'text-library-batch.php'),
    ('python3', 'install-maintenance.py'),
    ('python3', 'locale-dictionaries.py'),
]
SPATIAL = [
    ('php', 'paid-access.php'), ('php', 'paid-entitlements.php'),
    ('python3', 'paid-query-plan.py'),
    ('python3', 'calculation-composition.py'), ('python3', 'common-spatial-qualification.py'),
    ('node', 'terrain-region-selection.mjs'),
]
VEDA = [
    ('python3', 'veda-install-matrix.py'),
    ('python3', 'veda-vendor-offline.py'),
    ('python3', 'veda-renderer-staging.py'),
    ('node', 'vendor-localization.mjs'),
    ('node', 'veda-astrology-layer.mjs'),
    ('node', 'veda-local-hud.mjs'),
    ('node', 'visualizer-vendor-links.mjs'),
    *[('php', name+'.php') for name in (
        'veda-module-astrology', 'veda-astrology-layer', 'veda-setup-contract', 'veda-avatars', 'veda-native-metrics', 'veda-section-solar-timeline', 'veda-solar-windows', 'veda-solar-cache',
        'astro-calculations-archive', 'astro-horary', 'astro-natal-house-groups', 'astro-calendar', 'astro-panchang',
        'astro-months', 'astro-interpretation', 'astro-ai-evidence', 'astrology-interpretation-guide', 'reading-report')],
]
if sky_root := os.environ.get('CMS_TEST_SPATIAL_SKY_ROOT'):
    library = Path(sky_root) / 'vendor/astronomy-php/library'
    VEDA.extend(('python3', 'astro-horary-standalone.py', str(library), method)
                for method in ('natal', 'horary', 'prashna', 'jyotish'))
SUITES = {'core': CORE, 'spatial': SPATIAL, 'veda': VEDA}
if len(sys.argv) != 2 or sys.argv[1] not in SUITES:
    raise SystemExit('Specify core, spatial or veda')
suite = SUITES[sys.argv[1]]
failed = []
for interpreter, path, *args in suite:
    flags = ['-B'] if interpreter == 'python3' else ['-d', 'error_reporting=-1'] if interpreter == 'php' else []
    print('NATIVE_CASE=' + path, flush=True)
    code = subprocess.run([interpreter, *flags, str(ROOT / 'tests' / path), *args], cwd=ROOT).returncode
    if code:
        failed.append((path, code))
print(f'NATIVE_MATRIX={sys.argv[1]} checks={len(suite)} failed={failed}', flush=True)
raise SystemExit(1 if failed else 0)
