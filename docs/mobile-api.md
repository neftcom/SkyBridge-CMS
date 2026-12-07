# Mobile API and server calculations — current public API and development contract

This is a design/acceptance specification for CORE-MOBILE-API-01 and CORE-CALCULATIONS-01 in the [single requirement register](development-plan.md). The current source implements the reviewed anonymous public-read HTTP facade and a device-authorized native boundary and explicit native calculation read/write adapters. The first pure calculation service and durable independent batches are implemented; general continuation and remote executors remain open. Keep the existing internal typed API, shared scheduler, accounts, authorization, files and domain writers authoritative. The native Android client and ordinary website must use the same domain operations and calculation implementations. The app does not open the database or require access to owner administration.

## Audit of the current foundation

| Existing component | Reuse | Missing boundary |
|---|---|---|
| `system/core/services.php` | Typed operation IDs, versions, input and result declarations, handler and access class. | The first reviewed anonymous subset is declared by `mobile-api-format.php`; extend its wire contract only after review. |
| `system/core/api.php`, `api-read-plan.php` | Typed validation, read snapshots, batched graph, module ownership, account and origin ACL. | Anonymous HTTP JSON adapter now exists; account reads resolve the browser cookie and writes require browser POST/CSRF. Internal page-render projections are not mobile response models. |
| `system/core/account-session.php`, `security.php` | Existing account identities, current eligibility, session and origin checks. | Independent native client authorization and revocation; no administrator credentials or client-supplied actor IDs. |
| `system/core/scheduler.php`, `scheduler-system.php`, `external-receipts.php` | Durable scheduling, lease, cancellation, recurrence and external claim/receipt. | Existing account `background_db` operations execute under a DB writer transaction; long CPU calculations or remote I/O need a reviewed execution class with short reserve/finalize transactions, not a second scheduler. |
| Shared material/translation/file/ACL services | Site data and versioned files; access-controlled results and canonical references. | Explicit mobile projections and calculation result access with live rights and input provenance. |

## Phase A — machine-readable mobile boundary

The implemented route prefix is `/api/v1/` on the registered primary HTTPS origin. It is independent of page themes and webview HTML. The current public client identifier is `skybridge-android`. The candidate uses a device-code authorization flow with browser login and explicit scope consent, without an embedded secret or password transfer. The fixed client identifier is not APK attestation. This is a versioned CMS envelope inspired by the device authorization grant, not a claim of full OAuth interoperability. Authorization Code with PKCE and additional registered clients may be evaluated separately. The browser consent, native token exchange and core domain read are distinct security boundaries. The native context cannot call an undeclared operation, owner operation, page-render projection, module operation or browser write. Android must protect refresh credentials using its platform credential storage. No credentials in query strings or logs.

Advertise only an explicitly reviewed external subset of the existing operation catalogue. Do not publish the entire internal registry, raw SQL/PHP, module exports, credential records, page-render CSRF tokens, or arbitrary HTTP requests. An external declaration carries version, required/optional fields, type and result schema, required scopes and sync/async mode. Public reads initially target public navigation/content/search projections; account reads/writes intersect token scope with the same live domain ACL and placement rules. Start with read-only public discovery and restricted data reads; extend native writes and calculations only after the authorization and contract tests pass.

Use JSON UTF-8, consistent status/error codes and correlation identifiers, no stack traces. Return explicit operation/version mismatch, unauthorized, forbidden or unavailable, invalid input, conflict, rate limit, temporary error and gone status. Use bounded page/cursor windows without a total site limit. Protect personal data, avoid broad CORS and unsafe cookie mixing. Include API version negotiation, schema discovery and a stable compatibility policy for a separately updated APK.

## Current public wire API

The explicit anonymous public allowlist has three exact routes. Native routes described below are separately declared. All accept GET and HEAD; no cookies, credentials, internal operation names, account IDs or write arguments are accepted as authorization. Browser cookies are ignored. Unknown routes, method, parameter, operation version and HTTPS violations are refused. API responses generated by the application are JSON UTF-8 and no-store; HEAD has no body. Deployment fences, proxies or web-server errors outside PHP may return their own response.

