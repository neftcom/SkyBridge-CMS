# Runtime dependencies

Core PHP 8.4, qualification PHP 8.4.28+ in the 8.4 branch. SQLite 3.54.1+ must be the actual library used by PDO; the sqlite3 shell version does not prove that. The application uses its own core and standard PHP extensions, not a mandatory application framework. PostgreSQL 16+ and PDO_PGSQL are used only for the separate connection-development candidate. They are not required for SQLite sites and do not yet enable PostgreSQL installation. See [database subsystem](database-scaling.md).

| Scope | Dependencies | Purpose |
|---|---|---|
| Core | ctype, fileinfo, filter, hash, iconv, json, pdo, pdo_sqlite, session, zlib | Typed data, MIME, SQLite, sessions and positional dictionaries |
| Editing and import | dom, libxml | HTML/XML validation and feeds; changed HTML is refused without validator |
| Archives | zip | ZIP packaging, backup and maintenance; unpacked core does not need ZIP to render |
| Images | gd, exif, WebP | Verified derivatives and orientation; original and ACL remain authoritative |
| Network | curl with HTTPS | AI, delivery, indexing, updates and diagnostics |
| Unicode | mbstring, intl (ICU) | Canonical normalization and full Unicode case folding for shared search |
| Migration recovery | sqlite3, SQLite3::backup | Independent snapshot recovery for the removable installer |
| PDF indexing | proc_open and pdftotext in CLI | Derived search index, not required for ordinary page display |
| Acceptance | Python with SQLite 3.54.1+, Node.js >=22, PCNTL, Playwright and Chromium, build tools if required | Real native/browser tests, not runtime requirements |
| Hosting | Apache HTTPS, certificate, trusted CA, configured mail if used | Actual site and external delivery |

The core Network Connections section configures outbound proxy profiles for Telegram, MAX and reviewed built-in AI providers. Actual HTTP CONNECT, HTTPS proxy and SOCKS5 capabilities depend on the linked PHP/libcurl build. Unsupported configured modes fail closed. Configure VPN interfaces/tunnels outside CMS; direct mode uses the server route and suppresses libcurl application proxy inheritance. Do not disable TLS or public DNS pinning. Test the actual PHP worker, including inbound webhook reachability separately. The owner probe requires no provider token and cannot establish authenticated API availability.

DOM is the XML parser; no required SimpleXML or PHP OpenSSL extension. libcurl and the web server still need functioning TLS. The release-signing/update-agent tooling uses a separate OpenSSL CLI with Ed25519 support. The minimum core runtime is not proof of all optional functions. `php system/cli/runtime-check.php` checks core; `--full` requires feature extensions; `--release` additionally requires the qualification PHP version. JSON includes `profile`, `ready`, `core_ready`, `full_ready`, `release_ready`, `unavailable_features` and scoped checks. Missing optional features are warnings for core and errors for full/release. Do not silently drop data, bypass validation or claim delivery when an extension is unavailable.

See [acceptance-stand.md](acceptance-stand.md) for native qualification. Use the same binary/library paths for preflight and execution; do not replace verified system components without a demonstrated need.

## Optional browser diagnostic evidence

Run Lighthouse or PageSpeed Insights on an independently secured browser/measurement host; the CMS never launches a browser from an HTTP request. Save the original JSON and, as the deployment owner, run `php system/cli/diagnostics.php browser-import CRAWL_SNAPSHOT TRUSTED_JSON`. The selected public page and final URL must occur in that crawl. The private immutable history stores only typed metrics, report time and selected public URLs, not screenshots, traces, audit text or arbitrary payloads. Laboratory LCP/CLS/TBT and field p75 LCP/CLS/INP are separate; URL-level and origin-level field data are separate. Missing metrics are unavailable, and a Lighthouse policy audit is not proof of CSP or Trusted Types enforcement. Owner imports are not cryptographically attested or automatically collected. WebMCP is not established by this import. The timestamp is the Lighthouse report fetch time, not the date of individual field measurements.

Browser import accepts an optional final language code (`ru`, `en`, `de`, `fr`, `it`, `be`); without it, the configured default is used. The independently granted `diagnostics/translate-import` AI task uses the existing central AI profile and master switch. It translates only the CMS-owned English dictionary of known metrics and audit descriptions, never raw report prose, URL, numeric evidence or secrets. The private cache is keyed by language and dictionary revision, so subsequent imports reuse it. The history page can request a translation for its UI language using the owner-only POST action; ordinary viewing and downloads use cached text or the English source without external requests. AI errors do not roll back import. Audit scores are stored under stable IDs, and the translation is a separate presentation layer.


Automatic PageSpeed collection is opt-in per site origin, using the common CLI scheduler and a fixed HTTPS endpoint without an API key. Only eligible, query-free catalogue pages are sent; known rate limits pause the cursor and interrupted requests are recorded without uncertain replay. Provider access and field-data availability must be qualified on the deployment. The isolated browser collector `python3 -B system/cli/browser-diagnostics.py URL --isolated-network --device desktop` requires Python Playwright, a matching Chromium build, a dedicated non-root browser host, and independently enforced egress restrictions. Save its JSON and import it using the same browser-import CLI. CSP inline execution, Trusted Types string-sink behavior, ambient policy violations and WebMCP API presence are separate observations; the collector does not certify every policy directive or a complete WebMCP tool lifecycle. A restricted browser run can block resources, so navigation timing is not equivalent to unrestricted field performance.

Unicode search, editorial title matching and library index creation require both extensions. No reduced case-folding fallback is used. A worker with a different PHP/ICU/PCRE signature must not read old library postings as if current; rebuild the derived library index under the owner workflow after upgrading. Install ICU development libraries for the offline acceptance runtime builder; verify the actual web and CLI runtimes.
