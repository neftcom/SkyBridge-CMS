# Protected site updates

Use only a qualified published baseline and compatible target; this is not a migration mechanism for cancelled development schemas. The normal operator path uses the reviewed folder package and the site maintenance UI. For protected code deployment, the updater is a separate host service, not a PHP web subprocess with root privileges.

## Trust and role separation

A root operator enrolls a profile outside DocumentRoot (root-owned mode 0600), root-owned state mode 0700, explicit site path, dedicated service, PHP/OpenSSL CLI, code/data/database/web UID/GID and all external writers. No shared unrestricted sudo, web-controlled command/path or issuer private key on host. Keep code read-only to web; data/DB have their own permissions. The Unix socket determines peer UID via SO_PEERCRED; a request is only status/check/apply with build and SHA-256. Actual owner password, CSRF, origin and session are checked separately in the UI. The service downloads fixed HTTPS channel and verifies pinned Ed25519 release signature, exact archive filename, size, hash and strictly higher build; normal release signature never grants arbitrary root execution. Privileged updater files have a separate agent key, trust generation, signed fixed inventory and stable supervisor slot verification. Trust rotation is an independently authorized, monotonic signed operation. Never trust a key supplied by an unverified ZIP.

## Commands and application

`system/cli/update-agent-contract.py` validates a host-specific profile. Read the actual help and prepare the profile with `--site`, `--state`, `--php`, `--openssl`, `--key`, `--service`, `--web-user` and `--web-group`. On a disposable supported site, enroll with:

```sh
python3 -I system/cli/update-agent.py install --config /private/agent.json --baseline /private/source-folder.zip --sha256 TRUSTED_SHA256
```

Only a root operator with separately qualified baseline may queue the pinned first transition (`queue-bootstrap --config PROFILE --bundle ZIP --build BUILD --sha256 SHA256`); optional previous installer requires exact verified `--previous-installer` and `--previous-sha256`. Bootstrap is unavailable to the web socket, not a fallback for invalid channel signature and cannot update root-agent code. Ordinary subsequent updates use the signed channel. Review exact options with `--help`; use `status --config PROFILE` on the enrolled service. Separate private keys are required for signing, never in the repository. `docs/tools/sign-update-channel.py` and `docs/tools/sign-agent-control.py` are operator-side signing tools.

## Release identity

New source and installation packages carry version and build in the two lines of `VERSION`. The old split build file is absent. Current targets are checked against the signed offer through the shared identity parser. An independently verified historical baseline or previous installer can still be identified using its archived split metadata. An already deployed privileged updater/supervisor from before this format change cannot be assumed to recognize the new package. Before publishing, qualify a separately authorized operator upgrade of the privileged verifier/supervisor (or a signed transitional release using the old layout) with the previous published baseline. Never weaken the pinned signature/inventory checks or overwrite an enrolled updater from the web process. Published archives and trust metadata remain unchanged.

## Transaction and recovery

Independently verify downloaded package, source/target schema and installed inventory, reserve durable request, stop dedicated PHP-FPM and declared writers before coherent DB and file checkpoint, stage code and upgrade plan in private state, verify new code/schema and actual service start. Persist the transaction journal before switching, record commit before reopening. Recover interrupted pre-commit operations to exact old code/DB; after commit finalize receipt rather than restore over new writes. `accepted` means transaction completed, `rolled_back` means verified prior state, `recovery_required` keeps site closed until explicit recovery. Unknown external writers are not automatically isolated. Separate code/DB/files and retained checkpoints; do not unpack over user data. Self-update selects a verified slot through the stable supervisor and rolls back only under the signed trust contract.

Qualification: exact source/target bundle, actual systemd/FPM/HTTPS, owner initiation, disconnect/reconnect, signature/hash rejection, invalid slot and restart, SIGKILL/reboot before and after commit, no duplicate apply or automatic rollback of changed live DB. Use tests/update-agent-contract.py, update-agent-executor.py, update-agent-lifecycle.py, update-agent-bootstrap.py and current [acceptance stand](acceptance-stand.md). Actual host enrollment and signed transitions require a dedicated supported test site.

The FastCGI probe, socket-peer verification and bounded record transport are implemented in the existing pinned executor and re-exported by the agent entrypoint. The privileged component list, signatures, peer/unit checks and protocol remain unchanged. The downloadable folder retains its established six-member outer archive; the build tool assembles the reviewed launcher sources into the existing signed package member. No new trusted component or relaxed member check is required. Any changed agent bytes still need the independent privileged signing/upgrade approval and native systemd/FPM qualification before deployment.

## Operator-reviewed code and composition transition

For a compatible development transition on a dedicated, unenrolled SQLite test site, the managed code updater may receive an explicit list of additional thematic block IDs (`enable_blocks`) and operator confirmation that external writers are paused (`writers_paused`). This is not an automatic theme migration or protected-agent authorization. No default selection is expanded. Rehearse the same configuration change on the verified private database snapshot, retain an independent pre-change snapshot, validate all target module dependencies and require a revision-and-payload match on the live record. Stop the dedicated FPM service before changing code or configuration. The existing logical record writer applies only the selected site-profile change. Pre-commit recovery reverses the reviewed record only if its revision and payload match; conflicting changes keep the site offline. A durable committed journal is finalized rather than reverted after reopening. Do not use this path with unpaused external writers or enrolled agents. Schema migrations still require the appropriate qualified migration path. See `tests/managed-block-selection.php` for isolated record and dependency cases; native interruption and host qualification remain required.

