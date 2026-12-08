# Veda integration: open-source boundary

The integration is an open optional composition of the existing SkyBridge CMS
base. Project-owned independently authored code remains MIT, as stated in
[LICENSE-MIT.txt](../LICENSE-MIT.txt) and [NOTICE.md](../NOTICE.md). No
historical code or third-party material is relicensed by this integration.

Vendor source packages have their own terms: CesiumJS 1.148.1 (Apache-2.0),
three.js 0.187.0 (MIT), Apache ECharts 6.1.0 (Apache-2.0). Preserve the
original license/NOTICE files, embedded dependency attributions, upstream
integrity receipts and notices for modifications in every redistributed
package, including staged browser assets. Source publication does not grant
runtime admission. Independently review rights to datasets, maps, fonts,
translations, texts and any imported source. Do not copy deployment
credentials, user records, signing keys, prior private Git history or
unlicensed materials.

## Composition

- `modules/veda`: observer-centred rendering and composition.
- `modules/astro-calculations`: application-owned calculation and archive;
  `astrology/` contains the single original traditional computation library
  with all 35 typed operations, no registration in the common core.
- `modules/astro-calendar` and `modules/astro-interpretation`: independent
  applications using the existing CMS contracts.
- `templates/veda` and module-owned template files: site appearance and
  explicit setup; `templates/themes.json` is deployment metadata.
- Geometry, Position and Astronomy use the exact existing common core.
  No core source, web entry point, installer or admin controller is replaced.

Base CMS source: 22281bc6d83ad1da5e3622f177e67e04edb87516. Veda source snapshot:
3f1de89c99ecfbaac469774d83aeb9c26ddbf3f2.

This is a development integration, not a signed build or runtime acceptance.
Vendor transfer and license review, original suite adaptation, source
inventory regeneration and native/browser qualification are separate gates.

## Source acquisition

Three.js and ECharts were transferred byte-for-byte; CesiumJS is still missing from the integrated checkout. The exact all-vendor Git lock in [docs/veda/vendor-git-lock.json](veda/vendor-git-lock.json) identifies 319 files. To import the missing vendor from a separate authenticated Veda checkout, run `python3 docs/tools/import-veda-vendors.py --source-repo /path/to/veda`; or use `--fetch` to fetch the pinned commit into a temporary Git repository. `--check` verifies the complete source inventory without network access. The tool neither imports private Git history into CMS nor activates rendering. The generic CMS clean-install packager rejects raster assets; the Veda deployment staging path must be qualified separately with optional assets and retained third-party notices. This source is not an assigned new build.
