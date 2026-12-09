# Independent vendor packages

Optional third-party libraries are separate from core and application modules. Select self-contained distributions without mandatory third-party runtime services, external asset URLs or duplicate application mechanisms. Each package includes original license/NOTICE, provenance and SBOM, upstream version, adapter, compatibility declaration and complete byte inventory. Do not claim legal rights from a technical audit alone. Consult the current machine-readable schema and validators in `system/core/vendor-package.php`, `vendor-apps.php`, `package-archive.php` and `downloads/vendor/manifest.json`.

The executable contract is review format 1: the archive reviewer validates root paths, case collisions, required adapter/license/SBOM, exact SHA-256 inventory, no dependencies outside its ownership and versioned core compatibility. `php system/cli/vendor-package.php review ZIP` reviews only, does not install or activate. The shared archive service never executes reviewed content. A published catalogue is discovery metadata, not installation authorization. Private ZIP preparation uses independently approved digest pins. Installation, controlled switch/recovery and selected-provider binding remain planned; no unreviewed download or automatic browser execution.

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

The clean installation archive excludes `vendor/cesiumjs/`, `vendor/threejs/`, `vendor/echarts/` and the development transport under `downloads/`; the source inventory still verifies their exact members. The optional module and template remain installable without these programs. Prepare renderer assets separately from a complete verified source checkout. A source manifest containing already staged `modules/veda/assets/` is rejected for clean installation; the operator stages and qualifies those bytes for the exact build rather than treating them as source.

## Central CMS registration and consumption

The deployment-owned [vendor registry](../system/core/vendor-registry.json) is the authoritative list of known vendor identities, adapter families, compatible versions and consumers. It covers both optional core presentation libraries and libraries used by thematic blocks and modules. Register each identity once; add consumer references rather than copying the library or creating a consumer-specific registry. Candidate rows with no consumer have not acquired an adapter. Unknown directories do not implicitly register themselves.

`vendor-registry.php` validates this data-only contract. `vendor-inventory.php` verifies registered browser staging sets and pinned PHP/data trees without executing them. `vendor-apps.php` supplies the common read-only inventory. The editor and Veda adapters read their vendor registration from this catalogue. Existing runtime locations, including the current `modules/veda/assets/` browser staging set, remain deployment details, not registration boundaries. Exact-build admission, rights, verified upstream receipts and qualification remain distinct. The browser receipt is a local deployment inventory; it is not a signed upstream release. No change to a consumer's code or activation state can create trust in a vendor package.

## Private preparation

ZIP review permits up to 256 MiB compressed bytes, 512 MiB total expanded file bytes, 128 MiB per file, 8192 entries and 512-byte member paths. The review result includes the compressed byte count and archive SHA-256. Only an existing CMS vendor identity with valid bounded version metadata and an independently supplied SHA-256 pin in `SKYBRIDGE_VENDOR_PINS` is eligible for private preparation. The owner reconfirms the reviewed ZIP with CSRF and password. The preparer re-reviews the exact archive, binds the central registry entry, verifies the copied bytes and publishes a private receipt under an exclusive lock. Identical intact preparation is idempotent; another version or digest requires explicit discard first. No extraction to the deployed vendor directory and no execution occurs. The receipt is `PREPARED_NOT_INSTALLED`, not installation, qualification, registration or admission. See [Updates](admin-updates.md#vendor-zip-preparation). Native ZIP regression checks cover missing pins, exact preparation, repeat preparation, overwrite refusal and digest-bound discard.
