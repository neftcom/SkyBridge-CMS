# Mobile API and server calculations — planned contract

This is a design/acceptance specification for CORE-MOBILE-API-01 and CORE-CALCULATIONS-01 in the [single requirement register](development-plan.md). The present development build does **not** expose these HTTP routes or a calculation engine. Keep the existing internal typed API, shared scheduler, accounts, authorization, files and domain writers authoritative. The native Android client and ordinary website must use the same domain operations and calculation implementations. The app does not open the database or require access to owner administration.

## Audit of the current foundation

| Existing component | Reuse | Missing boundary |
|---|---|---|
| `system/core/services.php` | Typed operation IDs, versions, input and result declarations, handler and access class. | Explicit externally exposable capability metadata and stable wire schema. |
| `system/core/api.php`, `api-read-plan.php` | Typed validation, read snapshots, batched graph, module ownership, account and origin ACL. | HTTP JSON adapter; account reads resolve the browser cookie and writes require browser POST/CSRF. Internal page-render projections are not mobile response models. |
| `system/core/account-session.php`, `security.php` | Existing account identities, current eligibility, session and origin checks. | Independent native client authorization and revocation; no administrator credentials or client-supplied actor IDs. |
| `system/core/scheduler.php`, `scheduler-system.php`, `external-receipts.php` | Durable scheduling, lease, cancellation, recurrence and external claim/receipt. | Existing account `background_db` operations execute under a DB writer transaction; long CPU calculations or remote I/O need a reviewed execution class with short reserve/finalize transactions, not a second scheduler. |
| Shared material/translation/file/ACL services | Site data and versioned files; access-controlled results and canonical references. | Explicit mobile projections and calculation result access with live rights and input provenance. |

## Phase A — machine-readable mobile boundary

Proposed route prefix: `/api/v1/`. It is independent of page themes and webview HTML; HTTPS required. The core owns the controller and derives the current registered origin from the request. The Android app is an OAuth public client with no embedded service secret. Use Authorization Code with PKCE (S256), system browser authentication, explicit client/redirect registration and consent; assess applicable standards at implementation. Do not invent a proprietary password transfer, trust a forged account header, or reuse an owner cookie. Opaque short-lived access credentials and rotating refresh credentials are stored as hashes on the server and bound to account, client, origin and scopes; Android stores its refresh credential in protected storage using Android Keystore. Account eligibility, device/session revocation and operation scope must be rechecked at use, during long jobs and before result delivery. Provide a separate owner-approved machine identity for headless server integration if needed. No tokens in query strings or logs. Cookie-backed website writes retain the existing CSRF boundary; native bearer requests never fall back to it.

Advertise only an explicitly reviewed external subset of the existing operation catalogue. Do not publish the entire internal registry, raw SQL/PHP, module exports, credential records, page-render CSRF tokens, or arbitrary HTTP requests. An external declaration carries version, required/optional fields, type and result schema, required scopes and sync/async mode. Public reads initially target public navigation/content/search projections; account reads/writes intersect token scope with the same live domain ACL and placement rules. Start with read-only public discovery and restricted data reads; implement native login, account writes and calculations only after the authorization and contract tests pass.

Use JSON UTF-8, consistent status/error codes and correlation identifiers, no stack traces. Return explicit operation/version mismatch, unauthorized, forbidden or unavailable, invalid input, conflict, rate limit, temporary error and gone status. Use bounded page/cursor windows without a total site limit. Protect personal data, avoid broad CORS and unsafe cookie mixing. Include API version negotiation, schema discovery and a stable compatibility policy for a separately updated APK.

## Phase B — calculation service

A computation is not arbitrary uploaded code. A trusted installed domain package declares a versioned calculation definition through the common core catalogue. The owner approves availability, input schema, output schema, execution class, required resource scopes, engine/data revision and supported modes. The server resolves the registered implementation; never a client-provided path, class, shell command, SQL expression, URL or dynamic PHP. Domain algorithms (for example calendars, scientific or other application-specific calculations) remain in their corresponding application package. Both site forms and Android invoke the same service through the core. A native client may display local preliminary values, but a server result is labelled with its authoritative calculation/engine/data version.

Illustrative wire contract (not yet implemented):

| Request | Purpose |
|---|---|
| GET /api/v1/capabilities | Supported external operations, versions, auth requirements and result formats. |
| GET /api/v1/calculations | Authorized catalogue with input/output schemas, units and supported modes. |
| POST /api/v1/calculations/{calculation_id}/runs | Submit validated input and requested version; unique request key; return immediate result or durable run identity. |
| GET /api/v1/runs/{run_id} | Current owned run status, progress and revision, or denied/unavailable. |
| POST /api/v1/runs/{run_id}/cancel | Explicit authorized cancellation at expected run revision. |
| GET /api/v1/runs/{run_id}/result | Authorized structured result or reference to exact file version. |

Example request body for a future registered operation (the name and fields are illustrative, not a deployed calculator):

```json
{
  "operation_version": 1,
  "request_key": "45ac23f6c1734ce5a4d175c5f334ec77",
  "input": {
    "timestamp": "2026-12-06T12:00:00Z",
    "timezone": "Europe/Amsterdam",
    "latitude": 52.09,
    "longitude": 5.12
  }
}
```

Canonicalize and validate input according to that operation's schema, including dates/timezones, coordinates, units, decimal precision, missing/optional values and resource revisions where relevant. Include calculation ID, operation version, implementation version, input digest, data revisions, precision and provenance in the result. Support deterministic result reuse only when exact normalized input, engine/data versions and authorization context match; do not leak cache hits or private results across accounts. Keep large files in the existing file service, with exact version, hash, ownership, access check and retention policy.

For fast calculations, the core may dispatch a bounded pure read outside a writer transaction. For long calculations, reserve the run and scheduling receipt in a short transaction, claim through the common scheduler, reauthorize live scope, release SQLite before computing or contacting an approved executor, then finalize result/receipt atomically after checking lease, revision and authorization. Progress checkpoints, cancellation, recovery and resource budgets are per execution, not a limit on the size of the domain. A worker does not receive arbitrary browser credentials. A remote compute node is optional and may use a mutually authenticated, scoped core transport and network profile; the website remains the authority for access and result identity. Explicitly handle pending/leased/running/completed/failed/cancelled/denied/uncertain states, idempotent submission, stale results and duplicate completion. No automatic replay of ambiguous external effects; deterministic pure computation can be retried only under a reviewed operation policy.

## Implementation order and acceptance

1. External operation declarations, public read facade, version/error contracts and real HTTPS/JSON tests.
2. Native public-client authorization, token lifecycle, revocation, per-operation scopes and current ACL; test browser/native separation, account deletion, wrong origin, replay and permission changes.
3. Shared computation definition and pure synchronous execution, then durable long-running scheduler adapter with I/O outside writer transactions, cancellation, checkpoint and result-file handling.
4. Reference website form and native Android client using the identical declared operation. Verify identical normalized inputs/results, large results and resume, offline cached reads explicitly marked stale, actual Android network/TLS and token storage, API compatibility, and real server load.
5. Register domain calculations as independent application packages only after the core contract is ready. Test exact calculation vectors, numerical precision, source/engine revision, account isolation, retries, concurrent jobs and backup/recovery. The selected calculation domain and its accuracy requirements are to be specified separately; this plan does not assume a particular formula or external service.

No new public HTTP endpoint, authentication grant, calculator, Android APK or remote executor is claimed by this document. The mobile app uses approved site and compute APIs; it is not an administrative remote shell.
