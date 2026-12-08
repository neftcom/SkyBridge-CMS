# Independent vendor packages

Optional third-party libraries are separate from core and application modules. Select self-contained distributions without mandatory third-party runtime services, external asset URLs or duplicate application mechanisms. Each package includes original license/NOTICE, provenance and SBOM, upstream version, adapter, compatibility declaration and complete byte inventory. Do not claim legal rights from a technical audit alone. Consult the current machine-readable schema and validators in `system/core/vendor-package.php`, `vendor-apps.php`, `package-archive.php` and `downloads/vendor/manifest.json`.

The executable contract is review format 1: the archive reviewer validates root paths, case collisions, required adapter/license/SBOM, exact SHA-256 inventory, no dependencies outside its ownership and versioned core compatibility. `php system/cli/vendor-package.php review ZIP` reviews only, does not install or activate. The shared archive service never executes reviewed content. A published catalogue is discovery metadata, not installation authorization. Actual vendor lifecycle, digest pins, controlled switch/recovery and selected-provider binding are planned; no unreviewed download or automatic browser execution.

## Manifest and archive layout

The ZIP has exactly one `vendor/<id>/vendor.json`; its inventory paths are relative to that directory. Only `library/`, `adapter/` and `sbom.json` are allowed beside the manifest. The validator requires precisely these fields:

| Field | Current contract |
|---|---|
| `format`, `core_api`, `id`, `version` | Both format and API are 1; valid package ID and package version. |
| `upstream_version`, `upstream_url`, `upstream_sha256` | Exact upstream identity, credential-free HTTPS URL and SHA-256. |
| `license`, `license_files` | Original license and nonempty list of verified files under `library/`. |
| `adapter_license`, `adapter_license_files` | Adapter license and nonempty list of verified files under `adapter/`. |
| `requires`, `php_extensions` | Empty dependency list, explicit PHP extension names. |
| `capabilities` | Nonempty subset of `mail.transport`, `media.photo`, `media.player`, `media.lightbox`, `editor.html`, `code.highlight`, `ui.sortable`; no duplicates. |
| `adapter`, `resources` | One verified nonempty PHP/JS/MJS entry under `adapter/`; declared JS/MJS/CSS browser resources under `library/` or `adapter/`. |
| `sbom` | `sbom.json` with verified bytes and valid JSON. |
| `files` | Complete list of `path`, integer `bytes` and SHA-256, excluding vendor.json itself; exact ZIP membership and collision checks. |

Review shipped `package.json` runtime, peer, optional and bundled dependencies (must be empty), and Composer runtime requirements (only PHP and declared extensions). Absence of manifests does not prove independence. Successful review returns `REVIEWED_NOT_QUALIFIED`; it neither grants execution nor replaces upstream/licensing and browser qualification.

Core code-view service `templates/admin/assets/core/code-view.js` supplies plain text, built-in tokenization and line comparison independently of theme/editor/module. A trusted selected adapter may use `SkyBridgeCode.registerHighlighter({api:1,supports,tokenize})`: `supports(language)` returns boolean; `tokenize(source,language)` returns [text,class] pairs whose concatenation equals source, classes restricted to empty/comment/string/symbol/number/keyword. On error fall back to built-in/plain text; never inject arbitrary HTML, class, scripts or URLs. `compare(before,after)` preserves all text and marks changes; bounded non-minimal alignment is allowed when explicitly indicated. Wrapping/scrolling are presentation-only. Code and GitHub modules do not require a highlighter.

Candidate libraries for independent review: PHPMailer, PhotoSwipe, SunEditor, Jodit MIT, Highlight.js, SortableJS, GLightbox; Video.js only after compatibility and composition review. Core editor remains available. Verify `tests/package-archive.php`, `tests/vendor-zip.php`, real library version and browser Apply/save/cancel/round-trip, absence/disable/failure, protected uploads and CSP/Trusted Types. Use the single requirement register for planned additions.

## Out-of-scope visualization candidate preparation

The development-only visualizer staging tool selects exact upstream CesiumJS, Three.js and ECharts runtime subsets and records registry integrity, archive and member digests, original licensing material and package metadata. See [visualizer.md](visualizer.md#vendor-acquisition-and-implementation-gates). Its receipts are not format-1 vendor manifests or activation grants; the current capability list is unchanged. Packages remain in a private review directory or CI artifact until the common contract, completed SBOM/license review, browser resource closure, size-policy decision and controlled lifecycle are qualified. No arbitrary vendor static-file serving or runtime download is introduced.

The standalone CMS integration scope is restricted to the eight named application candidates above. Existing development-only visualizer staging evidence is not an acquisition or activation plan for CMS; CesiumJS, Three.js, ECharts and astronomical vendor packages are outside its integration scope. Built-in generic service interfaces are retained.
