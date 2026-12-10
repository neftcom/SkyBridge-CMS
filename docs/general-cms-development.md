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
templates are unchanged. The later catalogue stage below adds localized
descriptions and an independently enabled public address tool. Verify real
browser registration and the live anonymous routes before enabling on a
public site. Use current document.modelContext, with legacy navigator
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

## Universal document import

Publications now includes an owner-only document import service registered in
the common core administration catalogue. The publication navigation reads
that catalogue; modules still provide their existing workspace tabs.
Select a managed site file, enabled material type and content language.
The initial adapter supports verified UTF-8 TXT bytes and an existing
revision-keyed PDF search-text derivative; PDF text is flattened and is not
a layout, page, image, table or OCR extraction. The existing CLI indexing
process must have produced the PDF text. Missing or stale text is rejected.

The first interactive projection accepts up to 512 KiB of text and refuses
oversize data rather than truncating it. This is not a stored-file size limit.
Review escaped text before explicitly confirming. A short-lived server-side
ticket binds the owner, origin, selected file version and revision, target
schema revision, language and extraction digest. No text is retained in
the ticket and no provider calls occur. Confirm consumes the ticket and
re-reads the exact current projection in the same transaction as the common
draft and receipt writer. One stable logical file/type pair has one receipt;
changed sources never overwrite existing materials. The original is neither
changed nor automatically attached; retain or attach it explicitly if needed.
Ordinary editor operations handle subsequent editing and publication.
No schema migration is introduced. This is a staged implementation, not
yet production-qualified: full draft-write and HTTP/browser tests require
the target native PDO runtime and DOM support. Structured extraction,
larger document jobs, OCR, image extraction and provider capability routing
remain separate common work.

## Structured PDF page text and document result contract

The common document structure v1 describes ordered pages and ordered typed
blocks. The local PDF adapter uses the existing bounded CLI Poppler process
with page separators and layout text rather than the flattened search
projection. The private derivative uses the same revision-keyed cache,
locking, source verification and pruning mechanisms as the search index,
with a separate processor identity. It never writes original bytes.

Local operator commands:
`php system/cli/search-pdf.php --document <media-id.pdf>` prepares one
explicitly selected managed file, including private material.
`--build-documents` prepares public PDF files using the same anonymous
visibility filter as the existing search build. `--status-documents`,
`--prune-documents` and `--clear-documents` manage only this derivative.
The ordinary search commands and search cache format are unchanged.
There is no scheduled extraction, external transfer or automatic publishing.

The owner import prefers a validated current page derivative and otherwise
uses explicitly labelled flattened search text. The preview lists page
numbers and identifies pages with no extracted text, which may be blank
or contain scans/graphics. All-blank extraction is not imported. The
draft uses ordered escaped text paragraphs, not fabricated tables or
precise layout. The receipt binds the entire canonical structure,
including empty pages, while the stable logical import identity is
unchanged. Interactive limits are 512 pages, 8192 blocks, 512 KiB of text
and 2 MiB of serialized structure; larger inputs need the job workflow.
These are projection budgets, not restrictions on the stored document.

The same versioned schema validates candidate Vision blocks: headings,
paragraphs, rectangular tables, figure captions and explicit uncertainty.
The model supplies blocks only; the trusted caller assigns the page number
and source provenance. The schema does not attest correctness, extract
image files, grant AI consent, or publish anything. Vision output is not
accepted by the existing local PDF draft route. A consent-bound image/page
task, actual provider requests, retained OCR results and larger scheduled
document processing remain next steps.

## Common AI capabilities and Vision adapters

Existing connections, provider settings, transport, task grants and usage
logging remain authoritative. Tasks may declare one `capability` in their
AI manifest; legacy text and the two web tasks retain their previous grant
identity. Capability choices are validated centrally and reviewed at approval
and execution. A module uses the dedicated common entry point; no credentials
or arbitrary provider destination are exposed to it. No implicit profile
fallback. Model discovery verifies the model identifier, not inference quality.

The connection cards list implemented adapter capabilities separately from
connection verification. The first Vision JSON adapters cover the explicitly
reviewed OpenAI GPT-4.1/mini and Claude Sonnet 4.6/Opus 5.5 identifiers. Other
models and custom compatible endpoints do not inherit Vision by name or
protocol. One reviewed image (PNG or JPEG, up to 3 MiB and 4096 pixels per
axis) and task text are mapped to native provider payloads. The caller must
bind exact source revision and user consent through a live guard. The common
transport and per-task grant are checked before and after the call; no
ambiguous POST retry, URL or remote file upload. Model output is untrusted
JSON, and the task owner must validate the result schema before use. The
ordinary text entry point rejects multimodal content. OCR, Files API, ASR,
TTS, embeddings and image generation are recognized but unavailable until
reviewed adapters and execution contracts exist. No document/module task is
automatically granted or switched to Vision. Real provider tests and a
reviewed document-page extraction task with explicit consent are next.

