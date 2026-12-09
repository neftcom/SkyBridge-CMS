# Independent vendor packages

Optional third-party libraries are separate from core and application modules. Select self-contained distributions without mandatory third-party runtime services, external asset URLs or duplicate application mechanisms. Each package includes original license/NOTICE, provenance and SBOM, upstream version, adapter, compatibility declaration and complete byte inventory. Do not claim legal rights from a technical audit alone. Consult the current machine-readable schema and validators in `system/core/vendor-package.php`, `vendor-apps.php`, `package-archive.php` and `downloads/vendor/manifest.json`.

The executable contract is review format 1: the archive reviewer validates root paths, case collisions, required adapter/license/SBOM, exact SHA-256 inventory, no dependencies outside its ownership and versioned core compatibility. `php system/cli/vendor-package.php review ZIP` reviews only, does not install or activate. The shared archive service never executes reviewed content. A published catalogue is discovery metadata, not installation authorization. Private ZIP preparation uses independently approved digest pins. An offline operator transaction implements controlled installation/replacement and recovery for compatible registry families; selected-provider changes and a protected web apply path remain planned. No unreviewed download or automatic browser execution.

## Manifest and archive layout

The ZIP has exactly one `vendor/<id>/vendor.json`; its inventory paths are relative to that directory. Only `library/`, `adapter/` and `sbom.json` are allowed beside the manifest. The validator requires precisely these fields:

| Field | Current contract |
|---|---|
| `format`, `core_api`, `id`, `version` | Both format and API are 1; valid package ID and package version. |
| `upstream_version`, `upstream_url`, `upstream_sha256` | Exact upstream identity, credential-free HTTPS URL and SHA-256. |
| `license`, `license_files` | Original license and nonempty list of verified files under `library/`. |
| `adapter_license`, `adapter_license_files` | Adapter license and nonempty list of verified files under `adapter/`. |
| `requires`, `php_extensions` | Empty dependency list, explicit PHP extension names. |
| `capabilities` | Nonempty subset of `mail.transport`, `media.photo`, `media.player`, `media.lightbox`, `editor.html`, `code.highlight`, `ui.sortable`, `visualizer.spatial`, `visualizer.chart`, `astronomy.ephemeris`; no duplicates. |
| `adapter`, `resources` | One verified nonempty PHP/JS/MJS entry under `adapter/`; declared JS/MJS/CSS browser resources under `library/` or `adapter/`. |
| `sbom` | `sbom.json` with verified bytes and valid JSON. |
| `files` | Complete list of `path`, integer `bytes` and SHA-256, excluding vendor.json itself; exact ZIP membership and collision checks. |

Review shipped `package.json` runtime, peer, optional and bundled dependencies (must be empty), and Composer runtime requirements (only PHP and declared extensions). Absence of manifests does not prove independence. Successful review returns `REVIEWED_NOT_QUALIFIED`; it neither grants execution nor replaces upstream/licensing and browser qualification.

Core code-view service `templates/admin/assets/core/code-view.js` supplies plain text, built-in tokenization and line comparison independently of theme/editor/module. A trusted selected adapter may use `SkyBridgeCode.registerHighlighter({api:1,supports,tokenize})`: `supports(language)` returns boolean; `tokenize(source,language)` returns [text,class] pairs whose concatenation equals source, classes restricted to empty/comment/string/symbol/number/keyword. On error fall back to built-in/plain text; never inject arbitrary HTML, class, scripts or URLs. `compare(before,after)` preserves all text and marks changes; bounded non-minimal alignment is allowed when explicitly indicated. Wrapping/scrolling are presentation-only. Code and GitHub modules do not require a highlighter.

Candidate libraries for independent review: PHPMailer, PhotoSwipe, SunEditor, Jodit MIT, Highlight.js, SortableJS, GLightbox; Video.js only after compatibility and composition review. Core editor remains available. Verify `tests/package-archive.php`, `tests/vendor-zip.php`, real library version and browser Apply/save/cancel/round-trip, absence/disable/failure, protected uploads and CSP/Trusted Types. Use the single requirement register for planned additions.

## Composition and rendering requirements

