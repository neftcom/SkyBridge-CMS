# Database performance and scaling

The authoritative model is [architecture.md](architecture.md). SQLite 3.54.1+ is the target. Shared records, independent placements, typed relations, reusable fields and explicit access give a single semantic model without a physical table per user-created structure. Use typed owned tables for genuinely separate lifecycles (messages, delivery attempts, file versions). JSON is appropriate for configuration and immutable snapshots, not a replacement for frequently filtered typed values or referential integrity.

Measure before adding an index or derived projection: identical result and permission behavior, number of reads/writes/transactions, SQLite VM instructions, cold/warm p50/p95/p99, writer wait, BUSY, WAL checkpoint latency, CPU, disk, memory, index size and restore time. Keep real predicate authorization before count/limit, stable final ID ordering, exact totals and cursor/paging. Never materialize large binary bodies to read metadata. Use batch reads and differential writes, one coherent snapshot per operation, and verify revocation after a cached read. Additional materialized projections must be rebuildable and transactionally consistent or explicitly versioned with lag; live rights still apply.

| Area | Primary implementation and test |
|---|---|
| Module readiness | `module-catalog.php`, `module-lifecycle.php`; `tests/module-runtime-batch.py`, `tests/module-health-batch.py` |
| Route and matrix | `locale.php`, `site-builder.php`, `public-addresses.php`; `tests/language-view-sql.py`, `tests/admin-page-matrix-sql.py` |
| ACL | `access-principals.php`, `access-relations.php`, `resource-access.php`; `tests/access-batch.py`, `tests/scoped-role-unification.php`, `tests/project-role-batch.php` |
| Materials | `content-query.php`, `content.php`, `history-store.php`, `translation-records.php`; `tests/content-locations.py`, `tests/content-source-union.py`, `tests/content-discussion.py`, `tests/content-write-batch.py` |
| Files | `file-records.php`, `workspace-storage.php`, `file-transport.php`; `tests/workspace-batch.php`, `tests/file-record-batch.php`, `tests/file-transport-http.py`, `tests/media-batch.php` |
| Indexes | `content-parameters.php`, `db-maintenance.php`; `tests/index-plans.py --load`, `tests/content-parameters.py`, `tests/content-filter-options.py` |

Administrative replies join `core_content_documents` by unique subject. Source groups share equivalent predicates, use VALUES for point IDs and bound the complexity of distinct predicates per compound query; all groups remain in the same snapshot with global top-N and first-authorized-source priority. Statement batching does not truncate source count. Full performance tests must use the native PDO and Python SQLite target and retain existing SQL budgets. `tests/index-plans.py --load` tests plans, VM budgets, integrity and competing readers/writers; it is not full HTTP throughput.