## Consent-bound document page recognition

The Publications workspace now includes `document_vision` (linked from
document import). The existing site-editor package declares the
`document-page-vision` task with the common `vision-json` capability.
The owner must explicitly approve a verified compatible connection; no
new provider, key store, task transport or fallback is introduced.

Select one managed PNG/JPEG image (one scanned page). The prepare action
reads only the exact verified original from the existing media store and
checks the MIME, byte count and image dimensions (3 MiB, 4096 pixels per
axis). It performs no provider request. The owner can inspect the pinned
original through the existing authenticated media-preview endpoint and
sees the selected provider/model. A one-shot session ticket expires after
15 minutes and binds the live source revision, version, SHA-256, owner,
canonical HTTPS origin and AI grant stamp. It does not retain image
bytes, provider credentials or the recognized content.

The second, CSRF-protected POST requires explicit consent to send the
entire selected image, including possible embedded metadata, to that
provider. It consumes the ticket even when recognition fails. The
existing common Vision adapter is called outside DB transactions; source
and authorization are checked before and after the call. A changed file,
permission, model or administrative session invalidates the result.
Previously transmitted bytes cannot be recalled. Output is validated
through document-structure v1, displayed as escaped text and scrollable
tables, and available as JSON for manual inspection. An empty result
does not establish an empty page. No content write, indexing, durable
result storage or publication is performed. Real provider and native
HTTP/browser qualification remain required.

PDF-page raster preparation belongs to a bounded CLI/job adapter rather
than an interactive web process. Durable reviewed recognition receipts,
native OCR adapters, multi-page jobs, extraction of separate images and
editor import of explicitly accepted structured results remain next work.

## Local PDF raster preparation for Vision

The existing document recognition workspace also accepts a managed PDF and
an explicit one-based page number. PNG/JPEG originals remain single-page
inputs. The local operator prepares the exact current PDF page with
`php system/cli/document-raster.php --page <media-id.pdf> <page>` from the
site root, under the site worker account with access to the private
derivative cache. The operator needs the reviewed local Poppler
`pdftoppm` binary and CLI process execution. The original managed version
is verified and materialized through the existing private projection,
which is released after rendering. The fixed argv renderer selects only
one page, preserves proportions, bounds the longest side at 1800 pixels,
the output at 3 MiB and the process at 30 seconds. It shares the bounded
CLI pipe reader with the existing PDF text extractor. This is not a
general PDF parser sandbox or an admission policy for arbitrary executables;
normal hosting isolation and maintained dependencies are required.
Out-of-range pages, damaged or oversized raster results, and stale source
versions cannot produce a ready result.

The new processor is a private revision-keyed derivative in the existing
cache registry; original file bytes are unchanged. Cache lookup validates
the PNG chunk CRCs, dimensions and bounded size and returns the digest of
the exact image. The operator commands `--status`, `--prune` and
`--clear` apply only to PDF raster derivatives; prune uses the existing
current media inventory. A missed cache is not an implicit web process or
an implicit provider call. Raster preparation is not scheduled yet.

The short-lived owner ticket now binds both the original PDF version,
revision, digest and page number and the exact rendered image digest,
byte count and dimensions. The existing authenticated preview endpoint
checks the current ticket, owner, canonical HTTPS origin, grant and
source; it returns only the selected PNG with no-store and nosniff.
The preview selector is a digest of a session-only token, not a transfer
consent or an independent capability. On explicit consent the common
Vision task receives only the reviewed raster, not the original PDF.
A replaced or removed raster, source version, revoked model grant or
owner session invalidates the request/result. The validated structure
keeps the original page number. Previously sent bytes cannot be recalled.
The PDF search cache and ordinary image-file recognition remain
compatible. Old pending recognition tickets must be prepared again.

This package exercises real local rasterization, cache, source and
permission checks with the disposable SQLite test bridge and mock
inference, as well as the existing real Poppler text tests. Native
database, real provider and HTTP/browser qualification remain required.
Multi-page scheduling, durable reviewed recognition results, separate
illustration extraction, additional OCR adapters and reviewed imports
remain next work.

## Private archive of recognized pages

An owner may explicitly choose to retain a successful single-page Vision
candidate when authorizing recognition. Retention is disabled by default.
The site-owned private logical record store is reused rather than creating
an independent file repository or granting the administrative owner an
ordinary account workspace. The canonical JSON candidate contains the
source version, page number, original and raster digests, provider/model,
typed recognition blocks, uncertainty markers and retention timestamp.
It does not contain API credentials, grant stamps or image bytes. Its
SHA-256 is its record identity. An identical immutable record is reused;
changed or conflicting records fail closed. No client-supplied result
is accepted as a fresh inference result.

