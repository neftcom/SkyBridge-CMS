"""Offline acceptance gate. Run from a complete checkout, never the production document root."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--load', action='store_true')
parser.add_argument('--release', action='store_true', help='Require verified clean tree and all media dependencies')
args = parser.parse_args()
php = shutil.which('php')
node = shutil.which('node')
if not php or not node:
    raise SystemExit('Required: PHP CLI and Node.js')
env = {key: value for key, value in os.environ.items() if not key.startswith('SPS_')}
def run(command, **kw):
    print('>', ' '.join(str(x) for x in command), flush=True)
    subprocess.run(command, cwd=root, env=env, check=True, **kw)

# Release validation must not silently skip actual image generation or PDF extraction.
if args.release:
    run([php,'system/cli/runtime-check.php','--release'])
    run([sys.executable,'system/cli/package-site.py',str(root),'--tree'])

# Syntax checks do not execute the PHP files.
php_files = [root/'index.php']
for folder in ('system', 'modules', 'templates', 'vid', 'tests'):
    php_files.extend(p for p in (root/folder).rglob('*') if p.is_file() and
                     (p.suffix == '.php' or (folder=='system' and p.suffix=='.dat')))
for p in php_files:
    # PHP 8.4 reports some incompatible declarations as deprecations even
    # when lint exits successfully. Treat every diagnostic as a failure.
    result = subprocess.run([php,'-d','error_reporting=-1','-d','display_errors=stderr',
                             '-d','log_errors=0','-l',str(p.relative_to(root))],
                            cwd=root,env=env,capture_output=True,text=True)
    if result.returncode or result.stderr.strip() or not result.stdout.startswith('No syntax errors detected in '):
        raise SystemExit(f'PHP lint failed: {p.relative_to(root)}\n{result.stdout}{result.stderr}')
js = [p for folder in ('modules','templates','vid') for p in (root/folder).rglob('*.js') if p.is_file()]
for p in js:
    run([node,'--input-type=module','--check'],input=p.read_bytes(),stdout=subprocess.DEVNULL)
for p in (root/'tests').glob('*.py'):
    compile(p.read_text(encoding='utf-8'), str(p), 'exec')
print('Syntax checks:', len(php_files), 'PHP;', len(js), 'JavaScript', flush=True)
run([php,'-d','error_reporting=-1','tests/runtime-check.php'])
run([php,'-d','error_reporting=-1','tests/record-core.php'])
run([sys.executable,'tests/release-package.py'])
run([php,'tests/backup-validation.php'])
run([php,'tests/media-access.php'])
run([php,'tests/media-usage-trash.php'])
run([php,'tests/image-variants.php'])
run([php,'tests/media-variants-delivery.php'])
run([php,'tests/editor-media.php'])
run([node,'tests/editor-media-client.mjs'])
run([php,'tests/news-media-names.php'])
run([php,'tests/jobs-topics.php'])
run([php,'tests/admin-actions.php'])
run([php,'tests/admin-module-tabs.php'])
run([php,'tests/module-operations.php'])
run([php,'tests/module-groups.php'])
run([php,'tests/bot-assistant.php'])
run([php,'tests/bot-network.php'])
run([php,'tests/admin-row-mutations.php'])
run([php,'tests/admin-settings-security.php'])
run([php,'tests/site-templates.php'])
run([php,'tests/base-minimal.php'])
run([php,'tests/admin-recovery.php'])
run([php,'tests/ai-profiles.php'])
run([php,'tests/admin-presets.php'])
run([node,'tests/preset-picker.mjs'])
run([php,'tests/competencies.php'])
run([php,'tests/publication-visibility.php'])
run([php,'tests/publication-output.php'])
run([php,'tests/editor-revision.php'])
run([php,'tests/admin-publication-records.php'])
run([php,'tests/admin-storage.php'])
run([php,'tests/media-admin.php'])
run([node,'tests/file-picker-path.mjs'])
run([php,'tests/event-history.php'])
run([php,'tests/editor-drafts.php'])
run([node,'tests/editor-guard.mjs'])
run([node,'tests/editor-preview.mjs'])
run([php,'tests/editor-preview.php'])
run([node,'tests/public-reading.mjs'])
run([php,'tests/page-composition.php'])
run([php,'tests/page-routes.php'])
run([php,'-d','error_reporting=-1','tests/request-core.php'])
run([php,'tests/admin-page-list.php'])
run([php,'tests/tab-identity.php'])
run([php,'tests/public-search.php'])
run([php,'tests/review-selection.php'])
run([php,'tests/publication-covers.php'])
run([php,'tests/cover-consistency.php'])
run([node,'tests/cover-preview.mjs'])
run([php,'tests/news-covers.php'])
run([php,'tests/scientific-covers.php'])
run([php,'tests/publication-illustrations.php'])
run([php,'tests/digest-queue-order.php'])
run([php,'tests/digest-queue-state.php'])
run([php,'tests/digest-search-policy.php'])
run([php,'tests/digest-relevance.php'])
run([php,'tests/digest-fetch-diagnostics.php'])
run([node,'tests/digest-queue-refresh.mjs'])
run([php,'tests/admin-theme-snippets.php'])
run([php,'tests/admin-news-tabs.php'])
run([php,'tests/publication-links.php'])
run([php,'tests/digest-source-catalog.php'])
run([php,'tests/digest-page-feed.php'])
run([php,'tests/digest-source-adapters.php'])
run([php,'tests/digest-source-network.php'])
run([php,'tests/digest-source-revisions.php'])
run([php,'tests/home-hero.php'])
run([sys.executable,'tests/news-media-migration.py'])
required = ['dom','curl','simplexml','zip','fileinfo']
extensions = subprocess.check_output([php,'-r','echo implode(",",array_map("strtolower",get_loaded_extensions()));'],env=env,text=True).split(',')
missing = sorted(set(required)-set(extensions))
if missing:
    raise SystemExit('BLOCKED: missing PHP extensions: '+', '.join(missing))
for name in ('publication','editorial','article-format','ai-prompts','admin-ai','digest-sources','manual-news','modules','maintenance','backup-archive'):
    run([php, 'tests/'+name+'.php'])
for name in ('layout-audit','storage-migration','panel-workflows','compact-pages'):
    run([sys.executable, 'tests/'+name+'.py'])
run([sys.executable,'tests/public-site.py','--require-downloads'])
if args.load:
    run([sys.executable,'tests/load-public.py',str(root),php])
print('PASS: offline acceptance completed; live providers and production web-server still require verification.')
