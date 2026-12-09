# Common CMS development

Use operational experience as design input, not as imported source code or a
second runtime. The common API, ACL, database, history, file storage, scheduler
and module contracts remain authoritative. Do not change thematic packages,
spatial/calculation blocks, their presentation, or the main branch in this
work stream.

## File and reference audit

The existing file manager scans references, historical records and deployed
sources. Its report is advisory, including digest-equivalent file groups,
missing references, candidates without observed references and scan errors.
The diagnostics monitor exposes a manual file audit; it calls that same
scanner under the backup gate. CLI: `php system/cli/diagnostics.php media-audit`.
A busy or missing database and incomplete scans are unavailable, never healthy.
The snapshot stores only file count, byte count, referenced count, candidate
count, duplicate-group count, missing-reference count and scan-error count.
No path, digest, text or file bytes are passed to AI. The existing owner-granted
health-analysis task can review these aggregate facts. It cannot grant deletion
permission. All mutations must use the live file manager transaction and
reference checks. No periodic audit or cleanup is enabled by this change.

## Administrative session revocation

The access settings offer a POST/CSRF-protected sign-out of all administrator
sessions, with current-password reauthentication and the existing rate-limit
mechanism. The protected PHP session directory contains a random generation
marker. Login binds the session to it; authorization checks it against the
current marker. Rotation is atomic and compares the expected generation under
one lock. Missing, malformed or linked markers and pre-upgrade sessions fail
closed. A fresh login initializes missing state with a new random generation.
Portable backups do not carry the transient PHP session generation. Ordinary
user and device grants are unchanged. Already admitted requests are not
cancelled. Existing administrators must log in once after applying this code.

## WebMCP and browser security

WebMCP is a browser-side tool interface, not a server MCP transport or an
alternate CMS search. The opt-in neutral-theme search pilot registers
`cms_public_search` only on the canonical HTTPS origin and only with a
supported browser. Set `CMS_WEBMCP_PUBLIC=1` in the site PHP environment to
enable the pilot; absent or other values leave it disabled. It calls the
existing anonymous `/api/v1/search` operation with no credentials, a bounded
page, fixed response fields, no redirects and no write access. Search
results are untrusted text. Normal search works without WebMCP. The shared
asset is served only through the exact public asset alias; the thematic
templates are unchanged. Tool title follows CMS locale; descriptions are
currently English. Verify real browser registration and a live anonymous
search before enabling on a public site. The full optional WebMCP module,
admin settings, localized tool descriptions and reviewed tool catalog remain
to be developed. Use current document.modelContext, with legacy navigator
fallback; do not assume the evolving browser API is supported everywhere.

CSP and Trusted Types are qualified separately from static syntax checks.
The shared `system/core/browser-security.php` helper defines an optional
candidate script and Trusted Types profile. Set the site PHP environment
`CMS_BROWSER_SECURITY_REPORT_ONLY` to `public` (neutral theme),
`admin` (authenticated common admin layout), or `both`; all other values
leave the candidate disabled. Only the canonical HTTPS origin is admitted.
The helper appends a Report-Only HTTP header, never replacing enforcement or
other policies. No reporting endpoint is configured yet: this stage is for
header observations and controlled browser probes, not collection of visitor
reports. Diagnostics distinguishes Trusted Types declarations in enforced
versus report-only headers and exports only typed observations; header
presence is not proof of actual enforcement. A future bounded collector
must not retain raw bodies, source samples, credential-bearing URLs or
user content. Use existing diagnostics history and AI analysis for aggregate
observations. The probe fixture covers off/report-only/enforced behavior;
verify this and the real installation's editors, HTTP headers, modules and
templates before enabling even the pilot on a public installation. No
permissive default Trusted Types policy, no broad unsafe-inline/eval
allowances to hide failures. Strict enforcement is not enabled by this code.
Permissions Policy must be based on reviewed capabilities, not a global
exception for one module. SRI applies to suitable fixed external resources;
track third-party provenance, licenses and SBOM through the vendor registry.
Qualify web-server compression of public resources and anonymous responses
separately; do not enable blanket compression of secret-bearing responses.
Do not modify thematic packages to force admission.

## Remaining common requirements

- Files: extend reviewed reference/duplicate workflows, reversible trash and
  recovery receipts; never infer that absent public links permit destruction.
- Documents: provider-neutral extraction of text, images, tables and structure;
  use the existing content-import draft receipt and file revision identity.
  Explicit review and edit before publishing. Preserve originals by policy.
- AI: capability-specific model routing, consent for external data transfer,
  common scheduler, budget/usage receipts, scoped tool authorization and
  retained results; no duplicated provider connections.
- Security: extend CSP/Trusted Types observations, typed events and actionable
  diagnostics; no automatic repairs.
- Presentation: shared responsive tables, filters, bulk action conventions,
  centrally registered local fonts; all six languages and theme contracts.
- Discovery: existing Sitemap/IndexNow and diagnostic crawl; reviewed page and
  site SEO suggestions, no new search index or automatic publication.
- Export: separate deployable sources, configuration, content and private data;
  explicit allowlists and secret exclusion, portable backup/restore unchanged.
- Qualification: focused contract tests and browser/runtime checks on a real
  installation; SQLite and PostgreSQL qualification separately, with the
  existing production admission policy intact.