The existing recognition workspace lists retained records in windows
of 25 with source-name and model display hints. Opening checks ownership,
record identity, size, hash and canonical schema. Historical copies may
be reopened after a source revision, cache cleanup or removal of the AI
connection; opening never calls the provider. They remain unreviewed
editorial candidates, not signed provider attestations, publication
authorization or a guarantee of correct OCR. Retention does not pin the
source file or raster. No automatic import or publication occurs.

Confirmed deletion uses the common write transaction and removes only
the selected private record. The original source is unchanged. Backups
can retain the historical result. The ordinary editorial inventory
excludes private records; the complete database backup/portable store
contains the common record table. No new database table, schema migration,
public endpoint, provider or local data file is required. Native
SQLite/PostgreSQL backup/restore and HTTP/browser qualification remain
required. Failed or uncertain retention is reported separately from
recognition and must not automatically retry a paid provider call.

Next document work: reviewed structured import, multi-page job execution
through the common scheduler, separate illustration extraction and
additional OCR adapters. Continue the other common CMS tracks independently.

## Reviewed import of retained document recognition

From a retained recognition result in Publications, the owner can open the
existing document import route in recognition mode. Choose an enabled
material type and language, inspect the candidate and explicitly confirm
review of the source and uncertain blocks. The common import writer accepts
either legacy plain paragraphs or a validated document structure, never
both. It generates fixed semantic headings, paragraphs, caption text and
rectangular HTML tables from escaped text, preserving line breaks. It
does not accept model-supplied HTML, links, images or publication state.
The ordinary editor's HTML validator, draft writer, history, file-reference
and import-receipt transaction remain authoritative. Uncertainty flags
remain in the archived candidate and its review display; they are not
inserted as invented document text or interpreted as verified accuracy.

Before preview and again inside confirmation, the owner and canonical
archive record are checked and the exact current logical source version,
revision, digest, name, MIME and stored bytes are verified. A historical
candidate remains readable, but a stale or deleted original cannot be
imported. A current PDF does not require the old raster to remain cached.
The short-lived one-shot session ticket binds actor, HTTPS origin, archive,
target type revision, language and the generated document digest. It does
not contain recognized content or provider credentials. No provider call
is needed for import, and an empty recognition cannot create a draft.

The import receipt has a separate source key, media-vision-page-v1, and
one stable identity per logical file, page and material type. Its evidence
SHA-256 is the exact private archive identifier. Different recognition
results, even from different models, do not overwrite or create a second
draft for that identity. Full-document TXT/PDF imports retain their own
logical identity. Confirmed archive deletion does not delete a created
draft. No schema migration, new top-level route, automatic publishing or
additional AI grant is required.

The new fixture qualifies the format, preview, source/review binding,
permissions and transactional refusal with the SQLite bridge; the full
native test separately requires PDO SQLite and PHP DOM and includes a
successful write, duplicate import and preserved editor body. Do not mark
the full draft write or actual browser workflow qualified until they pass
on the target runtime. Structured multi-page jobs, extraction of separate
illustrations and further OCR adapters remain open, alongside all other
common CMS tracks.

## Multi-page document jobs — agreed design and staged implementation

Use the existing durable scheduler, claim/lease machinery, cancellation,
pause/resume and operation journal. Do not introduce a second scheduler or a
module-specific external AI connection. Keep the existing private recognition
archive, verified media projections, derivative registry, provider capability
contracts and reviewed material-import writer as the authoritative services.

Implementation order:

1. Local preparation: an explicit owner selection of a managed PDF version
   and page ranges. Normalize and validate page selection against the actual
   document; do not silently skip out-of-range pages. Bind the plan to file
   identity, version, revision and SHA-256. Use individual, bounded local
   raster/text extraction steps with durable progress and per-page outcomes.
   Existing derivative keys and atomic writes allow safe recomputation.
   Preserve the source and page order. Revalidate the source and owner
   authority on submission, execution and completion. No provider request
   or automatic publication is implied by local preparation.
2. Integrate with the common scheduler's reviewed operation catalogue and
   claim lifecycle. Distinguish owner-only internal operations from ordinary
   account background API actions: no widening of the public account API
   or administrator session policy. Keep filesystem work outside database
   transactions, commit only verified progress under the current lease,
   and stop on stale source, cancellation or revoked access. Yield between
   page steps so other scheduled work can run; use bounded steps rather
   than an arbitrary total document-size or page-count limit. Expose status,
   completed/failed/skipped page counts, and explicit retry of failed pages.
