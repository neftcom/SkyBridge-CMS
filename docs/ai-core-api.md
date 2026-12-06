# AI and the common core API

## Current contract

`system/ai/core-api.php` uses `system/core/api.php` and `api-read-plan.php`; `cms_ai_model` and `cms_ai_web` own provider calls. An approved task declares names and versions in `capabilities.ai.tasks.<task>.operations` and `api_operations`; the declaration does not grant data access. Core marks eligible operations `ai_public` or `ai_account` (the latter only for private-own). The owner-approved fingerprint/epoch and hash of the actual typed operation catalogue bind every execution. Changed declarations, field contracts or grants invalidate pending execution.

| Operation | Scope |
|---|---|
| `search.evidence` | Public evidence |
| `public_addresses.page` | Public address catalogue |
| `structures.catalog` | Current account's authorized structures: title, url, mask |
| `scheduler.metadata` | Own task metadata, no input/result/lease/secret |
| `content.placements.catalog` | Current origin, authorized ID/revision/type/view/title/address and paging |
| `content.placement.read` | Published list/detail at reviewed placement revision; optional material revision, visible localized fields and text |

In personal account chat, public reads use the approved task; the four account operations have separate default-off `ai_read_scope[]` controls for the current request. The user authorizes the graph, not unrestricted future reads. Reapproval is needed after a declaration change. The server verifies input before persisting a request or contacting a model. Returned content can remain in private chat history; later history transfer follows consent. Guest, mixed chat and other channels receive no additional rights automatically.

The model returns `answer` or one `requests` graph, nodes containing `operation`, `version`, `input` and optional local `bindings`. One read phase executes the shared validated graph in a coherent snapshot, followed by final `answer`; it is not a full agent loop. Public nodes never inherit an account actor; bindings cannot downgrade access class. Reject actor/role/origin/session/key injection, invalid graph and unauthorized operations before execution. No arbitrary private reads, module exports or writes are granted to the model here. `content-api-read.php` checks live placement/route/publication/ACL/scope and revision; missing and denied are indistinguishable. No hidden fields, binary paths, inaccessible relations, author IDs or CSRF data. Respect display policy and locale; use common plain-text conversion. Page windows 1–200 do not limit total collection size.

Check session, membership, placement, task/grant, prompt revision and stamp before and after each model/read call and before saving. External I/O is outside a DB transaction. A private `ai.api.read.completed` or `ai.api.read.failed` event in `core_operation_events` includes verified subject, version, time and execution ID, not prompt/result/key. A failed or partial graph is not returned to the model. Revocation prevents further use/commit; data already transmitted cannot be recalled. Receipts prove execution, not external delivery.

## Planned contract

Extend this one catalogue with typed domain read/write, independent agent identity, durable delegated grant, live scope intersection, revision and confirmed or approved-policy writes, audit, budget, cancellation, multi-step scheduling and external WebMCP bridge. Reuse common API/ACL/receipts for chat, editor, constructor, diagnostics and integrations; no raw SQL/PHP/shell, credential exposure or privilege escalation. See AI-GATEWAY-02, AI-AGENT-01, AI-WORKFLOW-01 and B07-EXT-08/11 in [development-plan.md](development-plan.md).

Verify `tests/ai-core-dialogue.php`, `tests/ai-core-execution.php`, `tests/core-public-api.php`, `tests/scheduler-native.php`, actual session/origin, native PDO, denial/revocation, browser and live provider. No mock result proves delivery.