SQLite WAL allows concurrent readers with a writer, not simultaneous writers. WAL requires suitable local filesystem locking; use verified coherent snapshots for backup. Keep decoding images, external AI/network and delivery outside write transactions, record reservation and completion atomically. Test long readers, checkpoint pressure and interruption. Profile actual site paths on 1/20/100 structures, eventually a million materials, skewed large forum, deep hierarchy, shared placements, concurrent editors and backup. Compare full request costs and recovery before adding a search index, splitting genuinely independent sites or considering a server DB. Ordinary installation remains SQLite. FTS5, if used, is a rebuildable projection of authorized content; verify availability and recheck live ACL before results/counts. See [SQLite WAL](https://sqlite.org/wal.html), [query planner](https://sqlite.org/queryplanner.html) and [FTS5](https://www.sqlite.org/fts5.html).

## Capacity qualification

There is no account-count limit that establishes acceptable site latency. Distinguish total registered accounts, concurrently active sessions, HTTP request rate, database write transactions per second, and the read/write mix. A single SQLite file has one writer at any instant. Approximate offered writer utilization as write transactions per second multiplied by measured writer-hold time in seconds; allow headroom for variance, bursts, checkpointing and recovery. This is a planning model, not a measured throughput guarantee.

Use an isolated exact candidate on the target server. Proposed staged fixtures: 1k/10k/100k/1M accounts and 20/100/300/1000 concurrent virtual clients, with measured request pacing and distinct read-heavy public, interactive account/forum, library/search, AI-chat and scheduled-job workloads. Account and client levels are test targets, not promised capacity or product caps. Include peak write bursts, large catalogues, session persistence, concurrent maintenance and restore. Report achieved requests/second and write transactions/second, p50/p95/p99 application latency and DB lock wait, BUSY/retries/errors, WAL size/checkpoint time, CPU/RAM/storage and correctness under live ACL. Set the acceptance thresholds for the deployment before running tests, and locate the first sustained latency or queue-growth knee rather than extrapolating from a synthetic SQL-only benchmark.

The current connection contract specifies foreign keys, trusted_schema=OFF and busy_timeout=5000, but does not enforce WAL. Compare rollback journal and WAL on the actual local filesystem; qualify durability, concurrent snapshots, checkpoint handling, backup/restore and interruption before deciding the deployment default. Keep external calls, calculations and long presentation work outside writer locks. Prefer bounded projections, existing scheduler and shared record/query optimization. If measured sustained mixed-write demand cannot meet the site's latency/error goals with reasonable headroom, review a client/server database or explicitly independent site partitioning through the common core contracts. Do not fork data ownership, use a remote network filesystem for WAL, split interdependent data without an atomicity/recovery contract, or add a competing database client per module. No alternative runtime database is implied to be implemented.

## Database backend selection and portability

The approved target is two supported site backends selectable at installation: SQLite for ordinary autonomous deployments and PostgreSQL for client/server deployments. Each site has one authoritative backend. SQLite remains the only installable backend in the current candidate. PostgreSQL is selected for development because of MVCC, concurrent transactions on independent rows, foreign keys, recursive SQL, indexed JSONB, mature backup and replication. MariaDB/MySQL with transactional InnoDB are hosting-compatible alternatives; compare their SQL/locking semantics and administration requirements against the same workload. libSQL preserves the single-writer model while adding remote access and replicas; it is not a solution to a saturated writer. Evaluate the distinct Rust Turso engine only in an isolated compatibility experiment: multi-process access, concurrent transactions, triggers, strict schema, file recovery and PHP integration must be qualified. Distributed SQL engines should be evaluated only if measured multi-server requirements justify their operational cost. Redis and analytical stores may supplement caching or reporting, never replace the relational source of truth.

References: [SQLite deployment guidance](https://www.sqlite.org/whentouse.html), [PostgreSQL MVCC](https://www.postgresql.org/docs/current/mvcc-intro.html), [PostgreSQL JSON](https://www.postgresql.org/docs/current/datatype-json.html), [MariaDB InnoDB locking](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-lock-modes), [libSQL](https://github.com/tursodatabase/libsql), [Turso compatibility](https://github.com/tursodatabase/turso/blob/main/COMPAT.md).

Before approving any second backend, inventory SQLite-specific DDL, STRICT, PRAGMA, rowid, JSON functions, collations, recursive queries, partial indexes, generated columns, trigger behavior, transaction reservation, atomic CAS and journal writes, file locking, schema receipts, backup and recovery. PHP PDO drivers alone do not provide equivalent SQL or transaction semantics. Define a common core transaction and query contract; place dialect-specific statements and lifecycle/backup adapters behind it, not in per-module database connections. Retain the same logical data model, identities and permissions. Qualify identical results, isolation, conflicting writers, retries, revocation, exact data transfer and restore. Preserve original bytes for hash-bound data; a binary JSON representation must not silently change a hashed canonical document. Each site has one authoritative backend; no automatic dual writes. A second backend is only supported after independent acceptance of its full core and module suite.

### Current connection boundary

`system/database/adapter.php` declares two known adapters and their site-installation readiness. `sqlite.php` owns ordinary and read-only PDO connections, reference schemas, schema inventory, integrity checks and the SQLite writer reservation. Existing SQLite site paths remain unchanged; the current development schema is 69. The shared search ranking service uses request-owned private temporary sorted runs, without a PDO driver or a second authoritative site store. Qualify disk capacity, failure handling and latency under representative load. `postgresql.php` implements a restricted PDO_PGSQL connection/session candidate, with PostgreSQL 16+ chosen as a preliminary compatibility floor, UTF8, UTC, serializable transaction defaults, bounded lock/statement/idle timeouts, explicit schema qualification, and read-only session defaults. Remote host connections require verify-full TLS; explicit local Unix sockets use local authentication. Raw DSN options and elevated roles are refused; connection failures do not expose credentials. The connection/session and guarded-write candidate is not a site backend. The ordinary installer and bootstrap remain SQLite; an explicit unqualified engine request is refused, never mapped to SQLite.

Run the lexical source inventory (no database or user data needed):

```sh
python3 -B docs/tools/database-portability.py --summary --check
python3 -B docs/tools/database-portability.py > /private/database-portability.json
```

The report enumerates actual source paths and counts for PDO/SQLite construction, file references, PRAGMA, metadata, DDL, triggers, JSON, collation, identities, conflict clauses, temporary objects, transaction boundaries, locks, write-statement candidates, shared writer calls and backup; the module section groups this evidence by declared package and storage type. It is an audit inventory, not automatic translation or a compatibility proof. New PDO connections outside the reviewed adapter paths and the independently bootstrapped removable folder installer, and direct zero-row revision writer reservations outside the SQLite adapter, are rejected by the source gate. The standalone folder bootstrap and Python update/maintenance helpers are explicit remaining portability work; do not load unverified target code to inspect the installed database.

### Shared SQL and transaction contract

The common `cms_query` validates scalar/null parameters before preparing SQL, binds values by type, and checks preparation, binding and execution. Only trusted application-owned SQL is accepted; no automatic query rewriting. The common `cms_insert_id` obtains exactly one positive generated ID with `INSERT ... RETURNING id` inside a caller-owned transaction and closes the cursor. Account/owner, placement and navigation creation use it instead of connection-global last-insert identity. Batch insertion keeps its bounded 800-parameter statements and validates every input row before the first write. Conflicts for media claims and native device codes use `ON CONFLICT ... DO NOTHING`, leaving other constraint failures visible. Shared rate/record upserts explicitly qualify the existing row. Scheduler clock updates use a portable CASE expression; no scalar SQLite max or implicit timestamp conversion in these paths.

`cms_transaction` owns exactly one top-level transaction. A nested call is rejected without ending the caller's transaction; inside helpers compose under their caller's boundary. Normal completion commits; exceptions roll back and retain the original failure when rollback succeeds. Serialization failures and deadlocks are not automatically replayed. A failed rollback is an explicit unusable-connection error; no success or retry may be inferred. `cms_rollback_snapshot` uses the same boundary and always rolls back successful preview/inspection work: structure review includes tentative writes, so this is not a read-only authorization guarantee. Physical schema maintenance and backup remain SQLite-specific; the standalone protected folder bootstrap and filesystem compensation require separate qualification. The common writer barrier now protects cooperating logical records, drafts, document revisions, discovery policy, theme reconfiguration, discussion bridge and event acknowledgements; SQLite's reservation semantics remain unchanged. The theme backup/data_version check is still SQLite-specific.

### Writer reservation and failure contract

`cms_database_reserve_writer` delegates to the explicitly selected qualified site adapter (currently SQLite). It accepts only the closed logical kinds records, page, placement and material. Domain-specific wrappers retain their validation and authorization responsibilities; no duplicate locking SQL outside the adapter. SQLite uses one database-wide writer reservation even when no records exist; the kind only selects the known relation. The current SQLite baseline is 69.

PostgreSQL's isolated candidate uses a real versioned write to a pre-provisioned guard row in the explicitly qualified relation `cms_site.core_write_scopes` under SERIALIZABLE isolation. All legacy kinds map to the SAME guard, not independent guards: their conflict sets include shared settings, identity, authorization and journal state. An old snapshot that conflicts with the updated guard is rejected; absent or invalid scopes are rejected, not created implicitly. Independently provisioned fixture scopes allow disjoint transactions to proceed, but application scopes must be designed and verified from actual read/write/revocation dependencies. This is a conservative compatibility barrier for cooperating operations, not a completed PostgreSQL site lock design; writes which do not acquire a common guard are not protected by it. The physical site schema and complete writer/ACL review must precede enabling the backend. Neither SQLite nor PostgreSQL gets a competing module-level connection or a second canonical record store.

The adapters classify native driver failures (busy/locked, serialization/deadlock, constraint, read-only, corruption, capacity, connection/I/O, cancellation and unknown as applicable), without driver error text or parameter values. Only explicit callers with a proven rollback and idempotent database-only operation may implement bounded retry in a fresh transaction. This classification does not itself permit retry; unknown commit outcomes and external side effects require the existing recovery and receipt contracts. The SQLite maintenance corruption check shares this classification. No automatic retries have been introduced.

The shared native database adapter test exercises generated identities, bound text, rollback-only snapshots, nested transaction refusal, original failure, conflict clauses, monotonic clocks, whole-input batch validation, native writer contention/rollback, stale PostgreSQL guard rejection, independent fixture scopes, missing/readonly scope refusal and failure classes on disposable SQLite and PostgreSQL tables. A passing connection/operation fixture does not establish CMS schema, concurrency, site installation or module readiness.

### Portable access projections and typed relations

The common `cms_database_values` builds bounded tuples of explicit BIGINT/TEXT parameters; inputs remain validated by their owning domain before binding. Untyped VALUES expressions can acquire text types on PostgreSQL, so ACL actor/clock/permission and resource-scope parameters are explicitly typed. Integer masks and logical predicates use portable CASE and comparisons. Numeric-looking textual identities such as `1` and `01` are never normalized to the same integer. Membership and ACL relation batches retain their bounded parameter budget and use named derived relations.

Project subject authorization uses one live statement returning typed permission rows with a left join; PHP folds the small permission set into a deterministic bytewise-sorted list. An eligible nonmember retains an empty ceiling; an ineligible actor or stale resource revision returns no subject. No JSON serialization or database-specific aggregate is required. File grant changes update only known existing grant IDs using the typed batch relation; new grants use normal INSERT and removed grants use DELETE. Unexpected missing update rows or uniqueness conflicts fail the owning transaction. No targetless conflict-update clause, duplicated ACL writer or automatic retry is required. Ownership, revocation and optimistic revision rules remain with the domain services.

The disposable shared ACL fixture tests identical SQL on native PDO SQLite and PostgreSQL: typed numeric/text identities, blocked/personal/default/individual precedence, live role removal, project and workspace actor eligibility, stale revision, principal labels, membership and grant deltas. It is not the full PostgreSQL ACL schema or an authorization parity proof for every module. The content tree prefix predicate no longer uses SQLite GLOB. Physical collation/ASCII login uniqueness, canonical text and JSON field extraction, all remaining access-filter predicates and schema triggers still require independent port/qualification.

### Connection-bound SQL text and JSON contracts

Native connections retain their opening adapter; common writer reservation and SQL-fragment helpers use that connection, not a second connection selected by a module. The current site adapter remains SQLite. A PostgreSQL fixture connection cannot silently receive the SQLite writer reservation or SQL syntax; unregistered native non-SQLite connections are refused. Direct native SQLite fixtures and protected SQLite inspection remain supported.

The common helpers generate only fixed column/field expressions, never request-provided SQL: `cms_database_contains_sql` uses literal, case-sensitive substring matching with bound parameters (no LIKE wildcard interpretation); `cms_database_json_text_sql` reads a string member of a stored JSON object and returns NULL for missing/null/non-string values; `cms_database_ascii_order_sql` preserves the non-null SQLite NOCASE ASCII-only ordering through deterministic PostgreSQL C collation and explicit ASCII folding. JSON text is stored unchanged; PostgreSQL extraction uses JSON rather than JSONB and the first matching member, preserving SQLite's duplicate-key extraction choice in the tested object cases. JSON values with incompatible Unicode escapes, numeric/object/array extraction, full Unicode editorial folding, exact null ordering and physical collation/index design remain separate qualification requirements. Do not silently coerce invalid or missing policy values into a permission grant. These helpers are used for selected content group/placement queries, material conditions, chat message search, and Sitemap result filters. Protected editorial title matching now uses shared Unicode folding over authorized ordered candidates and bounded translation batches rather than a SQLite callback. Persistent folded projections and measured query plans remain open.

### Module writes and backend qualification

All selected modules participate in the backend contract. The source inventory reports every module from its manifest, including module-owned template source, owned DDL and lexical candidates for writes, transactions, SQLite-specific expressions and common core writer calls. It does not claim that a module with zero matches is portable. The six current SQL modules (AI Chat, Text Library, Sitemap, Payments, Astro Calculations, Astro Interpretation) need equivalent physical DDL, indexes, constraints and receipts on each backend. Record-storage modules need the shared generated record schema and core writers; modules with no owned tables still need qualification of their shared service calls, placement configuration, permissions and events.

Selected runtime migrations include AI Chat statement-generated identities, NULL-safe guest/member identity checks and monotonic read cursors; Text Library generated work/edition/section identities; Sitemap completion/backoff clocks, due ordering and typed result filtering. No module schema version changed. Schema preparation currently refuses non-SQLite connections before touching any module object. A fixture-level query success cannot authorize installation or activation. The install/update gate must eventually validate the exact backend, complete core schema, selected module schemas, dependency composition, migration receipts, transaction/CAS/authorization parity and backup/recovery. No per-module engine choice, dual write, peer-table writes or independent connections.

### Physical schema candidate and shared record storage

The PostgreSQL 16+ development catalogue at `system/database/postgresql/catalogue.json` declares a **non-installable physical candidate** covering all logical core tables of schema 69. It pins the reviewed SQLite source DDL by Git blob identity. The separate, explicitly authored physical DDL covers the current logical core inventory (accounts, native credentials, sessions, owner, records and rows, module/schema metadata, rates, media references, operation journal, scheduler, calculation items, shared group/membership, named and scoped roles, page/document/placement and route relations, material types/fields/values/links/choices, translation and history, publication/import receipts, branding, workspaces, binary payloads, file versions, paid entitlements and rebuildable title-index state/postings), plus the PostgreSQL-only versioned writer guard. All integer identities, revisions, clocks and byte budgets use BIGINT; generated identities support explicit restore values. The physical candidate preserves JSON as exact text, uses typed JSON predicates for validation, bytewise C collation and explicit ASCII-folded unique indexes where SQLite uses NOCASE. Account/email case-insensitive lookup queries must still be ported to the same fold expression. PostgreSQL sequence reseeding, large index key bounds and all collation/search edge cases remain open.

`cms_module_record_schema_sql` expands only the fixed record-table names and module namespace in a trusted DDL template; it is not a general SQL translator. The existing SQLite migration SQL bytes and receipts remain unchanged. The native candidate creates both record tables for every installed-distribution record-storage module and tests its actual common writer, row identity, namespace and FK cascade. Each SQL module owns its reviewed physical candidate, declared in the existing manifest's `database_candidates.postgresql` field with the logical schema version, exact logical DDL blob hash and exclusively owned table list. The fixed package member is `schema-postgresql.sql`. The shared core catalogue contains no private module inventory; the qualification fixture discovers only modules in the selected distribution. Every current SQL module now declares a physical candidate: Sitemap, Payments, Astro Calculations and Astro Interpretation for logical schema 1; AI Chat and Text Library for their current logical schemas 6 and 6. The same record-table generator covers the selected record-storage modules. The isolated signed runtime candidate verifies pre-provisioned module storage and baseline receipts without lazy PostgreSQL installation. Ordinary site installation and production schema mutation remain disabled; complete module/query/concurrency parity and production permission/search-path policy qualification are required.

The candidate journal uses append-only triggers (including PostgreSQL TRUNCATE refusal) and an actor-existence guard with a row lock; historical actor IDs survive erasure. Scheduler and calculation DDL retains lease/revision constraints, generated UTF-8 byte budget and account-deletion cleanup of private inputs and outputs. The scheduler reservation now delegates to the common writer barrier rather than a private zero-row UPDATE. The current SQLite baseline is 69; Text Library is schema 6.

`tests/database-schema-candidate.php` runs the real candidate SQL in an empty disposable local PostgreSQL schema (transactional creation/rollback, exact declared table inventory, valid constraints/indexes, no foreign schema references). It exercises native account identity/uniqueness, foreign key revocation, actual record and rate writers, module rows, scheduler reservation/claim/completion, immutable journal and Sitemap queue. It also runs the corresponding operations against actual SQLite DDL and checks existing record migration bytes. PostgreSQL test output provides SHA-256 digests of the executed physical SQL, including generated module tables; these are qualification evidence, not installed migration receipts. An isolated fixture PASS is not a site release or authorization parity proof.

### Groups, roles and project authorization

The shared PostgreSQL access candidate preserves the existing typed physical relations, generated non-writable principal identities, project permission catalogue, active owner membership FK (deferred circular dependency), local role restrictions, individual site grants and read-only compatibility projections. PostgreSQL's normally writable simple views are made non-updatable; all mutations still go through existing core writers. Group, role and membership identity triggers, private chat membership restrictions, individual-permission owner exclusion, and project event revision and deletion guards remain effective. Project event validation locks the matching resource revision rather than reading a generated domain before it exists. No new module-to-module access or independent ACL store is introduced.

The native shared fixture exercises actual site permission inheritance and override, project creation, delegation, invitation acceptance, revocation, stale revision refusal, ownership transfer, event integrity and shared private chat membership. The Veda-only wrapper also runs actual archive and interpretation writers against their native physical candidates, including exact chart/ruleset payloads, actor isolation, idempotency, revision checks, review/withdrawal and deletion cascade. These are isolated domain and DDL tests, not full site readiness. Material and placement masks now have their actual content/page relations and trigger candidates; AI Chat's full physical candidate uses the actual page/block and membership relations.

### Content, page and module physical candidates

The PostgreSQL content DDL candidate and trigger group cover the content, page and associated logical trigger inventory against the current logical core schema 69. Mutual document and binding foreign keys remain deferred, with the cyclic DDL dependencies resolved explicitly. Content parameters use the same one-field/one-parameter logical registration contract, with a native UUID-generated identity and statement RETURNING rather than SQLite rowid. Typed field, reference, choice, translation, publication, managed placement and scoped-role invariants retain database-level enforcement. Read projections are non-updatable. The native fixture checks actual page and placement writers, address collisions, typed values, root/reply separation, translation restoration, publication and module-owned writes.

PostgreSQL stores the shared history version as canonical text with an indexed generated BIGINT projection for material and translation revisions, while page and template tokens remain opaque text. The common history API reconstructs the original int/string identity and uses numeric order for revision lookups and comparison. SQLite ANY storage and the logical snapshot bytes stay unchanged. Native portable archive fixtures verify the logical representation; production backup/restore admission remains open. Shared immutable JSON path functions serve query predicates, indexes and triggers, preserving first-member selection and raw JSON bytes. Exact parity for incompatible escaped Unicode, noncanonical historical JSON and all type/coercion edge cases remains to be qualified.

The content value index uses a bounded field/entry range rather than storing arbitrary text in a PostgreSQL btree tuple; the full canonical value remains in the row and exact comparisons still filter it. Query performance and index-key bounds must be verified before site qualification. AI Chat retains generated member/guest identities, conversation and reply foreign keys, pending-request uniqueness and the common external receipt contract. Text Library retains bibliographic and research relations and current material references, not a second text store. Native selected module writes are exercised without network or AI calls. Physical DDL availability is not a site installation permit.

### Workspace, binary payload and paid-rights candidates

The native workspace candidate retains the actual seven logical tables, deferred head-version foreign key, immutable version and payload receipts, top-level policy constraints, role-scoped grants, cycle prevention and last-reference payload release. PostgreSQL uses BYTEA with the existing ordered 262144-byte block representation, SHA-256 verification and logical quota charge per retained version. No large-object side store or public path is introduced. Existing file copy and ancestry writers bind explicit text identities, and the block writer verifies every binary binding and execution. Candidate tests exercise real file creation, revision, ACL replacement/revocation, binary round-trip, copying across owners, logical quota, trash, final payload release and empty files. The backend's client buffering, long-name index capacity and concurrent upload/purge cases still need dedicated qualification before use on a live site.

Paid entitlements and usage receipts have their native PostgreSQL tables and triggers. The entitlement row is locked during use validation, and the existing insert/debit transaction still rolls back both the receipt and balance. A purchased right must also pass the live resource ACL. The Payments candidate belongs to its module and preserves exact minor-unit amounts, idempotent unpaid orders, immutable quote terms, actor isolation, terminal cancellation and retained history on account erasure. The catalogue index omits the potentially large title from its physical btree key, without changing the exact title ordering. No settlement adapter, live payment capture or new public fulfillment route is introduced. Synthetic verifiers exercise the existing internal fulfillment and use services, including a stale serializable debit snapshot.

The physical-schema fixture now derives the expected table, view, named index, trigger and FK inventory independently from the deployed logical baseline and every selected module's declared storage. It requires all SQL packages to declare a candidate, exact table coverage except the PostgreSQL-specific writer guard, all logical views, logical trigger relation/timing/event coverage, named index relation/uniqueness/partial status and total FK count. It separately checks PostgreSQL constraints/indexes are valid and no foreign schema references occur. This is a completeness and selected behavior gate, not a proof of equivalent arbitrary check expressions, index performance, permissions, restore or production readiness. The native physical-schema plan and fingerprint candidate below now provide independent reference comparison. Production storage and trust of the installed receipts still need lifecycle qualification.

### Physical plan, independent reference and schema receipts

`CmsPostgresqlSchemaPlan::create` uses only the deployed core catalogue, its exact logical source pins, the common current module schema API and each selected module's validated manifest/physical DDL. It requires the complete logical core baseline, rejects unknown or duplicate packages, namespace overlaps, unsupported schema versions and unqualified forward steps. The deterministic plan SHA-256 binds backend, logical version, exact source bytes, ordered physical DDL parts, relation ownership and all selected packages (including no-table modules). Selection order does not change the plan. There is no request-supplied SQL or separate per-module database connection.

`system/database/postgresql/schema.php` reads native catalogue metadata in one serializable transaction with a fixed, restored deparser search path and quoting settings. The fingerprint covers schema owner/ACL, tables and views, columns/types/defaults/generated expressions/collations, constraints and their validity/deferral, internal RI-trigger descriptors, indexes and flags, user trigger definitions and enablement, functions including bodies and settings, identity sequence definitions and ownership, and FK/trigger-function boundaries. Hashes exclude transient OIDs, data rows, sequence current values, database statistics and raw user data. The reference is scoped to the PostgreSQL major version and role/ACL context; it is not assumed to survive an engine or privilege change unchanged. Unknown supported-family objects are detected by the exact inventory/digest; unsupported schema object families are rejected rather than ignored. External incoming/outgoing foreign keys and cross-module FK/trigger ownership violations are rejected.

The trusted plan builds an independent clean reference in a rollback-only transaction, then the actual test schema is checked against that exact receipt, including core and per-module scope hashes. The fixture creates core alone, a mixed selected composition and the full Veda/open composition. It checks repeatability across recreated OIDs, rejection of changed defaults, constraints, views, indexes, trigger state and function bodies, sequence definitions, ACLs, extra objects, unsupported types, policies and foreign references, and stability after ordinary writes. The existing SQLite object hash format is unchanged; common core/module readers now share the same SQLite catalogue-hash function. The core and module SQLite lifecycles explicitly reject PostgreSQL.

Candidate execution is restricted to CLI, local socket, the owned disposable qualification database `cms_adapter_fixture`, a serializable transaction and an absent `cms_site` schema. The reference cannot be minted from an existing database; verification never executes DDL from database metadata or receipts. Receipts are emitted as qualification evidence in CI, not as self-certified installed database metadata. The next candidate layer adds authenticated private receipt persistence, a split-role privilege contract and transactional sequence recovery. Production trust/key provisioning and receipt delivery, global role/extension policy, complete dependency checks outside the selected schema, signed updates and full backup/restore remain open. No schema digest by itself proves data integrity, runtime correctness or protection from a database administrator.

### Authenticated receipts, split roles and identity recovery

`CmsPostgresqlSignedReceipt` authenticates a bounded, canonical JSON envelope using a detached Ed25519 signature and a pinned external public key. The signed baseline evidence binds the deployment ID, database name, owner and runtime role identities, logical schema, PostgreSQL major version, exact composition plan and physical reference fingerprint with its per-module scopes. The reader rejects modified payloads/signatures, untrusted keys, other deployments/compositions, noncanonical data and unsafe files. Only verified evidence can be published to a private 0700 directory as a 0600 regular file, using an exclusive staged file, flush/fsync and atomic non-replacing link. Verification never accepts a database-supplied key or SQL. The current prototype signs only synthetic fixture evidence with an ephemeral key; production key provisioning, signed release delivery, directory durability and authenticated migration checkpoint chains are not yet qualified. Site identity and database name are explicit deployment context, not a cryptographic proof of unique cluster identity.

`CmsPostgresqlRoles` separates schema ownership from a dedicated native application login. The fixture owner applies reviewed DDL and grants; the runtime gets only schema USAGE, table DML required by the trusted core/module services, read-only views and schema receipt tables, SELECT/INSERT on the append-only journal, SELECT/UPDATE on the writer guard, sequence USAGE and invoker function EXECUTE. PUBLIC access to site objects is revoked. Runtime may not own schema objects, inherit roles, create databases/schemas/tables (including temporary tables), mutate migration receipts, change triggers, truncate tables, set sequence counters, change to the owner role or bypass triggers. Effective privileges, ownership, parameter grants and function security settings are rechecked alongside the signed physical fingerprint. This is a shared trusted-application role, not database-enforced per-user/per-module row authorization; existing core ACLs remain authoritative. Global privileges and production deployment/provisioning are separate qualification work. CI provisions a separate peer-authenticated fixture login; no live credentials are stored.

`cms_pg_fixture_reseed_inside` uses the common owned-sequence metadata projection. It is restricted to the disposable offline PostgreSQL qualification database, requires closed database admission (CONNECTION LIMIT 0), refuses any remaining backend after refreshing the activity snapshot, locks the participating tables in stable order, validates the entire supported identity configuration, and uses transactional ALTER SEQUENCE RESTART rather than nontransactional setval. The next identifier is at least the surviving maximum plus one and never below the current sequence high-water mark. Exhausted/unsupported counters fail closed. Recovery does not rewind a counter after rows are deleted and rollback restores the original sequence restart state. The fixture now accepts a validated source next-identifier floor for an owned sequence, including deleted identities, and does not rewind a target. Authentication of full-site backup checkpoints and live restore remain unqualified.

Native qualification tests cover separate logins, ordinary core and module writes, explicit privilege denials, forged/foreign/unsafe receipt rejection, independent reference equality, recovery conflict, restart rollback and post-restore generated IDs. SQLite schema and its established receipt mechanism are unchanged. PostgreSQL installation and forward updates remain disabled.

### Portable logical data qualification

One backend-neutral data contract covers the current logical schema and an
explicit selected module composition. `system/database/portable-plan.php`
builds the trusted SQLite reference from current core DDL and selected
module manifests, compares every ordinary table to the existing PostgreSQL
ownership plan, and derives stored/generated columns, primary keys,
foreign-key relations, triggers, and identity policy. The closed
classification includes the backend-only writer guard, schema receipts,
ephemeral authorization credentials, durable rows, history, ordered
dependencies, trigger-maintained rows, quiescent jobs and projections.
Every core relation and SQL module table requires an explicit classification;
a new or obsolete table fails closed. Record modules share the same record
schema and no-table modules still enter the composition. On PostgreSQL the
independent physical receipt and native ordinary column/identity types are
verified before reading. No archive is a source of DDL or permissions.

The common `cms.portable-data.fixture.v1` envelope contains the logical plan
digest, module versions, every disposition, selected table columns, source
engine, canonical rows, row counts, SHA-256 and next identifier floors.
With an explicit module composition the executable fixture exports every
persistent logical table, including ACL, history, file versions, receipts of
domain actions and all selected module relations. It excludes ephemeral
browser/native/guest credentials and backend-specific physical/schema
receipts; those receipts must be rebuilt from independently trusted target
metadata. The export refuses unsettled worker state and expired guest
conversations rather than carrying live leases or replaying uncertain
operations. Additional record-level policy and domain reconciliation are
required before production export. The source remains untouched. SQLite
fixtures must originate from the trusted in-memory factory, retain their
exact reference schema and have no attached DB or shadowing temp objects.
PostgreSQL export retains the existing disposable local owner, independent
schema receipt and offline admission/drain gate.

Integers are canonical signed 64-bit decimal strings; text stays exact UTF-8
(including original JSON whitespace), binary bytes are lowercase hexadecimal
and NULL remains NULL. The history version is kind-dependent: numeric for
material/translation and textual for page/template in SQLite, mapped to
canonical text in PostgreSQL. Derived generated columns are not copied as
independent data. The existing file service verifies complete payload lengths
and SHA-256 and, for the complete export, file-version references and root
policy. The envelope digest detects corruption, not authenticity.
Production manifests need independently trusted authentication and a
confidentiality policy; fixture contents are synthetic only.

The common restore service retains the explicit ten-table raw fixture and
supports complete logical reconstruction only from a privately pinned
checkpoint with an independently retained size, digest and composition
receipt. It refuses raw full-scope input, an already used target (including
changed identity floors), credential/lifecycle rows in the destination or a
changed PostgreSQL write guard. An independently built pristine reference
provides the exact initial seed rows. The target must be an in-memory SQLite
fixture or the restricted disposable local PostgreSQL owner fixture with
admission closed and all other sessions drained.

A complete restore reconstructs final state rather than replaying
publication, debit, event and other business writers. In this **isolated
test schema only**, reviewed SQLite trigger definitions are temporarily
removed and recreated verbatim; PostgreSQL ordinary user triggers are
temporarily suspended. Native foreign-key enforcement is never switched
off: SQLite defers its FK checks to the end of the transaction and
PostgreSQL temporarily defers the exact existing foreign keys (without
disabling RI triggers or using NOT VALID). The source never supplies DDL.
All pending checks must succeed, original trigger/FK definitions must match
the independently derived schema receipt, and the same transaction includes
identity reseeding and exact canonical readback of every imported relation.
Any error rolls back rows, DDL and sequence changes. These operations are
unavailable against a real installed site.

The shared final-state checks cover mandatory type/placement access roles,
owner separation, private-chat membership, documents and reply
relationships, reply high water, publication membership, typed links and
values, reachable content/workspace/library hierarchies, workspace root
policy and file-version domain, paid balance/usage time, and durable
operation-resource identities. Existing file verification validates payload
bytes. Historic actors may have been deleted, revisions may have advanced,
and a revoked entitlement retains past uses; no debit or publication
creation is replayed. These checks complement the trusted source checkpoint
and native constraints; they are not a complete audit of every module's
business semantics. Unsettled scheduler, chat, sitemap, library and
content-delivery attempts block complete export. Further record-level
policy and reconciliation remain required for production.

All fifteen generated logical identities now use durable monotonic
allocation: SQLite INTEGER PRIMARY KEY AUTOINCREMENT and PostgreSQL
GENERATED BY DEFAULT AS IDENTITY. The current development core schema is
68 and Text Library baseline is 6. Workspace grants and the seven
Text Library generated identities no longer use plain SQLite rowid.
The export/restore contract always carries the source high-water floor,
including empty relations and previously deleted rows. The target never
rewinds its own counter; explicit restored IDs and transactional reseeding
use the native counters. No compatibility branch for the cancelled
development rowid format is retained; an incompatible development database
must be preserved and handled by a separately reviewed data transfer,
never opened or changed automatically.

The shared private recovery publication service also serves authenticated
PostgreSQL schema receipts: an exclusive 0600 staged file is flushed,
re-read and SHA-256 verified, linked without replacement, then the private
directory is flushed and the published bytes verified. Checkpoint import
refuses changed files, unsafe permissions, symlinks or wrong composition
before issuing writes. The fixture checkpoint's independent digest is not a
signed production migration receipt. The bounded raw JSON fixture remains a test transport only.

The common portable ZIP candidate (`system/database/portable-archive.php`)
uses version 3 of the archive manifest, with an explicit fixture kind and
one canonical JSONL member per persistent table. It reuses the same
logical schema, scalar validation, source sequence floors, source
quiescence and native schema gate. Integer primary keys are ordered
numerically, text keys by binary collation, and history-version keys by
their canonical text spelling. Keyset batches keep the native PostgreSQL
result buffer bounded by the chosen page size, rather than a whole-table
fetch; each row is written to a private staging stream with a running
SHA-256 and exact count. File payload verification also reads bounded
keyset pages and carries the common byte-hash state across chunks.

The manifest records the exact plan/composition, source engine, each
member's byte count, row count, SHA-256 and next identifier floor. The
existing ZIP metadata/path/size validation and file-stream digest service
verify the complete member inventory, typed canonical rows and strictly
ordered unique primary identities. A protected non-replacing ZIP is
published only after independent staged and archive readback; its outer
size/digest receipt is retained separately. The caller chooses staging
disk and single-row memory budgets; these are not product limits. This
candidate is not accepted by the ordinary site backup API without an
independently selected portable contract. The same ZIP now has an isolated
streamed restore candidate. It verifies the separately retained outer
receipt and all canonical member streams before writes, retains the
read-only ZIP handle, then consumes and verifies each member again while
inserting through the common transactional reconstruction stage. The
pristine target comparison and final readback use the same bounded
keyset receipt scan as export: only counts, hashes, byte sizes and next
identity floors are retained. The final target member receipts must
exactly equal the archive's; native schema, relational and file-byte
checks and a final confirmation of the original archive identity and
digest must succeed inside the transaction. An error rolls back rows,
DDL and counters. The caller supplies uncompressed byte, single-row and
page budgets for the runner; no product-wide row or archive size limit
is introduced.

The native tests must cover both transfer directions, budget and used
target refusals, immutable source checkpoints, and structurally valid
member streams with invalid foreign keys, paid balances or payload
hashes. The bounded raw JSON fixture remains a small test transport only.

Streamed restore also reconstructs the existing lifecycle relations
within the same transaction. The target's independently verified schema
and current deployed manifests supply core/module versions, logical
baseline migration hashes and native table/index/trigger ownership receipts.
The archive is never the authority for those rows; old timestamps and
migration history are not fabricated. SQLite's user_version is set to
the current consolidated baseline. The core baseline has no forward
migration receipts. All selected modules, including those without
tables, receive a current logical baseline row; native object hashes
are regenerated for the target rather than copied across dialects.

The isolated receipt verifier compares exact composition, ownership,
versions, logical hashes and complete target-native object receipts.
SQLite reuses the ordinary module receipt checker for compatible
modules. Auxiliary native objects remain covered by the independent
full schema reference. The common module-object registry includes tables, indexes and named
row-local rejection triggers. Payments uses this ordinary ownership
contract, and SQLite verifies the deployed trigger-bearing baseline
independently of its receipt rows. Native PostgreSQL trigger names are
projected to their module-local names; native functions remain covered
by the full reference receipt. PostgreSQL's protected runtime lifecycle is now a local split-role candidate;
ordinary site deployment, activation changes and forward updates remain unqualified.
Successful reconstruction is not an installation or activation grant.
Missing/tampered receipts and a previously initialized target are
rejected; row, schema and receipt changes roll back together.

The read-only SQLite snapshot bridge accepts an independently pinned,
private, sanitized current-schema disk image produced by the existing
`cms_db_snapshot_file` service. It verifies native file identity, size and
SHA-256, rejects journal/WAL/SHM sidecars, checks exact installed-module
composition and current ordinary lifecycle receipts against deployed DDL,
and refuses remaining authorization sessions, unreviewed objects or
unsettled work. The snapshot is never a writable reconstruction target.
The native qualification creates a disk-backed source through the ordinary
core and module schema installation services, makes its physical backup,
exports it as a portable ZIP and exercises both transfer directions. This
is a database-level source bridge, not yet complete installed-site recovery.

The signed checkpoint candidate reuses one canonical Ed25519 evidence
envelope for both PostgreSQL schema receipts and portable archive receipts.
A trusted operator supplies the independently selected site ID, checkpoint
ID, operation-plan digest, logical composition, source/target engine and
public verification key. The detached signature binds those fields,
creation time, exact archive size/hash and the physical source snapshot
receipt when available. The private key remains outside site settings,
database and archive. Verify both the signature and exact archive bytes
before restore. Persist the verified envelope separately in a protected,
non-replacing file; an archive without a matching authenticated receipt is
not an authenticated checkpoint. Signed restore retains the existing
pristine isolated destination and transaction gates; a valid signature
does not authorize live migration, activation, schema changes or cutover.
Native qualification checks wrong keys, changed bytes, contexts and
compositions and a signed SQLite/PostgreSQL round trip.

Disk content inventory, key provisioning for a real deployment, integration
of authenticated checkpoints into the live maintenance gate, production-scale
measurement and ordinary backup/retention integration remain open.
The current module guard contract permits only a consolidated baseline
CREATE TRIGGER BEFORE UPDATE OF owned columns with an optional OLD/NEW
row-local predicate and one SELECT RAISE(ABORT, literal) action. It rejects
unknown columns, other relations, arbitrary expressions/functions and
forward trigger migrations. Both physical schemas admit trigger receipts.
The ordinary SQLite disk-source qualification now includes Payments when
the package is present, and rejects missing guards and cross-namespace
triggers. It is not approval for live PostgreSQL installation.
The private ZIP contains confidential data; signing is not encryption.
No live-site restore or backend selection is authorized by the fixture.

Native qualification must exercise full-scope round trips, deferred cycles
(pages/documents, project owner membership, file head/version), tombstones,
deleted actors and historical revisions, exact seeded roles and publication
IDs, retained reply floors, revoked paid uses, module-owned data, bad FKs,
incorrect balances, corrupt payloads, rejection of a used target, rollback
of trigger/constraint changes, and real non-reuse of deleted identities across both transfer directions. Rebuild backend-specific lifecycle receipts, qualify all module
semantics, stream rows and disk members through the existing archive
path/size/hash verifier, persist an authenticated complete checkpoint before
migrations, independently verify the target and preserve the source until
explicit protected backend switch. PostgreSQL site installation remains
blocked.

### Verified runtime admission and shared baseline receipts

The common `system/database/baseline-receipts.php` now owns derivation,
registration and exact readback of current core/module lifecycle metadata.
Portable reconstruction and initial isolated PostgreSQL preparation use
the same physical object projection and logical baseline hashes. Receipt
writes are limited to verified private SQLite fixtures or a drained local
PostgreSQL owner fixture with admission closed; arbitrary caller rows
cannot replace the baseline.

The PostgreSQL runtime candidate admits a distinct restricted login for
one serializable transaction only. It establishes a local fixed search
path, verifies the independently signed schema and effective privileges,
reconciles all current logical and native module receipts, and then calls
the requested trusted application operation. A read-only scope uses native
transaction read-only mode. The observed native catalogue is reused for the
receipt projection rather than fingerprinted a second time for that read.
Core schema checks, individual/batch module readiness, schema status and
reuse of already registered module storage enter the ordinary kernel
functions. Missing modules cannot be lazily installed, and a runtime role
cannot upgrade, create DDL or replace ownership receipts.

A transaction-local marker and request-local scope reject use outside the
admitted transaction, changed namespace/role/isolation, and reuse of a
cached module schema reader in another transaction. They are not independent
credentials. The callback is trusted application code and must not end the
transaction or perform DDL. Native split-role qualification covers missing
or changed receipts, owner refusal, read-only writes, ordinary module
readiness and shared core/module writers. Production key/config provisioning,
concurrent maintenance exclusion, complete SQL and authorization parity,
runtime performance and actual installer/site bootstrap remain open.
The candidate deliberately refuses all databases except the disposable
local qualification database. PostgreSQL installation is still disabled.

### Authorized material and discussion read path

The material list compiles the live authorization, publication, group and
placement predicates once inside a read transaction. The exact total uses
the same predicate without a translation join; only returned localized
rows read their translation projection. Detail reads remain single-row
reads with no redundant total query. Neighbor navigation uses the same
snapshot and order. Sorting reads only the needed field definition columns
and keeps public, active typed bindings and NULL-last semantics.

The connection adapter owns ASCII-insensitive title order, including
fallback from an empty translation, and the rank of an ordered JSON list
of pinned identities. PostgreSQL uses bytewise ASCII folding and JSON
array ordinality; SQLite retains native NOCASE and JSON iteration. Pins
never grant access. The common discussion tree preserves same-thread
joins, excludes hidden ancestor branches and returns activity no earlier
than the root publication. Page counts and clamps use portable integer
expressions; administrative discussion paging shares the core query-page
snapshot. Placement catalogue type/set reads use the existing typed JSON
text predicate rather than a separate SQLite expression.

The native content-read regression runs the actual common core functions
against disposable SQLite and PostgreSQL physical schemas. It checks
exact authorized totals and order, translations, pins, detail and neighbor
reads, reply visibility, empty pages, live access changes and rollback.
These tests do not authorize deployment or establish mixed-load capacity.

### Material definition and membership mutation

The common field catalogue supports a point field projection: a scalar
field edit does not load choice options of unrelated fields. Choice
definition updates validate every removed key before any deletion, retain
referenced keys, and execute only changed options through the common
bounded insert/upsert writer. Unchanged option rows are not rewritten.
The type revision CAS and option changes remain in the same transaction.

Material creation and editing validate only the selected grouping keys;
an empty selection does not read the group catalogue. The owner-side
bulk group operation checks the target group revision and every selected
material revision within its original source scope before making changes.
Memberships are projected in bounded batches. Each changed material
retains its own CAS, immutable history and private event; a no-op does
not create a revision. The whole selection rolls back on failure.

Typed field values and mixed-type choice-filter relations now bind
explicit text tuples on both databases. Group and material deletion
use the common typed JSON text extraction and literal membership guards,
including direct and pinned placement identities. Forum topic counts use
a portable integer aggregate and placement groups retain bounded joins.
The native content mutation companion exercises these actual functions,
including option removal, live group changes, stale revision rejection,
history/event counts and deletion dependencies. The separate catalogue
fixture measures query counts for large option and group batches.
No physical schema change is required. Full Unicode editorial search,
other write paths and production mixed-load qualification remain open.

### Native connection qualification and port

The SQLite fixture uses the target PDO library and checks ordinary/read-only connections, isolation of reference schemas, writer reservation and FK/integrity checks. A separate disposable PostgreSQL workflow creates a non-superuser local role and isolated test database and checks actual PDO_PGSQL connections, transactions, rollback, FK rejection, a concurrent snapshot and SQLSTATE 40001, stale CAS and read-only refusal. It creates only disposable operation and guard fixtures, not the full CMS schema, and does not qualify remote TLS. A connection fixture pass is only evidence for that adapter.

PostgreSQL defaults to Read Committed; choose explicit isolation rather than inheriting the server default. Serializability and retryable SQLSTATEs must be tested for actual CMS operations; no blind retries of side effects. SQLite's zero-row UPDATE acquires its writer lock, while an equivalent PostgreSQL query does not protect the same logical resource. Design scope locks/CAS and unique constraints by operation and keep the read/authorization/write relationship atomic. Do not implement compatibility by a global SQL text replacement. References: [PDO_PGSQL DSN](https://www.php.net/manual/en/ref.pdo-pgsql.connection.php), [PostgreSQL isolation](https://www.postgresql.org/docs/18/transaction-iso.html), [transaction characteristics](https://www.postgresql.org/docs/18/sql-set-transaction.html).

Before site use, implement and qualify one logical schema with separate physical DDL and migration receipts, all common queries, module lifecycle, installer bootstrap and protected backend config, backup/recovery and checked offline cross-engine transfer. Retain the single shared authorization and operation journal, exact canonical bytes and stable identities. No new PostgreSQL-specific mode is exposed to users until the full selected composition passes native and browser qualification.

### Shared publication-route SQL

Route availability, publication scope, placement instances, content search, media references and the site builder use the same connection-aware route builders. Backend adapters supply typed JSON text extraction and statement-time Unix seconds. Visibility predicates preserve NULL behavior explicitly, and route aggregation uses portable integer flags. SQLite remains the default only for offline SQL-generation fixtures without a connection. Qualify actual PostgreSQL material mutation, reference guards, publication events and route lookup against the same schema; adapter-only success does not authorize PostgreSQL site installation. The site-builder read projection is separated from its mutation entry points without introducing another publication model.

### Canonical search and read-side optimization candidate

Shared search uses canonical Unicode decomposition, full default case folding and NFC composition with the existing Russian U+0451/U+0435 equivalence. Combining marks are kept in searchable words and grams. Excerpts map folded byte offsets to original grapheme clusters; authored text is not rewritten. Require mbstring and intl, without a partial Unicode fallback. The library stores a revision marker in its existing rebuildable postings for each section (not a new table or authoritative record). A missing or mismatched marker refuses indexed search before matching; the existing owner rebuild is transactional. The marker includes runtime Unicode providers so a backup restored under changed runtime data is not silently treated as a current index. Frozen news receipt identities retain their original hashing semantics; new keyword matching uses common search. Schema versions are unchanged.

The site-builder shares one policy value, does not scan occupied slugs unless offering a new structure, and obtains the peer type with the database JSON adapter. Guarded reads retain NULL for invalid JSON on both dialects; default indexed JSON expressions stay unchanged. Visualizer saved-view reads use a common revision+payload snapshot rather than two configuration lookups. No new cache, direct module connection or competing data store is introduced.

Qualification still requires actual native SQLite and PostgreSQL, including editorial title filtering and the new driver-independent ranking implementation, module lifecycle and query audits, restore/installation and native HTTP/performance tests. Run tests/search-unicode.php under the full runtime, tests/public-search.php, tests/text-library-model.php, tests/database-json-guard.php, tests/core-visualizer.php and tests/admin-page-matrix-sql.py --native; also run the portability inventory, both physical schema suites, signed backup round trips and end-to-end admission. This source package is not evidence of a passing server run.

### Shared search and module query portability

Search ranking spills sorted runs to private temporary files at 512 records or 1 MiB of serialized input per batch (an individual record can exceed that threshold). Binary merge levels bound open runs; exact first-arrival tie handling, URL deduplication, five sort orders and clamped pagination remain unchanged. No SQLite or PDO ranking connection is opened. Storage failure is explicit; disk capacity, cleanup, throughput and native HTTP acceptance remain to be qualified.

Editorial search applies the existing authorization/scope predicate before title, identifier and translation matching with shared Unicode folding. Translation candidates are fetched in batches of at most 192 identifiers; counts and pages are exact. Empty searches retain direct SQL paging. Component placement counts are batched only for the selected page. Contact Inbox and Sitemap now use guarded nested JSON and exact record identity fragments from the common adapter, with byte-based queue budgets. No physical schema version or installation admission state changes.

The independent PHP/SQL oracle, native two-engine search/read/mutation suites and dialect-fragment checks remain required. Compare exact ordered results, deduplication and paging; measure native HTTP and workload performance, including disk exhaustion and cleanup.

## Scheduled database diagnosis and reviewed repair

The common diagnostics scheduler has a separate full database check interval (`db_full_interval`, 1440 minutes by default when monitoring is enabled; 0 disables scheduled full checks). The full check inspects database integrity, foreign keys, core schema, installed module schema and ownership receipts inside a read-only snapshot. An attempt timestamp is not a successful check. Quick checks do not claim a new full-check result. The owner can request the full check manually. CLI `php system/cli/database-update.php repair-plan` returns review-only local facts and fixed next-check codes; it does not call AI or modify the database.

The existing diagnostic AI task receives sanitized aggregate counts, including parser-check results, module schema state, database version and repair review codes. Permission and approved task configuration are checked at the model boundary and before accepting results. Source parser checks are not functional acceptance. AI cannot issue SQL, run shell commands, approve a repair or declare a missing observation healthy. Local measurement and recovery advice do not require model access; when database-backed configuration is unavailable, model access may also be unavailable.

The first reviewed live projection repair is Text Library search reindexing. The owner-authorized fixed module action uses the common backup lock, schema lock, verified database checkpoint, revision-bound target, writer reservation and SQLite data-version guard. It verifies the derived projection, integrity and unchanged schema in the write transaction. The checkpoint retains private prepared and outcome receipts; an uncertain outcome must be inspected rather than retried blindly. Physical corruption requires isolating writes and separately verifying/staging a recovery copy; live database replacement is not delegated to AI. This implementation is SQLite-only pending native qualification, including concurrency, interruption, restore and load tests. PostgreSQL admission is unchanged.

### Emergency diagnosis and isolated recovery rehearsal

The hosting owner can run `php system/cli/database-update.php emergency` from the site root even when the application database or AI configuration is unavailable. The CLI-only operation does not initialize a database, read AI credentials, call a provider, restore an archive, or write diagnostic history. Its typed report distinguishes missing/invalid storage, permissions, driver/runtime availability, contention, I/O failure and corruption. `DATABASE_CHECKED` means the observed full database and module checks succeeded; `ATTENTION` (exit 2) is not a successful health verdict. Neither result qualifies the site or verifies backup restorability. The probe duration measures an entire attempt, not individual SQL latency. The existing authorized diagnostic AI task receives only allowlisted typed state and duration when available; local recommendations do not authorize changes.

Use `php system/cli/database-update.php rehearse checkpoint ID` or `php system/cli/database-update.php rehearse archive ID` to stage a disposable private copy using existing recovery services. A full rehearsal checks current schema and module receipts, integrity, foreign keys, revoked runtime sessions and workspace payloads, and unchanged staged database bytes. It never activates the copy; `site_qualified` remains false. Staging requires additional disk space and may be expensive. Partial archives are not full-site rehearsals. Sealed SQLite checkpoints now reject unexpected WAL/SHM/journal files and verify exact size/hash and private file permissions during staging and read-only inspection.

The signed restricted PostgreSQL fixture runtime now has a read-only aggregate health report (connections, commits, rollbacks, deadlocks, block reads/hits and temporary bytes). Delta calculations are valid only for observations of the same database with an unchanged statistics reset epoch and nondecreasing counters. This is not a physical integrity test, per-query profiler or production PostgreSQL admission; no production AI integration of these counters yet.

Use native SQLite/PostgreSQL and ZIP recovery fixtures to qualify emergency byte guards, counters, diagnostic integrity and recovery. The six-language diagnostic dictionaries use canonical positional IDs; missing translations and duplicate active slots are rejected by source checks.

## Bounded functional database sampling and timing evidence

A full read-only SQLite diagnostic or recovery rehearsal executes six fixed, primary-key-ordered samples of at most 32 rows each: ordinary/typed page document ownership, material and discussion relations, navigation targets, placement configuration, file head/payload references, and scheduler lease metadata. This uses the existing common PDO reader in the diagnostic snapshot; a quick check does not execute or reissue the sample evidence. No arbitrary SQL, writes, credentials, document bodies or binary payloads are exported. Placement JSON larger than 65,536 bytes is skipped, not marked valid; empty results establish only that the query executed. On SQL failure, subsequent probes are unavailable; sampled logical violations trigger review rather than a physical corruption verdict. CLI database check and isolated recovery rehearsal require successful samples in addition to existing integrity/schema checks. The production backend remains SQLite.

Each probe records monotonic elapsed microseconds including preparation, execution, fetch and any bounded validation. These are sample timings, not application-wide SQL traces, transaction throughput or capacity measurements. A full scheduled monitor can compare its measurements with the most recent full sample within seven days, looking at most at 256 history entries, without reusing stale success after a failed attempt. Comparison requires matching build, schema, suite revision, SQLite version and nonempty equal sample counts. A result at least 100 ms, at least 50 ms slower, and at least twice the previous duration produces a review warning; not proof of persistent degradation. The existing diagnostic AI task receives only typed counters, technical probe codes and elapsed values. Changes in issue counts/states or slower probe codes can trigger new analysis; no model output is executable and no repair is automatically authorized.

Native full-suite qualification remains required. Test the fixed windows on target SQLite, complete native restore and module/ACL coverage, and measure repeated representative requests and transactions before setting performance thresholds for production.

### Alpha 1 — functional matrix and query plans

The native malformed-JSON fixture distinguishes syntax rejected by the physical schema from a syntactically valid but logically invalid configuration scalar, without removing any constraint. The reviewed localization adaptation is bound to the current shared module slot ledger.

Native CI assigns a functional suite to every one of the 14 standard module manifests. Unmapped modules and nonzero test exits block the matrix; other module results remain visible even after a failure. This does not establish complete coverage of every route or full PostgreSQL operation.

The shared two-engine read fixture records the plans of six fixed diagnostic reads and a bounded constructor point selection (`EXPLAIN QUERY PLAN` / `EXPLAIN (FORMAT JSON)`). Eight post-warm-up observations measure Unicode title search over 390 synthetic records and commit/rollback transaction paths. Exact results, closed transaction boundaries and the preserved fixture row are checked. Median and maximum latency are reported, not production performance thresholds. The query plans and timings belong exclusively to the synthetic fixture.

The executable repair catalogue is closed. Text Library reindexing uses the existing SQLite checkpoint and revision checks. The core title-index one-shot operator candidate is described below; neither diagnostic recommendations nor model results authorize execution. PostgreSQL repair, full site installation and representative workload qualification remain open.

Alpha 1 requires passing exact-source CI as well as independent installation, backup and recovery on the target acceptance stand. A development source candidate is not a released package.

### Bounded indexed diagnostics and scaled native fixture

The fixed diagnostic query suite uses correlated scalar probes on unique identities instead of broad outer joins. Limiting the sampled source is insufficient when the PostgreSQL planner chooses to hash entire related tables. The probe suite revision is increased to distinguish this implementation from earlier observations. No data or SQL is exported to the AI service.

The structure navigation uniqueness check now uses the backend's existing indexed placement-type expression and reads at most two matches. This removes a SQLite-only SQL fragment from the shared reader while preserving its ambiguity rule and existing physical indexes. No schema migration or change to backend admission is made.

The native content-read fixture accepts `CMS_TEST_DB_SCALE_ROWS=10000`, `100000` or `1000000`. It populates the actual physical material, translation and document tables in an isolated rollback-only transaction, analyzes planner statistics, measures Unicode title search and bounded constructor/diagnostic queries after warm-up, checks exact first and last pages and records plans. On PostgreSQL a scaled material diagnostic must not use a sequential scan of the large document or material relation. The normal native cross-backend workflow exercises 10k and 100k rows; the million-row tier is an explicit larger fixture. The timings are synthetic, not a throughput or production capacity claim. Additional target-server concurrent and file-backed durability tests remain required.

### Single-pass digest queue and process-interruption qualification

The digest queue reads each candidate body only once during duplicate and preliminary status classification. The second stage resolves duplicate precedence on compact keys and status markers; only the selected page of bodies is fetched again in the same read snapshot. Durable receipt hashes, duplicate ranks, source authorization, prompt revisions, exact counters and stable ordering are unchanged. Keyword-free policies skip body folding, ineligible short titles skip body fingerprint normalization, and strong receipt keys and relevance scores are computed once per candidate. This is not a persistent search index or a cache of authorization decisions. Native fixtures compare the one-pass page with the two-read reference and check every queue state.

The disposable file-backed SQLite interruption fixture uses the actual core schema and common transaction/writer helpers. It starts a child process on a new private fixture database, attempts a competing write, and terminates only that child at an explicit uncommitted or committed transaction barrier. Both rollback-journal and WAL modes are covered. Reopening checks exact material revision and body bytes, physical integrity, schema receipts, and a subsequent write. WAL additionally checks concurrent visibility of the last committed version. Process interruption is not a power-loss or storage-device failure qualification. PostgreSQL stale-writer and serialization tests remain in the native adapter suite; PostgreSQL client interruption is covered by the separate native fixture below; server/power-loss and actual site recovery qualification remain open.

### Cross-backend client interruption and localized account boundary

The PostgreSQL client interruption fixture provisions only the disposable local CI database and a fresh physical schema. A child process must verify the fixture marker before writing. Its competing transaction must fail with the expected lock classification; terminating the client before commit must leave the material revision, document bytes and common writer generation unchanged. Termination after acknowledged commit must preserve them. A subsequent write and physical schema receipt verification complete the scenario. This tests client process loss, not PostgreSQL server restart, power loss or production recovery.

Native CI now offers a manual million-row tier for both physical engines; push qualification retains the 100k limit. No million-row result is implied by the added option.

Account-facing notices now use a closed set of core dictionary keys, including typed password policy formatting. Other exception messages never cross that browser boundary. Form validation, permission failures and unavailable services have distinct status classes. Private account links preserve the selected interface locale independently from the public content language. Real account views are exercised for the six shipped languages in both themes; a source reference audit reports incomplete literal core dictionary keys without conflating dynamic labels or unwrapped prose with verified translations. No schema or backend admission change is made.

### Exact projection verification and indexed title candidate experiment

Library search repair verifies every ordinary posting and the normalization marker against the exact shared projection for each section of the selected published edition. Both missing and unexpected postings reject the repair transaction. The canonical material and revision lookup is shared by rebuilding and verification; verification does not imply that a stale pinned source is available or grant read access. Tests inject missing and extra postings while preserving the version marker. Root section queries use an explicit null predicate, non-root sections use bound equality.

Core title search uses scoped exact Unicode substring matching and request-local memoization of normalized titles/translations, never cached authorization. The current schema includes a separate derived gram index, but ordinary search remains on the exact reader. The index must only narrow a previously authorized candidate set, followed by exact verification. Missing, stale, oversized and punctuation-only cases retain exact fallback.

### Transactional title index qualification candidate and diagnostic presentation

**Current baseline: schema 69.** Both physical plans include the core-owned title-index state and posting tables, their indexes and invalidation triggers. Fresh SQLite installation includes them; PostgreSQL physical schemas remain non-installable candidates. No separate optional index composition, extra installation DDL or development-schema migration is supported. Physical snapshots clear derived state in the copy, compact and verify the result. Portable logical archives exclude derived index rows; reconstruction starts empty, verifies unchanged authoritative rows and exact search parity in all three supported disposable restore directions.

Source title/translation changes invalidate readiness and cascade old postings atomically. Direct posting mutations clear readiness, including unexpected inserts/deletes; PostgreSQL refuses posting TRUNCATE and refuses source invalidation without the shared writer guard. A bounded rebuild uses canonical title, identity and translation bytes under the existing writer reservation; readiness is published only after exact comparison of the complete posting set. Missing or extra postings reject verification. Rollback restores prior readiness. Per-entry normalization limits are 65536 source bytes and 32768 grams; grouped publication uses at most 8192 aggregate grams (one entry may retain its own larger allowed limit), 400 postings per SQL insert, and keyset audit/rebuild pages of up to 128 entries in the private maintenance path. Scheduler pages are exactly 64 or fewer remaining entries. These are execution budgets, not site size limits.

The full database observation collects a bounded read-only partition of checked, current, missing, stale, mismatched and fallback entries and a continuation indicator. Invalid partitions are rejected. Only aggregate values and stable technical codes enter the existing diagnostic/AI facts policy; cursors, source titles, identifiers and postings are excluded. The common administrative presentation uses six-language dictionary slots. A model explanation cannot grant repair permission. Private maintenance repairs only dirty entries, verifies every resulting projection and separates continuation identity from aggregate facts; repeated pages do not rewrite healthy rows.

### Bounded verified title-index rebuilding and diagnostic evidence

An explicit operator-only recurring system task, `system.database.title-audit`, now uses the existing scheduler. For example, on a qualified fresh installation: `php system/cli/scheduler.php system-set system.database.title-audit 300 0` registers an absent task; use the current revision from `system-list` to reconfigure or pause it. It is not created by default and has a minimum recurrence of 300 seconds. One lease transaction inspects at most 64 entries, persists its private continuation in the existing private record namespace, and finalizes aggregate page facts plus the common scheduler receipt atomically. Stale/expired leases cannot move it; a failed page rolls back and can be retried. Pause/reconfigure clear the cursor, a completed occurrence starts the next pass from the beginning. Earlier pages may be invalidated between transactions, so the latest report is never a certificate of global health. Physical SQLite snapshots remove the copied cursor and previous result and requeue any leased audit; logical private transfers retain canonical scheduler/record metadata and every observation remains page-local. No cursor enters public record inventory or AI facts. Native fixture covers explicit configuration, lease reuse/refusal, result failure and rollback, recurrence, snapshot sanitization and no automatic projection writes.

The closed `system.database.title-repair-page` operation uses the same durable scheduler, but cannot be registered through recurring system-set/ensure or account/AI APIs. An OS operator explicitly queues one page with `php system/cli/scheduler.php title-repair-queue REVISION [AFTER] --approve`; REVISION is zero for a new job or the current terminal job revision from system-list. The result gives the checked aggregate and the next private continuation for the operator. Clean pages do not create a repair task. A pending page has a new verified local recovery point, independently retained immutable private approval receipt, exact scope identity digest, current schema/build, protected site-file identity and a 15-minute approval lifetime. The worker rechecks scope, recovery bytes, schema plan, approval, lease and exact posting sets before committing a single page with its aggregate scheduler receipt. Failure denies the operation instead of automatically repeating a known failed repair. Pause cancels this one-shot grant; a copied physical database cancels any queued/leased repair and drops its grant and old result. Portable transfer rejects unsettled repairs and local grants. No canonical content modification or arbitrary SQL/callback is permitted. Tests exercise stale/reclaimed lease, exact result, clean-page skip, checkpoint tampering, changed scope, cancellation and sealed snapshot revocation.

The installed-site audit is page-local and read-only; the one-shot repair has not received full exact-native admission. Administrative repair UI and automatic recurring repair remain unadmitted. No arbitrary repair SQL, browser or model grant is implied by the CLI implementation.

### Workload and recovery acceptance

The native content-read and title-index scale fixtures exercise actual persistent tables within isolated transactions. The normal push qualification uses complete indexing at 10000 materials and mixed coverage (4096 indexed entries) at 100000; the manual tier can request 100000 or 1000000 materials and full largest-tier projection construction. Validate common/rare exact-result parity, first/last pages, mutation fallback, coverage, reconstruction after restore, timings, query plans and the exact database state. Test SQLite DELETE/WAL contention, stale snapshots, committed/rolled-back interruption, PostgreSQL serializable contention/guard refusal and isolated client interruption.

Do not choose index acceleration merely because some index rows exist. Mixed coverage may be slower than exact scanning; derive and qualify a coverage-aware decision against measured workload, keep exact fallback and verify authorization/result equivalence. Full million-row index/rebuild/restore and representative HTTP load, native one-shot repair and controlled recovery, production PostgreSQL installation, and server/device failure recovery remain open until exact evidence supports admission. See [acceptance-stand.md](acceptance-stand.md) for executable procedures. Current CI blockers are summarized in [README.md](README.md); historical timing values, intermediate test counts and superseded schema candidates remain in Git and exact test receipts.