3. Recognition is a separate, optional stage. Require a reviewed set of
   exact page projections and explicit external-transfer authorization,
   destination/model selection, and a cost/usage policy for the selected
   work. Use the existing common Vision or future OCR adapter contracts.
   Consent must bind the input identities and provider authorization epoch;
   changed inputs or grants invalidate pending work. Do not infer consent
   from a general module permission or from local preparation.
4. Distinguish repeatable local computations from non-idempotent external
   requests. Reuse the common external-attempt reservation/receipt
   mechanism where applicable; qualify its applicability before execution.
   Record the attempt before sending, never blindly re-send a paid request
   after a timeout, lost lease, crash or ambiguous delivery. Unknown
   outcomes require reconciliation or a new explicit operator decision.
   No implicit switch to another provider. Cancellation prevents new
   dispatches; already transmitted data cannot be recalled.
5. Retain validated results in the private recognition archive with their
   page/source provenance, ordered progress, uncertainty and model
   metadata. Make completed pages reopenable without new inference.
   Consolidate only explicitly selected, compatible page results; identify
   omissions and unresolved pages and require human review. A draft for an
   assembled document needs a reviewed stable identity policy distinct from
   existing per-page and TXT/PDF imports. Do not overwrite existing drafts.
6. Extend the Publications UI using the dynamic administrative catalogue,
   shared localization and existing controls. Show preparation, readiness,
   recognition, review and import as separate states. Test interruption,
   concurrent claims, source replacement, cancellation, permission changes,
   backup/restore and uncertain external delivery. Native SQLite and
   PostgreSQL, actual provider and browser qualification remain gates.

This section records the development decision only. No multi-page scheduler
operation, external recognition worker, or automatic paid request is enabled
by this documentation change. Do not mark the above as implemented.

## Local PDF preparation through the common scheduler — implementation

The internal one-shot operation `document.pdf.prepare` uses the existing
scheduler tables, lease, journal and control transitions. It is not in the
public account or AI operation catalogue, and it is excluded from their job
listings. At this stage it is available through the existing operator CLI,
not a new administrative page.

From the site root:

- `php system/cli/scheduler.php document-prepare MEDIA-ID.pdf '1-8,12' [REQUEST-KEY]`
  (or use `all` for the whole PDF). The optional request key is a 32-digit
  lowercase hexadecimal value for idempotent submission.
- `php system/cli/scheduler.php document-list [offset]`
- `php system/cli/scheduler.php run 30` — use the existing scheduler worker.
- `php system/cli/scheduler.php document-pause JOB REVISION`,
  `document-resume JOB REVISION`, or `document-cancel JOB REVISION`.
- `php system/cli/scheduler.php document-retry JOB REVISION [REQUEST-KEY]`
  explicitly queues only the unfinished suffix of a denied job, leaving
  the original receipt intact. A changed source requires a new selection.

The plan binds the actual page count reported by local Poppler pdfinfo,
canonical managed PDF identity, byte count, file revision, version and SHA-256.
Range normalization merges overlaps and preserves source page order. Work
advances one page per scheduler claim; the existing local raster processor
runs outside database transactions. A verified current PNG must exist before
the active lease can commit progress. Cache lock contention may retry using
the ordinary backoff; a definitive error stops at its page. Pause, cancel,
source replacement and lost leases cannot advance progress. A late local
computation can leave an ordinary private derivative, not an accepted job
result. Progress reports completed steps and remaining pages, not an eternal
guarantee that derivatives are still cached. A removed cache can be prepared
again without an AI call.

This package prepares local rasters only. No paid inference, multi-page AI
consent or dispatch, assembly of recognized text, or automatic publication
has been enabled. It retains the existing 64 MiB input budget of the PDF
raster processor, 1800-pixel output, 3 MiB raster and 30-second local-process
budgets. The selection syntax is bounded; selected pages are represented as
ranges rather than an expanded list. No schema migration was introduced.

Qualification in the development environment: 99 local preparation checks
with real Poppler and the existing SQLite 3.46.1 PHP test bridge; 69 scheduler
regression checks, 59 document-structure checks, 136 document Vision checks
(mock inference) and 43 reviewed import preview/fail-closed checks. Native
PDO SQLite, PostgreSQL, actual installation/backup-restore and administrative
browser qualification remain outstanding. Paid multi-page processing must
separately qualify non-repeatable external attempts, consent and cost controls.
The next steps remain the Publications job interface and the remaining agreed
common CMS tracks.

## Publications PDF preparation monitor and owner controls

The owner-only Publications catalogue now exposes `document_prepare`, a
GET/HEAD view with authenticated POST controls, linked from page recognition. It reuses the
existing scheduler document-job list and shows the logical source and
version, selected ranges, job identifier/revision, state, completed page
count, next page and issue. Pagination uses the existing 25-item window,
and the progress indicator describes committed local steps rather than a
guarantee that every cached image still exists. Display data is escaped
and all new interface strings are available in the six core languages.