| Route | Current request parameters | Response |
|---|---|---|
| `/api/v1/capabilities` | Optional `lang`, `operation_version=1` | Supported routes, operation versions, input/result shapes, anonymous or device-code mode; calculations_available reflects selected, ready pure calculation providers and enabled public accounts |
| `/api/v1/addresses` | Optional `number` (default 1), `size` (default 20), `lang`, version | Public canonical addresses from the existing public address service; title, modification time and child flag |
| `/api/v1/search` | Required `q` (may be empty), optional `kind`, `match`, `sort`, `p` (default 1), `size` (default 12), `lang`, version | Public search items with URL, title, kind, excerpt, score, modification time and PDF-text flag; total and page metadata |

Page size is 1–50. Existing search-term validation applies. Query decoding is strict; duplicates, arrays and unknown fields are refused. The wire facade checks the current internal operation version and access class before executing the existing anonymous read graph. It returns only the explicit result projection, not raw provider data or internal page models. The core rate counter limits search to 15 requests/minute per source IP and 120/minute per site; other routes have 60 and 600 respectively. These are first-stage abuse controls, not limits on the site's data. Use the existing backup and read guards, live publication policy and host ACL. Do not send access tokens in query strings.

Example success envelope:

```json
{
  "api_version": 1,
  "request_id": "45ac23f6c1734ce5a4d175c5f334ec77",
  "ok": true,
  "operation": "public_addresses.page",
  "operation_version": 1,
  "result": {
    "items": [],
    "number": 1,
    "pages": 1,
    "language": "ru"
  }
}
```

Errors contain only api_version, request_id, ok=false and error.code (for example invalid_argument, invalid_query, invalid_page_size, invalid_language, operation_version_unavailable, authorization_not_allowed, route_not_found, method_not_allowed, https_required, primary_https_origin_required, request_denied, rate_limited, unknown_site_host, site_unavailable or site_maintenance). HTTP status expresses the failure. No stack, token, SQL or credential is included. Treat returned strings as text, not executable HTML. Client uses the capability catalogue rather than guessing unsupported routes.

The exact format/test Git blobs passed 67 isolated PHP checks with extracted current request-path and search-term validation functions. Full database/ACL execution, real initialized HTTPS and native-device acceptance remain open. The deployment gate includes tests/mobile-api-http.py.

## Current native client boundary

Native routes are advertised when ordinary public accounts are enabled. Credential POSTs use bounded application/x-www-form-urlencoded bodies; calculation POSTs use the separate bounded JSON contract below. Native bearer requests use Authorization: Bearer, not cookies. Credentials are bound to the primary HTTPS origin. Existing public routes still reject Authorization headers.

| Route | Request / purpose |
|---|---|
| POST /api/v1/device | client_id, optional scope (default account.read); returns device_code, user_code, verification_uri, expires_in and interval. |
| POST /api/v1/token | client_id and grant_type=urn:ietf:params:oauth:grant-type:device_code with device_code; or grant_type=refresh_token with refresh_token. |
| POST /api/v1/revoke | client_id and token; revokes the matching grant family without disclosing whether it existed. |
| GET /api/v1/session | account.read bearer scope; identity and grant metadata, no account password, email, cookie or owner rights. |
| GET /api/v1/structures | structures.read bearer scope; existing live typed structures.catalog operation, primary-origin links only. |

The browser user logs in as an ordinary account, opens Account → Connected applications, enters the displayed code, reviews the requested scopes and confirms or denies. The application polls no faster than the returned interval; authorization_pending, slow_down, expired_token, access_denied and invalid_grant are explicit errors. Codes expire in ten minutes; access tokens in fifteen minutes; rotating refresh credentials have an absolute thirty-day lifetime. A replayed spent refresh token revokes its entire family. The client must serialize refresh and require reconnection when the exchange result is ambiguous. Account, credential revision, public-account policy, origin and live ACL are checked; a browser session is never a native token and a native token is never a browser session. Device requests, grants and spent hashes are excluded from persistent backup copies. Native credentials introduced in core schema 61; current core schema 69, no automatic migration from incompatible development schemas.

The token envelope remains CMS API v1, not a standard OAuth token endpoint. The reviewed native calculation writes below are implemented; arbitrary native domain writes, additional clients and full HTTPS/browser/Android qualification remain open.

## Current calculation wire API (build 2026120634)

