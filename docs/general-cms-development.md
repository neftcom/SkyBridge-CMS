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
