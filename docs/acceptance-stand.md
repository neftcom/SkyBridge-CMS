# Isolated acceptance stand

Use a new checkout of the exact source SHA under a non-root test account, outside every live site. A passing receipt applies only to its SHA and build. Never run destructive fixtures on production or weaken the gate to obtain a pass.

For the dedicated Veda test site, use the [release operator and SSH reconnect procedure](veda/test-installation.md). That procedure runs server qualification before replacing the site. The steps below describe a general isolated acceptance stand.

## Prepare a clean candidate

```sh
CANDIDATE_SHA=FULL_CANDIDATE_SHA
git init -q
git fetch --no-tags https://github.com/neftcom/SkyBridge-CMS.git "$CANDIDATE_SHA"
git checkout --detach FETCH_HEAD
test "$(git rev-parse HEAD)" = "$CANDIDATE_SHA"
python3 -B system/cli/package-site.py . --tree
```

The native update rehearsal reads the historical schema-69 tree from Git. The fetch above includes its history. The Veda test installer instead fetches the two required snapshots.

The destination must be a new empty directory. Reuse an installed runtime only after verifying `php --ini`, `php -v`, PDO SQLite, Python SQLite, Node and Chromium. On a dedicated test stand use a non-root acceptance account; example local PHP prefix `/opt/skybridge-cms/php-8.4.28/bin`, Python `/opt/skybridge-cms/acceptance-tools/playwright-1.65.3/bin/python` and SQLite library `/opt/skybridge-cms/sqlite-3.54.1/lib`; confirm paths and access rather than assuming them elsewhere. Add the actual Node >=22 binary directory to PATH. `CMS_TEST_CHROMIUM=managed` selects the Playwright browser; an absolute Chromium path can also be used. Do not run Chromium as root.

## Development gate

Run as the acceptance account with an existing parent directory and a new output directory outside the source tree. With a verified private SQLite library, select it only for these processes:

```sh
export PATH="/opt/skybridge-cms/php-8.4.28/bin:$PATH"
export CMS_TEST_CHROMIUM=managed
export CMS_TEST_SQLITE_LIB_DIR=/opt/skybridge-cms/sqlite-3.54.1/lib
export LD_LIBRARY_PATH="$CMS_TEST_SQLITE_LIB_DIR"
PY=/opt/skybridge-cms/acceptance-tools/playwright-1.65.3/bin/python
php system/cli/runtime-check.php --release
"$PY" -B docs/tools/acceptance-runtime.py check
"$PY" -B tests/browser_runtime.py
"$PY" -B docs/tools/run-native-gate.py --sha "$(git rev-parse HEAD)" --output "$HOME/cms-new-result"
```

For an already appropriate system SQLite, omit the private library exports. Python SQLite is checked independently of PDO. The launcher checks the clean tree and exact SHA and produces `gate.log`, `report.json` and `receipt.json` with source SHA/build/exit/log and report SHA-256. For a detached systemd unit use the same HOME, PATH and environment and execute the Python launcher directly as the acceptance account. Do not interpret absence of a final receipt or an active service as success. Store receipts and complete reports outside Git. A nonzero exit, missing/conflicting receipt or mandatory FAIL/BLOCKED/NOT_RUN leaves acceptance open.

## Runtime provisioning when required

Use an isolated machine with compiler, make, pkg-config, bison, re2c, development libraries for libxml2, zlib, cURL/TLS, libzip, ICU, PNG/JPEG/WebP, Python with tarfile.data_filter, Node and pdftotext. For Debian/Ubuntu these include build-essential, libxml2-dev, zlib1g-dev, libcurl4-openssl-dev, libzip-dev, libicu-dev, libpng-dev, libjpeg-dev, libwebp-dev and libsodium-dev. Sodium is required by the signed-checkpoint tests. OpenSSL CLI remains the external update-signing tool. The independent clean build disables mbregex (Oniguruma). Use Node.js >=22 and the dedicated account's existing Playwright Chromium cache or an explicit reviewed Chromium executable. The pinned inputs of `docs/tools/acceptance-runtime.py build` are:

| Official archive | Digest |
|---|---|
| php-8.4.28.tar.xz | SHA-256 `0c8ec360e5dd8154f270b2fd50cd44ecc824e6ee39c85f911312b80d4daecd72` |
| sqlite-autoconf-3540100.tar.gz | SHA3-256 `b6ced585c750916b1052667239a12c25a7ff34e7f06e1e6e01ecb0427657d9c4` |

Obtain archives from [PHP](https://www.php.net/releases/8_4_28.php) and [SQLite](https://sqlite.org/download.html), verify against the tool's pinned digests, then use a new private work directory:

```sh
python3 -B docs/tools/acceptance-runtime.py build --archives "$HOME/cms-source-archives" --work "$HOME/cms-acceptance-build"
python3 -B docs/tools/acceptance-runtime.py check --prefix "$HOME/cms-acceptance-build/runtime"
```

Never replace the system library or compile as root. A source build or environment check is not site acceptance.

## Release gate

Run `docs/tools/acceptance-runtime.py run --browser --https-origin HTTPS_TEST_ORIGIN --report NEW_REPORT` with a dedicated initialized HTTPS site and no `--development`; add `--prefix` only for an explicitly selected built runtime. Verify actual HTTPS, authorized forms, login/factor/CSRF, ACL revocation, every template/profile, media, native SQL, performance, backups, package installation and signed update recovery. Independently exercise live providers, actual vendor editors and external integrations with authorized test credentials. Unit and browser fixtures are not a substitute for these scenarios. For a compact candidate, test the resulting actual tree (not a different source). Prepare an empty private destination outside the checkout, then run:

```sh
python3 -B docs/tools/production-build.py /private/new-candidate
cd /private/new-candidate/candidate
python3 -B docs/tools/acceptance-runtime.py run --development --browser --report /private/new-candidate-result.json
```

This compact development check is not release acceptance; repeat the required release profile on the distributed candidate. Record its exact bundle SHA-256 and environment. Use the release checks and the [version policy](versioning.md) before publishing.


## Portable database fixture

Run with the exact native PHP/PDO and SQLite target used by the acceptance
stand. This test creates in-memory SQLite references only; it does not
connect to the installed site:

```sh
php tests/database-portable-data.php
```

For both directions, provision a disposable local PostgreSQL 16+ database
named `cms_adapter_fixture` owned by a restricted non-superuser peer login
using the procedure in `.github/workflows/postgresql-adapter.yml`.
Use the same PHP executable with both PDO_SQLITE and PDO_PGSQL enabled,
and set CMS_TEST_PG_SOCKET, CMS_TEST_PG_PORT and CMS_TEST_PG_USER. With no
other sessions connected, run:

```sh
php tests/database-portable-data.php --postgresql
```

The test creates its own schema, closes database admission during the
transfer, verifies checksums, rollback and source floors, and removes only
its disposable schema on exit. It also checks the exhaustive logical
inventory, complete persistent-table export parity, generated/history
columns, omitted credentials/receipts, file versions and grants, rejected
unsettled jobs and complete checkpoint-only restoration. Full fixtures
exercise deferred cycles, retained deleted file nodes, historic deleted
actors and old revisions, seeded roles, publication identities, reply
high water and revoked paid uses. Verify that invalid foreign keys,
incorrect balances and corrupted payloads roll back rows, counters and
reviewed trigger/constraint changes; reject used targets and verify deleted high-water IDs survive both
transfer directions for workspace grants and all seven library identities. The same test checks
private checkpoint publication, non-replacement, file permissions,
symlinks, altered bytes and independently retained digest. Streamed ZIP
qualification uses native keyset pages of one/two rows, exact table parity
against the synthetic reference, a multi-chunk file, identical member
receipts on both engines, refused ordinary backup import, staging/row
resource budgets and independent archive SHA-256. Streamed restore
qualification includes direct ZIP imports on both engines, exact ordered
member receipt readback, preserved deleted identity floors, refused used
targets, budget checks and rollback of synthetic invalid foreign keys,
paid balances and file content even when the member checksum matches.
All rows remain in the database or the bounded reader, not a whole-archive
array in the importer. Verify reconstructed current module schema and
migration rows, exact target-native table/index/trigger ownership receipts, core
SQLite user_version, matching logical receipt digests on both backends,
refused repeated reconstruction, rollback of tampered/missing ownership
receipts and no lifecycle rows after failed import. Check ordinary SQLite lifecycle and the restricted PostgreSQL runtime scope. Production PostgreSQL lifecycle remains unresolved.
The signed-checkpoint regression creates a private disk-backed SQLite
source with ordinary core/module schema preparation and the existing
sanitized physical snapshot service. It checks read-only source admission,
exact snapshot bytes, ordinary module receipts, removed credentials,
durable counters, signed archive publication, independent key/context
validation, invalid target and altered bytes. The dual-backend run also
restores that disk-source archive to a disposable native PostgreSQL
candidate and signs the reverse transfer. No actual user database or
credentials are used. These fixtures are not a production-scale benchmark. A pass qualifies only the isolated logical reconstruction
fixture, not installation, production backup retention, authenticated
migration checkpoints, lifecycle receipt rebuilding or full-site recovery. The native common-core workflow runs this test with
both drivers and the pinned SQLite runtime; the separate PostgreSQL
lifecycle workflow is not evidence of the cross-engine transfer.

## Continuous data and site qualification

Every development package must recheck the affected D01–D16 and U1–U6
contracts against the actual installed-candidate data paths, not only
format fixtures. Resolve discovered defects in the same approach when
possible; retain unresolved entries in the issue tracker or exact-source qualification record. Run
native core installation/recovery, module lifecycle and data regressions
alongside new work. Verify the exact manifest SHA, not a moving branch.

Run the shared native content-read regression with the pinned runtime:

```sh
php tests/database-content-read.php
php tests/database-content-read.php --postgresql
```

The PostgreSQL run requires the existing disposable local owner fixture
and its explicitly provisioned environment. It never uses live data.
Check identical visible identities, translated title and pinned order,
detail/neighbor reads, typed values, discussion ancestry, exact totals,
revocation and rollback. Recheck query-count/plan/VM budgets on the native
runtime; no claimed improvement without an actual measurement. Retain
separate evidence for a real initialized HTTPS site, authenticated browser
flows and production mixed-load acceptance. A failed or not-run gate
must remain explicit.

The continuous native content-read gate also invokes the shared material
mutation regression. Keep the catalogue query-budget gate, native
material writer batch gate and value projection gate in the exact-source
qualification. Verify referenced-option rollback, no-op writes, all-selected
revision preflight, exact membership deltas and history/event counts,
and direct/pinned placement reference protection on both engines.

## Dedicated server regression run

From a clean checkout of the exact candidate under the existing non-root acceptance account, use `bash docs/tools/server-qualification.sh SHA PREVIOUS_SHA NEW_PRIVATE_RESULTS_DIR`. The results directory must already exist, be owned by that account and be outside the source checkout. The runner searches existing private PHP/SQLite, Node >=22 and the account's existing Playwright Chromium cache. The server runner never compiles or downloads runtimes and rejects the old BUILD_RUNTIME/INSTALL_BROWSER flags. Prepare a persistent runtime or browser separately only when a prerequisite is actually missing. The explicit `acceptance-runtime.py build` command remains for independent clean CI qualification. Use a new directory each time. Failed prerequisites block the complete browser gate and do not become PASS; the other independent cases retain their logs. Never point the runner at a deployed site.

If an installed compatible PHP lacks Sodium, use `bash docs/tools/provision-sodium-extension.sh /path/to/verified/php-8.4.28.tar.xz` as the dedicated acceptance account. It uses the installed PHP's matching phpize and php-config and an existing checksum-pinned source archive, builds only ext/sodium, verifies the module with the signed-evidence regression, and stores the shared module under the account's `.local/lib/skybridge-cms/php-8.4.28/`. The runner loads it using an additional per-run ini directory without editing installed PHP configuration. Existing working modules are reused. Provisioning failures block signed tests; no silent fallback to a weaker verifier.

## Dedicated test-site visualizer update

The operator helper `bash docs/tools/managed-test-visualizer-update.sh SOURCE_SHA SITE PHP FPM FPM_CONF FPM_UNIT WEB_USER BASELINE_ZIP BASELINE_SHA256 VENDOR_LOCK_SHA256 WORK --writers-paused` is for an explicitly reviewed, root-owned checkout of a development candidate and an unenrolled, dedicated SQLite test site. `WORK` is an existing new private directory (mode 0700) outside the source and live site. The operator supplies the independently known baseline archive digest and approved vendor lock digest. Stop external writers before invoking it. Node.js 22 or newer must be available on PATH on the test host; the helper refuses an older Node.js before preparing PHP-FPM configuration. A failed preflight or qualification must be retried with a fresh private WORK directory, without changing the published ZIP. The helper verifies the exact source, runs native scene and locale checks, constructs a folder package, and invokes the existing managed code transaction with its independent database checkpoint. It then invokes the existing managed browser-set switch and verifies the exact-build receipt under the site's PHP user. The dedicated `[cms]` FPM pool is admitted only after that check; the prior configuration is retained, and errors do not erase pending transaction journals. Code and browser-set switches are separate transactions, not a single cross-resource atomic commit; an error after the code switch requires inspection of the retained work directory and journal before any retry. The helper does not publish an unsigned candidate to the signed channel, enroll a deployment, or grant access to new data sources. Final acceptance still requires the live HTTPS workspace and actual browser tests.

The independent Veda browser gate exercises both calculated spatial scenes and the original geographic preview with real staged vendor assets. It verifies the local map texture's land/ocean pixels, the hidden fallback marker after 3D startup, preserved hiding on coordinate edits, collapsed technical information and the geographic fallback when the native renderer is unavailable. These isolated browser checks use synthetic locations and do not send user data to external services. The GitHub workflow provisions the pinned Playwright test environment only in CI, not on the deployed CMS.

### Dated sky reference qualification

The synthetic observation fixture exercises real date-dependent reference
rings through the pinned Astronomy provider. Keep optional provider bytes
out of the clean distribution, and never load them from an unverified ZIP.
Prepare a separate test copy using a locally reviewed source directory:

```sh
python3 -B docs/tools/prepare-sky-test-tree.py --output /private/new-sky-test-tree --provider /private/reviewed-astronomy-source
export CMS_TEST_SPATIAL_SKY_ROOT=/private/new-sky-test-tree
php tests/visualizer-spatial-sky.php
```

CI uses the explicit `--fetch` mode to fetch only the recorded upstream
commit, then verifies every pinned byte with the existing provider staging
tool. The fixture delegates only in CLI tests, checks matching source/build,
and executes actual dated transformations. The original source remains
clean. The test copy is disposable and must not be used as a distribution
or live deployment. Provider precision, license release approval and
production admission remain independent. Missing or invalid provider bytes
fail qualification, never substitute synthetic physical reference circles.

### Reference-sky qualification and managed test deployment

The isolated pinned-provider tree must also pass `php tests/veda-sky-reference.php --provider`. It exercises all ten bodies, real dated reference circles and thematic layers on the mathematical WGS84 reference surface without a DEM. The dedicated unenrolled test-site helper runs this gate before changing the site. With the dedicated FPM service stopped it uses `managed-test-astro-provider.py` and the existing registered vendor transaction to install an exact pinned test tree only if absent. Existing installations are verified and never overwritten by this path. The provider pin digest is printed as the recovery key; interrupted switches retain the normal private vendor journal. After restarting FPM the helper executes an actual ten-body ephemeris sample as the site user and does not report `TEST_UPDATE=PASS` if that calculation fails. This CLI check does not certify FPM or authenticated browser execution. The candidate remains test-only, not a public release or signed-channel admission.