The controller requires the live administrative session, canonical HTTPS
origin and the domain's current owner check. It sends a private no-store
response. A single action selector per job offers pause, resume, cancel or
explicit retry according to the current state. Writes require POST and the
existing admin same-origin/CSRF guard; the input adapter accepts only job
identity, expected revision and a closed action, not actor, plan, page count,
source or executable parameters. Successful POST redirects to the same list.
The shared scheduler control has an explicit internal owner-service opt-in,
which the ordinary account/AI API does not receive. Existing CLI operations
remain available. Pause and cancellation revoke the current lease. Resume
and retry recheck the original source revision and current owner authority.
Retry reserves only the unfinished suffix of a failed job with a deterministic
request key for the original job/revision; a repeated POST cannot duplicate
that retry. The failed receipt is preserved. These controls do not render
PDFs, delete originals, or call a provider.

Qualification: 55 owner input/permission/revision/retry checks using real
pdfinfo, the existing media store and SQLite bridge; 49 isolated renderer
checks; 69 existing scheduler transition checks. These are not native PDO,
PostgreSQL or installed HTTP/browser qualification.

## Browser submission and CLI inspection handoff

The Publications PDF preparation form accepts a canonical managed file
URL, a page selection (all or compact ranges) and an idempotency key.
The existing POST/CSRF, canonical HTTPS and live owner guards apply.
The owner adapter registers only a DB request to inspect the exact current
source version, revision, digest and byte count. Browser-supplied page
counts, paths, plans, credentials and executable parameters are rejected.

The new internal one-shot operation document.pdf.inspect runs in the same
common scheduler. It materializes the verified source, executes the
bounded existing Poppler pdfinfo adapter outside the DB transaction,
releases the projection, validates the requested ranges against the
actual count and atomically reserves the existing document.pdf.prepare
operation together with its own completion receipt. Invalid page ranges
or changed sources fail closed. Deterministic namespaced request keys,
current lease checks and the shared journal prevent duplicate handoffs.
A failed transaction rolls back both the child and completion. Pausing or
cancelling an active inspection prevents a handoff; after handoff use the
separate raster preparation job's controls. The owner list distinguishes
the two stages and shows the child job identity. A failed inspection can
be submitted again with a new selection. The public account/AI scheduler
lists, direct task selectors and ordinary controls exclude both internal
operations. Existing CLI submission remains supported. Local processing
still depends on the configured scheduler worker; the web controller
never starts a subprocess.

Qualification: 60 inspection/submission and atomic handoff tests using
actual pdfinfo and SQLite 3.46.1 through the existing test-only bridge;
58 isolated UI/owner controls and submission rendering checks; 55 existing
owner action checks; 69 scheduler regression checks. Tests include source
replacement, expired lease, cancellation, duplicate submission, out-of-range
selection and forced transactional rollback. No actual browser submission,
native PDO database qualification or provider call is claimed. No migration
or new database table is introduced. Multi-page inference, cost control,
combined import, separate image extraction and the other common development
tracks remain open.

## Durable per-page Vision dispatch — prerequisite for paid batches

The common private external-operation journal now recognizes the reviewed
site-editor.document-vision adapter. The shared reserve-once writer reserves
a previously unused identity under the existing database writer barrier.
The existing common external executor claims the reservation before any
provider I/O, and records completion only after a validated response and
current owner/source/grant checks. The interactive page recognition path
uses this boundary for original image and PDF raster requests. Its request
scope derives from the one-shot server ticket; future scheduled jobs have
a separate job scope and individual page identities. The journal stores
only its existing opaque subjects, actor, phases and times, not credentials,
consent tokens, grant stamps, image bytes, prompts or output.

No provider call occurs for preview, invalid consent or a denied source.
The same reserved identity cannot be dispatched a second time, even if
the first request timed out, output was rejected, a permission was revoked,
or recording completion failed. Claimed attempts with unconfirmed outcomes
remain open for reconciliation in the existing pending-attempt report.
A never-claimed reservation may expire through the common recovery
primitive; expiry does not recycle its identity. The localized owner
warning explains that an independent new request needs fresh consent
and may incur another charge. No automatic replay or provider fallback.

A completed external receipt attests acceptance of the validated response,
not provider billing. At this stage the interactive archive was optional
and separate; the next package below makes requested retention atomic.
The future batch worker must also persist page progress with the terminal
receipt and reconcile unconfirmed attempts before dispatching further paid work.
A backup predating an attempt cannot prove it was never sent: do not
automatically resume paid jobs after restoring such a snapshot. Full
batch consent, budget accounting, worker integration and reconciliation
UI are still pending. No new scheduler operation or DB migration is
introduced in this package.

