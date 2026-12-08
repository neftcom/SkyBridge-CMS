# Vendor integration and native localization

## Separate ownership

CMS dictionaries translate core UI, modules and templates. Vendor adapters
receive the resolved CMS UI language, never the browser's unrelated
preference. Native vendor localization uses the library's documented locale
API and independent reviewed language assets. Vendor source bytes and their
integrity lock remain unchanged. Preserve upstream licenses, notices,
versions and source pins. Unsupported language codes select English.

| Library | Integration boundary | Native localization |
|---|---|---|
| ECharts 6.1.0 | Veda chart adapter | Built-in EN; upstream DE, FR, IT, RU locale objects; independent BE locale. Register through `registerLocale` and initialize with `locale`. |
| Three.js r187 / OrbitControls | Veda local spatial canvas | No standard text UI used; scene labels and camera controls belong to Veda. |
| CesiumJS 1.148.1 | Veda globe using CesiumWidget, not Viewer panels | CMS labels, controls and localized errors; retain required attribution. No translation of all unused native Viewer widgets is implied. |
| Jodit 4.x | Isolated optional alternate HTML editor | `language` and `i18n` options; upstream EN/RU/DE/FR/IT dictionary snapshots; BE adapter overlay. |
| SunEditor 3.x | Isolated optional alternate HTML editor | `lang` dictionary option; upstream EN/RU/DE/FR/IT snapshots; BE adapter overlay. |
| PHPMailer | Optional server mail transport | No end-user editor UI. Translate CMS messages/templates independently of diagnostic strings. |
| PhotoSwipe / GLightbox | Optional alternative image viewers | User-facing control labels must be supplied through the reviewed adapter. |
| Video.js | Optional media player | Use the selected version's native language registration and control labels. |
| Highlight.js / SortableJS | Optional rendering / ordering helpers | No independent CMS-facing text interface; labels and accessible controls belong to CMS. |

The editor dictionaries are separate from CMS positional dictionaries and
from the actual vendor programs. Their source pins, MIT license files and
adaptation notices are under
`templates/admin/assets/wysiwyg/vendor-i18n/`.
The Belarusian editor dictionaries cover the enabled controls and common
dialogs, with English fallback for other strings. They are not complete
upstream Belarusian language packs. Actual Jodit and SunEditor packages
must be separately reviewed and installed through their supported local
asset layout. The selected upstream dictionary revisions do not establish
compatibility with every minor version.

ECharts locale source data and Apache license notices are under
`templates/admin/modules/veda/vendor-i18n/`. Chart titles, series names,
observation labels and errors originate in CMS dictionaries. Number format
is localized for display; calculations and canonical typed values do not
change. UTC remains explicitly UTC.

## Connection requirements

The source inventory for Veda renderer packages is
[vendor-git-lock.json](veda/vendor-git-lock.json). Three.js and ECharts
are present in the source checkout. The full pinned CesiumJS source is
retained in the separate offline transport package in `downloads/vendor/cesiumjs/`.
Restore all three packages with the offline CMS tool before admission. See [Veda setup](veda/setup.md). Source packages
are not public browser paths. The Veda module uses reviewed, staged local
assets with an exact-build receipt; no CDN or arbitrary URL fallback.

Native editor iframe messages accept only the fixed parent origin and
allowlisted language IDs. Local dictionary loading uses fixed paths.
The sandbox, CSP, upload restrictions and native editor fallback remain
in force.

A library's presence, locale data or version string is not authorization
or proof of real browser compatibility. Test language switching,
toolbar/dialog labels, accessibility, number formatting, missing packs,
fallback and the actual reviewed vendor distribution. Library diagnostic
messages are private logs, not unescaped user-facing HTML.
