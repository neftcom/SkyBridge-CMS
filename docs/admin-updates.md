# Administration navigation and update centre

The administration shell renders a single navigation model. `templates/admin/chrome.php` owns the fixed, deployment-reviewed top-level sections and route ownership; it must not accept executable paths from request values or extension metadata. Core views use `cms_core_admin_catalog()`; module groups come from `module-groups.json`, technical and workspace tabs from admitted module manifests and current availability. The public site's editable links, groups and structure navigation are separate typed database projections, not the administration route registry.

Use the existing model, `sps_panel_links()`, `sps_panel_context()` and `sps_panel_layout()`, for all admin views. Add package sections in `system/admin-update-routes.php`, not in individual templates. There is exactly one owner for each route. Dynamic navigation means generating available entries and active context from the authoritative catalogues, not letting arbitrary content register new PHP controllers. Core workspace placement is still explicitly declared, not fully generated from service manifests.

## Updates

The left navigation contains one Update centre with Core, Technical blocks, Modules, Templates and Vendor libraries. `update.php` owns the core and catalogue screens. The existing module inspection/attachment endpoint `modules.php?group=diagnostics` is the canonical Modules update tab, including its POST and recovery actions. Configuration remains in the relevant workspaces. Old vendor catalogue bookmarks redirect to the centre. When a release is offered, the signed channel uses `downloads/channel.json`. An unsigned test offer uses `downloads/candidate.json`. Both files are absent while the download directory has no core packages. Component catalogues at `downloads/{blocks,modules,templates,vendor}/manifest.json` describe packages without granting installation authority. No arbitrary download URL or executable request parameter is admitted. Templates carry an independent package version in template.json; a legacy unversioned theme is reported without a version. The active theme is the one resolved from the site's selected template, not every installed theme.

On an unenrolled, writable legacy deployment, a deployment operator can pin the exact modern six-member folder package using the PHP environment variable `SKYBRIDGE_FOLDER_PACKAGE_SHA256` (64 lowercase hexadecimal digits, verified independently). The authenticated owner may then download the matching candidate or upload the matching ZIP from a device, with password and CSRF. The shared private staging validates the archive, exact digest, payload checksum and strictly newer two-line VERSION before publishing the removable installer. A local upload does not execute migrations or apply an update. The original wizard still checks the database, baseline file inventory, backup and recovery. Remove or change the pin after use. This path is not a fallback for an enrolled agent, a replacement for a signature, or a method of granting trust to remote catalogue metadata.

The existing protected agent remains the only web update authority for enrolled deployments. Its pinned signature and operator bootstrap contracts are unchanged. Module attachment retains independent module pins and schema validation. Independent block and template installation transactions are not yet implemented. Vendor ZIP preparation is available in the update centre; a separate offline operator tool implements the first compatible vendor installation/replacement transaction. These tabs do not yet expose a direct privileged apply button. See [protected site updates](update-agent.md), [module packages](module-package-layout.md) and [vendor packages](vendor-package-contract.md).

### Unified vendor inventory

All known third-party libraries are registered once in the deployment-owned `system/core/vendor-registry.json`. Core output functions, thematic blocks and application modules are consumers identified by `core:ID`, `block:ID` or `module:ID`; a consumer never creates a second vendor registry. The Updates → Vendor libraries view lists registered candidates, storage directories, detected/verified versions, expected versions, build-bound receipt status and consumers. Unregistered vendor directories are reported separately and are not activated. Installed editors remain configurable in the editor settings; non-editor vendors are not editor settings.

The browser asset inventory verifies the complete registered staging set, exact local receipt pins, byte hashes and required members. An old build receipt can establish the recorded installed version but cannot grant execution on the current build. Current-build admission is reported separately from actual browser success and production qualification. The pinned PHP provider is checked without loading vendor code. A registry entry or a remote offer does not install or activate anything. Independent registration changes remain deployment-owned. The offline vendor switch uses this same registry and never creates an additional vendor registration.

### Vendor ZIP preparation

The owner can review a local ZIP from Updates → Vendor libraries. Review checks the package contract, exact file inventory, checksums and archive budgets. Preparing a reviewed package requires an existing central vendor registration, an independently approved exact digest in `SKYBRIDGE_VENDOR_PINS` (JSON object mapping vendor ID to lowercase SHA-256), CSRF and owner password. Select the same ZIP again; the server repeats review and verifies the registry snapshot and copied bytes. Alternatively, use the catalogue in the same view to prepare a published ZIP directly from `downloads/vendor/`: the owner confirms the exact identity, version and digest with CSRF and password. The server rereads the catalogue, checks the independent pin and vendor API, streams the exact archive from the fixed release origin into private storage, verifies the ZIP and compares its identity, versions, license, byte count and digest to the selected record. Both paths use the same preparation receipt and discard procedure. Only registered generic packages supported by the offline switch (inactive candidates without consumers and pinned PHP trees) are eligible. Browser sets and editor-specific layouts retain their separate reviewed installation paths. Only one prepared package per registered identity is retained under the site's private storage `vendor-packages` area, with `package.zip` and `prepared.json`. The list shows `PREPARED_NOT_INSTALLED`; discarding a prepared package requires password and the exact receipt digest. This workflow does not modify the registry, write deployed files, switch versions, execute PHP/JS or grant trust. The protected agent, signed release channel and independent qualification are unchanged. For compatible packages, the separate offline operator tool can install the prepared ZIP, retain the previous vendor tree, and recover or roll back the last transition. The authenticated web request does not perform that switch. See [vendor package deployment](vendor-package-contract.md#offline-operator-installation).

The registered `spatial-renderers` browser set now uses the same offline
managed switch and recovery journal as independent vendors. It is prepared
from verified source bytes for the installed build, not an arbitrary uploaded
runtime ZIP. The staging implementation is independent of the consuming module:
installation is possible before Veda is deployed, and an existing consumer is
still checked against the reviewed contract. Exact-build execution admission remains separate; the update
centre reports the resulting receipt and consumer. This does not yet expose
a privileged apply action in the web interface.

### Development test package

To include the verified file hashes of the previous test candidate, build with `python3 -B docs/tools/folder-package.py /path/to/NEW-folder.zip --include-candidate-baseline`. For an exact rebuild of a published intermediate candidate, check out its immutable `source_commit` in a separate clean tree, then use its recorded earlier candidate offer. For example, archived 20261209019 can be rebuilt in its original qualified source tree with `--baseline-offer downloads/candidate.20261209005.json`. Removed intermediate archives remain pinned in [candidate history](candidate-history.md); do not copy them into the current distribution or modify its manifest. For an active offer this option verifies the previous ZIP, payload, build, schema and every member. After withdrawal it uses the same verified file hashes recorded in the source inventory at [retired-folder-baseline.json](retired-folder-baseline.json). It does not import old arbitrary prior hashes or override the site's maintained baseline. The folder wizard still rejects unexpected edited files. The signed release channel is unchanged. The generated ZIP excludes deployed browser assets and the external astronomy provider; after the code update restage the registered browser set for the exact build and admit it through the reviewed operator workflow before testing 3D.

### Reviewed host-side development updates

An unenrolled, root-owned single-host SQLite test deployment can explicitly configure the independent candidate gate in `docs/tools/candidate-host-config.py`. The update centre shows the approved build separately from the discovery catalogue. The owner downloads it directly to the host, confirms the exact build and SHA-256 with password and CSRF, then applies the prepared package. The host downloads only a fixed filename from an independently approved immutable GitHub revision, verifies the exact outer archive, inner inventory and previous build, and reuses the managed code transaction with its database rehearsal and rollback. Device download remains optional. A root operator must approve each unsigned candidate independently; discovery metadata alone never grants installation authority. The gate refuses enrolled or fenced sites, migrations, unresolved transactions and unexpected baseline files. This is a development-only core/composition transition, not independent block/module/template/vendor installation or a substitute for signed production releases. Exact-build browser assets and admission still require the managed vendor workflow. Real host qualification is required.

### Package transition type