Development qualification: 81 checks of actual managed PNG/PDF input,
real Poppler rasterization, common external phases, invalid/repeated
consent, mocked timeout, invalid response, revoked grant, source replacement,
forced completion rollback and page attempt identities using SQLite 3.46.1
through the existing test-only bridge. The 63 common journal, 55 owner
control, 58 preparation renderer and 60 inspection/handoff checks also
passed. New tests are in the native acceptance catalogue. The existing
Vision regression fixture uses fresh tickets for distinct intentional
requests. The full legacy Vision/archive suite, live provider, native
database concurrency and HTTP/browser qualification were not rerun here.

## Atomic retention of recognized pages

When the owner explicitly requests retention, the existing private
document-vision archive writer now runs in the external executor's
completion transaction. The common per-page attempt adapter accepts a
trusted internal completion writer; the interactive retained path inserts
the validated immutable candidate, rechecks the owner, source and current
grant, and appends the terminal receipt. The archive identity is returned
only after successful commit. A storage or receipt failure leaves the
claimed attempt uncertain; no automatic replay, alternate provider, or
second retention transaction is performed. Without retention the existing
candidate-only path is unchanged. No archive is created on preview or
denied consent. No schema change, new provider configuration or automatic
publication is introduced. Previously completed receipts still do not
prove that an archive exists; private candidates may also be explicitly
deleted by the owner.

The existing native acceptance test document-vision-attempt.php includes
regressions for retained success and reopening, denied consent, replay,
forced archive insertion failure and terminal receipt rollback, and the
non-retained path. These new regressions must be executed against the
repository runtime before admission; this commit does not claim their
execution or installed browser qualification. The internal completion
boundary is a prerequisite for batch archive/progress and usage controls;
no scheduled paid recognition is enabled here.

## Multi-page Vision planning and explicit estimate allowance

The common owner service can now build a read-only recognition plan from
an actual completed PDF preparation receipt, including its exact source
identity, canonical page ranges, receipt revision and current common Vision
provider/model grant. A plan includes a derived grant fingerprint rather
than the credential or raw grant stamp. A subsequent internal authorization
check revalidates the completed receipt, current owner, original source and
current grant. It cannot authorize transport by itself.

An operator enters a currency label, a positive estimated amount per page,
a maximum estimated total (both integer millionths of that currency unit),
and a positive maximum number of planned attempts. The selected page count
must fit both allowances; overflow-safe integer arithmetic rejects an
excessive plan. This is only an operator-supplied estimate, not the
provider's tariff, measured usage, invoice or guaranteed monetary cap.
There is no automatic conversion or price discovery. Real usage and budget
enforcement must be implemented before enabling scheduled paid work.

CLI preview (existing installation, configured scheduler and approved
Vision connection):

    php system/cli/scheduler.php document-vision-preview JOB REVISION USD 12500 37500 3

For example, the supplied estimate is 0.012500 USD per page and an
estimated allowance of 0.037500 USD over at most three requests. No provider
request, job submission, raster generation or archive mutation occurs.
The result explicitly marks dispatch unauthorized and provider cost
unverified. Preview does not guarantee that derivatives remain cached;
a future worker must revalidate each actual page. Plans are not yet saved
or exposed as public API. Persistent consent, usage reconciliation,
atomic archive/progress and queue controls remain separate next work.

The real Poppler preparation fixture now exercises successful planning,
non-owner, stale revision, revoked grant, source replacement, tampered
selection, estimate boundaries, overflow and no-write behavior. The
localization ledger also reuses the existing Apply label while retaining
its retired slot number. Test execution is required before qualification.

## Provider-reported AI usage observations

The common Vision transport has an optional trusted response observer. It
receives only a typed numeric projection of usage reported by the selected
adapter, before checking the live source/grant or accepting the recognized
content. OpenAI and Anthropic use their own counter semantics; cached and
reasoning counters are kept separately without addition, and a missing
count is null, never inferred as zero. Existing transport diagnostic logs
remain separate. No pricing, invoice or currency conversion is inferred.

The document Vision caller now attaches this observation to the opaque
subject of the claimed external attempt using the existing private logical
record store. The writer verifies that the exact claim and actor match,
inserts an immutable record under service-data/ai-usage and rejects repeat
insertion. It saves only the subject, timestamp, protocol, report state and
numeric counts: no credentials, endpoint, image, prompt, recognized text or
raw provider response. The transaction is intentionally independent of the
document candidate, so observed consumption survives rejected output, source
or grant revocation and failure of the final result transaction. A timeout,
transport exception before decoded response, or failed observation write
may leave no record; these cases are unconfirmed, not free or safe to replay.
Existing result and replay guards are unchanged.