Calculation operations are registered by trusted pure technical blocks and dispatched by the existing core API. The universal core contains execution infrastructure, not subject formulas. Both site/browser and Android use the same operation contract and scheduler. Only explicitly opted-in, ready block operations are available. See [calculation service](calculations.md).

The primary HTTPS origin exposes these exact paths under API v1. The native client sends a Bearer access token with the explicit scope. Private calculation POSTs use application/json (2 MiB wire budget, strict object keys/types, no browser form origin, no token in URL). Status and result reads also use POST to keep identifiers out of query strings; they do not mutate a run. In bodies operation_version is the target calculation version, while the envelope operation_version remains 1 for the facade. The response uses the existing CMS envelope.

| Method and path | Required scope | Body / purpose |
|---|---|---|
| GET /api/v1/calculations | calculations.read | Selected available operation catalogue; typed schemas and modes. |
| POST /api/v1/calculate | calculations.execute | operation, operation_version, inputs (list of typed objects); immediate results with provenance. |
| POST /api/v1/runs | calculations.execute | operation, operation_version, inputs, request_key (32 lowercase hex), execute_at (future UTC epoch seconds), optional executor (local by default, remote only when approved); durable run. |
| POST /api/v1/runstatus | calculations.read | operation, operation_version, job_id; owned progress, checkpoint_steps, execution mode and revision. |
| POST /api/v1/runresults | calculations.read | operation, operation_version, job_id, after (-1 initially), size; committed results and next cursor. |
| POST /api/v1/runcontrol | calculations.execute | operation, operation_version, job_id, revision, action (pause/resume/cancel/purge; purge only for a terminal run). |

Example synchronous body:

```json
{"operation":"block.geometry.normalize","operation_version":1,"inputs":[{"degrees":"-30"}]}
```

A neutral installation may have no calculation provider; capabilities then report calculations_available=false and the authorized catalogue is empty. The routes remain available to read owned historical results when a block is subsequently disabled. Consent scopes are independent; existing grants do not automatically gain calculation permission. A revoked device token cannot submit or control jobs; previously accepted jobs belong to the account, not to the temporary bearer grant, and workers revalidate live account eligibility and pinned engine/settings before execution and commit. An account can cancel or pause its accepted job explicitly. Terminal owned jobs support revision-bound purge; status returns purged, results are empty, and exact submission retries return the same identity rather than recreating the payload.

The executor supports independent batches and declared typed continuation state. Computations are bounded and use read snapshots outside writer transactions; the optional trusted remote endpoint runs pure steps outside the primary database transaction. Result pages expose committed items only. The browser-only calculation.export operation creates a private JSONL file through the shared workspace writer; native export is not advertised. The separately authenticated server-to-server computestep route is not a bearer-token operation and is disabled by default. Scheduled admission shares configurable per-account/site job, item and declared-step budgets for local and remote execution. Actual retained JSON payload bytes are quota-checked at submission and growing slice commit. A saturated shared local execution scope returns 429 rather than committing a partial result. General binary result artifacts, aggregate CPU-time/throughput and multi-host qualification, live separate HTTPS node, server load and Android acceptance remain open. The primary server remains the authority for access and results; no arbitrary remote URL, shell command or code from a client.

## Implementation order and acceptance

1. External operation declarations, public read facade and version/error contracts implemented in source. Complete native DB/ACL and real HTTPS/JSON qualification.
2. Native public-client authorization, token lifecycle, revocation, per-operation scopes and current ACL; test browser/native separation, account deletion, wrong origin, replay and permission changes.
3. Shared computation definition and pure synchronous execution, then durable long-running scheduler adapter with I/O outside writer transactions, cancellation, checkpoint and result-file handling.
4. Reference website form and native Android client using the identical declared operation. Verify identical normalized inputs/results, large results and resume, offline cached reads explicitly marked stale, actual Android network/TLS and token storage, API compatibility, and real server load.
5. Register domain calculations as independent application packages only after the core contract is ready. Test exact calculation vectors, numerical precision, source/engine revision, account isolation, retries, concurrent jobs and backup/recovery. The selected calculation domain and its accuracy requirements are to be specified separately; this plan does not assume a particular formula or external service.

The anonymous, native authorization and reviewed pure calculation routes above are implemented in source. No Android APK or live remote-server qualification is claimed. The mobile app uses approved site and compute APIs; it is not an administrative remote shell.