For the verified signed offer, the owner sees either a file patch with its required earlier build and unchanged database schema, or a database update with its target schema. An untyped legacy release is labelled as the general update mode, not a database-free patch. A mismatched installed build/schema hides the apply action for a file patch; the root agent independently checks the exact baseline archive digest, contents and native database plan. Typed offers require the registered signed agent. The existing unsigned development gate does not grant authorization to typed updates. See [the protected update contract](update-agent.md#explicit-package-transition-modes).

For enrolled sites the normal update check selects the highest compatible build from the signed catalog at `main/downloads/catalog.json`, if present. Legacy `channel.json` remains available for older installations. Database update compatibility uses the declared source/target schema range; file-patch compatibility additionally requires the exact baseline bundle. The server verifies all signed metadata independently of the browser. The older unsigned candidate gate is limited to explicit operator-reviewed development transitions.

## Planned unified signed package lifecycle — design proposal

This section is the common CMS development backlog, not an implemented
package schema, an installation authorization, or a published release
contract. Extend the existing Update centre, private archive validator,
protected agent and component lifecycle services. Do not add a competing
web installer or weaken the current signed and offline paths.

### Package families and independent database effects

| Family | Scope | Database behavior |
|---|---|---|
| Core full | Complete reviewed target core inventory, with an explicit supported source range | Reviewed core/data migrations when required; an unchanged schema is also possible |
| Core cumulative patch | Complete net changes relative to a supported exact core baseline, including authorized deletions | Files only; no mutation of the site's authoritative database |
| Module install/update | One declared module and its explicitly owned template/resource paths | Optional reviewed module state changes and owned schema/data migrations |
| Vendor install/update | One centrally registered vendor family and its reviewed adapter/resources | Optional CMS-owned registry/state changes or explicitly reviewed adapter migration; never arbitrary upstream SQL |
| Technical block install/update | One declared thematic block, without changes to unrelated blocks or core | Optional reviewed owned state and storage transition |
| Template install/update | One declared presentation template, owned resources, locale files and declarative setup manifest | Always files only; no SQL, migrations or authoritative site database writes |

Package family, install versus update, transfer format and database effect
are independent attributes. The release manifest must distinguish
files-only, explicit configuration/registration changes and schema/data
migration; a configuration write is a database effect even without DDL.
The owner sees this distinction before confirmation. The agent must never
silently upgrade a files-only offer into a database-writing transition.
Template packages are an invariant exception to the general choice of
database effect: only files-only is admissible for this family. Any
non-files-only declaration or migration member is rejected.

A full core package is not a full-site archive or a blanket replacement of
installed extensions. Retain the selected components, user content,
settings, uploaded files, private storage and credentials. If a target
core needs new component versions, show them as a separately verified
dependency plan with owner approval. Do not install unrelated components.
Component versions and installed receipts remain independent of the core
version/build in VERSION. Each component declares compatible core/API
versions, dependencies, supported source versions and its own schema
range where applicable. Central vendor registration remains authoritative.

A cumulative core patch describes the complete change from each supported
exact source inventory to the target, not a series of unchecked patch
applications. Bind the installed baseline build and digest, every replaced
or added path and hash, and explicit deletion paths and prior hashes.
An unsupported or locally modified baseline is a conflict; do not silently
overwrite local files. A qualified compatible full core package may be
offered separately. Require an unchanged database contract, including
migration and module storage inventories, and read-only rehearsal against
a copy of the actual database. Distinguish the existing signed file-patch
transition (currently transported as a full folder archive) from this
future true cumulative delta archive.

### Templates and their declarative setup manifest

The template is a presentation package, not a database-owning component.
All authoritative content, placement state, settings, permissions and
application storage belong to the core or the corresponding component;
presentation files and the declarative setup recipe remain in the
template directory. Installing or updating the template replaces only
its reviewed owned files, including its template.json and setup
manifest. It cannot run SQL, change the schema, create pages, switch the
active template, enable components, install vendors or overwrite stored
settings as a package installation side effect.

Keep the template-owned setup manifest as the description of the desired
site composition and initial configuration: compatible core/API, core
settings, thematic blocks, modules, vendor requirements and configuration
parameters, presentation variants, language, and initial sections and
placements where declared. This is data for the existing installer and
site-configuration services, not executable migration code. The recipe
may be changed as part of a files-only template update, but its new
instructions are never automatically applied to the installed site.

Maintain two separately reviewed operations:

- Install/update template: signed package, exact ownership/inventory,
  isolated staging, files-only switch and installed package receipt in
  the protected agent's private operational state. Existing site
  database is unchanged.
- Apply/reapply setup manifest: separately requested site configuration
  plan, generated and executed by the existing core and component
  lifecycle services. During initial installation this is part of the
  installer, and on an installed site it is an explicit reviewed
  reconfiguration. Show current versus proposed values, missing
  components, version/API conflicts and dependencies; request approval
  of any component installation, activation or setting change.
  If these independently authorized actions need database changes,
  use their own checkpoint, migration/transaction, verification and
  recovery contracts. The template neither owns nor directly edits
  the database. Do not reset existing content or settings when updating
  the manifest; preserve the existing additive reconfiguration contract.

The current setup format 2 validator (system/core/theme-setup.php) and
component settings catalogue (system/core/component-settings.php)
already describe core settings, thematic blocks, modules, sections,
placements and typed component settings; existing review/apply lives
in system/core/theme-reconfigure.php. Extend these common contracts
with explicit version/API-pinned vendor requirements and typed
vendor configuration through the central vendor registry and admitted
adapters. The current validator does not yet admit a separate vendor
requirement map or vendor settings target. Version this extension and
preserve existing recipes; do not silently accept new unchecked fields
or create a second vendor registry. The template manifest can request
a vendor but cannot grant download trust, activate arbitrary code,
or bypass the signed vendor package lifecycle.

On the Templates tab show package version, compatible composition,
and available recipe separately. A files-only template update and
a pending manifest reconfiguration must have separate review status,
authorization and recovery semantics. Do not conflate package delivery
with site setup.

### Publication and trust

Continue to use the one GitHub repository and downloads distribution
directory. Preserve the existing core channel/catalog and component
catalogue paths under downloads/blocks, downloads/modules,
downloads/templates and downloads/vendor. Evolve the component
catalogues into a common signed discovery contract rather than treating
current unsigned catalogue records as install authority. Core full and
cumulative patch offers belong to the same core catalogue; their package
types and compatibility are explicit.

A reviewed signed offer must bind the package identity, family, source
and target versions/builds, database effect and schema requirements,
dependencies, exact archive filename, size, SHA-256, owned file
inventory, migration inputs and immutable publication identity.
Prefer the established detached Ed25519 signature model: the signature
authenticates the offer that binds the exact archive SHA-256; verify
both signature and complete archive digest before extracting anything.
Sign the catalogue and verify each selected offer independently.
Use only configured trusted release keys and a fixed allowed GitHub
source. A mutable catalogue may discover a new release, but download the
selected exact artifact from its verified immutable publication revision
where supported. Reject unknown/revoked keys, changed or stale selection,
downgrade/replay, invalid signature, hash, version or path. Do not fall
back to unsigned metadata after a trust failure. Private signing keys
never reside on the web server or in the repository. Development-only
digest pins stay isolated from the signed production workflow.

### Common site-initiated installation

The administrator opens Updates, compares installed and available
compatible versions, reviews the selected package, dependencies and
database effects, and initiates preparation. The protected host agent
downloads directly from the configured GitHub release source to a
dedicated private server staging directory outside DocumentRoot.
No device download/upload is required for the normal online path.

One durable operation identity follows the package through these stages:

1. Discover signed offers and choose the newest *compatible* target
   independently per family/identity; preserve explicit selection and
   reject stale or conflicting state.
2. Stream to a temporary file in the private package staging area;
   enforce disk/size budgets, compute the complete SHA-256, verify the
   pinned signature and exact signed metadata, then record VERIFIED.
3. Extract into a fresh isolated staging tree, never onto the live site.
   Check path traversal, links, duplicate/case-colliding paths, unpacked
   size, exact allowed inventory and hashes, ownership boundaries,
   dependency/API/schema/extension requirements. No archive member is
   executed during download, review or extraction.
4. Build an installation plan: exact adds/replaces/deletes, component
   registrations, allowed migrations, restart/maintenance requirements,
   checkpoint scope and health checks. Rehearse database-writing
   transitions on a verified private copy; files-only plans must prove
   no pending data change. Keep PREPARED separate from APPLIED.
5. On explicit owner confirmation (existing session, password, CSRF),
   revalidate all signed receipts, baseline and plan. The protected
   agent owns serialization, maintenance fencing, coherent checkpoints,
   staged atomic file switch and reviewed core/component migrations.
   Coordinate the existing schema, backup and module/vendor locks and
   journals. No arbitrary shell command or privileged PHP subprocess is
   accepted from the web request.
6. Verify resulting inventory, installed version/receipts, database
   integrity and schema, component dependencies, and the site's actual
   service/HTTP readiness. Record durable commit before reopening.
   The owner can reconnect to the same operation after a disconnect.
   Failed or interrupted work recovers to a verified prior state or
   remains fenced as RECOVERY_REQUIRED; never retry an ambiguous apply
   or roll back over subsequent live writes automatically.

For files-only core patches and template packages, use the existing
checkpoint and no-live-DB mutation guarantees. A manifest-driven site
reconfiguration is a distinct operation, not a template package effect.
For database-writing packages, retain a coherent
pre-change database snapshot and required prior files, including all
migration steps and recovery metadata. A vendor cannot install code
outside its registered tree or create arbitrary core tables; reviewed
integration changes must use the existing CMS lifecycle/API. Do not
allow an archive to update the privileged agent itself. That retains its
independent trust/signing and supervisor upgrade contract.

### Update centre experience

Use one section in the administration navigation with Core (Full and
Cumulative), Modules, Technical blocks, Templates, Vendor libraries,
and a shared operation/history view. Configuration remains in component
workspaces. Display installed/available versions, source/target schema,
database effect, compatibility/blockers, package size and verification
status. Expose separate Check, Download/verify/prepare and Apply actions;
an optional single confirmed workflow may advance those stages but must
not skip any gate. Do not require confirmation for read-only discovery.
Show recoverable errors, progress, retained checkpoints and a clear
distinction between downloaded, verified, staged, installed and failed.
A package may be discarded from staging; preserve required recovery
artifacts and installed receipts. Automatic application remains opt-in
future work, not a default or an implicit consequence of discovering
a newer version.

### Development order and admission

- UPDATE-WEB-01: consolidate and version the signed offer/catalogue,
  component identity, compatibility and database-effect contract.
- UPDATE-WEB-02: one private download, signature/hash verification and
  isolated extraction/staging lifecycle with shared status/receipts.
- UPDATE-WEB-03: qualify the current full core migration flow and
  implement true cumulative core delta transport with exact-baseline
  and no-database-write checks.
- UPDATE-WEB-04: integrate independent module attachment/update and
  reviewed schema migration with the protected agent and existing
  module transaction/recovery service.
- UPDATE-WEB-05: integrate registered vendor switches and any reviewed
  CMS-owned integration migrations into the same protected web flow.
- UPDATE-WEB-06: independent technical-block and strictly files-only
  template lifecycle, compatibility and bounded ownership; extend the
  existing declarative setup/reconfiguration contract for explicit
  vendor dependencies and typed settings without applying the recipe
  as a package-installation side effect.
- UPDATE-WEB-07: unified admin controls, progress/history, explicit
  recovery and cache retention; six-language responsive UI.
- UPDATE-WEB-08: qualification: wrong signatures, corrupt ZIPs, stale
  baseline, deletion boundaries, migrations, disk exhaustion, concurrent
  requests, interrupted download/apply, power loss, rollback/reconnect
  and service-start failure, plus real signed HTTPS site updates.

The implementation must qualify SQLite and PostgreSQL independently.
Current native and protected-agent production admission restrictions
remain unchanged. Do not publish new signed formats or activate them
before the corresponding trusted verifier/agent upgrade and dedicated
host qualification. Keep work on the common development branch; no
thematic source changes are required by this design.

### UPDATE-WEB-01 — candidate wire contract implementation

The independent `system/cli/update-agent-package-contract.py` validator
now defines `skybridge.cms.package-offer/1` and
`skybridge.cms.package-catalog/1` for review and qualification. It reuses
the existing strict JSON decoder, calendar build ordering and pinned
Ed25519 verification primitive. It is not imported by the enrolled
agent or supervisor; the legacy channel, signing and execution contracts
remain active and unchanged. No new signed release is published.

Each offer has exactly format, family, id, target, sources,
compatible_core, requires, database and artifact. The six family IDs are
core-full, core-cumulative, module, vendor, block and template. An
installed or target receipt contains version, build, api, schema (null
for components without their own logical schema), and inventory_sha256
(the hash of its complete reviewed owned inventory). Core receipts
require a schema; template receipts always have null. The exact source
receipt list may include null only for a fresh component installation.
A full package can list multiple admitted exact source receipts; a
cumulative archive has one exact baseline, allowing direct transitions
past intermediate patches. Additional cumulative offers can cover
different baselines. Calendar build and version cannot decrease. Component
version ordering uses numeric major/minor/patch and SemVer prerelease
precedence; actual component manifest admission remains mandatory.

Compatibility binds installed core API, build and schema inclusive
ranges, and explicit component dependencies with API, minimum version
and minimum build. The template's configuration recipe dependencies are
not package-install requirements: its signed delivery offer has no
requires entries and does not apply the recipe. A template package and a
cumulative core package may only declare files-only. Database effects
are files-only (backend any, no plan), configuration or migration (one
explicit backend, SHA-256 of reviewed plan). Configuration cannot change
the schema receipt; a fresh positive schema requires migration. These
are admission declarations, not proof that code is safe or migrations
work. The later executor must check the actual data effects, including
absence of live DB writes for files-only operations.

The artifact receipt binds canonical relative filename, archive length,
SHA-256, inner transition manifest SHA-256 and exact immutable Git commit
(40 hexadecimal characters). The candidate path is derived from family,
ID, version/build and, for cumulative packages, the exact base build;
DB-writing packages include their backend in the filename. The fixed
release repository is reused. Publish archive bytes first and reference
their immutable commit in the subsequently signed offer to avoid a
self-referential commit identity. Old published filenames and catalogue
paths stay supported by the existing verifier. No arbitrary URL, branch,
shell command, install path, SQL text or signing key is accepted.

The candidate catalogue embeds the exact signed offer bytes and signatures,
and binds a positive generation. Verify the catalogue signature and every
individual signature against the independently pinned release key. An
optional trusted previous generation/digest rejects replay or equivocation
(the next stage must persist that receipt in agent state). Reject ambiguous
transitions, inconsistent target inventories between full/cumulative
offers and conflicting immutable artifact receipts. Select the newest
compatible offer per requested family/ID from verified entries and
trusted installed state, without auto-installing dependencies or returning
a write authorization. No compatible offer yields no selection. Message
size budgets are parsing/transport protections, not limits on the installed
site; future distribution can shard catalogues if needed.

The contract intentionally binds rather than yet parses the inner manifest
and migration plan. UPDATE-WEB-02 must define and verify exact archive
membership, owned paths, add/replace/delete receipts, baseline hashes,
migration step content and staging budgets before any extraction or apply.
The independent template manifest/reconfiguration contract still needs
the planned typed vendor extension. Tests/update-agent-package-contract.py
covers all six families, exact compatibility, downgrade and replay,
template isolation, dependency constraints, real Ed25519 signatures and
malformed metadata. It is registered in the update and native test gates.
Qualification is pending; no installation path or database change is
enabled by this candidate contract.

### UPDATE-WEB-02 — candidate archive and isolated staging

The candidate manifest format skybridge.cms.package-manifest/1 now binds
the family, identity, exact target receipt, sorted complete owned target
file inventory and one sorted complete source inventory for each signed
source receipt. Every file row is exactly path, bytes, sha256. Inventory
SHA-256 is calculated over canonical UTF-8 compact JSON of the sorted
rows (sorted object keys, no trailing newline, no ASCII escaping). A
fresh source has null receipt and empty inventory. Each source carries
the explicit deletion list; add/replace/delete sets are recomputed
against the exact target. Full and component archives contain all target
files under payload/; a cumulative archive contains only changed/new
target members. No deletion is performed during preparation. For files-only
transitions, changes to reviewed database material and schema contract
paths are rejected. Core VERSION/schema and shipped component manifest
identities are checked; module theme paths must match declared ownership.

The first candidate ownership rules deliberately fail closed: core cannot
own site data, independently installed module/vendor/block/theme files
or the privileged updater files; modules may only own their own trees and
declared module-specific template paths; vendors and thematic blocks own
their registered root namespaces. Templates are strictly files-only and
cannot contain SQL/database/migration material. Module presentation
overrides with ambiguous template/module ownership are not admitted as
template payloads until the existing ownership catalogue is reconciled.
This is a candidate review boundary, not a claim that every existing
deployed tree is already representable; actual module/vendor/block/theme
manifest validators and native storage-effect qualification remain
mandatory. Render code is never executed by the staging service.

Database-writing packages carry a separate database/plan.json with the
signed plan SHA-256, exact package/backend/effect/source/target context
and reviewed migration input receipts. Migration inputs are confined to
database/migrations/ with fixed numeric SQL filenames; configuration
packages cannot carry SQL migration inputs. The native_plan object is
bound as opaque signed JSON and must later be validated by the existing
native core/component lifecycle, not executed as a generic command or SQL
dispatcher. Staging checks only shape, bytes and declared scope; it does
not certify SQL safety, migration completeness or successful rehearsal.

The candidate host-side library update-agent-package-stage.py verifies
the selected offer signature with the existing pinned release key before
contacting the fixed immutable GitHub URL. It uses TLS, no environment
proxy, redirect or arbitrary origin, streamed signed size/SHA-256 checks
and download/disk budgets. It creates a unique mode-0700 directory under
a trusted private staging root disjoint from DocumentRoot. The outer
archive hash is verified before reading ZIP contents; the signed inner
manifest and exact member list are checked before copying files. Reject
traversal, absolute paths, links/special entries, duplicate, case and
file/directory collisions, encrypted/unsupported members, oversized
metadata and decompression budgets. Stream each member to a new private
file, verify bytes/hash, fsync, retain original signed offer/manifest
and archive. Write stage.json last as STAGED_NOT_INSTALLED with
apply_authorized=false and native_review_required=true. Exceptions
remove the new incomplete stage; hard interruption can leave an
uncommitted directory, never an admitted stage. Revalidate every receipt
before future application. No live files, settings or database are written,
and no package code is loaded.

The staging fixture uses real Ed25519 signatures and real ZIP archives,
injects a deterministic download stream, covers all six package families,
bad signatures, truncated/changed archives, budgets, unowned paths,
database effects and cleanup. Both update/native gates include the
fixture. The actual HTTPS download is implemented but not exercised
against a published release or deployed host. Durable catalogue receipt
persistence, web/agent integration, native plan review, actual package
builder/signer and recovery lifecycle still require development and
qualification. Existing signed release files and privileged execution
slots remain unchanged.

### UPDATE-WEB-03 — core baseline and isolated reconstruction

The previous package qualification passed 59 signed offer checks and
235 signed archive/staging checks. The core preparation candidate in
system/cli/update-agent-package-core.py now reopens only a completed
private operation, verifies the retained offer signature, signed archive
size/hash, exact inner manifest, extracted member inventory and hashes,
and exact completion receipt. Stage directory/file ownership and
permissions are checked at every level. Intermediate staging directories
are now explicitly created with mode 0700 (rather than relying on
pathlib's parents=True behavior).

The independently trusted installed core receipt and backend select the
one exact source inventory. Enumerate the reviewed core-owned roots and
compare all live files, including unchanged, replaced and deleted ones,
against that inventory. Refuse missing or unexpected files in those
roots, case collisions, symlinks, hard links, unprotected ownership or
permissions, changed bytes, VERSION and declared schema conflicts. Do
not open excluded data, module, vendor, thematic block, theme or
privileged-agent subtrees. This is a deliberately bounded core inventory
check, not a whole-site source audit. Local unknown files outside the
declared core scope are neither copied nor removed.

Construct a fresh private complete target core tree: full package
members are copied from verified staging; for a cumulative patch,
copy changed/new members from staging and unchanged members from their
exact verified source receipts. Copy any signed migration inputs to a
separate private database directory. Recheck the target inventory,
VERSION and declared schema; revalidate installed core bytes again
after reconstruction. Explicit source/target deletion lists are retained
in review.json. A failed operation removes its incomplete candidate.
No existing file is deleted or replaced on the live site. No live
database is opened, read or copied here; code schema declarations do
not prove actual database schema or migration readiness.

The new receipt CORE_PREPARED_NOT_INSTALLED binds the exact offer,
archive, manifest, installed and target receipts, backend, database
intent and add/replace/delete sets. Native rehearsal, catalogue
revalidation and explicit protected apply remain mandatory. Component
dependency plans require independent review, not implicit installation.
The candidate tree is not a full runnable site; preserve the separately
installed composition when integrating with the existing isolated
database rehearsal and protected executor. Recheck live state under
the actual schema, backup and maintenance fences before application.
The core fixture covers exact full and cumulative reconstruction,
signed multi-source selection, retained stage tampering, local drift,
permissions, private budgets and preservation of the live site. The
new test is registered in both qualification gates; qualification is
pending. Publication tooling, actual signed host transition and durable
recovery/application still require development.


### UPDATE-WEB-03 — signed native migration inputs

The isolated native-input candidate in
`system/cli/update-agent-package-native.py` starts with a fresh exact
core reconstruction. It rechecks the signed offer, manifest, complete
target inventory and signed target `system/core/schema-contract.json`.
For a core migration the signed `native_plan` is now specifically
`{"format":"skybridge.cms.native-core-migrations/1","steps":{"70":"<sha256>"}}`.
The steps map contains precisely the forward union from the oldest
admitted source schema to the target schema. Every step must match the
target core's existing native migration contract, and the archive must
contain exactly one nonempty `database/migrations/NNNNNN.sql` per step
with its matching SHA-256. No command, arbitrary filename, independent
module SQL, configuration operation or opaque generic dispatcher is
accepted at this boundary. PostgreSQL native admission remains blocked.

For the exact installed source, materialize only its pending SQL in a
new private `update/core/NNNNNN.sql` tree and generate the existing
native `update/manifest.json` format. A files-only package has no
migration directory or SQL plan. The native-input receipt binds the
source, target and signed package and is explicitly
NATIVE_INPUTS_PREPARED_NOT_REHEARSED, never apply authorization.

The native plan comparison accepts only observations of the existing
CLI plan on the installed baseline and an isolated copy with the target
code. It requires the exact source/target schema and pending core
digests, no independent module migrations, and identical module and
thematic block plans. After a successful native migration, the target
plan must be current with the same independent composition. The
existing offline PHP lifecycle (plan/apply/check, schema verification,
transaction and checkpoint) remains authoritative; this comparison does
not execute or replace it. The next gate is a complete independently
verified composition and an actual coherent database snapshot rehearsal
with native runtime checks; live application remains disabled.


### UPDATE-WEB-03 — isolated native rehearsal candidate

`update-agent-package-rehearsal.py` combines exact signed core inputs
with an independently trusted component inventory. Verify the complete
module, vendor, block and template projection; build separate private
baseline and trial code trees using the existing descriptor-based
transfer helpers. Neither code tree contains privileged updater files
or live data directories. Both receive the same sealed, externally
captured SQLite snapshot. No live database is opened by the candidate.
The trusted host must supply a coherent backup, independently reviewed
composition receipts and a filesystem/process/network isolation adapter.
The library itself does not provide production sandboxing or writer
fencing, and is not connected to the active web/agent protocol.

The runner invokes only the existing native release runtime check and
database-update.php plan/check/apply/verify operations in the disposable
trees. Compare the exact native plan and unchanged module/block
composition; apply only the admitted forward core steps, verify the
native checkpoint, and require a current post-migration plan and full
integrity, foreign-key, module and functional-sample checks. Files-only
rehearsal never invokes apply or verify and requires exact snapshot
bytes before and after.

`update-agent-package-data.py` independently compares all existing
ordinary SQLite tables and columns, including credentials, settings,
module rows, duplicates, storage types and existing sequences. Only
the exact additional migration and update receipts may differ; new
tables/columns are allowed. The first candidate deliberately fails
closed on rewrites/deletions or virtual/shadow tables until a separately
reviewed transformation invariant is defined. The result contains
counts and booleans, not private records. The native checkpoint is
sanitized for normal recovery; the independently sealed raw snapshot
is the exact update recovery input. Both disposable DB copies and
their checkpoints are removed before a success receipt is written;
failure removes the incomplete operation. Hard interruption cleanup
and production isolation remain obligations of the host.

The new receipt ISOLATED_NATIVE_REHEARSAL_PASSED is explicitly not
apply authorization and not a production host qualification. The fast
fixture uses real signed archives and SQLite, with a simulated native
runner. The separate pinned-runtime fixture uses the actual CMS PHP
CLI on disposable code and database copies, including a prospective
69-to-70 index migration, preservation of existing account/session
and module business records, destructive SQL rejection and actual
native DDL failure. No synthetic migration is shipped in the live
schema. Both fixtures are registered in their appropriate gates.

### UPDATE-WEB-03 — protected transaction candidate

The new switch projection `update-agent-package-switch.py` combines the
signed core inventory with independently trusted component and privileged
source receipts for every affected top-level tree. Verify the exact old
and prepared target inventory, including retained module/theme/block and
agent siblings; reject unknown files, links and unclassified empty
directories. Independent roots outside the switch are not replaced.
Materialize protected code on the same filesystem in a private adjacent
stage. Reuse the enrolled executor's atomic rename/exchange primitive.

`update-agent-package-transaction.py` uses the common agent lock, excludes
legacy and privileged operations, requires explicit unified host admission
and revalidates the signed catalogue before quiescing, after fencing and
before switching. A durable private journal binds deployment, stage and
job identities, exact inventories, package evidence, original services and
sealed recovery snapshot. The undo decision is persisted before the first
exchange. Rehearse on isolated copies of the fenced snapshot; check the
snapshot again immediately before switching. Apply only admitted native
core steps, verify the native checkpoint and full runtime health, and
independently compare preserved database rows after the FPM trial. A
files-only package must leave the database snapshot unchanged.

Until the durable committed decision, errors or interruption replay the
original inode pairs, restore a changed database from its verified sealed
snapshot, and check the original site before restarting writers. After
commit, recovery finishes publication and restart without undoing a
completed operation. Keep the previous protected roots and one recovery
snapshot; remove duplicate comparison/input snapshots. The candidate
requires a host adapter to enroll the unified service guard, fence all
writers, isolate release code, verify catalogue evidence and publish core
receipts idempotently. The active agent and supervisor remain unchanged;
no production application or new privileged authorization is enabled.
The contract fixture exercises actual filesystem exchange and SQLite
transactions with a simulated host (not a systemd/FPM qualification).

### UPDATE-WEB-03 — unified privileged host boundary

The candidate `update-agent-package-handoff.py` measures the exact selected
native SQL inventory from protected review state. An operator-provisioned
root:root 0711 handoff root outside the site and state contains a new
root:database-group 0710 operation directory, 0750 migration directories
and 0440 files. The database account receives no access to the agent
state, raw recovery snapshot or release archive. Revalidate the native
plan immediately before apply through the existing non-root PHP CLI.
The transaction calls an explicit `migrate_core` host boundary, not a
raw path into protected review state. The host must hold the shared lock,
fence writers and stop the native process before cleanup.

`update-agent-package-isolation.py` implements a candidate rehearsal
callback using a dedicated non-root UID/GID distinct from all live roles,
an independently admitted minimal runtime root, and fixed systemd
transient-service arguments. No host runtime tree, live site or agent
state is exposed. Mount only verified read-only disposable code and
selected SQL, and a writable disposable data tree. Clear the executable
environment; disable network sockets, privilege gain and namespace
creation; bound execution by the operator's staging policy. Persist the
transient unit identity before launching. Require confirmed service
termination before importing only the sealed trial SQLite file; read-only
commands must leave it unchanged. Keep uncertain work for host recovery.
The runtime root must be provisioned separately, with the pinned PHP
runtime, its complete dependency closure, env and configuration, and
empty mountpoints. Its exact independent inventory must be verified.
Systemd reference: https://www.freedesktop.org/software/systemd/man/latest/systemd.exec.html.
No automatic host enrollment, privileged service upgrade, or live apply
is authorized. Hard-interruption cleanup and a real pinned PHP sandbox
on the deployment host still require qualification.

All candidate agent Python dependencies are excluded from normal core
package ownership. The separate v2 privileged manifest is signed with
the current privileged agent key and binds trust generation, build,
bundle and the exact transitive slot inventory. A release-only signature
cannot authorize it. The existing v1 supervisor remains unchanged and
must not import these files from DocumentRoot. A separate operator-
approved stable supervisor integration and trial are still required.
The fixture covers real Ed25519 signatures, path/mode rejection, actual
Linux UID/GID access and a transient systemd sandbox with a trusted static
probe. That probe is not a native PHP or production hosting qualification.

### UPDATE-WEB-04 — native module preparation

The new module candidate reopens the retained signed archive using the
shared verified staging reader, checks the exact installed module and all
its owned template fragments, independently matches the core identity,
and checks the installed component requirements. It constructs a private
native root-relative ZIP using only verified target bytes and the selected
forward SQL files. Temporary SQL inputs are never part of the target
module's persistent inventory. Installation and activation are separate;
the signed native module plan explicitly binds storage, SQL chain and
activate=false. Native attach changes registration, operation receipts and
module state even for non-SQL modules; pure file patches therefore cannot
use attach as if it were a no-database-change operation. Fresh SQL/records
installation is a migration; fresh stateless registration and same-schema
attach are configuration effects. This conservative initial policy rejects
unregistered/detached schema mismatches at native review rather than
silently reconciling them.

The read-only system/cli/module-package-review.php entry reuses the actual
CMS module ZIP reviewer with the existing DB checks and a read snapshot.
Native review must match exact archive hash, files, roots, module identity,
installed schema, selected migration hashes and thematic dependency pins.
A matching review is not an installation authorization. Actual isolated
attach rehearsal, data invariants for the allowed registration changes,
privileged host integration and activation policy remain later gates.

### UPDATE-WEB-04 — independent data preservation contract

The module preservation gate distinguishes ordinary data from narrowly
allowed lifecycle mutations. The common logical transition binds module
identity, storage, schema history, signed baseline/step digests, exact
native commit receipt and the selected module's disabled state. It is not
a separate installer or permission to apply. The SQLite implementation
uses the same sealed read-only snapshots, integrity checks and typed row
comparison as core rehearsal. Verify all existing rows/columns, unchanged
unrelated physical schema, exact selected-module registration and receipt
chain, one native commit event, and only the permitted activation record
change. New tables are empty; unknown row transformations need independent
review. No raw database values are included in the resulting evidence.
The base digest for SQL is bound to the signed target inventory; records
storage must obtain its generated base digest independently from the
trusted core, never from the target ledger being checked.

One update catalogue and logical effect model covers SQLite/PostgreSQL.
The currently enrolled site adapter, core/module native forward migration
and this physical snapshot reader remain SQLite-only. PostgreSQL has
native schema/role and portable logical recovery candidates but is not
yet installable or authorized for protected module attachment. Qualify its
native backup/restore, writer fencing, forward migration and independent
physical observation adapter before enabling it. No fallback from a
PostgreSQL request to SQLite, and no implication of production readiness
from a shared package contract.

### UPDATE-WEB-05 — signed vendor package preparation

The common stage reader and deterministic native ZIP builder now serve
modules and vendors. Both also recheck the complete installed core
inventory against its independently enrolled receipt, before and after
preparation. The vendor bridge accepts only exact signed source/target
inventories, matches the inner vendor manifest inventory, validates the
registered generic consumer type from the verified core, and constructs
an independent root-relative vendor ZIP. Native archive, compatibility
and installed-tree observations must all match the signed preparation.
The initial profile is files-only on either declared database backend;
no database access or activation occurs. Registered generic candidates
and the pinned PHP provider use their existing native contracts. Editor
and browser sets require their existing specialized adapters, not generic
replacement. Database/configuration effects on vendors remain blocked
until an explicit native backend lifecycle and recovery contract is
qualified. No live vendor switch is enabled by preparation.

### UPDATE-WEB-06 — signed composition package preparation

Templates and thematic libraries use the same signed transport and exact
enrolled core/component inventory. The first candidate admits files-only
packages for registered themes and known thematic block contracts. Build
a complete disposable code-only composition, retaining module-owned
presentation fragments and every unrelated component. Never apply the
theme setup recipe, change database records, activate a module or select a
thematic block. Native component-package-review.php checks the existing
theme contract, required files, locales and declarative setup structure,
or the exact block file list and its existing dependency closure. Review
reports bind the entire selected target file inventory. No provider or
template PHP is loaded as part of this review. Execution/syntax and browser
qualification remain separate requirements.

The existing registries templates/themes.json and system/core/service-blocks.json
are still core-owned and independently pinned. New theme registration and
changed block version/API/operation declarations need a coordinated signed
catalogue transition; a component may not silently overwrite core files.
The current candidate therefore prepares existing registered contracts only.
The live switch and registry transition integration remain pending. The
files-only preparation works with either declared database backend.

### UPDATE-WEB-07 — common native preparation entry (candidate)

The protected host preparation dispatcher now selects the native core, module,
vendor or composition handler from the **verified signed offer**, not a family
or path supplied by the UI. Both full and cumulative core packages use the
same native core admission. Template and thematic block packages use the
same composition path. A selected offer SHA-256 must come from the verified
catalogue and the installed core/component receipts and complete component
inventory from protected enrollment. Reopen and verify the retained stage
before dispatch and bind the returned native receipt to the exact operation,
offer, manifest, installed source, target, backend and database effect.

The returned common `skybridge.cms.package-preparation/1` envelope contains
the native evidence without replacing its format. It reports preparation,
not installation or activation. No live mutation, migration, web command or
additional privileged signing authority is introduced. PostgreSQL uses the
same contract and files-only vendor/template/block preparation; native core
and module preparation remains blocked until its own qualification. The new
dispatcher belongs to the protected agent-slot inventory, not web PHP.

The existing signed fixtures exercise all six family routes, selected-offer
digest rejection, stale component source rejection, both backend contexts and
the absence of live-site changes. Next: connect protected catalogue selection,
native review/rehearsal and durable status/history through the common
executor; expose only authorized transitions in the unified admin page.

### UPDATE-WEB-07 — protected catalogue admission and preparation history

The candidate host coordinator now connects verification of the signed
catalogue and all offer signatures, the highest compatible package within
the requested family, the explicitly selected offer digest, private
download/staging and the common native preparation dispatcher. Persist the
highest accepted catalogue generation and exact SHA-256 before downloading;
reject older or conflicting generations and stale selections. No request
can specify its download URL or installed source receipt.

Use the same protected agent lock as core transactions. Refuse concurrent
legacy, privileged, live transaction or unresolved preparation operations.
Persist an active preparation record before downloading, record the
verified stage before native preparation, and publish terminal history
before removing the active record. A normal failure is recorded as failed;
hard interruption is recorded as interrupted during explicit protected
recovery. Never replay a preparation automatically or delete unknown
workspaces. Terminal history publication is repeatable after interruption.
The prepared evidence digest and the private native receipts are
descriptive only; they grant no live application or activation authority.

This is an unenrolled candidate host library. The v1 service remains
unchanged; the candidate needs separate signed agent-slot enrollment and
host qualification. Next connect actual native review/rehearsal, verified
transaction dispatch and read-only sanitized UI status, retaining the
separate recovery decision for live mutations.

### UPDATE-WEB-07 — explicit prepared core application (candidate)

The protected coordinator can now connect a completed preparation-history
operation to the existing SQLite core transaction. Revalidate the signed
current catalogue against both its durable high-water mark and the original
preparation; require the maximum compatible offer to remain the exact
selected offer. Repeat the check inside the common agent lock at each
transaction admission point. Reconstruct the descriptive preparation
envelope from protected native evidence and compare its canonical digest.
No history or prior review authorizes execution on its own.

Use the preparation UUID as the transaction UUID. The durable transaction
journal and terminal receipt bind its offer, manifest, native preparation
digest and stage. Reuse the native isolated rehearsal, coherent snapshot,
writer fence, code exchange, migration, probes and recovery decision;
do not load or execute the earlier prepared workspace. A terminal receipt is
checked for exact equality on recovery. A completed attempt cannot be
applied again using the same operation. An unfinished journal or orphaned
application storage requires recovery or explicit operator review, never
automatic application. Protected status distinguishes not started,
recovery required, accepted and rolled back.

Only the host-side candidate entry is added; no active service or web
route is enabled. Non-core transaction adapters and PostgreSQL migration
qualification remain pending. The simulated host fixture performs real
filesystem exchange and SQLite migration/rollback through the new
coordinator, including stale catalogue, changed evidence and hard
interruption. Real enrolled-host integration still requires qualification.

### UPDATE-WEB-07 — isolated native module application rehearsal

Connect the common signed dispatcher to the existing native module
review/attach CLI on a complete disposable copy of independently enrolled
core and component files, with a coherent protected SQLite snapshot.
Validate the exact source and target module roots (including theme
fragments) and preserve all unrelated component files. Require a clean
native pending list, a matching read-only review, and a completed native
attach. Compare every existing database row, physical schema ownership,
registration, receipt history and disabled state using the existing
independent module preservation gate. Verify the untouched snapshot and
installed code again, discard the writable trial and retain only
non-authorizing evidence.

Initial scope: SQL/stateless modules with migration/configuration effects
on SQLite. Records-storage native base receipt derivation, true
files-only module patches and PostgreSQL are separate admission work.
The runner must be a trusted host adapter with a writable disposable
code copy, fixed native commands, dedicated isolation identity and proven
termination. The existing read-only core sandbox is not sufficient for
native module attach. No live module transaction or service route is
enabled here. Synthetic failure tests and the real unprivileged PHP
fixture exercise preparation, attach, data preservation and cleanup.
Next: qualify the writable sandbox and connect the existing native
module transaction/recovery to the shared protected executor.

### UPDATE-WEB-07 — complete storage-family rehearsal and files-only path

The isolated module trial now initializes the empty canonical data/config
namespace for the existing native module-state lock. Never copy a live
lock, configuration directory or credentials to the disposable trial.

Records storage uses the exact enrolled core module-store.sql and an
independent deterministic namespace/hash derivation; the candidate DB's
registration cannot supply its own expected baseline. SQL, records and
stateless modules now use the same native attach/preservation rehearsal.

A files-only module update is deliberately distinct from native attach:
attach writes registration, disabled state and a lifecycle event even
at unchanged schema. Require an existing registration, identical
database material and lifecycle declarations (only version, display
metadata and owned file lists may differ). Recheck the signed native
archive and registration receipts, replace only the module's roots in
the disposable tree and verify native review on both sides. Require
byte-identical database state and preserve the enabled/disabled state.
Record the baseline and verified trial database hashes, without retaining
the writable trial or granting apply authority.

The host writable sandbox, actual protected transaction/recovery and
PostgreSQL support remain separate admission gates. The fixture
exercises all three storage families, actual native review/attach,
files-only review and rejection of changed schema/behavior declarations.

### UPDATE-WEB-07 — shared protected module transaction (candidate)

The module application strategy now uses the same durable transaction,
operation UUID, service/writer fence, coherent snapshot, catalogue
revalidation, exact code exchange and rollback as core. Preserve the
complete independent composition; only affected top-level modules and
templates roots are exchanged, retaining unrelated bytes. Revalidate
core and component inventories and publish a module receipt independently
of the core build. A files-only module never invokes database publication.

For native database-changing attach, the isolated rehearsal may export
only its verified sealed SQLite result into the protected transaction
job. The host must explicitly admit module execution and implement
install_module_snapshot and publish_module. It may not copy a trial
code tree or native checkpoint. Under the writer fence and after
rechecking the original snapshot, publish the independently verified
database image, then compare the live coherent snapshot's complete
logical schema and typed rows to that image. SQLite backup/restore can
change file headers; files-only transitions still require exact snapshot
digest equality. On failure reverse the root exchanges and restore the
original independent snapshot if necessary. Recovery uses the existing
durable decision; remove the exported image only after terminal handling.

This is not an enrolled writable-sandbox or production snapshot
publication adapter. Both must be independently qualified before
activation; PostgreSQL remains blocked. No active service or web
route is changed.

### UPDATE-WEB-07 — registered generic vendor application candidate

Reuse the common preparation identity, catalogue revalidation, component
projection, protected writer fence, sealed recovery snapshot, atomic
root exchange and terminal receipt. A vendor transition affects the
vendor root only; retain all unrelated vendor bytes and core/modules/
templates inventories. Verify the signed package on two complete
disposable code-only trees using the existing native vendor CLI:
archive review, installed baseline, candidate compatibility against
the enrolled registry and candidate installed review. The isolated
runner never receives the live site or its database. Validate the
candidate inventory and all observations before exchange. The sealed
database snapshot must remain byte-identical after the live probe;
rollback restores the old files and, if necessary, the pre-update DB.
Publish the vendor receipt independently of core and module receipts.

The generic path admits only the existing registered autonomous
candidate and pinned php-tree profiles, and only files-only effects.
Compatibility is not permission to execute a new adapter, change the
registry, select a provider, or introduce a new consumer. Editor and
browser bundles still require their specialized native adapters; vendor
database/configuration effects and PostgreSQL live application remain
blocked. Separate host admission, real isolated review and production
enrollment are still required. No web route or live service is changed.

### UPDATE-WEB-07 — registered thematic block and theme transaction candidate

The common protected transaction now has block and template strategies.
Both use files-only transactions. Themes require a registered catalogue entry. A thematic block can supply its own versioned contract in its signed `block.json`. The enrolled distribution catalogue supplies the fallback for bundled blocks.
The native code-only candidate is reviewed using component-package-review.php;
validate exact files, pinned API/version, dependencies, locale inventory and
setup recipe shape without applying the setup or activating components.
The isolated runner never receives a live path or database. Preserve the
complete independent inventory, including module-owned theme fragments.
The live snapshot must remain byte-identical after the probe; the common
undo decision reverses root exchange and restores the original snapshot
if a forbidden DB change is detected.

Use existing atomic whole-root exchange: templates for a theme and system
for a thematic block. In the latter case the independently enrolled core
and privileged source copies are explicitly retained in the projection;
the active protected agent slot is outside the site. No privileged
sources are provided to the native review. Preserve existing permissions
on retained files and directories for all component exchanges; new owned
files use the standard deployment mode. Exact inventory admission rejects
unknown siblings. Publication changes only the corresponding component
receipt, never a core receipt or active setup. Core catalogue/API changes,
specialized host admission, the production runner and PostgreSQL live
application remain separate qualification gates.

### UPDATE-WEB-07 — unified admin overview and protected read projection

The new default navigation entry opens the update centre overview
(update.php?kind=centre). The old core, module, vendor, block and template
pages remain available; their established actions and authorization are
unchanged. The overview is read-only and sends the versioned
package-overview request over the existing protected socket, with two
positive page numbers. PHP does not access agent journals directly. The
candidate protected projection verifies the signed catalogue against
the accepted generation, selects the maximum exact compatible offer
per family/component and returns public versions/builds/schema,
backend and declared database effect. History joins the durable
preparation record and application receipt, validates operation
binding and reports recovery required for unresolved journals.
Both lists are independently paginated, with 25 rows per transport page
and no history deletion or retention limit. No native paths, inventories,
signatures, database contents or apply credentials enter the view.

The overview never grants apply authority. Lock contention returns busy,
and unavailable, invalid or legacy-only socket replies fail closed.
No unsigned catalogue fallback or fabricated success is used. The
legacy socket handler is deliberately unchanged; the new typed
package-overview operation still needs an enrolled server adapter.
The protected read model, PHP validation, navigation and localized
panel are qualified separately. The user can continue existing legacy
maintenance through the other tabs.

### Integrated schema 70 — PostgreSQL source and paid-use qualification

Correct the malformed PL/pgSQL dollar delimiters in the physical
core_paid_use_guard_fn definition. The clean PostgreSQL baseline and all
dependent archive/generation fixtures require the corrected source.
The physical plan digest changes, so evidence from an earlier plan
cannot admit this revision.

The fast source gate checks the reviewed PostgreSQL core/module SQL
fragments for malformed or unpaired multiline dollar delimiters before
the pinned native runtime is built. It is not a SQL parser and does not
replace actual database creation. Both qualification workflows run the
gate. The isolated native matrix now tests purchased usage, wrong
resource refusal, exact debit, duplicate use, exhaustion, trial
materialization and policy revocation on the current PostgreSQL schema.
The generation test additionally interrupts the reverse native rename
between its two statements and checks that the committed generation
remains intact and closed until recovery is retried.

This development change does not implement a forward PostgreSQL 69-to-70
migration or enroll a production host; the existing experimental
migration SQL must be reconciled with the actual schema-70 baseline.
The SQLite signed migration path and published packages are unchanged.
Native results must be obtained from the exact new source revision.

### Integrated schema 70 — isolated native PostgreSQL forward migration

Preserve the exact schema-69 physical catalogue, changed paid-entitlement
SQL and its logical source from c1a52d8269eb3610d7c46dbdebdc81767b442faa.
The separate historical fixture factory verifies those original blob
identities, all unchanged logical sources, physical core parts and selected
module manifest/SQL pins. The ordinary current-schema factory still rejects
historical versions. Compositions whose module manifests changed require separate review. The exact Payments 0.1.0-dev.2 manifest is admitted for this offline fixture only: the account-tab and package-file additions leave its database schema version, storage, ownership and both SQL files unchanged. The original manifest pin is retained; unknown revisions still fail closed.

Create a signed full-state undo archive of the closed source, restore it
into the independently verified schema-69 candidate, and verify all native
rows and sequence counters against the signed source again before DDL.
The forward transaction operates only on the separate candidate. Move the
two old paid tables into a private transaction-local staging schema, build
the exact reviewed current paid table/index definitions, copy the old typed
columns and prove bidirectional equality. Install triggers only after
historical usage is copied: no repeated debits, fabricated payment
evidence, synthetic trial rights or inferred historical resource scope.
Drop staging objects with RESTRICT, reapply existing split-role grants
and require the complete physical fingerprint of an independently created
schema-70 reference. Preserve every unrelated table and sequence; add
one logical migration receipt and one operation/offer/physical-plan-bound
checkpoint record without replacing prior history.

The new native matrix case exercises actual prior debits, refund,
exhaustion, detached account history, module receipts, private sessions,
deleted identity high-water marks, wrong input/state, rollback after all
DDL before commit, successful forward migration and replay refusal.
The original generation and archive remain unchanged. Current tests
are fixture-only; migrated runtime admission, common generation journal
binding for different schemas and the enrolled host adapter still require
separate implementation and qualification. The signed SQLite update
manifest, published releases, production database admission and live
site are unchanged.

### Separate clean schema-70 test distribution

Build 20261210041 is requested exclusively for a new test installation
on SQLite. The persistent schema-69 migration base and experimental
PostgreSQL forward mechanism remain in source for later qualification.
The fresh installer creates schema 70 directly; it does not execute
the forward migration or read any old site database.

The independent clean-schema70-install workflow builds a direct site
ZIP, not a folder overlay or update offer. It excludes the temporary
migration tree, existing data, update catalogues, and development
files. The verified renderer set and pinned astronomy provider are
staged separately into the exact clean distribution. Two private
installations (manual and Veda) are created from the actual archive
and checked in new PHP processes for current schema, owner, integrity,
empty paid/trial history and no applied migration checkpoint. Only
after these targeted tests may the independently named unsigned
clean ZIP and checksum be added to downloads. The full qualification
workflow, signed channel, previous packages and current update
candidate remain independent. This is not a production release or a
PostgreSQL site installation permit. Extract only into a new empty
document root; never overlay an existing site.

### Integrated installation and performance qualification, build 20261210043

The native logs of the published schema-70 clean test installation exposed
a PHP quoting error in the purchased-right selector and a media/document
fixture that bypassed the real baseline receipt writer. Fix the shared
selector and create all such fixture databases through the actual schema-70
installation path. Keep negative receipt and schema checks enabled.

Use one native SQL selection of trial policies and their existing
per-account allowance, with disjoint account/group branches matching the
existing partial indexes. The original canonical terms and live resource
ACL/membership preview remain required. Do not cache authorization or
installed database receipts. Reuse only independently built SQLite
reference objects when exact DDL bytes are unchanged. Compare actual
generated queries on populated synthetic data; record VM steps and native
query plans without claiming unmeasured production speed.

The protected test host replacement now verifies staged renderer bytes,
prepares only the dedicated CMS pool admission and checks effective FPM
configuration under the stopped service. The old configuration and site
are retained together for recovery. No web request can grant this host
authority. The regular managed visualizer updater shares the same staging
helper. A missing renderer set does not automatically grant admission.

Run the whole PHP syntax gate on the pinned CLI before native tests and
before publishing future clean test packages. Preserve the existing
component, update, native PostgreSQL, browser and SQLite load gates;
execute the full integrated acceptance suite for this requested build
and retain its independent report. Do not apply code to the deployed
test site or publish a new package until results are reviewed.

The clean package workflow now accepts the exact current requested build
through explicit workflow dispatch (or a matching reviewed publication
commit), rather than hard-coding the first schema-70 build. After a
verified CLI installation the root test-host replacement detaches the
known clean installer directory into the private recovery area; it
never removes an arbitrary live directory. The native PostgreSQL
fixture also executes the shared optimized policy query against actual
balances and revocation.

### Protocol 2 — independently enabled component host candidate

The Linux protected service now supports an explicit root-owned
component admission decision for the reviewed SQLite host candidate.
Older configurations without the optional component_admission field
retain core-only admission. Module transactions, files-only vendors,
editor configuration, thematic blocks and templates have separate
capabilities: module, vendor-files, vendor-configuration, block-files,
and template-files. A block or template remains files-only. No
PostgreSQL host, arbitrary PHP or caller-selected runner is admitted.

The read-only component-admission-plan operator command accepts explicit
capability names, verifies the separately signed slot, exact runtime
inventory, independently enrolled current site, and idle common
transaction state, and prints the scoped decision for review. It does
not edit configuration, enroll, activate, sign or grant production
qualification. The operator must independently review native results,
stop the dedicated updater and install the approved protected host
configuration. Never change capabilities with any queued command,
preparation, transaction or unresolved recovery. Finish recovery under
the original reviewed configuration first. Restart the service after
an operator change; absent admission means closed. The decision binds
the exact slot build, bundle and signed manifest digest, host directory
identities, legacy profile, isolated runtime, role and limits. New
slot or runtime revisions require independent review again.

The real root systemd/PHP-FPM integration fixture now obtains its
admission through that operator command and uses the actual LinuxHost
adapter without a subclass enabling components. Only its local signed
catalogue and archive transport remains synthetic. Verify signed
vendor attach/update, template and block files-only transitions,
module installation, rejected migration rollback, migration/update
and patch, editor install/update/rejection, persistent receipt
publication, service recovery and unrelated data preservation.
Production site enrollment, PostgreSQL deployment and release signing
remain independently blocked pending qualification. No thematic
module or block implementation is changed by this installer work.

### Protocol 2 — bind the native forward PostgreSQL generation to the undo journal

The existing fixture-only generation switch now supports the reviewed
69-to-70 core migration, in addition to the identical-state files-only
case. The caller must provide an independent native signature verifier
and exact logical/physical migration digests for a cross-schema
transition. The common journal binds source and target logical schema,
operation/offer, checkpoint, native plan ID, signed before/after state,
migration result, cluster and database OIDs. Verify both state signatures
and the native forward binding, recompute the operation-bound plan ID,
and check unchanged table/sequence inventory and exact allowed row-count
changes. A different schema pair, signer, checkpoint, migration or
candidate cannot be substituted through a replayed journal. The native
PHP proof still owns the typed row comparison; the Python envelope does
not independently interpret the SQL migration.

The disposable parent controller supplies an ephemeral signer seed
through stdin and pins the corresponding verification key before the
native migration. The actual committed schema-70 candidate is sealed
again, then the common durable switch is tested on its closed
generations. Include invalid signatures, changed plan IDs, false
files-only claims, wrong physical digest, wrong OIDs, forward and reverse
interruption and idempotent replay. Reopening the fixture canonical
database after each successful switch checks actual OID, logical schema,
migration receipt, session and paid balance/use history. No production
credentials or cluster are used.

This is still a native qualification path, not admission of a production
PostgreSQL host. The enrolled service continues to refuse PostgreSQL
application; an independently authorized controller, runtime admission
after a migrated generation, service fencing/recovery and signed
publication must be qualified before opening that path. No thematic
module or block is changed.

The v2 native binding additionally signs the controller-selected
cluster identifier and the exact recovery ZIP digest and length.
A coherent replacement of the journal's checkpoint inventory is
insufficient without that independent signature. The verifier must
explicitly confirm a valid signature; a false return is a refusal.

### Protocol 2 — migrated generation runtime receipt

A clean schema-70 baseline uses null-checkpoint core receipts; a migrated
database has an actual checkpoint and a different migration timestamp.
Do not rewrite either receipt to make an earlier verifier accept it.
The new signed migrated runtime proof binds the independently derived
target baseline for the canonical database name, exact physical plan,
cluster, switched OID, operation/offer, signed generation envelope,
logical/physical migration digests, checkpoint and completion time.
The restricted runtime must match the new canonical database and
verify the native baseline, unchanged module receipts, exact migration
row and matching update checkpoint before executing an ordinary
application callback. Existing clean receipt verification is unchanged.

The native matrix checks admission after forward exchange using the
actual restricted PostgreSQL login; it checks accounts, existing
sessions, paid usage and module readiness under a read-only transaction.
It tests wrong signer, OID and generation binding, the old clean
admission path, scope cleanup, and refusal of the same migrated proof
after a reverse exchange. The controller supplies the pinned public
key and binding independently of the files. This is still a disposable
local fixture: it does not admit production PostgreSQL installation,
authorize a network database or replace the separate signed slot.

### Protocol 2 — protected PostgreSQL connection gate

A separate native connection gate reuses the common checkpoint and
durable generation journal verifier. Only the independently pinned
local maintenance controller and reviewed generation pair may close or
open admission. The controller must supply the pinned cluster and
native evidence verifier; the journal does not choose them.

Close both generations atomically before switching. Keep connection
admission closed while existing sessions drain, with a bounded wait.
A timeout or a prepared transaction refuses progress without
terminating client sessions or reopening either generation. Recheck
the exact database names, OIDs, owner, cluster and closed/drained state
before the existing atomic rename. Reopen only the canonical generation
selected by a durable starting, committed or restored phase. The old
generation remains closed; replay of the same completed reopening is
idempotent. Starting is reserved for a fenced native health probe,
not public writer resumption. A terminal decision cannot be reversed
by inventing a new phase in the tested workflow. Phase transitions and the OS fence remain the responsibility of the trusted host coordinator.

Both files-only and forward-migration fixtures use an independently
pinned ephemeral signer supplied by the private matrix controller,
the shared close/drain/open mechanism and a real held restricted
connection. Test timeout, refusal of new connections, preservation of
the existing connection, refusal of switching until it drains, and
recovery of the original canonical generation. The fast signed
contract additionally refuses a mismatched controller, prepared
transactions, invalid phases and unpersisted opening decisions.
No production cluster, PostgreSQL service enrollment or package
publication is admitted. The future host adapter must supply the
common OS/service fence and serialize every phase under the existing
transaction lock.
The native matrix also injects real SQL exceptions immediately after the
first closure and after canonical reopening, verifying transactional
rollback of the connection flags before retrying.

### Protocol 2 — prepared PostgreSQL core host transaction

The common protected Transaction now has a separately admitted
prepared PostgreSQL core continuation and dispatches its existing
pending journal to the native recovery coordinator. The ordinary
SQLite apply path and default systemd guard remain unchanged. No
production LinuxHost adapter or public preparation route admits this
candidate yet. The trusted native host must independently verify its
prepared code offer and fresh database state, pin the controller and
native verifier, stop all writers, and supply a fenced health/state
probe. The coordinator consumes that already prepared generation,
rather than replaying migration SQL or selecting a new offer.

Under the common lock and site fence, close/drain the native pair,
exchange the exact filesystem roots, switch database names and verify
the target code. Only the canonical generation may open for the
fenced probe; no writer service can pass the native guard before
terminal publication and removal of the fence. The guard checks the
actual cluster mapping and admission flags. Recovery uses the same
inode pairs and signed generation evidence. A precommit interruption
restores the original code/database; a committed decision is completed
without repeating application. Keep the old generation, archive and
terminal receipt; do not compare legitimate new public writes against
the pre-update state after the fence has already been removed.

Add two independent native PostgreSQL matrix cases using actual
closed databases, signed state, filesystem exchange and the common
pending journal. Inject interruption during the fenced probe and
after terminal publication, then reconstruct the coordinator and
recover. Check selected OID, files, unrelated data, closed retained
generation, service guard, exact terminal receipt and recovery replay.
Service callbacks and code package inventories in these new tests
are synthetic; real systemd/FPM PostgreSQL enrollment and public
signed-package preparation remain separate gates. No thematic
implementation, production site or published package is changed.

### Protocol 2 — offline package construction and catalogue signing

build-update-package.py constructs an unsigned package from explicit
reviewed source and target site-tree receipts. It projects the same core,
module, vendor, block and template ownership boundaries as the receiver,
preserves exact source inventories and deletion lists, and writes either
a full target or a cumulative change-only archive. Database-affecting
packages require an explicit backend-specific reviewed native plan and
exact migration input inventory. For SQLite core, validate the actual
target native schema chain. PostgreSQL packaging does not confer native
application admission. No installed data, live database, private key or
privileged agent code is collected by this builder. Independently staged
component and renderer assets must already be in the reviewed tree.

The recipe identifies family/id, target and source descriptors (absolute
offline tree root and exact receipt, or null/null for fresh component),
compatible core range, explicit dependencies and database effect/backend,
native plan and input root/inventory. Its unsigned output is a new external
directory containing downloads/<family-path>, offer-draft.json and a
build receipt. Review the proof and commit only the archive to the
publication repository, not the draft. The immutable artifact revision
is intentionally absent from the draft (all-zero sentinel).

sign-package-catalog.py binds draft offers to the exact regular Git
blob in an explicit full artifact commit. It rechecks archive digest,
size, manifest, members and recipient staging rules before signing.
Release signing stays offline with a protected external Ed25519 key;
privileged-slot signing remains independent. Initial catalogue generation
is one; subsequent generations verify the previous signed catalogue,
retain its offers and reject ambiguity or rollback. The tool writes a
new external package-catalog.json, signature and independent receipt;
it never pushes or publishes a channel. Production qualification,
operator approval and a separate publication commit remain necessary.
The new fixture uses ephemeral keys and a disposable Git repository.

The publication contract test builds eight independently reviewed
synthetic archives (all six families, including a full SQLite migration
and editor configuration), checks byte-for-byte reproducibility, and
signs two monotonic catalogues after committing the actual ZIP blobs to
a disposable Git repository. The signed offers are sent through the
recipient's private staging path. Verify refusal of modified reviewed
receipts, migration inputs, artifact digests, changed commits, duplicate
offers, and catalogue rollback. Neither the builder nor the signer
replaces a native qualification report.

### Protocol 2 — protected publication proposal

The offline publication reviewer verifies the actual signed catalogue using
the release key committed at the explicit main base, independently of
the signing tool. It verifies the previous catalogue, requires a newer
generation and retains every previously signed offer. Every artifact
commit must be an ancestor of the base and the exact archive blob must
remain present at its canonical path. Re-run the recipient's staging
checks for every offer. Do not select trust or artifact paths from
unverified input.

Require explicit operator-reviewed catalogue and development gate receipt
digests, an exact source commit, the successful browser gate log/report
and matching build. Compare the entire code inventory of the qualified
source with the publication base (only downloads and release inventory may
differ). The development gate does not include every external production
test and does not establish that each component has been qualified in its
deployment; the operator still needs independent release and native
component/host evidence. A failed gate, missing browser run, changed
source or mismatched digest refuses even the publication proposal.

prepare-package-publication.py creates a proposed child commit using a
private Git index. Its only differences are package-catalog.json, its
signature and the exact release inventory. All legacy channel, public key,
previous archive and code bytes remain unchanged. The command returns a
proposal SHA and review receipt, never advances main or changes the live
checkout/index, signs a package, pushes or activates a service. Review
and explicitly approve the actual proposal before any ref update. Tests
use an isolated repository, synthetic gate evidence and disposable keys.

### Protocol 2 — separate protected agent slot construction and intake

The ordinary package catalogue uses release trust and does not include
the privileged updater source. sign-agent-slot.py constructs a separate
deterministic ZIP containing the exact independently reviewed
protocol-2 transitive slot inventory from an immutable Git source
commit. Verify the complete source manifest and pinned successful
development gate evidence before signing. An independently reviewed
current trust record (including generation) and its explicit digest
are required; the external private key must match the enrolled agent
key, never the release key. The stable supervisor is not included in
the v2 slot. Newly introduced updater sources must be explicitly
classified by the reviewed privileged manifest before signing.

The resulting bundle.json uses the existing protected host configuration
receipt shape (build, ZIP SHA-256, full system/cli member digest map).
The separately signed v2 manifest binds the same bundle, generation and
exact flat file inventory. The archive, manifest, signature and signing
receipt are external to the checkout; no publication is performed.

stage-agent-slot.py independently verifies the bundle record pin, the
actual archive and each member, and the signature with the existing
root-owned host trust before materializing a new private root-owned
slot outside the site, protected state and reviewed operator checkout.
It uses the actual authorize_slot verifier employed by the bootstrap.
No downloaded code executes during intake. The receipt gives the exact
slot/manifest/signature/bundle inputs for subsequent independently
reviewed host configuration; existing slots, keys, services and
enrollment records remain untouched. Host qualification and explicit
operator admission are still required. Test signing with disposable
keys and exact Git fixture objects, and root intake under /run in the
Linux contract job. Neither test fixture is a real site qualification.

### Update centre — exact acknowledgement reconciliation

Preserve both overview pages across every authenticated prepare/apply POST and
its fixed same-origin redirect. Validate page numbers before dispatch. Store
only the last typed submission identity in the authenticated admin session
(command ID, operation, package operation, and acknowledged phase). If the
socket response is lost, the phase stays unknown; refreshing the page can
reconcile it only with the exact command ID, operation and package operation
from the protected overview. Never infer completion from an unrelated command
or a missing response. Render the original command ID even when unavailable,
with the distinct package operation for apply requests. No automatic replay,
new endpoint, widened backend admission, private journal access or change to
protected slot trust is introduced. PostgreSQL remains read-only in protocol 2
until the separately qualified real service admits it. Tests cover identity
matching, uncertain and confirmed states, unrelated commands and pagination.

### Protocol 2 — independently pinned local PostgreSQL maintenance transport

The protected slot includes update-agent-package-pg-maintenance.py. It
opens an explicit private root-owned endpoint receipt only with a reviewed
SHA-256 pin. The receipt contains format skybridge.cms.postgresql-maintenance/1,
cluster_id, socket_dir, socket_uid, port, admin, psql, psql_sha256, uid and gid.
No password, external host, shell, URL or arbitrary SQL is accepted. Require
a canonical trusted root-owned client, pinned executable bytes, a protected
local socket directory and socket owner, and an independent non-root OS UID
and GID for the maintenance process. The operator must arrange local peer
authentication and a dedicated directory; no pg_hba.conf or role changes
are performed automatically. The child has a minimal environment, no
supplementary groups, bounded connection/statement/lock timeouts and a
bounded returned status. Validate local primary cluster and current role in
the same session as every operation. Callbacks accept only the exact
connection gate, rename and readiness SQL derived from an independently
verified generation plan; the native transaction retains its own checks.

The native PostgreSQL matrix now uses this transport for both common host
commit and rollback cases, including recovery after interruption. It checks
refusal of wrong cluster, binary pin, socket owner, port, role, plan and SQL.
The test uses the disposable cluster's unprivileged owner, not the root
admission path. The current native plan still names fixture databases and
roles; the new adapter is not wired into the production LinuxHost or its
systemd guard. Do not remove any PostgreSQL admission restriction until
site-specific native identities, protected enrollment and full host tests
are complete. No module, thematic implementation or live site is changed.

### Protocol 2 — independently enrolled PostgreSQL site namespace

The shared connection gate and atomic rename SQL now accept a distinct
site-scoped generation format (skybridge.cms.postgresql-generation/2).
Its independently reviewed scope (skybridge.cms.postgresql-site-scope/1)
contains site_id, cluster_id, active, candidate, previous, owner, runtime,
admin and connection_limit. Database and role names are validated and
nonoverlapping within their namespaces; system databases and reserved
roles cannot be selected as site data. New SQL identifiers are quoted.
Preserve the reviewed canonical connection limit across both directions
rather than always reopening with an unlimited connection policy.

A site-scoped maintenance endpoint (skybridge.cms.postgresql-maintenance/2)
adds this exact scope to the pinned endpoint receipt. The transport refuses
legacy plans on the scoped endpoint, scoped plans on a legacy endpoint,
and any scope, role or cluster mismatch. The ordinary package metadata
cannot select an endpoint or scope. The native verifier can construct a site-specific
generation from signed source and candidate state, checkpoint and generation
binding /3. The binding includes the registered scope, cluster, source and
candidate OIDs, schema pair, exact state digests, archive size and digest,
operation and selected offer. Site bindings use a separate signing domain.

The maintenance controller obtains scope and cluster from its independent
endpoint receipt. Before exposing the switch or recovery callbacks it
reopens the protected journal and revalidates the signed evidence against
that receipt. The installed LinuxHost still requires a production native
archive/candidate producer and service admission to offer PostgreSQL writes
through the administration panel. The PHP native matrix producer currently
prepares fixture databases.

The native matrix adds a disposable site namespace with distinct role,
three database names and canonical connection limit 7. Execute close,
atomic exchange, open, reverse exchange and reopen through the scoped
local transport. Reject foreign scope, OID, site and arbitrary SQL, check
replayed rename, preserved data and unchanged unrelated database. Existing
fixture generation and SQLite tests remain in the matrix. No production
credentials, server config, thematic block or module is changed.