The site owner can inspect an observation by opaque external subject:

    php system/cli/scheduler.php pending 0
    php system/cli/scheduler.php ai-usage SUBJECT

The second command is read-only and distinguishes absence of an observation
from a response whose usage metadata was missing or malformed. Neither
state proves actual billing. The current implementation is attached to
single-page Vision, not to all AI tasks. It supplies a common service
for later scheduled batches and other reviewed callers. No public API,
database migration, automatic resend or paid scheduler worker is enabled.
Restoring an older backup can remove evidence of external consumption;
reconciliation is required before any such job is resumed.

Mock transport and the existing native Vision attempt fixture now cover
both protocol projections, malformed/missing counts, denied consent,
rejected results, revocation, usage and result transaction failures and
replay refusal. The PDF preparation status labels were also made specific
to their context in all six languages to resolve global catalogue conflicts.
The full native, browser and live-provider qualifications remain required.

## Reviewed group restoration from the file manager trash

The common media trash now supports selecting multiple independently
restorable files or directories on a paginated, responsive table. The
confirmation is an ordinary same-origin POST protected by the existing
admin CSRF gate, with no inline event handler. Every submitted selection
carries its opaque node ID and a fingerprint of the reviewed revision,
deletion time, kind and current original path. This is optimistic
concurrency metadata, not an access grant. The owner and current account
status are checked again inside the database writer transaction.

The entire selection is validated before mutation, including a still
deleted node, available ancestors, unchanged review identity, unused
live destination and distinct target names within the batch. A stale
selection, occupied destination, missing parent or failed write prevents
the batch from restoring anything. Existing revision CAS, unique names,
file version history, stable public identities and access claims are
preserved. Independently trashed descendants remain deleted when the
parent is restored, and become separately reviewable only afterwards.
No new payload or version is created. Notifications follow commit and
cannot change the transaction result. The request size is bounded to a
submitted page rather than imposing a total trash or history limit.

Trash and file audit now report unavailable if the authoritative media
database is absent, rather than treating an unavailable inventory as an
empty healthy result. There is still no automatic purge, duplicate
consolidation or deletion based on diagnostic/AI suggestions.

The native acceptance catalogue includes media-trash-restore.php: it
covers missing database, selection validation, live owner authorization,
stale revision/path, occupied names, duplicate destinations, nested
deletions, forced rollback, stable bytes, payload deduplication and
foreign keys. Tests are prepared, not yet qualified in this snapshot.
No schema change or signed release is introduced.

## Reviewed permanent trash cleanup (local CLI)

Permanent removal is an explicit, independent owner operation. Review all
trash or the selected revision/path-bound tokens from the paginated list:

    php system/cli/media-trash.php list 1
    php system/cli/media-trash.php preview all

The review enumerates complete deleted subtrees and all retained versions,
including separately deleted descendants. It binds the exact node identities,
paths, revisions, version receipts and global payload reference counts to a
digest. Logical version bytes, unique stored payload bytes, and payloads
whose last reference would be removed are distinct measures. A shared
payload referenced by any other file, version or workspace is preserved.
The number of bytes returned to the operating system is deliberately unknown;
SQLite free pages can remain in the database and no VACUUM is run.

Existing conservative editorial/history/draft/module/source reference
checks are repeated, including known legacy paths, durable import source
URLs and active local PDF jobs. Missing evidence, scan errors, protected
system folders and references block the whole selection. External bookmarks,
dynamic links and private records deliberately excluded by the reference
inventory are not proven absent. Do not equate an eligible review with proof
that no external dependency exists.

Only after reviewing a ready report, an operator can explicitly invoke:

    php system/cli/media-trash.php purge REVIEW_STAMP all --confirm

Use the identical selection (all or the exact listed tokens) on both calls.
The CLI owns the existing schema, backup and module-state locks. It first
checks the reviewed identity and creates a private verified SQLite recovery
snapshot using the existing database backup service. The copy must contain
the exact reviewed inventory and verified selected payload bytes. The live
writer checks the database data_version and recomputes the review before
using the common descendants-first purge operation in a single transaction.
A failed transaction restores every selected node and payload; the recovery
snapshot is retained. The successful CLI response identifies the checkpoint
and its hash. This is not a full-site archive or a guarantee of available
disk space. Existing claims are retained; no public links are rewritten,
no private archive is deleted, and no files in another workspace are removed.
No automatic cleanup, web purge control or AI mutation is introduced.
The native fixture exercises the real checkpoint and rollback paths; full
qualification is required before using this command on a live installation.
PostgreSQL admission policy is unchanged; the checkpointed execution path
is currently restricted to native SQLite.

## Reviewed public WebMCP catalogue

