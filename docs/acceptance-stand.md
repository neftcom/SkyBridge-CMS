# Isolated acceptance stand

Use a new checkout of the exact source SHA under a non-root test account, outside every live site. A passing receipt applies only to its SHA and build. Never run destructive fixtures on production or weaken the gate to obtain a pass.

## Prepare a clean candidate

```sh
CANDIDATE_SHA=FULL_CANDIDATE_SHA
git init -q
git fetch --depth=1 https://github.com/neftcom/SkyBridge-CMS.git "$CANDIDATE_SHA"
git checkout --detach FETCH_HEAD
test "$(git rev-parse HEAD)" = "$CANDIDATE_SHA"
python3 -B system/cli/package-site.py . --tree
```

The destination must be a new empty directory. Reuse an installed runtime only after verifying `php --ini`, `php -v`, PDO SQLite, Python SQLite, Node and Chromium. On the trunk-twin stand use the `cms-acceptance` account with the installed private PHP prefix `/opt/skybridge-cms/php-8.4.28/bin`, Python `/opt/skybridge-cms/acceptance-tools/playwright-1.65.3/bin/python` and SQLite library `/opt/skybridge-cms/sqlite-3.54.1/lib`; confirm paths and access rather than assuming them elsewhere. Add the actual Node >=22 binary directory to PATH. `CMS_TEST_CHROMIUM=managed` selects the Playwright browser; an absolute Chromium path can also be used. Do not run Chromium as root.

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

Use an isolated machine with compiler, make, pkg-config, bison, re2c, development libraries for libxml2, zlib, cURL/TLS, libzip, oniguruma, PNG/JPEG/WebP, Python with tarfile.data_filter, Node and pdftotext. For Debian/Ubuntu these include build-essential, libxml2-dev, zlib1g-dev, libcurl4-openssl-dev, libzip-dev, libonig-dev, libpng-dev, libjpeg-dev and libwebp-dev. The pinned inputs of `docs/tools/acceptance-runtime.py build` are:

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
