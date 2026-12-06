# Runtime dependencies

Core PHP 8.4, qualification PHP 8.4.28+ in the 8.4 branch. SQLite 3.54.1+ must be the actual library used by PDO; the sqlite3 shell version does not prove that. The application uses its own core and standard PHP extensions, not a mandatory application framework.

| Scope | Dependencies | Purpose |
|---|---|---|
| Core | ctype, fileinfo, filter, hash, iconv, json, pdo, pdo_sqlite, session, zlib | Typed data, MIME, SQLite, sessions and positional dictionaries |
| Editing and import | dom, libxml | HTML/XML validation and feeds; changed HTML is refused without validator |
| Archives | zip | ZIP packaging, backup and maintenance; unpacked core does not need ZIP to render |
| Images | gd, exif, WebP | Verified derivatives and orientation; original and ACL remain authoritative |
| Network | curl with HTTPS | AI, delivery, indexing, updates and diagnostics |
| Unicode | mbstring | Full Unicode processing and search |
| Migration recovery | sqlite3, SQLite3::backup | Independent snapshot recovery for the removable installer |
| PDF indexing | proc_open and pdftotext in CLI | Derived search index, not required for ordinary page display |
| Acceptance | Python with SQLite 3.54.1+, Node.js >=22, PCNTL, Playwright and Chromium, build tools if required | Real native/browser tests, not runtime requirements |
| Hosting | Apache HTTPS, certificate, trusted CA, configured mail if used | Actual site and external delivery |

DOM is the XML parser; no required SimpleXML or PHP OpenSSL extension. libcurl and the web server still need functioning TLS. The release-signing/update-agent tooling uses a separate OpenSSL CLI with Ed25519 support. The minimum core runtime is not proof of all optional functions. `php system/cli/runtime-check.php` checks core; `--full` requires feature extensions; `--release` additionally requires the qualification PHP version. JSON includes `profile`, `ready`, `core_ready`, `full_ready`, `release_ready`, `unavailable_features` and scoped checks. Missing optional features are warnings for core and errors for full/release. Do not silently drop data, bypass validation or claim delivery when an extension is unavailable.

See [acceptance-stand.md](acceptance-stand.md) for native qualification. Use the same binary/library paths for preflight and execution; do not replace verified system components without a demonstrated need.