The neutral search template now uses a closed server-side tool catalogue.
The master environment setting CMS_WEBMCP_PUBLIC=1 enables the existing
anonymous search tool, and CMS_WEBMCP_PUBLIC_ADDRESSES=1 additionally
enables cms_public_addresses. The second setting alone has no effect.
Both require the canonical primary HTTPS origin. Nothing is enabled by
default. The tool titles and descriptions, including input fields, use
the same six-language CMS dictionary; English fallbacks support the
already deployed script contract. The scope remains the neutral search
page; no thematic template or module registration gains a new tool.

The address tool calls the existing /api/v1/addresses public read facade,
version 1, in fixed pages of 12. It projects only canonical URL, title,
modification timestamp, child flag and pagination; it never exposes
account details or a raw API envelope. Search preserves its existing
result shape. The shared client uses fixed route and operation identities,
same-origin anonymous GET, no redirects, abort handling, a closed input
schema and explicit result projection. A rejected registration does not
disable the independent reviewed tool. Text and URLs are untrusted data,
not HTML or instructions. The existing public API authorization, rate
limits and contract admission remain authoritative.

The PHP and JavaScript contract tests now cover the catalogue, opt-in,
localization, fallback, fixed anonymous operations, foreign URLs,
malformed responses and cancellation. The tests must pass before
admission; no real browser WebMCP registration or site enablement is
claimed. The optional module and owner-controlled configuration remain
future work; no generic write tool, private read, arbitrary API dispatch
or new database schema is introduced.

## Directive-level isolated browser security observations

The existing isolated Chromium collector emits cms.browser.runtime/2.
It records browser-originated main-document securitypolicyviolation
events into a fixed vocabulary of directives, separated by enforce
and report dispositions. Unknown directives are counted as other.
Only a numeric snapshot is taken before the deliberate string-sink and
inline-script probes. Later asynchronous events, subframes, worker
events and other visitors are outside this sample. Synthetic DOM events
are excluded; the observation is not an attestation. The collector
uses the same isolated-network requirements and public page allowlist.

The PHP importer retains the exact closed counter maps only if their
sums match the existing aggregate CSP and Trusted Types counters. It
rejects arbitrary keys, invalid counts, missing fields and inconsistent
totals. Historical runtime/1 imports remain supported and retain their
original aggregate evidence without fabricated zero detail. No raw
event body, blocked URL, original policy, nonce, source sample, cookies
or credentials are stored or passed to AI. The existing private
diagnostic snapshot and AI grant are reused; there is no new external
report receiver or automatic security-policy change.

The Site Diagnostics browser report shows a responsive table of
observed nonzero directives and separates enforcement from report-only
counts. Zero observed events and unavailable legacy detail are distinct.
The CSV export retains all typed counts and explicit coverage. The AI
projection includes validated counts and the inline-script probe state,
with instructions to distinguish observed violations, deliberate probes,
collector-blocked requests and unavailable evidence. The table labels
are shipped in all six languages. Nothing is sent to AI without the
existing authorization.

The common isolated browser qualification now runs the existing CSP
fixtures and Site Diagnostics responsive panel scenarios independently
of Veda browser tests. Native tests exercise v1 compatibility, exact
v2 validation, malformed inputs, private-data exclusion and CSV
projection. The previous media-trash purge test's nested fixture
transaction has also been corrected without changing the deletion or
checkpoint implementation. The full qualification is required; these
new tests have not yet been executed in this snapshot.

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
- Site update centre: unified signed full-core and cumulative file-only
  updates, independent module/vendor/technical-block/template installs and
  updates, explicit database effects and reviewed migrations, direct GitHub
  download to private server staging, signature and exact archive verification,
  isolated extraction, protected-agent execution, shared operation status,
  checkpoints and recovery. Implement and qualify UPDATE-WEB-01–08 in
  [admin-updates.md](admin-updates.md#planned-unified-signed-package-lifecycle--design-proposal).
  Template packages are strictly files-only and retain their declarative
  setup manifest; applying the recipe is a separate core-owned, reviewed
  site-configuration operation. Extend the existing manifest and component
  settings contract for vendor requirements/settings via the central
  registry, not a template-owned database or migration mechanism.
  UPDATE-WEB-01 candidate signed offer/catalogue validator and compatibility
  selection passed its isolated contract gate (59 checks). UPDATE-WEB-02
  passed 235 signed archive/staging checks. UPDATE-WEB-03 adds candidate
  exact installed core baseline revalidation and isolated full/cumulative
  target reconstruction, preserving independent component and site data
  roots; qualification pending. Native database rehearsal, protected
  apply, catalogue persistence, publication tooling and manifest vendor
  extension remain pending. This is not an enabled installer.
- Qualification: focused contract tests and browser/runtime checks on a real
  installation; SQLite and PostgreSQL qualification separately, with the
  existing production admission policy intact.