The local managed-code operator tool keeps its digest and code inventory checks in the read-only companion `docs/tools/managed-update-inventory.py`. Use a complete reviewed operator checkout, not a copied entrypoint alone. The code-only transition accepts changes confined to a module, theme or vendor within the full verified source and target package inventories; no unrelated core edit is required. Foreign code roots, changed storage/migration inventories, conflicts and incompatible database plans still stop the operation.

The local managed vendor transaction shares the operator/core and folder-deployment locks. A durable `vendor-pending.json` in the existing private managed-update state blocks managed core switches until explicit vendor recovery. The offline tool refuses protected-agent enrollment/fences and requires the dedicated FPM unit to be inactive and all external writers paused. See [vendor deployment](vendor-package-contract.md#offline-operator-installation); this is not a new protected-agent protocol or web activation mechanism.

The managed vendor operator transaction also accepts an explicitly registered
browser staging set from a reviewed offline source lock. Browser resources
are switched together, with the same core/folder locks, journal and retained
rollback tree. A previous-build receipt never becomes an execution grant for
a different build. The protected agent and its signing requirements remain
unchanged.

## Separate test-site candidate gate

On a dedicated, unenrolled root-owned SQLite test deployment with no external writers, an operator may configure a socket-activated service from a complete reviewed root-owned checkout, outside DocumentRoot:

```sh
python3 -I -B docs/tools/candidate-host-config.py configure --site SITE --php PHP --service DEDICATED_FPM.service --web-user WEB_USER --web-group WEB_GROUP --no-external-writers
```

The root operator supplies independently reviewed archive pins for the installed baseline and the next immutable published candidate:

```sh
python3 -I -B docs/tools/candidate-host-config.py approve --site SITE --offer OFFER_JSON --revision PUBLISHED_COMMIT --sha256 TARGET_FOLDER_SHA256 --baseline-folder BASELINE_FOLDER_ZIP --baseline-sha256 BASELINE_FOLDER_SHA256
```

Only the configured PHP UID may request status, prepare or apply through the fixed Unix socket. The root-owned approval pins the exact baseline and target; no path, URL, shell command or package trust comes from the web request. Preparation and apply are distinct, serialized operations. The managed code updater checks and rehearses the same-schema transition. A pending recovery journal requires explicit operator recovery; an interrupted request is never automatically retried over an unknown state. The signed agent remains the exclusive authority for enrolled deployments. This gate must not be used on a production site, with unpaused external writers, for schema migrations or as a replacement for independently signed release publication. The approved checkout must remain in place and root-owned. The server-side gate is not live-qualified by isolated package tests.

### One operator command for an already qualified Veda test candidate

Use the complete reviewed checkout at the exact candidate offer's
`source_commit` (not the mutable main branch or its later publication
commit). Supply the installed baseline ZIP and both independently
reviewed outer archive SHA-256 pins, together with the vendor source lock
pin and a new root-owned mode-0700 work directory:

```sh
bash docs/tools/managed-test-visualizer-update.sh SOURCE_SHA SITE PHP FPM FPM_CONF FPM_UNIT WEB_USER BASELINE_ZIP BASELINE_SHA256 VENDOR_LOCK_SHA256 WORK --published-folder TARGET_ZIP TARGET_SHA256 --writers-paused
```

The optional published-folder mode verifies the complete source manifest,
requires the source's earlier reviewed candidate to match the supplied
baseline pin, and independently checks the target folder and inner
inventory. It compares the target's uncompressed file hashes, baseline
contract and launcher members with a local reference built from this
exact source. Compression differences alone do not reject identical
reviewed content. It retains and deploys the original pinned archive
bytes, not a local replacement, and does not repeat the Node/source
qualification suite. The mode relies on the operator's prior independent
qualification approval; a SHA-256 is not a signature or production
authorization. The original source-build invocation without the optional
arguments still runs the source checks and builds its own test archive.

The same existing managed transactions switch code, stop the dedicated
PHP-FPM service for browser/vendor changes, verify the browser inventory
as the site's unprivileged user, stage or verify the pinned astronomical
provider, and test ten-body ephemeris availability. Only then change
the exact-build admission in the dedicated `[cms]` FPM pool. The initial
configuration digest must still match; a changed file is not overwritten.
Verify the effective FPM pool with `php-fpm -tt` without printing other
configuration values, then start the service. Failure during admission
restores the saved configuration only after stopping the unit. Do not
restart with a pending core/vendor transaction. A successful code switch
is not automatically reversed because a later vendor/admission stage
failed. Retain the work directory, previous code, database checkpoint
and recovery receipts; recover the failed phase explicitly.

This is an offline root-operated path for the dedicated unenrolled
SQLite TEST site, not a website installer permission or signed agent
fallback. No database migration or production provider admission is
permitted. Isolated tests cover exact archive comparison (including
recompression and self-consistent tampering) and effective admission
parsing. Actual host FPM restart, HTTPS and browser checks remain
separate live acceptance.

## Explicit package transition modes

The existing signed channel can carry an optional signed `transition` object. For a database update the exact fields are `{"kind":"database-update","base_schema":70,"schema":71}` (prospective example only); the lower bound is the verified archive migration base. For a files-only patch the exact fields are `{"kind":"file-patch","schema":70,"base_build":20261209023,"base_sha256":"<64 lowercase hex characters>"}`. The latter digest is the trusted installed baseline's **outer folder archive** SHA-256, not the current database digest or an editable web value. An old offer with no transition declaration retains the existing general update path and must not be presented as a verified file patch.

The agent checks the signed type, target schema and (for a file patch) exact baseline build and bundle digest, requires an unchanged data/migration/SQL inventory, and compares module and thematic block storage contracts. It rehearses target code against a coherent copy of the actual installed database, requiring a read-only plan with no pending changes. A file patch does not stage migration sources or invoke a migration command on the live site. The initial SQLite backup is a safety checkpoint, not a change to the live database. While writers remain fenced, it compares a second read-only backup against that checkpoint before committing the file exchange. A normal rollback switches code back without restoring the database; an unexpected database change before commit requires checkpoint recovery. A files-only patch that fails these checks is rejected, never silently reclassified as a database update. Current implementation is the protected SQLite executor; PostgreSQL requires independent backend qualification. The archive remains the existing complete verified folder format (not yet a delta transport). Local legacy update paths cannot apply typed offers. The enrolled agent and its separate privileged signing/upgrade contract remain mandatory. Older verifier/supervisor versions must be upgraded through the previously supported signed transition before publishing typed offers.

## Signed downloads catalog

The fixed GitHub `main/downloads/` origin may contain `release.<build>.json` records with their individual `.sig` files and matching canonical folder ZIPs. Prepare each typed record with `docs/tools/prepare-update-offer.py`, specifying independently reviewed baseline and target archive digests. Sign the exact record offline with `docs/tools/sign-update-channel.py`. The catalog builder `docs/tools/prepare-update-catalog.py --downloads DIR --public-key KEY --output FILE` checks all release signatures, archive sizes, hashes and identities. Sign the resulting `catalog.json` using the existing signer with `--catalog`; publish the catalog, signature, individual records, signatures and archives together. The catalog contains the exact signed record evidence, not remote executable paths. It is bounded to 32 offers and 64 KiB. No new distribution branch, unsigned acceptance or private key in Git is required.

The enrolled agent checks the catalog and every embedded signature with its pinned release key, sorts by calendar build order, rejects duplicate normalized builds, and chooses the newest version-compatible package. For patches the installed build, outer archive digest and database schema must match exactly. For database updates the signed schema range must admit the installed schema; the actual package and database rehearsal remain decisive. Only a genuine missing catalog (HTTP 404) permits the old signed single-offer channel. Invalid signatures, malformed catalogs and incompatible newer offers fail closed. Recheck at application prevents a stale administrator selection. Privileged updates retain the individual offer bytes and signature for supervisor verification. Published catalog and signed channel must not change until the corresponding agent/supervisor trust upgrade and host qualification have passed.

## Planned component-aware extension

The proposed next version of the unified site update centre is tracked in
[admin-updates.md](admin-updates.md#planned-unified-signed-package-lifecycle--design-proposal)
(UPDATE-WEB-01–08). The existing signed full-core and file-patch transition
contracts above remain authoritative until the new verifier, cumulative
delta transport and independent signed component lifecycle have passed
qualification. A proposed package type or database effect is not admitted
by documenting it. Component activation, migrations and recovery must be
integrated into the existing protected-agent and ownership boundaries;
the web application does not acquire general privileged execution rights.

Template package installation/update must be files-only. Preserve the
template-owned declarative setup manifest as a recipe for a separately
reviewed core-managed site configuration. The agent must reject template
migration inputs and any database-writing template offer; applying or
reapplying the recipe is not a side effect of the package switch.
Component installation and configuration requested by the recipe use
their own authorized lifecycle, compatibility, checkpoint and recovery
contracts. Extend the existing recipe validator for vendor dependencies
and typed settings through the central registry before admitting them.

The UPDATE-WEB-01 candidate validator is now in
`system/cli/update-agent-package-contract.py`. It validates the new
package offer and catalogue formats for isolated testing, independently
of the deployed privileged contract. See the candidate wire contract
section of [admin-updates.md](admin-updates.md). No agent slot, socket
command, release signer or installed trust has been extended yet. The
next stage binds and verifies the archive manifest and plan on private
staging; a separately authorized privileged upgrade and real host
qualification remain prerequisites to production admission.

UPDATE-WEB-02 adds an isolated candidate archive manifest validator and
private download/staging library (update-agent-package-manifest.py and
update-agent-package-stage.py). It shares the existing Ed25519 trust
primitive, verifies the exact immutable artifact, and produces only
STAGED_NOT_INSTALLED receipts. It is not imported by the active agent;
no new privileged slot or web command is authorized. Native lifecycle
review, replay-state persistence, signed package publication tooling,
actual host qualification and application remain separate gates.

The UPDATE-WEB-03 candidate core preparation library
update-agent-package-core.py revalidates a completed stage and the
exact installed core inventory, then reconstructs a private complete
target core tree from full or cumulative transport. Its
CORE_PREPARED_NOT_INSTALLED receipt is not a native DB plan or apply
authorization. It deliberately omits independent component roots and
site data. Integrate with the existing protected executor only after
actual database rehearsal, preserved-composition checks, durable
catalogue and baseline state, and independent privileged admission.


The next isolated UPDATE-WEB-03 step is
`update-agent-package-native.py`. It admits the exact signed core SQL
chain against the target native schema contract and prepares the
existing PHP `update/manifest.json` input for the selected source.
It also checks baseline/candidate/post-migration native CLI plans for
unexpected independent component changes. It never executes SQL,
opens the live database, invokes a service command or grants authority.
Native copy rehearsal and protected application are still mandatory.

The isolated native rehearsal candidate now reconstructs separate baseline and
trial code trees with an independently verified component inventory and the
same sealed SQLite snapshot. It uses the existing native runtime and database
CLI, verifies migration receipts/checkpoint and independently checks existing
rows. No live application is authorized. The production isolation adapter,
writer fences, durable recovery and actual host admission remain separate.

The unified core transaction candidate uses the existing atomic exchange
primitive and the shared agent lock. Its separate journal and guard must
be explicitly integrated into the enrolled supervisor before use. The
adapter must prove host isolation, service fencing, catalogue evidence
and idempotent core baseline publication. No new active socket command
or privileged slot is introduced by this candidate.

The enrolled host adapter must expose only the verified selected native
migration files to the non-root database account, without granting it
access to the agent state root, sealed recovery snapshots, other package
inputs or the live deployment's privileged state. Revalidate exact bytes
at this handoff. A private agent-owned update directory is not directly
readable by the database account and must not be made broadly traversable.

The unified candidate reserves its complete transitive privileged source
inventory and provides a distinct agent-upgrade/2 admission check. The
v1 active slot format and supervisor are unchanged. Deployment must
separately authorize the stable supervisor and v2 slot with the agent
key, never the ordinary release key. A trusted systemd rehearsal adapter
and narrow root-owned SQL handoff are available as candidates. A minimal
secret-free pinned runtime root and dedicated non-root rehearsal identity
must be provisioned and qualified; use no unrestricted subprocess fallback.

Each disposable Linux rehearsal and SQL handoff now has a root-owned
workspace receipt bound to the exact deployment/state/handoff and directory
identities. Uncertain service termination retains both handoffs. Recovery
must be called with the shared agent lock held, after the old supervisor
has reaped all previous launchers. It validates every workspace, confirms
termination of all recorded transient units (including their cgroups),
then removes the exact disposable trees, never the sealed recovery snapshot.
Unknown, linked, foreign or mounted workspaces block cleanup. The actual
supervisor enrollment and runtime image qualification remain pending.

Cleanup decisions are persisted outside the disposable directory before
recursive deletion; restart can finish partially removed trees or retire
a completed deletion receipt. The candidate transaction now requires
host recovery confirmation before beginning, after rehearsal, before
rollback, and before restarting services. A failed or unconfirmed cleanup
cannot be treated as a successful update. No live v2 slot is enabled.

Linux host diagnostics identified systemd 259.9 rejecting the special
RestrictAddressFamilies=none assignment for transient services. The
candidate uses AF_UNIX as a secondary address-family allowlist while
explicitly denying socket, socketpair, the network syscall group and all
three io_uring entry points. The static host probe must demonstrate that
IPv4, IPv6, Unix sockets, socketpair and io_uring setup are unavailable.
The setting is not a fallback to unrestricted native execution.

The enrolled runtime inventory is an immutable reference. For each native
command, prepare a fresh root-owned runtime-root in the protected rehearsal
workspace and verify its exact input inventory before handing it to systemd.
RootDirectory may generate transient mount scaffolding; never reuse that
backing tree or import its contents. After confirmed service termination,
verify admitted runtime bytes, the original runtime inventory and the
read-only site code copy, then discard the disposable root. If termination
is uncertain, retain the entire workspace for journal-based recovery.
The static host fixture checks that the enrolled reference is never used
as RootDirectory and stays unchanged through all four commands.

The standalone qualification now additionally collects a minimal pinned
PHP 8.4.28 / SQLite 3.54.1 runtime under the non-root build account. It
copies only PHP, env, pdftotext, SQLite extensions and their ELF dependency
closure, using a fixed fixture ini and isolated library directory. The
root CI fixture imports exact measured files into a disposable runtime
image, seeds a synthetic database as the non-root builder, and exercises
the existing signed native migration fixture through IsolatedRunner.
This tests actual native planning, application, checkpoint verification,
existing data preservation, destructive migration rejection and failure
cleanup inside systemd. The CI image collector is deliberately not a
production enrollment tool; no installed slot or live site is changed.

UPDATE-WEB-04 now prepares a native module ZIP from the exact signed
module source/target inventory. The temporary selected migration files
are inserted only into the native ZIP, not the persistent payload. The
ordinary PHP read-only review entry uses the existing module ZIP validator;
no second module installer is introduced. Test the actual native attach
in a disposable, unprivileged site with a synthetic SQL module and an
independently derived archive pin. The protected production executor and
module-specific data-preservation invariants remain pending.

The native CI runtime collector now retains the exact resolved SQLite
SONAME and explicitly materializes the pinned compatibility aliases
instead of requiring ldd to report a particular alias. The source PHP
probe checks PHP, PDO SQLite and SQLite3 versions; the isolated runtime
report must additionally confirm PHP 8.4.28 and SQLite 3.54.1. No generic
system SQLite fallback is accepted. This fixes a fixture preparation
failure, not evidence that the full PHP sandbox qualification has passed.

The independent module data gate shares the sealed SQLite reader and
logical transition contract. Only selected-module registry rows, exact
forward receipts, the disabled-state record and one native commit event
may change; all other existing data and foreign physical objects must
match. The test uses typed SQLite values, real file copies, a stateless
registration and an SQL migration; the existing native attach fixture
also calls this gate. A PostgreSQL observation must use its own qualified
adapter and cannot be accepted by the SQLite file reader. PostgreSQL
remains a fixture candidate in system/database/adapter.php, not an
installable production backend. These restrictions are qualification
boundaries, not a second updater or a decision to abandon PostgreSQL.

Modules and generic registered vendor packages reuse the exact enrolled
core verification and deterministic native ZIP builder. The vendor
preparation bridge verifies signed external and internal inventories,
registry kind and exact source; it matches the native archive review,
consumer compatibility and installed-tree observations. Its initial
files-only profile is backend-neutral, with no activation. Existing
browser/editor admission stays separate; vendor DB/configuration plans
need qualified native handlers before being admitted.

The template/block candidate composes an exact disposable code tree against
an enrolled core and independent component inventory. Module fragments are
retained unchanged. The native CLI review reads registered contracts,
locale bundles and setup declarations; no database or provider execution
is part of review. Independent catalogue transitions and protected
switch integration remain pending; preparation is not activation.

The native sandbox fixture reached dynamic execution but returned 127.
The candidate now provides the fixed admitted library path before the
first exec of env, not only after env -i. Loader-control variables are
removed and the PHP command environment remains explicitly reconstructed.
The Linux probe uses a real dynamically linked env with its isolated
library closure to exercise this bootstrap. Synthetic PHP fixture stderr
is bounded and visible only in its CI diagnostics, not the live updater.
The real pinned PHP migration sandbox still requires a passing run.

## Unified protocol 2 candidate command gateway

The protected slot candidate now has an explicit package-overview/2,
package-prepare and package-apply gateway with durable command reservation.
Only the enrolled PHP peer (kernel UID/GID and dedicated FPM unit) or root
may use it; recovery is root-only. The request names only a family,
component, signed offer digest, operation UUID and idempotent request UUID.
The current trust, signed catalogue, exact enrolled receipts, backend and
native runner are supplied by the protected host. A request never supplies
a filesystem path, remote origin, command, credential or enrollment rule.

The common lock excludes direct competing unified operations while the
command is reserved. The command is recorded before acknowledgment; the
same UUID and request return the recorded outcome without re-execution.
A preparation uses the reservation UUID as its history identity. Applying
uses a distinct request UUID bound to the exact prepared operation.
Read-only projections do not grant application authority. A worker only
starts a reservation created in the current service lifetime. A surviving
queued/running command requires explicit operator recovery; use the
existing preparation and transaction journals to close it without
replaying the request. Terminal command history is published before
retiring the active reservation. Old v1 requests and guards remain
unchanged and must not run concurrently with this candidate. The
exclusive service/slot enrollment and real host adapter are not yet
implemented; this is a protected gateway library, not a deployed daemon.

The common login policy trims only outer Unicode whitespace from submitted
owner identity and public usernames. It does not relax stored login/email
validation, alter passwords, change owner-route policy or bypass factors.

## Protocol 2 Linux host candidate (core SQLite)

The new deployment and daemon libraries use the existing protected socket
name, agent lock, service/DB helper, signed slot verifier, isolated PHP
runner and native SQL handoff. The daemon accepts the exact protocol 2
gateway, runs one worker, and does not replay a surviving command on
startup. Root-only recovery remains explicit. The service and writer
drop-ins must be replaced as one reviewed operator transition; the old
v1 supervisor cannot run concurrently. No automatic service installation
or production migration is part of this source change.

The root-owned host configuration pins a separately reviewed slot bundle
receipt, Ed25519 agent manifest/signature, isolated runtime inventory,
dedicated UID and handoff directory. An independent installation receipt
is checked against the existing enrolled baseline and exact installed
code; a scan alone never enrolls a source. Core publication changes only
the protocol 2 receipt. The legacy baseline is not rewritten or reusable
after a successful protocol 2 transition. A trusted bootstrap must verify
all signed slot files before loading the candidate. A fixed
downloads/package-catalog.json and package-catalog.json.sig channel is
verified and cached atomically; the worker refreshes before execution,
and the core host repeats signed selection before switching. No fallback
to legacy or unsigned catalogue.

The initial real Linux profile intentionally admits only core SQLite
updates. Module, vendor, block and template host runner admissions return
false until their corresponding writable/read-only sandbox paths and
publication adapters have been qualified. The catalogue still shows
their metadata. PostgreSQL, actual service/FPM transaction qualification
and operator activation remain pending. A candidate source or passing
fixture is not a production enrollment grant.

The separate reviewed operator entry is
`docs/tools/launch-package-agent.py`. Copy the complete trusted operator
checkout (including its system/cli verifier libraries) outside the site;
do not execute a downloaded candidate as the verifier. The operator
configuration is a root:root 0600 JSON file with format
`skybridge.cms.package-host/2` and the exact fields
`legacy_config, bootstrap, slot, manifest, signature, bundle, handoff,
runtime, runtime_rows, rehearsal_role, limits`. The bundle receipt
contains build, sha256 and the exact system/cli privileged file hash map
from the independently verified release bundle. Manifest/signature are
the separately agent-key-authorized protocol 2 slot manifest and raw
64-byte signature. The initial reviewed baseline JSON contains
`backend, core, components, component_rows, privileged_rows`.
Components are sorted objects with family, component and receipt; each
receipt digest must agree with the corresponding owned file inventory.

The operator commands are `unit-plan --config PROFILE`, `enroll --config
PROFILE --baseline REVIEWED_JSON --sha256 REVIEWED_SHA256`, and, after
an independently qualified service transition, `status` or `recover`
with the same configuration. unit-plan only prints the exact service
and writer guard files. Enrollment refuses a running legacy agent,
pending journal or differing legacy baseline. It writes no service file
and does not activate the slot. The service/guard invocation is accepted
only from the verified slot; the real daemon checks the effective
systemd unit and guards before admitting a request. Do not switch a
protocol 2 deployment back to v1 without a separately verified baseline
and recovery procedure.

## Native unified service qualification

The standalone CI runtime builder can additionally compile the same pinned
PHP-FPM executable using --fpm. The fixture runtime collector includes its
exact ELF dependency closure; the FPM and CLI processes use the imported
root-owned runtime, not a mutable build directory. The dedicated native
host fixture creates a synthetic site, independent signing keys and
installation receipt, separately signed slot, and unique disposable
systemd agent/FPM/writer units. The existing production host adapter and
gateway run from the verified slot. Actual PHP-FPM peer credentials and
cgroup membership are checked over the existing Unix socket. The
test-only root operator entry provides local signed catalogue and package
bytes instead of the GitHub network transport; it cannot be selected by
a web request and is not included in the agent slot.

The qualification covers a signed cumulative patch, a deliberately
rejected real FastCGI health probe with file/DB rollback, and a signed
forward core migration including independent snapshot and data
preservation. The native sandbox still uses the dedicated non-root
rehearsal identity. Verify terminal operation receipts, independent
component inventory and restored service state. Test units and state are
removed in the disposable CI VM. A run must complete successfully before
the Linux host path is qualified. Component-specific host adapters,
production operator enrollment and PostgreSQL are separate gates.

## Code-only native component host adapters

Protocol 2 now has a candidate read-only Linux runner for registered generic
vendors and thematic blocks/templates. It mounts an exact disposable copy of
the enrolled code as /site and, for vendor reviews only, the verified ZIP and
candidate tree as /update. Neither a database snapshot nor a writable data
directory is mounted. The fixed allowlist covers only the existing
component-package-review and vendor-package review/check-tree/check-installed
commands; stage, activation and arbitrary CLI paths are not permitted.

The common isolated systemd runtime, dedicated non-root identity, sealed
workspace, network denial and termination/recovery receipts remain unchanged.
Each invocation uses a fresh runtime root. Both exposed code trees and the ZIP
are checked again after confirmed termination. The host factory can construct
these candidate adapters, but the service and transaction admission gates
still return false for component application. The new static Linux mount
probe and separately run real signed vendor install/update and block/template
PHP review scenarios must pass before any admission change. These reviews
do not qualify live switching, vendor DB effects or module attach. A module
runner needs a separately qualified writable disposable code/data boundary
and import of the exact sealed DB result only. PostgreSQL remains a separate
gate.

## Native module host runner candidate

The module callback uses the same protected systemd invocation and workspace
recovery as the core and code-only component runners. The native ZIP, signed
source/target manifest and protected preparation receipt bind the exact
module identity and digest. Only review, pending and offline apply are
permitted; the existing native PHP attach code is reused. Its archive pin is
derived by the protected owner and set in the otherwise fixed environment.
The ZIP remains read-only. The disposable site, code and SQLite copy use a
single writable mount under the dedicated rehearsal UID, so native module
root renames do not cross mountpoints. No installed path, protected state
directory or original snapshot is mounted. Runtime and network isolation
are unchanged.

Each callback starts from the protected trial's exact code inventory and
only its layout and sealed SQLite image. On successful attach, the full
resulting code tree must match the signed selected-module transition and
unchanged independent files. The native pending journal is checked in the
same sandbox before importing anything. The protected trial's selected
code is rebuilt from the signed inputs; no executable bytes or checkpoint
directories are imported from the writable sandbox. Only the exact sealed
database result is transferred to the protected trial and then compared by
the existing independent module data gate. Review and pending must not
change code or database bytes. An uncertain stop retains the workspace
lease for the shared host recovery procedure.

The new root CI fixture exercises native SQL registration, forward schema
migration, rejected destructive migration, files-only update and records
and stateless registration. These are isolated rehearsals, not production
transactions. LinuxHost can construct the module runner, but its explicit
component admission gates remain closed until the native and service
transaction qualification passes. The module runner only supports SQLite;
PostgreSQL and vendor database effects remain separate development gates.

## Native component transaction qualification

The Linux host now provides the missing module image publication adapter.
It accepts only the sealed image named by the durable migrating module
journal, with matching transaction/site/fence identity and digest, after
all enrolled writers have stopped. The same non-root SQLite helper used
for recovery streams the image and verifies its digest; there is no
root-owned replacement of a live database file. The common post-switch
gate compares the published database against the admitted module image.
Recovery still prefers exact snapshot identity; if SQLite's backup API
regenerates header counters, it requires full logical schema, typed-row,
sequence and integrity equivalence against the sealed original.

The root CI entry has a separate, test-only component qualification mode.
It admits only the native component families in the disposable /run site
with its independently signed slot and catalogue. Neither the production
LinuxHost admission methods nor the host configuration schema are opened.
The fixture reuses the actual socket gateway, signed preparation, writer
guard, native rehearsals, journal, root exchange, PHP-FPM health probe,
database helper, receipt publisher and recovery. It covers generic vendor
installation/update, registered template and block updates, module install,
forward migration rejected by the real FastCGI probe after switching,
successful forward migration and files-only module update. Every terminal
receipt, unrelated code and database data, module schema/index and original
legacy baseline are checked. The existing read-only component fixture is
kept as an independent test and moved to a separate test source to maintain
the executable file-size policy. Production component admission still
requires successful qualification and reviewed operator activation.

## Specialized vendor database effects: editor candidate

The first specialized consumer lifecycle is the registered core WYSIWYG
editor adapter (Jodit and SunEditor). A signed editor distribution uses an
exact vendor.json wrapper with fields format=1, id, version, core_api,
profile=editor-distribution and files. The original package.json, registered
JS/CSS paths and license must match the existing native asset contract.
The signed outer plan is configuration-only, names the exact backend
(sqlite or postgresql), contains no SQL inputs, and has native_plan
{"format":"skybridge.cms.native-vendor-editor/1","handler":"revoke-approval",
"activate":false}. The generic vendor review cannot accept this profile.
There is no automatic adoption of an existing unmanaged editor directory.

The core-owned PHP handler reuses the native editor fingerprint observation
and common logical record writer. Its compare-and-set binds the exact
settings revision and payload digest; only the selected editor's approval
is removed. The user's enabled selection and all other approvals remain
unchanged. A fresh or already unapproved editor is a no-op, not an activation.
Unknown settings contracts or stale snapshots are refused. No package code
or arbitrary SQL is executed. The same logical handler is exercised by the
SQLite native test and added to the existing restricted-role PostgreSQL
fixture. The protected preparation path now accepts this typed plan on
both backend contracts, but configuration vendor application, native
whole-site rehearsal and independent data gate still need qualification.
Do not enable the production admission flag or site PostgreSQL support.

The prior module sandbox qualification failed before executing native
module operations because the imported module fixture ran its CLI argument
dispatcher. The fixture now guards the dispatcher with __main__; rerun
native module and full component transaction qualification.

## Isolated editor configuration transaction candidate

The typed editor plan now has a fixed native CLI in the existing systemd
namespace. The enrolled baseline code and signed candidate asset tree are
read-only mounts; only a private SQLite copy is writable. The CLI loads
core lifecycle code and the common database writer, not package code or SQL.
The independent comparison checks the consumer fingerprints against the
signed inventory, exact settings revision and payload observations, removal
of only the selected approval, every unrelated typed row, physical schema,
integrity and foreign keys. A fresh or already unapproved editor is a no-op.
Only a validated sealed image can be exported into the protected transaction
job. The same non-root SQLite publication helper and common rollback journal
handle module and editor configuration images.

Configuration vendors have a separate host admission method, still false
for the production host; generic files-only admission cannot enable a
configuration change. CI adds independent data-gate rejection cases, real
isolated Jodit/SunEditor rehearsals, and signed install/update plus forced
post-switch rollback in the disposable service fixture. PostgreSQL uses
the previously implemented logical handler but not this SQLite image path.
No production component admission or deployment is enabled by these changes.

## PostgreSQL updater: full before-state and native qualification boundary

The portable database archive remains the cross-backend transfer and
reconstruction format. Its deliberate exclusion of local credentials,
session/repair state and derived data makes it unsuitable as the sole
undo image for an in-place package update.

The new PostgreSQL update-state candidate binds the independently signed
physical schema baseline, exact site/database/roles, preparation operation
ID and selected signed offer digest to an authenticated full-state receipt.
Inside the existing closed-admission, exclusive owner fixture it scans
every owned table (including local session and write-scope rows) in
bounded cursor pages and records exact native row digests and raw owned
sequence states. The PHP client does not decode row JSON into floating
point values. The receipt contains no row contents. It can independently
detect mismatched recovery results and cannot itself restore a database.
Both open admission and an additional connected backend remain forbidden.

The standalone qualification now builds both PDO drivers in the pinned
PHP runtime, starts a new private PostgreSQL 16+ cluster with a Unix socket
only, and runs connection, physical schema, portable recovery and split-role
lifecycle tests with newly created fixture databases. Full-state checks
include changed session/credential rows, write scopes, sequence rollback,
damaged signature, mismatched operation/offer and resource bounds.
The existing SQLite systemd runtime image remains SQLite-only. No live
PostgreSQL enrollment, server migration, native undo archive or automatic
rollback admission is granted by this step. The next backend integration
must provide independently sealed, full-fidelity native backup/restore
and bind it to the common protected journal before opening admission.

## Full native PostgreSQL undo archive candidate

The PostgreSQL update before-state now supports streaming full native
row JSON into a private ZIP, in the same exclusive signed source snapshot.
This is a backend-native undo image, not a second portable migration format.
Every owned table, including local sessions, credentials, lifecycle receipts,
generated values, derived state and write scopes, is present. The signed
state covers the exact native row digests and raw sequence states; the
protected transaction independently retains the ZIP byte receipt. Publish
the private ZIP first and its immutable signed before-state last. An
incomplete pair cannot authorize recovery.

Restoration is restricted to the existing closed-admission local owner
fixture with an absent target schema. The independently trusted physical
plan constructs the schema and grants in the recovery transaction; the
archive never supplies DDL. Portable and full-state recovery share the
same native restoration stage: defer reviewed FKs, temporarily disable
only user triggers on the new fixture, validate FKs and restore exact
trigger/constraint metadata. Native JSON is bound into its verified
composite type without PHP floating-point conversion, generated values
are recomputed, and raw owned sequence state is reconstructed. The signed
full-state and the archive bytes are checked again before commit. No
existing schema is replaced, and no sequence state on an existing site
is modified.

CI exercises capture refusal with open admission, exact private evidence,
corrupt/misbound archives, refusal to replace existing schema, a correctly
signed invalid FK that rolls back the entire new target, and full native
reconstruction of sessions, bytea, metadata and identity floors. The
editor service fixture argument omission is also corrected. This remains
a candidate recovery primitive: site enrollment, common protected
transaction backend selection, PostgreSQL forward migrations and durable
replacement/rollback of a running PostgreSQL installation are still gated.

## Common database checkpoint journal

The existing protected package transaction now writes a versioned database
checkpoint envelope alongside its before-state pin. It binds the enrolled
backend, operation ID, selected signed offer digest and original logical
schema to an exact fixed member inventory. SQLite keeps before.sqlite3 and
the legacy backup_sha meaning. The PostgreSQL contract requires the private
before.json signed native state and before.zip together; its pin covers the
whole canonical envelope. No backend or member path can be chosen by an
HTTP request, package or recovery file. The signed native PostgreSQL
baseline, roles and archive checks remain independent requirements.

SQLite capture and comparison use the common descriptor-checked checkpoint
helpers; recovery verifies the entire retained checkpoint before reversing
code roots or completing a terminal journal. Old journals without the new
fields are accepted only by the existing SQLite backend. The actual host
reports its independently enrolled engine, and a mismatch refuses apply
or recovery. Terminal receipts retain the typed checkpoint for audit.

Tests cover exact inventory, missing/replaced/hardlinked members, wrong
backend/operation/offer/schema, sealed SQLite sidecars, interrupted real
filesystem exchange with damaged backup, and old-format recovery. The
private native PostgreSQL archive fixture hands its independently verified
ZIP and signed state to the same common Python checkpoint verifier; it
does not bypass native verification or authorize a PostgreSQL host.
The production host still admits only SQLite. Next work is the PostgreSQL
host adapter for closed writer admission, native reconstruction and
transactional database generation switching, followed by migrations.

## Closed PostgreSQL generation switching candidate

Rather than replacing a running database in place, prepare a second
independently verified database generation. The source remains intact.
The native source-bound recovery archive can reconstruct the exact full
state into the named local candidate fixture, but only with its own
separately signed physical baseline and matching site, roles, plan and
schema. The resulting signed candidate state must exactly equal the
source for the initial files-only generation contract. No forward schema
migration is implied.

The common protected database helper binds the retained undo checkpoint
and signed candidate evidence (including the native OID binding) to the operation, offer digest, cluster
system identifier and two exact database OIDs. A fixed maintenance SQL
transaction checks the private fixture controller, both databases'
ownership, closed connection admission, zero sessions and prepared
transactions, then exchanges the canonical and retained names using
native database renames. The original remains retained. Repeating the
same direction is idempotent by database OID; the helper rereads the durable common pending decision before switching. An injected failure between
renames must roll back both names. The primitive neither opens database
admission nor removes either generation. The fixture tests both accepted
and reversed switches and checks the actual canonical database OID and
retained user/session state.

This is a candidate for the existing common transaction journal, tested
only on the named private qualification cluster. The production service
still refuses PostgreSQL. It does not expose a superuser maintenance
connection to the site, provide production database enrollment, or
qualify core/module schema migrations. Production controller identity,
privilege separation and service fencing must be bound before enabling
the common transaction's PostgreSQL apply and recovery path.

## Integrated main development baseline: schema 70

Build 20261210038 is an unpublished integrated development source. The
schema-70 service-trial and paid-usage work, visualization and historical
published folder candidates from main are preserved. The complete update
centre, AI/document/diagnostics and PostgreSQL qualification work from
work-cms-update-center-20261209 is merged with both commit histories.

Schema 70 is the initial core baseline for both database engines. No earlier
schema, historical migration SQL or fabricated migration receipt is required
by clean installation. The generic signed SQLite forward-update mechanism
is exercised against the current source with an isolated prospective target:
the fixture adds an index and increments its private schema number to 71.
This is never a shipped migration or a production schema. Negative tests
retain the real signature, inventory, rehearsal, data-preservation and rollback
gates. Existing accounts, payments, usage records and component composition
must remain unchanged. PostgreSQL retains the independently signed backup,
generation exchange, connection gate and rollback qualification; prospective
additive forward evidence is checked without granting a live database-changing
PostgreSQL update. A general native PostgreSQL migration executor remains a
separate qualification requirement.

Core locale slots already present in main retain their IDs; branch-only
new keys are appended in their existing relative order, and all six
dictionaries are reconstructed by symbolic key. Shared module references
to the common earlier slots are preserved. The initial schema-70 source and complete deployment lifecycle must qualify
before a new candidate or signed channel is published. Historical development
packages are not migration sources for this baseline.