The neutral CMS has no required external renderer or ephemeris provider. Veda uses its separately reviewed renderer adapters. The source package, reviewed runtime package and browser asset receipt are distinct objects; a vendor may not replace core files or activate itself. Preserve original license and NOTICE files, provenance, fixed source versions and modification notices. See [Veda](veda-integration.md#renderer-and-data-requirements).

The clean installation archive excludes `vendor/cesiumjs/`, `vendor/threejs/`, `vendor/echarts/`; the source inventory still verifies their exact members. The optional module and template remain installable without these programs. All original vendor libraries are stored in their original file form under `vendor/<id>/`, including licenses and provenance; `downloads/vendor/` is reserved for installation ZIP archives and their catalogue, never encoded source files. Prepare renderer assets separately from a complete verified source checkout. A source manifest containing already staged `vendor/spatial-renderers/assets/` is rejected for clean installation; the operator stages and qualifies those bytes for the exact build rather than treating them as source.

## Central CMS registration and consumption

The deployment-owned [vendor registry](../system/core/vendor-registry.json) is the authoritative list of known vendor identities, adapter families, compatible versions and consumers. It covers both optional core presentation libraries and libraries used by thematic blocks and modules. Register each identity once; add consumer references rather than copying the library or creating a consumer-specific registry. Candidate rows with no consumer have not acquired an adapter. Unknown directories do not implicitly register themselves.

`vendor-registry.php` validates this data-only contract. `vendor-inventory.php` verifies registered browser staging sets and pinned PHP/data trees without executing them. `vendor-apps.php` supplies the common read-only inventory. The editor and Veda adapters read their vendor registration from this catalogue. Browser staging sets live in `vendor/<set-id>/assets/`; the set ID is reserved separately from vendor identities. Consumers never own or copy these assets. The former module-local path is blocked at the HTTP boundary; prepare the new set for the exact installed build before admitting it. Old files are not moved or trusted automatically. Exact-build admission, rights, verified upstream receipts and qualification remain distinct. The browser receipt is a local deployment inventory; it is not a signed upstream release. No change to a consumer's code or activation state can create trust in a vendor package.

## Private preparation

ZIP review permits up to 256 MiB compressed bytes, 512 MiB total expanded file bytes, 128 MiB per file, 8192 entries and 512-byte member paths. The review result includes the compressed byte count and archive SHA-256. Only an existing CMS vendor identity supported by the generic offline switch (inactive candidates without consumers or pinned PHP trees), with valid bounded version metadata and an independently supplied SHA-256 pin in `SKYBRIDGE_VENDOR_PINS`, is eligible for private preparation. The owner reconfirms the reviewed ZIP with CSRF and password, or selects an exact pinned record from the published vendor catalogue. Direct catalogue preparation checks the vendor API rather than the module API, re-resolves the selected record on POST, streams from the fixed release origin and compares all archive identity fields with the native ZIP review. Temporary downloads are private and removed on completion or handled failure. The common private preparation transaction is used in either case. The preparer re-reviews the exact archive, binds the central registry entry, verifies the copied bytes and publishes a private receipt under an exclusive lock. Identical intact preparation is idempotent; another version or digest requires explicit discard first. No extraction to the deployed vendor directory and no execution occurs. The receipt is `PREPARED_NOT_INSTALLED`, not installation, qualification, registration or admission. See [Updates](admin-updates.md#vendor-zip-preparation). Native ZIP regression checks cover missing pins, exact preparation, repeat preparation, overwrite refusal and digest-bound discard.

## Offline operator installation

The first managed deployment transaction works on a canonical root-owned, unenrolled, single-host test site. Use an independently verified, root-owned operator checkout outside the installed site whose VERSION, registry, verification code, vendor HTTP guard and (for pinned PHP libraries) provider pin match the installed bytes. Stop the site's dedicated PHP-FPM service and pause every external writer. This operation does not start or stop services, grant execution, change database records or change the protected update agent.

```sh
python3 -I docs/tools/managed-vendor-install.py install --site SITE \
  --php PHP --service DEDICATED_FPM.service --id REGISTERED_ID \
  --sha256 INDEPENDENTLY_APPROVED_ARCHIVE_SHA256 --writers-paused
```

The operator supplies the independently reviewed ZIP digest; the browser's receipt is not a root execution grant. The tool takes the existing folder/core update locks and the private vendor preparation lock, copies the archive to a root-owned external stage, checks its digest, reuses the native ZIP reviewer and verifies the exact unpacked tree. The prepared receipt must match the new review and registry snapshot. The current supported families are registered inactive candidates without consumers and PHP-tree packages whose library exactly matches the current consumer's pinned files and upstream version. An existing exact pinned legacy PHP library can be adopted; arbitrary existing folders are not overwritten. Generic ZIP installation continues to refuse browser and editor layouts. The separately registered browser staging set is supported through the same offline operator transaction using its reviewed source lock; editor installation remains separate. No generic adapter is loaded.

The tool records a durable transaction in the existing private managed-update state before a directory move/exchange. It verifies both directory fingerprints (including modes) and the target package after switching. The previous directory is retained under the job's stage, outside the live site. A managed package version must increase; package version and upstream version are reported separately in the inventory. Self-consistent installed package metadata is evidence of file integrity, not a qualification or activation grant.

Use the same arguments with `recover` instead of `install` after an interrupted switch. Recovery checks the actual pair of complete trees, finalizes the completed transition or records an aborted one, and refuses conflicting bytes. Use `rollback` with the last installed transaction's exact archive digest to restore its immediate predecessor, including absence before first installation. Only the matching installed build and registry may recover/roll back; never overwrite local edits. Leave the service offline until the journal is cleared and the operator has verified the site. Jobs and rollback trees are retained for operator audit; no automatic deletion is performed. This development tool does not replace signed update authority or full live-service qualification. Native ZIP and isolated filesystem/journal cases are included in the test matrix; real service interruption, reboot and active consumer/browser tests remain required.

### Registered browser staging sets

Use `--browser-set spatial-renderers --sha256 APPROVED_SOURCE_LOCK_SHA256`
instead of `--id` with the offline managed vendor tool. The input digest
binds the reviewed `docs/veda/vendor-git-lock.json`, not a generic uploaded
ZIP. The fixed build adapter verifies and copies the pinned source set offline and
derives the exact-build runtime assets in an external private stage using `docs/tools/stage-browser-set.php spatial-renderers SOURCE SITE BUILD`. The staging tool and byte reader belong to the deployment tooling, not to Veda; no module needs to be present in the target. An installed consumer still has to match the reviewed contract. All
three registered resources switch as one directory; previous and new
fingerprints, the recovery journal and the rollback retention follow the
same transaction as the independent package mode. The installed previous
set must pass the current pinned member and HTTP guard checks; a different
upstream pin or conflicting local edit is refused. No admission variable,
module configuration or database state is changed by the operation.
