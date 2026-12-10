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

The existing signed channel can carry an optional signed `transition` object. For a database update the exact fields are `{"kind":"database-update","base_schema":69,"schema":70}`; the lower bound is the verified archive migration base. For a files-only patch the exact fields are `{"kind":"file-patch","schema":69,"base_build":20261209023,"base_sha256":"<64 lowercase hex characters>"}`. The latter digest is the trusted installed baseline's **outer folder archive** SHA-256, not the current database digest or an editable web value. An old offer with no transition declaration retains the existing general update path and must not be presented as a verified file patch.

The agent checks the signed type, target schema and (for a file patch) exact baseline build and bundle digest, requires an unchanged data/migration/SQL inventory, and compares module and thematic block storage contracts. It rehearses target code against a coherent copy of the actual installed database, requiring a read-only plan with no pending changes. A file patch does not stage migration sources or invoke a migration command on the live site. The initial SQLite backup is a safety checkpoint, not a change to the live database. While writers remain fenced, it compares a second read-only backup against that checkpoint before committing the file exchange. A normal rollback switches code back without restoring the database; an unexpected database change before commit requires checkpoint recovery. A files-only patch that fails these checks is rejected, never silently reclassified as a database update. Current implementation is the protected SQLite executor; PostgreSQL requires independent backend qualification. The archive remains the existing complete verified folder format (not yet a delta transport). Local legacy update paths cannot apply typed offers. The enrolled agent and its separate privileged signing/upgrade contract remain mandatory. Older verifier/supervisor versions must be upgraded through the previously supported signed transition before publishing typed offers.

## Signed downloads catalog

The fixed GitHub `main/downloads/` origin may contain `release.<build>.json` records with their individual `.sig` files and matching canonical folder ZIPs. Prepare each typed record with `docs/tools/prepare-update-offer.py`, specifying independently reviewed baseline and target archive digests. Sign the exact record offline with `docs/tools/sign-update-channel.py`. The catalog builder `docs/tools/prepare-update-catalog.py --downloads DIR --public-key KEY --output FILE` checks all release signatures, archive sizes, hashes and identities. Sign the resulting `catalog.json` using the existing signer with `--catalog`; publish the catalog, signature, individual records, signatures and archives together. The catalog contains the exact signed record evidence, not remote executable paths. It is bounded to 32 offers and 64 KiB. No new distribution branch, unsigned acceptance or private key in Git is required.

The enrolled agent checks the catalog and every embedded signature with its pinned release key, sorts by calendar build order, rejects duplicate normalized builds, and chooses the newest version-compatible package. For patches the installed build, outer archive digest and database schema must match exactly. For database updates the signed schema range must admit the installed schema; the actual package and database rehearsal remain decisive. Only a genuine missing catalog (HTTP 404) permits the old signed single-offer channel. Invalid signatures, malformed catalogs and incompatible newer offers fail closed. Recheck at application prevents a stale administrator selection. Privileged updates retain the individual offer bytes and signature for supervisor verification. Published catalog and signed channel must not change until the corresponding agent/supervisor trust upgrade and host qualification have passed.
